<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ParliamentDocument;
use App\Models\ParliamentQuestion;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/** Parliament questions for the mobile app: search (incl. voice-typed queries) and detail. */
class ParliamentController extends Controller
{
    private function present(ParliamentQuestion $q, bool $full = false): array
    {
        $base = [
            'id' => $q->id, 'reference_no' => $q->reference_no, 'type' => $q->q_type, 'type_label' => lookup_label('parl_q_type', $q->q_type),
            'house' => lookup_label('parl_house', $q->house), 'session' => lookup_label('parl_session', $q->session_name), 'raised_on' => $q->raised_on?->toDateString(),
            'question_no' => $q->question_no, 'ministry' => lookup_label('parl_ministry', $q->ministry), 'subject' => $q->subject,
            'status' => $q->status, 'status_label' => lookup_label('parl_status', $q->status), 'has_answer' => filled($q->answer_text),
            'snippet' => mb_substr((string) $q->question_text, 0, 220),
        ];

        return $full ? $base + [
            'question_text' => $q->question_text, 'answer_text' => $q->answer_text, 'answered_on' => $q->answered_on?->toDateString(),
            'keywords' => $q->keywords, 'video_url' => $q->video_url, 'notes' => $q->notes,
            'documents' => $q->documents->map(fn ($d) => ['id' => $d->id, 'name' => $d->original_name, 'mime' => $d->mime, 'size' => $d->size,
                'url' => route('api.parliament.documents.show', $d)]),
        ] : $base;
    }

    public function index(Request $request)
    {
        abort_unless($request->user()->canView('parliament'), 403);
        $q = ParliamentQuestion::query()->search($request->query('q'));
        foreach (['q_type', 'status', 'ministry', 'session_name'] as $f) {
            if ($request->filled($f)) {
                $q->where($f, $request->query($f));
            }
        }

        return $q->orderByDesc('raised_on')->orderByDesc('id')->paginate(30)->through(fn ($x) => $this->present($x));
    }

    public function show(Request $request, ParliamentQuestion $parliament)
    {
        abort_unless($request->user()->canView('parliament'), 403);

        return $this->present($parliament->load('documents'), true);
    }

    public function document(Request $request, ParliamentDocument $document)
    {
        abort_unless($request->user()->canView('parliament'), 403);
        abort_unless(Storage::disk('local')->exists($document->path), 404);

        return Storage::disk('local')->response($document->path, $document->original_name);
    }
}
