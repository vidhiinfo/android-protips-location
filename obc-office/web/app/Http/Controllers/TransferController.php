<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\GovDepartment;
use App\Models\Lookup;
use App\Models\State;
use App\Models\TransferCommunication;
use App\Models\TransferDocument;
use App\Models\TransferRequest;
use App\Support\Geo;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/** Transfer / posting requests: register, recommendation letters to departments, replies and outcome. */
class TransferController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('module:transfers'),
            new Middleware('module:transfers,manage', except: ['index', 'show', 'letter', 'document', 'export']),
        ];
    }

    private function scoped(Request $request): Builder
    {
        return $request->user()->applyGeoScope(TransferRequest::query());
    }

    private function authorizeRequest(Request $request, TransferRequest $tr): void
    {
        abort_unless($this->scoped($request)->whereKey($tr->id)->exists(), 403, 'This request is outside your jurisdiction.');
    }

    private function overdue($q)
    {
        return $q->where('direction', 'outgoing')->whereNull('replied_at')->whereDate('reply_due_on', '<', today());
    }

    private function filtered(Request $request): Builder
    {
        $q = $this->scoped($request)->with(['department', 'currentDistrict', 'desiredDistrict', 'currentBlock', 'desiredBlock']);
        if ($term = trim((string) $request->query('q'))) {
            $q->where(fn ($w) => $w->where('employee_name', 'like', "%$term%")->orWhere('reference_no', 'like', "%$term%")
                ->orWhere('employee_code', 'like', "%$term%")->orWhere('requested_by', 'like', "%$term%")->orWhere('employee_post', 'like', "%$term%")
                ->orWhere('current_posting', 'like', "%$term%")->orWhere('desired_posting', 'like', "%$term%")->orWhere('requester_mobile', 'like', "%$term%"));
        }
        foreach (['status', 'reason', 'service_type', 'department_id', 'priority', 'current_state_id', 'current_district_id', 'current_block_id', 'desired_state_id', 'desired_district_id', 'desired_block_id'] as $f) {
            if ($request->filled($f)) {
                $q->where($f, $request->query($f));
            }
        }
        if ($request->boolean('overdue')) {
            $q->whereHas('communications', fn ($c) => $this->overdue($c));
        }

        return $q;
    }

    public function index(Request $request)
    {
        $rows = $this->filtered($request)->withCount(['communications as overdue_count' => fn ($c) => $this->overdue($c)])
            ->latest('received_on')->latest('id')->paginate((int) setting('per_page', 25))->withQueryString();
        $base = $this->scoped($request);
        $counts = (clone $base)->selectRaw('status, COUNT(*) as c')->groupBy('status')->pluck('c', 'status');

        return view('transfers.index', $this->formData($request) + [
            'rows' => $rows, 'counts' => $counts,
            'overdue' => TransferCommunication::query()->tap(fn ($q) => $this->overdue($q))->whereIn('transfer_id', (clone $base)->select('id'))->count(),
        ]);
    }

    public function create(Request $request)
    {
        return view('transfers.form', $this->formData($request) + ['tr' => new TransferRequest([
            'received_on' => today(), 'status' => 'received', 'priority' => 'normal', 'current_state_id' => $request->user()->state_id, 'current_district_id' => $request->user()->district_id,
        ])]);
    }

    public function store(Request $request)
    {
        $tr = new TransferRequest($this->validated($request));
        $tr->created_by = $request->user()->id;
        $tr->save();
        $this->storeDocuments($request, $tr);
        AuditLog::record('create', $tr, $tr->reference_no.' '.$tr->employee_name);

        return redirect()->route('transfers.show', $tr)->with('ok', "Request saved as {$tr->reference_no}. Next: send the recommendation letter.");
    }

    public function show(Request $request, TransferRequest $transfer)
    {
        $this->authorizeRequest($request, $transfer);
        $transfer->load(['department', 'state', 'currentDistrict', 'desiredDistrict', 'currentBlock', 'desiredBlock', 'creator', 'applicationDocuments',
            'communications.department', 'communications.documents', 'communications.creator']);

        return view('transfers.show', $this->formData($request) + ['tr' => $transfer]);
    }

    public function edit(Request $request, TransferRequest $transfer)
    {
        $this->authorizeRequest($request, $transfer);

        return view('transfers.form', $this->formData($request) + ['tr' => $transfer->load('applicationDocuments')]);
    }

    public function update(Request $request, TransferRequest $transfer)
    {
        $this->authorizeRequest($request, $transfer);
        $transfer->update($this->validated($request));
        $this->storeDocuments($request, $transfer);
        AuditLog::record('update', $transfer, $transfer->reference_no);

        return redirect()->route('transfers.show', $transfer)->with('ok', 'Saved.');
    }

    public function destroy(Request $request, TransferRequest $transfer)
    {
        $this->authorizeRequest($request, $transfer);
        AuditLog::record('delete', $transfer, $transfer->reference_no.' '.$transfer->employee_name);
        $transfer->delete();

        return redirect()->route('transfers.index')->with('ok', 'Removed.');
    }

    public function storeCommunication(Request $request, TransferRequest $transfer)
    {
        $this->authorizeRequest($request, $transfer);
        $data = $request->validate([
            'direction' => 'required|in:outgoing,incoming',
            'department_id' => 'nullable|exists:gov_departments,id',
            'comm_date' => 'required|date|before_or_equal:today',
            'letter_no' => 'nullable|string|max:100',
            'mode' => ['nullable', Rule::in(array_keys(Lookup::options('comm_mode', true)))],
            'subject' => 'required|string|max:255',
            'body' => 'nullable|string|max:20000',
            'reply_due_on' => 'nullable|date|after_or_equal:comm_date',
            'in_reply_to' => ['nullable', Rule::exists('transfer_communications', 'id')->where('transfer_id', $transfer->id)],
            'status' => ['nullable', Rule::in(array_keys(Lookup::options('transfer_status', true)))],
            'documents' => 'nullable|array|max:20',
            'documents.*' => ['file', 'max:'.((int) setting('biodata_max_file_mb', 10) * 1024), 'mimes:pdf,jpg,jpeg,png,webp,doc,docx'],
        ]);

        $c = new TransferCommunication(collect($data)->only(['direction', 'department_id', 'comm_date', 'letter_no', 'mode', 'subject', 'body', 'reply_due_on', 'in_reply_to'])->all());
        $c->reply_due_on = $c->direction === 'outgoing' ? ($c->reply_due_on ?? $c->comm_date->copy()->addDays((int) setting('transfer_reply_due_days', 21))) : null;
        $c->transfer_id = $transfer->id;
        $c->created_by = $request->user()->id;
        $c->save();
        $this->storeDocuments($request, $transfer, $c);

        if ($c->direction === 'incoming') {
            $open = $transfer->communications()->where('direction', 'outgoing')->whereNull('replied_at')
                ->when($c->in_reply_to, fn ($q) => $q->whereKey($c->in_reply_to), fn ($q) => $q->when($c->department_id, fn ($w) => $w->where('department_id', $c->department_id)))
                ->latest('comm_date')->first();
            $open?->forceFill(['replied_at' => now()])->save();
            if ($open && ! $c->in_reply_to) {
                $c->update(['in_reply_to' => $open->id]);
            }
        }

        $status = $data['status'] ?? null;
        if (! $status && $c->direction === 'outgoing' && $transfer->status === 'received') {
            $status = 'recommended';
        }
        if ($status) {
            $transfer->update(['status' => $status] + (in_array($status, ['transferred', 'not_possible'], true) && ! $transfer->outcome_on ? ['outcome_on' => $c->comm_date] : []));
        }
        AuditLog::record('letter', $transfer, $c->direction.': '.$c->subject);

        if ($request->expectsJson()) {
            return response()->json($c->load('documents'), 201);
        }

        return redirect()->route('transfers.show', $transfer)->with('ok', $c->direction === 'outgoing'
            ? 'Letter recorded. Reply due by '.fmt_date($c->reply_due_on).'.' : 'Reply recorded.');
    }

    public function destroyCommunication(Request $request, TransferCommunication $communication)
    {
        $this->authorizeRequest($request, $communication->transfer);
        foreach ($communication->documents as $d) {
            Storage::disk('local')->delete($d->path);
        }
        $communication->delete();

        return back()->with('ok', 'Entry deleted.');
    }

    public function markReplied(Request $request, TransferCommunication $communication)
    {
        $this->authorizeRequest($request, $communication->transfer);
        $communication->forceFill(['replied_at' => $communication->replied_at ? null : now()])->save();

        return back()->with('ok', $communication->replied_at ? 'Marked as replied.' : 'Marked as awaiting reply.');
    }

    public function letter(Request $request, TransferCommunication $communication)
    {
        $tr = $communication->transfer;
        $this->authorizeRequest($request, $tr);

        return view('letters.print', [
            'letterNo' => $communication->letter_no, 'date' => $communication->comm_date, 'department' => $communication->department,
            'fallbackAddress' => $tr->currentDistrict?->name, 'subject' => $communication->subject,
            'refLine' => 'संदर्भ: '.$tr->reference_no.' · '.$tr->employee_name.($tr->employee_code ? ' ('.$tr->employee_code.')' : ''),
            'body' => $communication->body, 'backUrl' => route('transfers.show', $tr), 'backLabel' => $tr->reference_no,
        ]);
    }

    public function document(Request $request, TransferDocument $document)
    {
        $this->authorizeRequest($request, $document->transfer);
        abort_unless(Storage::disk('local')->exists($document->path), 404);

        return $request->boolean('download') || ! ($document->isImage() || $document->mime === 'application/pdf')
            ? Storage::disk('local')->download($document->path, $document->original_name)
            : Storage::disk('local')->response($document->path, $document->original_name);
    }

    public function export(Request $request)
    {
        $query = $this->filtered($request)->latest('received_on');
        AuditLog::record('export', null, 'transfers '.http_build_query($request->query()));

        return response()->streamDownload(function () use ($query) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Reference', 'Received on', 'Requested by', 'Mobile', 'Recommended by', 'Employee', 'Employee ID', 'Post', 'Service',
                'Department', 'Current posting', 'Desired posting', 'Reason', 'Details', 'Priority', 'Status', 'Outcome date', 'Outcome notes']);
            $query->chunk(500, function ($rows) use ($out) {
                foreach ($rows as $r) {
                    fputcsv($out, [$r->reference_no, $r->received_on?->toDateString(), $r->requested_by, $r->requester_mobile, $r->recommended_by,
                        $r->employee_name, $r->employee_code, $r->employee_post, lookup_label('transfer_service', $r->service_type), $r->department?->name,
                        $r->currentPlace(), $r->desiredPlace(), lookup_label('transfer_reason', $r->reason), $r->reason_details,
                        lookup_label('priority', $r->priority), lookup_label('transfer_status', $r->status), $r->outcome_on?->toDateString(), $r->outcome_notes]);
                }
            });
            fclose($out);
        }, 'transfer-requests-'.now()->format('Ymd-His').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function storeDocuments(Request $request, TransferRequest $tr, ?TransferCommunication $c = null): void
    {
        foreach ((array) $request->file('documents', []) as $file) {
            TransferDocument::create(['transfer_id' => $tr->id, 'communication_id' => $c?->id, 'path' => $file->store('transfers/'.$tr->id, 'local'),
                'original_name' => mb_substr($file->getClientOriginalName(), 0, 200), 'mime' => $file->getMimeType(),
                'size' => $file->getSize(), 'uploaded_by' => $request->user()->id]);
        }
    }

    private function validated(Request $request): array
    {
        $in = fn (string $g) => Rule::in(array_keys(Lookup::options($g, true)));
        $data = $request->validate([
            'received_on' => 'required|date|before_or_equal:today',
            'received_via' => ['nullable', $in('biodata_source')],
            'requested_by' => 'nullable|string|max:200',
            'requester_mobile' => 'nullable|string|max:15',
            'recommended_by' => 'nullable|string|max:200',
            'employee_name' => 'required|string|max:150',
            'employee_code' => 'nullable|string|max:60',
            'employee_post' => 'nullable|string|max:150',
            'employee_mobile' => 'nullable|string|max:15',
            'service_type' => ['nullable', $in('transfer_service')],
            'department_id' => 'nullable|exists:gov_departments,id',
            'current_state_id' => 'nullable|integer|exists:states,id',
            'current_district_id' => 'nullable|integer|exists:districts,id',
            'current_block_id' => 'nullable|integer|exists:blocks,id',
            'current_posting' => 'nullable|string|max:255',
            'desired_state_id' => 'nullable|integer|exists:states,id',
            'desired_district_id' => 'nullable|integer|exists:districts,id',
            'desired_block_id' => 'nullable|integer|exists:blocks,id',
            'desired_posting' => 'nullable|string|max:255',
            'reason' => ['nullable', $in('transfer_reason')],
            'reason_details' => 'nullable|string|max:5000',
            'priority' => ['required', $in('priority')],
            'status' => ['required', $in('transfer_status')],
            'outcome_on' => 'nullable|date',
            'outcome_notes' => 'nullable|string|max:5000',
            'documents' => 'nullable|array|max:10',
            'documents.*' => ['file', 'max:'.((int) setting('biodata_max_file_mb', 10) * 1024), 'mimes:pdf,jpg,jpeg,png,webp,doc,docx'],
        ]);
        unset($data['documents']);
        $data = Geo::check(Geo::check($data, 'current_'), 'desired_');
        $u = $request->user();
        if (in_array($u->role, ['state_admin', 'district_admin'], true)) {
            $data['current_state_id'] = $u->state_id;
        }
        $data['state_id'] = $data['current_state_id'] ?? null; // jurisdiction = where the employee is posted now

        return $data;
    }

    private function formData(Request $request): array
    {
        $u = $request->user();

        return [
            'states' => State::orderBy('name')->when(! $u->isNational(), fn ($q) => $q->where('id', $u->state_id))->get(),
            'departments' => GovDepartment::with('district')->orderBy('name')->get(),
            'statuses' => Lookup::options('transfer_status'),
            'reasons' => Lookup::options('transfer_reason'),
            'services' => Lookup::options('transfer_service'),
            'priorities' => Lookup::options('priority'),
            'sources' => Lookup::options('biodata_source'),
            'modes' => Lookup::options('comm_mode'),
        ];
    }
}
