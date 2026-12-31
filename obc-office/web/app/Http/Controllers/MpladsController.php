<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Block;
use App\Models\District;
use App\Models\GovDepartment;
use App\Models\Lookup;
use App\Models\MpladsCommunication;
use App\Models\MpladsDocument;
use App\Models\MpladsWork;
use App\Models\State;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/** MPLADS works register, correspondence with departments, letters and fund summary. */
class MpladsController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('module:mplads'),
            new Middleware('module:mplads,manage', except: ['index', 'show', 'letter', 'document', 'export']),
        ];
    }

    private function scoped(Request $request): Builder
    {
        return $request->user()->applyGeoScope(MpladsWork::query());
    }

    private function authorizeWork(Request $request, MpladsWork $work): void
    {
        abort_unless($this->scoped($request)->whereKey($work->id)->exists(), 403, 'This work is outside your jurisdiction.');
    }

    private function filtered(Request $request): Builder
    {
        $q = $this->scoped($request)->with(['district', 'state', 'department']);
        if ($term = trim((string) $request->query('q'))) {
            $q->where(fn ($w) => $w->where('title', 'like', "%$term%")->orWhere('reference_no', 'like', "%$term%")
                ->orWhere('location', 'like', "%$term%")->orWhere('requested_by', 'like', "%$term%"));
        }
        foreach (['financial_year', 'status', 'category', 'department_id', 'state_id', 'district_id', 'block_id'] as $f) {
            if ($request->filled($f)) {
                $q->where($f, $request->query($f));
            }
        }
        if ($request->boolean('overdue')) {
            $q->whereHas('communications', fn ($c) => $c->where('direction', 'outgoing')->whereNull('replied_at')->whereDate('reply_due_on', '<', today()));
        }

        return $q;
    }

    public function index(Request $request)
    {
        $fy = $request->query('financial_year', MpladsWork::fyFor());
        if (! $request->has('financial_year')) {
            $request->query->set('financial_year', $fy);
        }

        $works = $this->filtered($request)->withCount(['communications as overdue_count' => fn ($c) => $c->where('direction', 'outgoing')
            ->whereNull('replied_at')->whereDate('reply_due_on', '<', today())])
            ->latest('id')->paginate((int) setting('per_page', 25))->withQueryString();

        $fyQuery = $this->scoped($request)->when($fy, fn ($q) => $q->where('financial_year', $fy))->where('status', '!=', 'rejected');
        $totals = [
            'entitlement' => (float) setting('mplads_annual_entitlement', 50000000),
            'recommended' => (float) (clone $fyQuery)->whereNotIn('status', ['proposed'])->sum(DB::raw('COALESCE(sanctioned_amount, estimated_cost, 0)')),
            'sanctioned' => (float) (clone $fyQuery)->sum('sanctioned_amount'),
            'released' => (float) (clone $fyQuery)->sum('released_amount'),
            'works' => (clone $fyQuery)->count(),
            'overdue' => MpladsCommunication::where('direction', 'outgoing')->whereNull('replied_at')->whereDate('reply_due_on', '<', today())
                ->whereIn('work_id', (clone $fyQuery)->select('id'))->count(),
        ];
        $totals['balance'] = $totals['entitlement'] - $totals['recommended'];

        return view('mplads.index', $this->formData($request) + compact('works', 'totals', 'fy'));
    }

    public function create(Request $request)
    {
        return view('mplads.form', $this->formData($request) + ['work' => new MpladsWork([
            'financial_year' => MpladsWork::fyFor(), 'status' => 'proposed', 'state_id' => $request->user()->state_id,
        ])]);
    }

    public function store(Request $request)
    {
        $work = new MpladsWork($this->validated($request));
        $work->created_by = $request->user()->id;
        $work->save();
        AuditLog::record('create', $work, $work->reference_no.' '.$work->title);

        return redirect()->route('mplads.show', $work)->with('ok', "Work saved as {$work->reference_no}. Next: send the recommendation letter.");
    }

    public function show(Request $request, MpladsWork $mplad)
    {
        $this->authorizeWork($request, $mplad);
        $mplad->load(['state', 'district', 'department', 'creator', 'communications.department', 'communications.documents', 'communications.creator']);

        return view('mplads.show', $this->formData($request) + ['work' => $mplad]);
    }

    public function edit(Request $request, MpladsWork $mplad)
    {
        $this->authorizeWork($request, $mplad);

        return view('mplads.form', $this->formData($request) + ['work' => $mplad]);
    }

    public function update(Request $request, MpladsWork $mplad)
    {
        $this->authorizeWork($request, $mplad);
        $mplad->update($this->validated($request));
        AuditLog::record('update', $mplad, $mplad->reference_no);

        return redirect()->route('mplads.show', $mplad)->with('ok', 'Work updated.');
    }

    public function destroy(Request $request, MpladsWork $mplad)
    {
        $this->authorizeWork($request, $mplad);
        AuditLog::record('delete', $mplad, $mplad->reference_no.' '.$mplad->title);
        $mplad->delete();

        return redirect()->route('mplads.index')->with('ok', 'Work removed.');
    }

    /** Record an outgoing letter or an incoming reply, with scanned files. */
    public function storeCommunication(Request $request, MpladsWork $mplad)
    {
        $this->authorizeWork($request, $mplad);
        $maxKb = (int) setting('biodata_max_file_mb', 10) * 1024;
        $data = $request->validate([
            'direction' => 'required|in:outgoing,incoming',
            'department_id' => 'nullable|exists:gov_departments,id',
            'comm_date' => 'required|date|before_or_equal:today',
            'letter_no' => 'nullable|string|max:100',
            'mode' => ['nullable', Rule::in(array_keys(Lookup::options('comm_mode', true)))],
            'subject' => 'required|string|max:255',
            'body' => 'nullable|string|max:20000',
            'reply_due_on' => 'nullable|date|after_or_equal:comm_date',
            'in_reply_to' => ['nullable', Rule::exists('mplads_communications', 'id')->where('work_id', $mplad->id)],
            'status' => ['nullable', Rule::in(array_keys(Lookup::options('mplads_status', true)))],
            'sanctioned_amount' => 'nullable|numeric|min:0|max:999999999999',
            'released_amount' => 'nullable|numeric|min:0|max:999999999999',
            'documents' => 'nullable|array|max:20',
            'documents.*' => ['file', 'max:'.$maxKb, 'mimes:pdf,jpg,jpeg,png,webp,doc,docx'],
        ]);

        $c = new MpladsCommunication(collect($data)->only(['direction', 'department_id', 'comm_date', 'letter_no', 'mode', 'subject', 'body', 'reply_due_on', 'in_reply_to'])->all());
        if ($c->direction === 'outgoing' && ! $c->reply_due_on) {
            $c->reply_due_on = $c->comm_date->copy()->addDays((int) setting('mplads_reply_due_days', 15));
        }
        if ($c->direction === 'incoming') {
            $c->reply_due_on = null;
        }
        $c->work_id = $mplad->id;
        $c->created_by = $request->user()->id;
        $c->save();

        foreach ((array) $request->file('documents', []) as $file) {
            MpladsDocument::create([
                'communication_id' => $c->id, 'path' => $file->store('mplads/'.$mplad->id, 'local'),
                'original_name' => mb_substr($file->getClientOriginalName(), 0, 200), 'mime' => $file->getMimeType(),
                'size' => $file->getSize(), 'uploaded_by' => $request->user()->id,
            ]);
        }

        // An incoming reply closes the letter it answers (or the latest open letter to that department).
        if ($c->direction === 'incoming') {
            $open = $mplad->communications()->where('direction', 'outgoing')->whereNull('replied_at')
                ->when($c->in_reply_to, fn ($q) => $q->whereKey($c->in_reply_to), fn ($q) => $q->when($c->department_id, fn ($w) => $w->where('department_id', $c->department_id)))
                ->latest('comm_date')->first();
            $open?->forceFill(['replied_at' => now()])->save();
            if ($open && ! $c->in_reply_to) {
                $c->update(['in_reply_to' => $open->id]);
            }
        }

        // Optional work updates recorded with the letter (e.g. sanction order received).
        $workUpdate = array_filter(['status' => $data['status'] ?? null, 'sanctioned_amount' => $data['sanctioned_amount'] ?? null, 'released_amount' => $data['released_amount'] ?? null], fn ($v) => $v !== null && $v !== '');
        if ($c->direction === 'outgoing' && $mplad->status === 'proposed' && empty($workUpdate['status'])) {
            $workUpdate['status'] = 'recommended';
        }
        if (($workUpdate['status'] ?? null) === 'recommended' && ! $mplad->recommended_on) {
            $workUpdate['recommended_on'] = $c->comm_date;
        }
        if (($workUpdate['status'] ?? null) === 'sanctioned' && ! $mplad->sanctioned_on) {
            $workUpdate['sanctioned_on'] = $c->comm_date;
        }
        if (($workUpdate['status'] ?? null) === 'completed' && ! $mplad->completed_on) {
            $workUpdate['completed_on'] = $c->comm_date;
        }
        if ($workUpdate) {
            $mplad->update($workUpdate);
        }
        AuditLog::record('letter', $mplad, $c->direction.': '.$c->subject);

        if ($request->expectsJson()) {
            return response()->json($c->load('documents'), 201);
        }

        return redirect()->route('mplads.show', $mplad)->with('ok', $c->direction === 'outgoing'
            ? 'Letter recorded. Reply due by '.fmt_date($c->reply_due_on).'.' : 'Reply recorded.');
    }

    public function destroyCommunication(Request $request, MpladsCommunication $communication)
    {
        $this->authorizeWork($request, $communication->work);
        foreach ($communication->documents as $d) {
            Storage::disk('local')->delete($d->path);
        }
        AuditLog::record('delete', $communication->work, 'letter: '.$communication->subject);
        $communication->delete();

        return back()->with('ok', 'Entry deleted.');
    }

    public function markReplied(Request $request, MpladsCommunication $communication)
    {
        $this->authorizeWork($request, $communication->work);
        $communication->forceFill(['replied_at' => $communication->replied_at ? null : now()])->save();

        return back()->with('ok', $communication->replied_at ? 'Marked as replied.' : 'Marked as awaiting reply.');
    }

    /** Printable letter on the leader's letterhead (outgoing entries). */
    public function letter(Request $request, MpladsCommunication $communication)
    {
        $this->authorizeWork($request, $communication->work);

        return view('mplads.letter', ['c' => $communication->load(['work.district', 'work.state', 'department'])]);
    }

    public function document(Request $request, MpladsDocument $document)
    {
        $this->authorizeWork($request, $document->communication->work);
        abort_unless(Storage::disk('local')->exists($document->path), 404);

        return $request->boolean('download') || ! ($document->isImage() || $document->mime === 'application/pdf')
            ? Storage::disk('local')->download($document->path, $document->original_name)
            : Storage::disk('local')->response($document->path, $document->original_name);
    }

    public function export(Request $request)
    {
        $query = $this->filtered($request)->latest('id');
        AuditLog::record('export', null, 'mplads '.http_build_query($request->query()));

        return response()->streamDownload(function () use ($query) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Reference', 'Financial year', 'Work', 'Category', 'Location', 'District', 'State', 'Requested by', 'Department',
                'Estimated cost', 'Sanctioned', 'Released', 'Status', 'Recommended on', 'Sanctioned on', 'Completed on', 'Remarks']);
            $query->chunk(500, function ($rows) use ($out) {
                foreach ($rows as $w) {
                    fputcsv($out, [$w->reference_no, $w->financial_year, $w->title, lookup_label('mplads_category', $w->category), $w->location,
                        $w->district?->name, $w->state?->name, $w->requested_by, $w->department?->name, $w->estimated_cost, $w->sanctioned_amount,
                        $w->released_amount, lookup_label('mplads_status', $w->status), $w->recommended_on?->toDateString(),
                        $w->sanctioned_on?->toDateString(), $w->completed_on?->toDateString(), $w->remarks]);
                }
            });
            fclose($out);
        }, 'mplads-'.now()->format('Ymd-His').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'financial_year' => ['required', 'regex:/^\d{4}-\d{2}$/'],
            'title' => 'required|string|max:255',
            'description' => 'nullable|string|max:5000',
            'category' => ['nullable', Rule::in(array_keys(Lookup::options('mplads_category', true)))],
            'state_id' => 'nullable|exists:states,id',
            'district_id' => 'nullable|exists:districts,id',
            'block_id' => 'nullable|integer|exists:blocks,id',
            'location' => 'nullable|string|max:255',
            'requested_by' => 'nullable|string|max:200',
            'requester_mobile' => 'nullable|string|max:15',
            'department_id' => 'nullable|exists:gov_departments,id',
            'estimated_cost' => 'nullable|numeric|min:0|max:999999999999',
            'sanctioned_amount' => 'nullable|numeric|min:0|max:999999999999',
            'released_amount' => 'nullable|numeric|min:0|max:999999999999',
            'status' => ['required', Rule::in(array_keys(Lookup::options('mplads_status', true)))],
            'recommended_on' => 'nullable|date',
            'sanctioned_on' => 'nullable|date',
            'completed_on' => 'nullable|date',
            'remarks' => 'nullable|string|max:5000',
        ]);
        $u = $request->user();
        if ($u->role === 'state_admin') {
            $data['state_id'] = $u->state_id;
        } elseif ($u->role === 'district_admin') {
            $data['state_id'] = $u->state_id;
            $data['district_id'] = $u->district_id;
        }

        $data = Block::applyTo($data, 'location');

        return $data;
    }

    private function formData(Request $request): array
    {
        $u = $request->user();

        return [
            'states' => State::orderBy('name')->when(! $u->isNational(), fn ($q) => $q->where('id', $u->state_id))->get(),
            'districtsByState' => District::when(! $u->isNational(), fn ($q) => $q->where('state_id', $u->state_id))
                ->orderBy('name')->get(['id', 'state_id', 'name'])->groupBy('state_id'),
            'departments' => GovDepartment::with('district')->orderBy('name')->get(),
            'categories' => Lookup::options('mplads_category'),
            'statuses' => Lookup::options('mplads_status'),
            'modes' => Lookup::options('comm_mode'),
            'fyOptions' => MpladsWork::fyOptions(),
        ];
    }
}
