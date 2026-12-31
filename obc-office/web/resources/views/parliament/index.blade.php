@extends('layouts.app', ['pageTitle' => 'Parliament Questions'])

@section('actions')
    <a href="{{ route('parliament.export', request()->query()) }}" class="btn-secondary hidden sm:inline-flex">⬇ Export</a>
    @if (auth()->user()->canManage('parliament'))<a href="{{ route('parliament.create') }}" class="btn-primary">+ New</a>@endif
@endsection

@section('content')
<form method="GET" class="no-print mb-4 space-y-3">
    {{-- Big search with voice --}}
    <div class="card card-b">
        <div class="flex items-center gap-2">
            <div class="relative flex-1">
                <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3.5 text-slate-400">🔍</span>
                <input id="pq-search" name="q" value="{{ request('q') }}" autocomplete="off"
                       class="block w-full rounded-xl border-0 py-3 pr-4 pl-11 text-base ring-1 ring-slate-300 focus:ring-2 focus:ring-brand focus:outline-none"
                       placeholder="Search subject, text, answer, ministry, question no. — हिंदी या English">
            </div>
            @include('partials.voice-btn', ['target' => '#pq-search', 'submit' => true])
            @include('partials.voice-lang')
            <button class="btn-primary py-3">Search</button>
        </div>
        <p class="mt-2 text-xs text-slate-500">Tip: press 🎤 and speak — e.g. “किसान फसल बीमा” or “railway Gorakhpur”. All words must match.</p>
    </div>

    {{-- Type tabs --}}
    <div class="flex flex-wrap gap-2">
        <a href="{{ request()->fullUrlWithQuery(['q_type' => null, 'page' => null]) }}" class="rounded-full px-3 py-1.5 text-sm ring-1 {{ request('q_type') ? 'bg-white ring-slate-200' : 'bg-brand text-white ring-brand' }}">All <b>{{ $byType->sum() }}</b></a>
        @foreach ($types as $k => $l)
            <a href="{{ request()->fullUrlWithQuery(['q_type' => $k, 'page' => null]) }}" class="rounded-full px-3 py-1.5 text-sm ring-1 {{ request('q_type') === $k ? 'bg-brand text-white ring-brand' : 'bg-white ring-slate-200' }}">{{ $l }} <b>{{ $byType[$k] ?? 0 }}</b></a>
        @endforeach
    </div>

    <div class="card card-b grid grid-cols-2 gap-3 md:grid-cols-6">
        <input type="hidden" name="q_type" value="{{ request('q_type') }}">
        <div class="col-span-2"><label class="label">Ministry</label>
            <select name="ministry" class="input" data-autosubmit><option value="">All ministries</option>@foreach ($ministries as $k => $l)<option value="{{ $k }}" @selected(request('ministry') === $k)>{{ $l }}</option>@endforeach</select></div>
        <div><label class="label">Session</label>
            <select name="session_name" class="input" data-autosubmit><option value="">All</option>@foreach ($sessions as $k => $l)<option value="{{ $k }}" @selected(request('session_name') === $k)>{{ $l }}</option>@endforeach</select></div>
        <div><label class="label">Year</label>
            <select name="year" class="input" data-autosubmit><option value="">All</option>@foreach ($years as $y)<option @selected(request('year') == $y)>{{ $y }}</option>@endforeach</select></div>
        <div><label class="label">Status</label>
            <select name="status" class="input" data-autosubmit><option value="">All</option>@foreach ($statuses as $k => $l)<option value="{{ $k }}" @selected(request('status') === $k)>{{ $l }}</option>@endforeach</select></div>
        @include('members._geo-filters', ['withBlock' => true, 'blockPlaceholder' => 'All blocks', 'lockToUser' => false, 'states' => null, 'districtsByState' => null, 'districtId' => 'pqf_district'])
        <div><label class="label">House</label>
            <select name="house" class="input" data-autosubmit><option value="">Both</option>@foreach ($houses as $k => $l)<option value="{{ $k }}" @selected(request('house') === $k)>{{ $l }}</option>@endforeach</select></div>
    </div>
</form>

<div class="mb-2 flex items-center justify-between text-sm text-slate-500">
    <span>{{ number_format($questions->total()) }} result(s){{ request('q') ? ' for “'.request('q').'”' : '' }}</span>
    @if (request()->query())<a href="{{ route('parliament.index') }}" class="text-brand hover:underline">Clear search</a>@endif
</div>

<div class="space-y-3">
    @forelse ($questions as $q)
        <a href="{{ route('parliament.show', $q) }}" class="card card-b block hover:ring-brand">
            <div class="flex flex-wrap items-center gap-2 text-xs">
                @include('partials.badge', ['group' => 'parl_q_type', 'value' => $q->q_type])
                <span class="font-mono font-semibold text-brand">{{ $q->reference_no }}</span>
                <span class="text-slate-500">{{ lookup_label('parl_house', $q->house) }}{{ $q->session_name ? ' · '.lookup_label('parl_session', $q->session_name) : '' }}{{ $q->raised_on ? ' · '.fmt_date($q->raised_on) : '' }}{{ $q->question_no ? ' · No. '.$q->question_no : '' }}</span>
                <span class="ml-auto">@include('partials.badge', ['group' => 'parl_status', 'value' => $q->status])</span>
            </div>
            <div class="mt-2 text-base font-semibold text-slate-900">{!! highlight_terms($q->subject, $words) !!}</div>
            @if ($q->question_text)<p class="mt-1 text-sm text-slate-600">{!! highlight_terms($q->question_text, $words, 260) !!}</p>@endif
            <div class="mt-2 flex flex-wrap gap-3 text-xs text-slate-500">
                @if ($q->ministry)<span>🏛 {!! highlight_terms(lookup_label('parl_ministry', $q->ministry), $words) !!}</span>@endif
                @if ($q->answer_text)<span class="text-green-700">✔ Answer recorded</span>@endif
                @if ($q->documents_count)<span>📎 {{ $q->documents_count }}</span>@endif
                @if ($q->video_url)<span>▶ Video</span>@endif
                @if ($q->keywords)<span>🏷 {!! highlight_terms($q->keywords, $words) !!}</span>@endif
            </div>
        </a>
    @empty
        <div class="card card-b py-12 text-center text-slate-400">No questions found{{ request('q') ? ' — try fewer or different words' : '' }}.</div>
    @endforelse
</div>
<div class="mt-4">{{ $questions->links() }}</div>
@endsection
