<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Lookup;
use App\Models\ParliamentDocument;
use App\Models\ParliamentQuestion;
use App\Models\State;
use App\Support\Geo;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/** Zero Hour mentions, special mentions and questions raised in Parliament — register with search. */
class ParliamentController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('module:parliament'),
            new Middleware('module:parliament,manage', except: ['index', 'show', 'document', 'export']),
        ];
    }

    private function filtered(Request $request): Builder
    {
        $q = ParliamentQuestion::query()->search($request->query('q'));
        foreach (['house', 'q_type', 'status', 'ministry', 'session_name', 'state_id', 'district_id', 'block_id'] as $f) {
            if ($request->filled($f)) {
                $q->where($f, $request->query($f));
            }
        }
        if ($request->filled('year')) {
            $q->whereYear('raised_on', (int) $request->query('year'));
        }

        return $q;
    }

    public function index(Request $request)
    {
        $questions = $this->filtered($request)->withCount('documents')
            ->orderByDesc('raised_on')->orderByDesc('id')
            ->paginate((int) setting('per_page', 25))->withQueryString();

        $byType = $this->filtered($request->duplicate(array_diff_key($request->query(), ['q_type' => 1])))
            ->selectRaw('q_type, COUNT(*) as c')->groupBy('q_type')->pluck('c', 'q_type');

        return view('parliament.index', $this->formData() + [
            'questions' => $questions,
            'byType' => $byType,
            'words' => ParliamentQuestion::searchWords($request->query('q')),
            'years' => ParliamentQuestion::whereNotNull('raised_on')->pluck('raised_on')->map(fn ($d) => $d->format('Y'))->unique()->sortDesc()->values(),
        ]);
    }

    public function create()
    {
        return view('parliament.form', $this->formData() + ['question' => new ParliamentQuestion([
            'house' => 'rajya_sabha', 'q_type' => 'zero_hour', 'status' => 'draft', 'raised_on' => today(),
            'session_name' => ParliamentQuestion::whereNotNull('session_name')->latest('id')->value('session_name') ?? array_key_first(Lookup::options('parl_session')),
        ])]);
    }

    public function store(Request $request)
    {
        $q = new ParliamentQuestion($this->validated($request));
        $q->created_by = $request->user()->id;
        $q->save();
        $this->storeDocuments($request, $q);
        AuditLog::record('create', $q, $q->reference_no.' '.$q->subject);

        return redirect()->route('parliament.show', $q)->with('ok', "Saved as {$q->reference_no}.");
    }

    public function show(ParliamentQuestion $parliament)
    {
        return view('parliament.show', ['q' => $parliament->load(['documents', 'state', 'creator'])]);
    }

    public function edit(ParliamentQuestion $parliament)
    {
        return view('parliament.form', $this->formData() + ['question' => $parliament->load('documents')]);
    }

    public function update(Request $request, ParliamentQuestion $parliament)
    {
        $parliament->update($this->validated($request));
        $this->storeDocuments($request, $parliament);
        AuditLog::record('update', $parliament, $parliament->reference_no);

        return redirect()->route('parliament.show', $parliament)->with('ok', 'Saved.');
    }

    public function destroy(ParliamentQuestion $parliament)
    {
        AuditLog::record('delete', $parliament, $parliament->reference_no.' '.$parliament->subject);
        $parliament->delete();

        return redirect()->route('parliament.index')->with('ok', 'Removed.');
    }

    public function document(Request $request, ParliamentDocument $document)
    {
        abort_unless(Storage::disk('local')->exists($document->path), 404);

        return $request->boolean('download') || ! ($document->isImage() || $document->mime === 'application/pdf')
            ? Storage::disk('local')->download($document->path, $document->original_name)
            : Storage::disk('local')->response($document->path, $document->original_name);
    }

    public function destroyDocument(ParliamentDocument $document)
    {
        Storage::disk('local')->delete($document->path);
        $document->delete();

        return back()->with('ok', 'File removed.');
    }

    public function export(Request $request)
    {
        $query = $this->filtered($request)->orderByDesc('raised_on');
        AuditLog::record('export', null, 'parliament '.http_build_query($request->query()));

        return response()->streamDownload(function () use ($query) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Reference', 'House', 'Type', 'Session', 'Date', 'Question no.', 'Ministry', 'Subject', 'Question / mention text', 'Answer', 'Answered on', 'Status', 'Keywords', 'Video']);
            $query->chunk(500, function ($rows) use ($out) {
                foreach ($rows as $q) {
                    fputcsv($out, [$q->reference_no, lookup_label('parl_house', $q->house), lookup_label('parl_q_type', $q->q_type), lookup_label('parl_session', $q->session_name),
                        $q->raised_on?->toDateString(), $q->question_no, lookup_label('parl_ministry', $q->ministry), $q->subject, $q->question_text,
                        $q->answer_text, $q->answered_on?->toDateString(), lookup_label('parl_status', $q->status), $q->keywords, $q->video_url]);
                }
            });
            fclose($out);
        }, 'parliament-questions-'.now()->format('Ymd-His').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function storeDocuments(Request $request, ParliamentQuestion $q): void
    {
        foreach ((array) $request->file('documents', []) as $file) {
            ParliamentDocument::create(['question_id' => $q->id, 'path' => $file->store('parliament/'.$q->id, 'local'),
                'original_name' => mb_substr($file->getClientOriginalName(), 0, 200), 'mime' => $file->getMimeType(),
                'size' => $file->getSize(), 'uploaded_by' => $request->user()->id]);
        }
    }

    private function validated(Request $request): array
    {
        $in = fn (string $g) => Rule::in(array_keys(Lookup::options($g, true)));
        $data = $request->validate([
            'house' => ['required', $in('parl_house')],
            'q_type' => ['required', $in('parl_q_type')],
            'session_name' => ['nullable', Rule::in(array_keys(Lookup::options('parl_session', true)))],
            'raised_on' => 'nullable|date',
            'question_no' => 'nullable|string|max:50',
            'ministry' => ['nullable', $in('parl_ministry')],
            'subject' => 'required|string|max:255',
            'question_text' => 'nullable|string|max:100000',
            'answer_text' => 'nullable|string|max:200000',
            'answered_on' => 'nullable|date',
            'status' => ['required', $in('parl_status')],
            'keywords' => 'nullable|string|max:255',
            'state_id' => 'nullable|exists:states,id',
            'district_id' => 'nullable|integer|exists:districts,id',
            'block_id' => 'nullable|integer|exists:blocks,id',
            'district_id' => 'nullable|integer|exists:districts,id',
            'video_url' => 'nullable|url|max:255',
            'notes' => 'nullable|string|max:10000',
            'documents' => 'nullable|array|max:10',
            'documents.*' => ['file', 'max:'.((int) setting('biodata_max_file_mb', 10) * 1024), 'mimes:pdf,jpg,jpeg,png,webp,doc,docx'],
        ]);
        $data = Geo::check($data);
        unset($data['documents']);

        return $data;
    }

    private function formData(): array
    {
        return [
            'houses' => Lookup::options('parl_house'),
            'types' => Lookup::options('parl_q_type'),
            'statuses' => Lookup::options('parl_status'),
            'ministries' => Lookup::options('parl_ministry'),
            'states' => State::orderBy('name')->pluck('name', 'id'),
            'sessions' => Lookup::options('parl_session'),
        ];
    }
}
