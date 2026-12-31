@extends('layouts.app', ['pageTitle' => $q->reference_no.' · '.\Illuminate\Support\Str::limit($q->subject, 60)])

@section('actions')
    <button onclick="window.print()" class="btn-secondary hidden sm:inline-flex">🖨 Print</button>
    @if (auth()->user()->canManage('parliament'))<a href="{{ route('parliament.edit', $q) }}" class="btn-primary">Edit</a>@endif
@endsection

@section('content')
<div class="grid gap-6 lg:grid-cols-[1fr_320px]">
    <div class="space-y-6">
        <div class="card card-b">
            <div class="flex flex-wrap items-center gap-2 text-xs">
                @include('partials.badge', ['group' => 'parl_q_type', 'value' => $q->q_type])
                @include('partials.badge', ['group' => 'parl_status', 'value' => $q->status])
                <span class="text-slate-500">{{ lookup_label('parl_house', $q->house) }}{{ $q->session_name ? ' · '.lookup_label('parl_session', $q->session_name) : '' }}</span>
            </div>
            <h2 class="mt-3 text-xl font-semibold text-slate-900">{{ $q->subject }}</h2>
            @if ($q->question_text)<div class="mt-4 text-[15px] leading-7 whitespace-pre-line">{{ $q->question_text }}</div>@else<p class="mt-4 text-sm text-slate-400">No text recorded yet.</p>@endif
        </div>
        <div class="card">
            <div class="card-h">Government reply {!! $q->answered_on ? '<span class="text-sm font-normal text-slate-500">'.fmt_date($q->answered_on).'</span>' : '' !!}</div>
            <div class="card-b">@if ($q->answer_text)<div class="text-[15px] leading-7 whitespace-pre-line">{{ $q->answer_text }}</div>@else<p class="text-sm text-slate-400">No reply recorded yet.</p>@endif</div>
        </div>
        @if ($q->notes)<div class="card card-b"><div class="text-xs text-slate-500">Notes / follow-up</div><p class="mt-1 text-sm whitespace-pre-line">{{ $q->notes }}</p></div>@endif
    </div>
    <div class="space-y-4">
        <div class="card card-b text-sm">
            <dl class="space-y-3">
                @foreach (['Reference' => $q->reference_no, 'Date raised' => fmt_date($q->raised_on), 'Question / notice no.' => $q->question_no,
                           'Ministry' => lookup_label('parl_ministry', $q->ministry), 'State concerned' => $q->state?->name, 'Keywords' => $q->keywords,
                           'Recorded by' => ($q->creator?->name ?? '—').' · '.fmt_date($q->created_at)] as $k => $v)
                    <div><dt class="text-xs text-slate-500">{{ $k }}</dt><dd class="font-medium">{{ $v ?: '—' }}</dd></div>
                @endforeach
            </dl>
            @if ($q->video_url)<a href="{{ $q->video_url }}" target="_blank" rel="noopener" class="btn-secondary mt-4 w-full">▶ Watch video</a>@endif
        </div>
        <div class="card card-b">
            <div class="mb-2 text-sm font-semibold">Attachments ({{ $q->documents->count() }})</div>
            @forelse ($q->documents as $d)
                <div class="flex items-center gap-2 border-b border-slate-100 py-1.5 text-sm last:border-0">
                    <a href="{{ route('parliament.documents.show', $d) }}" target="_blank" class="min-w-0 flex-1 truncate hover:text-brand">📄 {{ $d->original_name }}</a>
                    <span class="text-xs text-slate-400">{{ $d->sizeLabel() }}</span>
                    @if (auth()->user()->canManage('parliament'))
                        <form method="POST" action="{{ route('parliament.documents.destroy', $d) }}" data-confirm="Remove file?">@csrf @method('DELETE')<button class="text-slate-400 hover:text-red-600">✕</button></form>
                    @endif
                </div>
            @empty
                <p class="text-sm text-slate-400">No files.</p>
            @endforelse
        </div>
    </div>
</div>
@endsection
