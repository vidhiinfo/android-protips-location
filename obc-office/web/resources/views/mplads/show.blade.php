@extends('layouts.app', ['pageTitle' => $work->reference_no.' · '.\Illuminate\Support\Str::limit($work->title, 60)])

@section('actions')
    @if (auth()->user()->canManage('mplads'))<a href="{{ route('mplads.edit', $work) }}" class="btn-secondary">Edit</a>@endif
@endsection

@section('content')
@php
    $canManage = auth()->user()->canManage('mplads');
    $comms = $work->communications;
    $compose = request('compose');                       // letter | reminder | reply
    $ref = $compose ? $comms->firstWhere('id', (int) request('ref')) : null;
    $vars = [
        '{fy}' => $work->financial_year, '{work}' => $work->title, '{location}' => $work->area() ?: '—',
        '{amount}' => inr($work->estimated_cost), '{letter_no}' => $ref?->letter_no ?: '—', '{letter_date}' => $ref ? fmt_date($ref->comm_date) : '—',
    ];
    $direction = old('direction', $compose === 'reply' ? 'incoming' : 'outgoing');
    $defaultBody = match ($compose) {
        'reminder' => strtr((string) setting('mplads_reminder_template'), $vars),
        'reply' => '',
        default => $comms->where('direction', 'outgoing')->isEmpty() ? strtr((string) setting('mplads_letter_template'), $vars) : '',
    };
    $defaultSubject = match ($compose) {
        'reminder' => 'स्मरण पत्र: '.$work->title,
        'reply' => $ref ? 'Reply: '.$ref->subject : '',
        default => $comms->where('direction', 'outgoing')->isEmpty() ? 'MPLADS के अंतर्गत कार्य की संस्तुति: '.$work->title : '',
    };
    $nextNo = setting('mplads_prefix', 'MPL').'/'.$work->financial_year.'/'.$work->id.'/'.($comms->where('direction', 'outgoing')->count() + 1);
    $overdue = $comms->filter->isOverdue();
@endphp

@if ($overdue->isNotEmpty())
    <div class="mb-4 flex flex-wrap items-center gap-3 rounded-lg bg-red-50 px-4 py-3 text-sm text-red-800 ring-1 ring-red-200">
        <span class="flex-1">⏰ <b>{{ $overdue->count() }} letter(s) without a reply</b> past the due date
            ({{ $overdue->map(fn ($c) => ($c->letter_no ?: '#'.$c->id).' — due '.fmt_date($c->reply_due_on))->implode('; ') }}).</span>
        @if ($canManage)<a href="{{ route('mplads.show', [$work, 'compose' => 'reminder', 'ref' => $overdue->last()->id]) }}#compose" class="btn-danger btn-sm">Send reminder</a>@endif
    </div>
@endif

<div class="grid gap-6 xl:grid-cols-[360px_1fr]">
    {{-- Summary --}}
    <div class="space-y-4">
        <div class="card card-b">
            <div class="flex items-start justify-between gap-2">
                <span class="font-mono text-xs font-semibold text-brand">{{ $work->reference_no }}</span>
                @include('partials.badge', ['group' => 'mplads_status', 'value' => $work->status])
            </div>
            <h2 class="mt-2 text-lg font-semibold text-slate-900">{{ $work->title }}</h2>
            @if ($work->description)<p class="mt-1 text-sm whitespace-pre-line text-slate-600">{{ $work->description }}</p>@endif
            <dl class="mt-4 grid grid-cols-2 gap-3 text-sm">
                @foreach (['Financial year' => $work->financial_year, 'Category' => lookup_label('mplads_category', $work->category), 'Area' => $work->area(),
                           'Department' => $work->department?->name, 'Requested by' => collect([$work->requested_by, $work->requester_mobile])->filter()->implode(' · '),
                           'Recommended on' => fmt_date($work->recommended_on), 'Sanctioned on' => fmt_date($work->sanctioned_on), 'Completed on' => fmt_date($work->completed_on)] as $k => $v)
                    <div class="{{ in_array($k, ['Area', 'Department', 'Requested by']) ? 'col-span-2' : '' }}"><dt class="text-xs text-slate-500">{{ $k }}</dt><dd class="font-medium">{{ $v ?: '—' }}</dd></div>
                @endforeach
            </dl>
        </div>
        <div class="card card-b">
            <div class="mb-2 text-sm font-semibold">Amounts</div>
            @foreach (['Estimated' => $work->estimated_cost, 'Sanctioned' => $work->sanctioned_amount, 'Released' => $work->released_amount] as $k => $v)
                <div class="flex justify-between border-b border-slate-100 py-1.5 text-sm last:border-0"><span class="text-slate-500">{{ $k }}</span><span class="font-semibold tabular-nums">{{ inr($v) }}</span></div>
            @endforeach
        </div>
        @if ($work->remarks)<div class="card card-b text-sm"><div class="text-xs text-slate-500">Remarks</div><p class="whitespace-pre-line">{{ $work->remarks }}</p></div>@endif
    </div>

    {{-- Correspondence --}}
    <div class="space-y-6">
        <div class="card">
            <div class="card-h">Correspondence <span class="text-sm font-normal text-slate-500">{{ $comms->count() }} entries</span></div>
            <div class="card-b space-y-4">
                @forelse ($comms as $c)
                    @php $out = $c->isOutgoing(); @endphp
                    <div class="flex {{ $out ? 'justify-end' : 'justify-start' }}">
                        <div class="w-full max-w-2xl rounded-2xl p-4 ring-1 {{ $out ? 'bg-brand/5 ring-brand/20' : 'bg-slate-50 ring-slate-200' }}">
                            <div class="flex flex-wrap items-center gap-2 text-xs">
                                <span class="font-semibold {{ $out ? 'text-brand' : 'text-slate-700' }}">{{ $out ? '📤 Sent to' : '📥 Received from' }} {{ $c->department?->name ?? '—' }}</span>
                                <span class="text-slate-500">· {{ fmt_date($c->comm_date) }}</span>
                                @if ($c->letter_no)<span class="text-slate-500">· No. {{ $c->letter_no }}</span>@endif
                                @if ($c->mode)<span class="badge-gray">{{ lookup_label('comm_mode', $c->mode) }}</span>@endif
                                @if ($out)
                                    @if ($c->replied_at)<span class="badge-green">Replied</span>
                                    @elseif ($c->isOverdue())<span class="badge-red">Reply overdue (due {{ fmt_date($c->reply_due_on) }})</span>
                                    @elseif ($c->reply_due_on)<span class="badge-amber">Reply due {{ fmt_date($c->reply_due_on) }}</span>@endif
                                @endif
                            </div>
                            <div class="mt-2 font-medium text-slate-900">{{ $c->subject }}</div>
                            @if ($c->body)
                                <details class="mt-1 text-sm text-slate-700"><summary class="cursor-pointer text-xs text-slate-500">Show text</summary><p class="mt-2 whitespace-pre-line">{{ $c->body }}</p></details>
                            @endif
                            @if ($c->documents->isNotEmpty())
                                <div class="mt-3 flex flex-wrap gap-2">
                                    @foreach ($c->documents as $d)
                                        <a href="{{ route('mplads.documents.show', $d) }}" target="_blank" class="flex items-center gap-2 rounded-lg bg-white px-2 py-1.5 text-xs ring-1 ring-slate-200 hover:ring-brand">
                                            @if ($d->isImage())<img src="{{ route('mplads.documents.show', $d) }}" class="h-10 w-8 rounded object-cover" alt="">@else<span class="text-lg">📄</span>@endif
                                            <span class="max-w-40 truncate">{{ $d->original_name }}</span><span class="text-slate-400">{{ $d->sizeLabel() }}</span>
                                        </a>
                                    @endforeach
                                </div>
                            @endif
                            <div class="mt-3 flex flex-wrap items-center gap-2 text-xs text-slate-500">
                                <span>by {{ $c->creator?->name ?? '—' }}</span>
                                @if ($out)<a href="{{ route('mplads.communications.letter', $c) }}" target="_blank" class="btn-secondary btn-sm">🖨 Print letter</a>@endif
                                @if ($canManage)
                                    @if ($out)
                                        @unless ($c->replied_at)<a href="{{ route('mplads.show', [$work, 'compose' => 'reply', 'ref' => $c->id]) }}#compose" class="btn-secondary btn-sm">📥 Record reply</a>
                                            <a href="{{ route('mplads.show', [$work, 'compose' => 'reminder', 'ref' => $c->id]) }}#compose" class="btn-secondary btn-sm">⏰ Reminder</a>@endunless
                                        <form method="POST" action="{{ route('mplads.communications.replied', $c) }}" class="inline">@csrf @method('PATCH')
                                            <button class="btn-secondary btn-sm">{{ $c->replied_at ? 'Mark awaiting reply' : 'Mark replied' }}</button></form>
                                    @endif
                                    <form method="POST" action="{{ route('mplads.communications.destroy', $c) }}" class="inline" data-confirm="Delete this entry and its files?">@csrf @method('DELETE')<button class="text-slate-400 hover:text-red-600">Delete</button></form>
                                @endif
                            </div>
                        </div>
                    </div>
                @empty
                    <p class="py-6 text-center text-sm text-slate-400">No letters yet. Start by sending the recommendation letter below.</p>
                @endforelse
            </div>
        </div>

        @if ($canManage)
            <form id="compose" method="POST" enctype="multipart/form-data" action="{{ route('mplads.communications.store', $work) }}" class="card">
                @csrf
                @if ($ref)<input type="hidden" name="in_reply_to" value="{{ $compose === 'reply' ? $ref->id : '' }}">@endif
                <div class="card-h">{{ ['reminder' => '⏰ Send a reminder', 'reply' => '📥 Record a reply received'][$compose] ?? '✉️ Add letter / reply' }}</div>
                <div class="card-b grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <div><label class="label">Type *</label>
                        <select name="direction" class="input">
                            <option value="outgoing" @selected($direction === 'outgoing')>📤 Letter sent by us</option>
                            <option value="incoming" @selected($direction === 'incoming')>📥 Reply / letter received</option>
                        </select></div>
                    <div class="lg:col-span-2"><label class="label">Department</label>
                        <select name="department_id" class="input"><option value="">—</option>
                            @foreach ($departments as $d)<option value="{{ $d->id }}" @selected((string) old('department_id', $ref?->department_id ?? $work->department_id) === (string) $d->id)>{{ $d->label() }}</option>@endforeach
                        </select></div>
                    <div><label class="label">Date *</label><input type="date" name="comm_date" value="{{ old('comm_date', today()->format('Y-m-d')) }}" class="input" required></div>
                    <div><label class="label">Letter / reference no.</label><input name="letter_no" value="{{ old('letter_no', $direction === 'outgoing' ? $nextNo : '') }}" class="input"></div>
                    <div><label class="label">Mode</label><select name="mode" class="input"><option value="">—</option>@foreach ($modes as $k => $l)<option value="{{ $k }}" @selected(old('mode', 'letter') === $k)>{{ $l }}</option>@endforeach</select></div>
                    <div class="sm:col-span-2"><label class="label">Subject *</label><input name="subject" value="{{ old('subject', $defaultSubject) }}" class="input" required></div>
                    <div class="sm:col-span-2 lg:col-span-4"><label class="label">Letter text (printed on letterhead for outgoing letters; summary for replies)</label>
                        <textarea name="body" rows="9" class="input">{{ old('body', $defaultBody) }}</textarea></div>
                    <div class="sm:col-span-2"><label class="label">Scanned letter / attachments (PDF or photos)</label><input type="file" name="documents[]" multiple accept=".pdf,.doc,.docx,image/*" class="input"></div>
                    <div><label class="label">Reply due (outgoing)</label><input type="date" name="reply_due_on" value="{{ old('reply_due_on') }}" class="input"><p class="mt-1 text-[11px] text-slate-500">Blank = {{ setting('mplads_reply_due_days', 15) }} days</p></div>
                    <div><label class="label">Update work status</label><select name="status" class="input"><option value="">— no change —</option>@foreach ($statuses as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></div>
                    <div><label class="label">Sanctioned amount (₹)</label><input type="number" step="0.01" min="0" name="sanctioned_amount" class="input" placeholder="if in this letter"></div>
                    <div><label class="label">Released amount (₹)</label><input type="number" step="0.01" min="0" name="released_amount" class="input" placeholder="if in this letter"></div>
                </div>
                <div class="flex flex-wrap items-center gap-2 border-t border-slate-100 px-4 py-3">
                    <button class="btn-primary">Save</button>
                    @if ($compose)<a href="{{ route('mplads.show', $work) }}" class="btn-secondary">Cancel</a>@endif
                    <span class="text-xs text-slate-500">After saving an outgoing letter, use <b>🖨 Print letter</b> to print it on the letterhead.</span>
                </div>
            </form>
        @endif
    </div>
</div>
@endsection
