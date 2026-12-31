<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Controllers\MpladsController as WebMplads;
use App\Models\MpladsCommunication;
use App\Models\MpladsDocument;
use App\Models\MpladsWork;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/** MPLADS for the mobile app: list, detail with correspondence, and adding letters with photographed pages. */
class MpladsController extends Controller
{
    private function scoped(Request $request)
    {
        abort_unless($request->user()->canView('mplads'), 403);

        return $request->user()->applyGeoScope(MpladsWork::query());
    }

    private function overdue($q)
    {
        return $q->where('direction', 'outgoing')->whereNull('replied_at')->whereDate('reply_due_on', '<', today());
    }

    public function index(Request $request)
    {
        $q = $this->scoped($request)->with(['district', 'department'])->withCount(['communications as overdue_count' => fn ($c) => $this->overdue($c)]);
        if ($term = trim((string) $request->query('q'))) {
            $q->where(fn ($w) => $w->where('title', 'like', "%$term%")->orWhere('reference_no', 'like', "%$term%")->orWhere('location', 'like', "%$term%"));
        }
        foreach (['status', 'financial_year'] as $f) {
            if ($request->filled($f)) {
                $q->where($f, $request->query($f));
            }
        }
        if ($request->boolean('overdue')) {
            $q->whereHas('communications', fn ($c) => $this->overdue($c));
        }

        return $q->latest('id')->paginate(30)->through(fn ($w) => [
            'id' => $w->id, 'reference_no' => $w->reference_no, 'title' => $w->title, 'financial_year' => $w->financial_year,
            'status' => $w->status, 'status_label' => lookup_label('mplads_status', $w->status), 'area' => $w->area(),
            'department' => $w->department?->name, 'estimated_cost' => $w->estimated_cost, 'sanctioned_amount' => $w->sanctioned_amount,
            'amount_label' => inr($w->sanctioned_amount ?? $w->estimated_cost, true), 'overdue_count' => $w->overdue_count,
        ]);
    }

    public function show(Request $request, MpladsWork $mplad)
    {
        abort_unless($this->scoped($request)->whereKey($mplad->id)->exists(), 403);
        $mplad->load(['district', 'state', 'department', 'communications.department', 'communications.documents']);

        return [
            'id' => $mplad->id, 'reference_no' => $mplad->reference_no, 'title' => $mplad->title, 'description' => $mplad->description,
            'financial_year' => $mplad->financial_year, 'category' => lookup_label('mplads_category', $mplad->category),
            'status' => $mplad->status, 'status_label' => lookup_label('mplads_status', $mplad->status), 'area' => $mplad->area(),
            'requested_by' => $mplad->requested_by, 'department' => $mplad->department ? ['id' => $mplad->department->id, 'name' => $mplad->department->name] : null,
            'estimated' => inr($mplad->estimated_cost), 'sanctioned' => inr($mplad->sanctioned_amount), 'released' => inr($mplad->released_amount),
            'communications' => $mplad->communications->map(fn (MpladsCommunication $c) => [
                'id' => $c->id, 'direction' => $c->direction, 'date' => $c->comm_date->toDateString(), 'letter_no' => $c->letter_no,
                'mode' => lookup_label('comm_mode', $c->mode), 'subject' => $c->subject, 'body' => $c->body,
                'department' => $c->department?->name, 'reply_due_on' => $c->reply_due_on?->toDateString(),
                'replied' => (bool) $c->replied_at, 'overdue' => $c->isOverdue(),
                'documents' => $c->documents->map(fn ($d) => ['id' => $d->id, 'name' => $d->original_name, 'mime' => $d->mime, 'size' => $d->size,
                    'url' => route('api.mplads.documents.show', $d)]),
            ]),
        ];
    }

    /** Multipart: direction, department_id, comm_date, letter_no, mode, subject, body, status, documents[] (photos/PDF). */
    public function storeCommunication(Request $request, MpladsWork $mplad)
    {
        abort_unless($request->user()->canManage('mplads'), 403);
        abort_unless($this->scoped($request)->whereKey($mplad->id)->exists(), 403);
        $request->headers->set('Accept', 'application/json');

        return app(WebMplads::class)->storeCommunication($request, $mplad);
    }

    public function document(Request $request, MpladsDocument $document)
    {
        abort_unless($this->scoped($request)->whereKey($document->communication->work_id)->exists(), 403);
        abort_unless(Storage::disk('local')->exists($document->path), 404);

        return Storage::disk('local')->response($document->path, $document->original_name);
    }
}
