@extends('layouts.app', ['pageTitle' => $question->exists ? 'Edit '.$question->reference_no : 'New question / Zero Hour mention'])

@section('content')
@php $sel = function ($opts, $cur) { $h = '<option value="">—</option>'; foreach ($opts as $k => $l) { $h .= '<option value="'.e($k).'"'.((string) $cur === (string) $k ? ' selected' : '').'>'.e($l).'</option>'; } return $h; }; @endphp
<form method="POST" enctype="multipart/form-data" action="{{ $question->exists ? route('parliament.update', $question) : route('parliament.store') }}" class="space-y-6">
    @csrf @if ($question->exists) @method('PUT') @endif
    <div class="flex items-center justify-end gap-2 text-sm text-slate-500"><span>Voice language</span>@include('partials.voice-lang')</div>

    <div class="card">
        <div class="card-h">Details</div>
        <div class="card-b grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <div><label class="label">Type *</label><select name="q_type" class="input">@foreach ($types as $k => $l)<option value="{{ $k }}" @selected(old('q_type', $question->q_type) === $k)>{{ $l }}</option>@endforeach</select></div>
            <div><label class="label">House *</label><select name="house" class="input">@foreach ($houses as $k => $l)<option value="{{ $k }}" @selected(old('house', $question->house) === $k)>{{ $l }}</option>@endforeach</select></div>
            <div><label class="label">Session</label><select name="session_name" class="input">{!! $sel($sessions, old('session_name', $question->session_name)) !!}</select>
                @if (auth()->user()->canManage('settings'))<p class="mt-1 text-[11px] text-slate-500">Not listed? <a href="{{ route('settings.index', ['tab' => 'lists', 'group' => 'parl_session']) }}" target="_blank" class="text-brand hover:underline">Add a session</a></p>@endif</div>
            <div><label class="label">Date raised</label><input type="date" name="raised_on" value="{{ old('raised_on', $question->raised_on?->format('Y-m-d')) }}" class="input"></div>
            <div><label class="label">Question / notice no.</label><input name="question_no" value="{{ old('question_no', $question->question_no) }}" class="input"></div>
            <div class="sm:col-span-2"><label class="label">Ministry concerned</label><select name="ministry" class="input">{!! $sel($ministries, old('ministry', $question->ministry)) !!}</select></div>
            <div><label class="label">Status *</label><select name="status" class="input">@foreach ($statuses as $k => $l)<option value="{{ $k }}" @selected(old('status', $question->status) === $k)>{{ $l }}</option>@endforeach</select></div>
            <div class="sm:col-span-2 lg:col-span-4"><label class="label">Subject *</label>
                <div class="flex gap-2"><input id="f-subject" name="subject" value="{{ old('subject', $question->subject) }}" class="input" required>@include('partials.voice-btn', ['target' => '#f-subject'])</div></div>
        </div>
    </div>

    <div class="card">
        <div class="card-h">Text raised in the House <span class="text-xs font-normal text-slate-500">🎤 speak to type · हिंदी / English</span></div>
        <div class="card-b"><div class="flex items-start gap-2">
            <textarea id="f-question" name="question_text" rows="9" class="input">{{ old('question_text', $question->question_text) }}</textarea>@include('partials.voice-btn', ['target' => '#f-question'])
        </div></div>
    </div>

    <div class="card">
        <div class="card-h">Government reply / answer</div>
        <div class="card-b grid gap-4 sm:grid-cols-4">
            <div class="sm:col-span-4"><div class="flex items-start gap-2"><textarea id="f-answer" name="answer_text" rows="7" class="input">{{ old('answer_text', $question->answer_text) }}</textarea>@include('partials.voice-btn', ['target' => '#f-answer'])</div></div>
            <div><label class="label">Answered on</label><input type="date" name="answered_on" value="{{ old('answered_on', $question->answered_on?->format('Y-m-d')) }}" class="input"></div>
        </div>
    </div>

    <div class="card">
        <div class="card-h">More</div>
        <div class="card-b grid gap-4 sm:grid-cols-2">
            <div><label class="label">Keywords / tags (help search)</label><div class="flex gap-2"><input id="f-keywords" name="keywords" value="{{ old('keywords', $question->keywords) }}" class="input" placeholder="किसान, MSP, OBC आरक्षण…">@include('partials.voice-btn', ['target' => '#f-keywords'])</div></div>
            @include('members._geo-filters', ['stateValue' => old('state_id', $question->state_id), 'districtValue' => old('district_id', $question->district_id),
                'blockValue' => old('block_id', $question->block_id), 'withBlock' => true, 'blockPlaceholder' => '—',
                'labelPrefix' => 'Concerns — ', 'districtId' => 'pq_district', 'lockToUser' => false, 'allLabel' => '—', 'districtPlaceholder' => '—', 'states' => null, 'districtsByState' => null])
            <div><label class="label">Video link (Sansad TV / YouTube)</label><input type="url" name="video_url" value="{{ old('video_url', $question->video_url) }}" class="input" placeholder="https://"></div>
            <div><label class="label">Attachments (notice, answer PDF, photos)</label><input type="file" name="documents[]" multiple accept=".pdf,.doc,.docx,image/*" class="input">
                @if ($question->exists && $question->documents->isNotEmpty())<p class="mt-1 text-xs text-slate-500">{{ $question->documents->count() }} file(s) already attached</p>@endif</div>
            <div class="sm:col-span-2"><label class="label">Notes / follow-up</label><div class="flex items-start gap-2"><textarea id="f-notes" name="notes" rows="3" class="input">{{ old('notes', $question->notes) }}</textarea>@include('partials.voice-btn', ['target' => '#f-notes'])</div></div>
        </div>
    </div>

    <div class="flex gap-2"><button class="btn-primary">Save</button><a href="{{ $question->exists ? route('parliament.show', $question) : route('parliament.index') }}" class="btn-secondary">Cancel</a></div>
</form>
@if ($question->exists)
    <form method="POST" action="{{ route('parliament.destroy', $question) }}" data-confirm="Delete this entry?" class="mt-4 text-right">@csrf @method('DELETE')<button class="btn-danger">Delete</button></form>
@endif
@endsection
