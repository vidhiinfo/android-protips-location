@extends('layouts.app', ['pageTitle' => $tr->reference_no.' · '.$tr->employee_name])

@section('actions')
    @if (auth()->user()->canManage('transfers'))<a href="{{ route('transfers.edit', $tr) }}" class="btn-secondary">Edit</a>@endif
@endsection

@section('content')
@php
    $canManage = auth()->user()->canManage('transfers');
    $comms = $tr->communications;
    $compose = request('compose');
    $ref = $compose ? $comms->firstWhere('id', (int) request('ref')) : null;
    $vars = ['{employee}' => $tr->employee_name, '{post}' => $tr->employee_post ?: '—', '{department}' => $tr->department?->name ?: '—',
             '{current}' => $tr->currentPlace() ?: '—', '{desired}' => $tr->desiredPlace() ?: '—', '{reason}' => lookup_label('transfer_reason', $tr->reason) ?: '—',
             '{letter_no}' => $ref?->letter_no ?: '—', '{letter_date}' => $ref ? fmt_date($ref->comm_date) : '—'];
    $first = $comms->where('direction', 'outgoing')->isEmpty();
    $direction = old('direction', $compose === 'reply' ? 'incoming' : 'outgoing');
    $defaultBody = $compose === 'reminder' ? strtr((string) setting('transfer_reminder_template'), $vars) : ($compose !== 'reply' && $first ? strtr((string) setting('transfer_letter_template'), $vars) : '');
    $defaultSubject = match (true) {
        $compose === 'reminder' => 'स्मरण पत्र: '.$tr->employee_name.' के स्थानांतरण के संबंध में',
        $compose === 'reply' => $ref ? 'Reply: '.$ref->subject : '',
        $first => $tr->employee_name.($tr->employee_post ? ', '.$tr->employee_post : '').' के स्थानांतरण के संबंध में',
        default => '',
    };
    $nextNo = setting('transfer_prefix', 'TR').'/'.now()->format('Y').'/'.$tr->id.'/'.($comms->where('direction', 'outgoing')->count() + 1);
    $overdue = $comms->filter->isOverdue();
@endphp

@if ($overdue->isNotEmpty())
    <div class="mb-4 flex flex-wrap items-center gap-3 rounded-lg bg-red-50 px-4 py-3 text-sm text-red-800 ring-1 ring-red-200">
        <span class="flex-1">⏰ <b>{{ $overdue->count() }} letter(s)</b> without a reply past the due date.</span>
        @if ($canManage)<a href="{{ route('transfers.show', [$tr, 'compose' => 'reminder', 'ref' => $overdue->last()->id]) }}#compose" class="btn-danger btn-sm">Send reminder</a>@endif
    </div>
@endif

<div class="grid gap-6 xl:grid-cols-[360px_1fr]">
    <div class="space-y-4">
        <div class="card card-b">
            <div class="flex items-start justify-between gap-2"><span class="font-mono text-xs font-semibold text-brand">{{ $tr->reference_no }}</span>
                <span>@include('partials.badge', ['group' => 'transfer_status', 'value' => $tr->status])</span></div>
            <h2 class="mt-2 text-lg font-semibold">{{ $tr->employee_name }}</h2>
            <p class="text-sm text-slate-500">{{ collect([$tr->employee_post, lookup_label('transfer_service', $tr->service_type), $tr->employee_code])->filter()->implode(' · ') }}</p>
            <div class="mt-4 rounded-lg bg-slate-50 p-3 text-sm">
                <div class="text-xs text-slate-500">Current posting</div><div class="font-medium">{{ $tr->currentPlace() ?: '—' }}</div>
                <div class="my-1 text-brand">↓</div>
                <div class="text-xs text-slate-500">Wants to move to</div><div class="font-medium">{{ $tr->desiredPlace() ?: '—' }}</div>
            </div>
            <dl class="mt-4 grid grid-cols-2 gap-3 text-sm">
                @foreach (['Reason' => lookup_label('transfer_reason', $tr->reason), 'Priority' => lookup_label('priority', $tr->priority), 'Department' => $tr->department?->name,
                           'Received' => fmt_date($tr->received_on).($tr->received_via ? ' · '.lookup_label('biodata_source', $tr->received_via) : ''),
                           'Requested by' => collect([$tr->requested_by, $tr->requester_mobile])->filter()->implode(' · '), 'Recommended by' => $tr->recommended_by,
                           'Employee mobile' => $tr->employee_mobile, 'Outcome' => collect([fmt_date($tr->outcome_on), $tr->outcome_notes])->filter()->implode(' · ')] as $k => $v)
                    <div class="{{ in_array($k, ['Department', 'Requested by', 'Recommended by', 'Outcome', 'Received']) ? 'col-span-2' : '' }}"><dt class="text-xs text-slate-500">{{ $k }}</dt><dd class="font-medium">{{ $v ?: '—' }}</dd></div>
                @endforeach
            </dl>
            @if ($tr->reason_details)<p class="mt-3 text-sm whitespace-pre-line text-slate-600">{{ $tr->reason_details }}</p>@endif
            @if ($tr->requester_mobile && ($wa = wa_link($tr->requester_mobile, 'आपके स्थानांतरण अनुरोध '.$tr->reference_no.' की स्थिति: '.lookup_label('transfer_status', $tr->status).' — '.setting('org_name'))))
                <a href="{{ $wa }}" target="_blank" rel="noopener" class="btn-secondary btn-sm mt-3">Send status on WhatsApp</a>
            @endif
        </div>
        @if ($tr->applicationDocuments->isNotEmpty())
            <div class="card card-b"><div class="mb-2 text-sm font-semibold">Application documents</div>
                @foreach ($tr->applicationDocuments as $d)<a href="{{ route('transfers.documents.show', $d) }}" target="_blank" class="block truncate py-1 text-sm hover:text-brand">📄 {{ $d->original_name }} <span class="text-xs text-slate-400">{{ $d->sizeLabel() }}</span></a>@endforeach
            </div>
        @endif
    </div>

    <div class="space-y-6">
        <div class="card">
            <div class="card-h">Letters & replies <span class="text-sm font-normal text-slate-500">{{ $comms->count() }}</span></div>
            <div class="card-b space-y-4">
                @forelse ($comms as $c)
                    @php $out = $c->isOutgoing(); @endphp
                    <div class="flex {{ $out ? 'justify-end' : 'justify-start' }}">
                        <div class="w-full max-w-2xl rounded-2xl p-4 ring-1 {{ $out ? 'bg-brand/5 ring-brand/20' : 'bg-slate-50 ring-slate-200' }}">
                            <div class="flex flex-wrap items-center gap-2 text-xs">
                                <span class="font-semibold {{ $out ? 'text-brand' : 'text-slate-700' }}">{{ $out ? '📤 Sent to' : '📥 Received from' }} {{ $c->department?->name ?? '—' }}</span>
                                <span class="text-slate-500">· {{ fmt_date($c->comm_date) }}</span>
                                @if ($c->letter_no)<span class="text-slate-500">· No. {{ $c->letter_no }}</span>@endif
                                @if ($out)
                                    @if ($c->replied_at)<span class="badge-green">Replied</span>@elseif ($c->isOverdue())<span class="badge-red">Reply overdue</span>@elseif ($c->reply_due_on)<span class="badge-amber">Reply due {{ fmt_date($c->reply_due_on) }}</span>@endif
                                @endif
                            </div>
                            <div class="mt-2 font-medium">{{ $c->subject }}</div>
                            @if ($c->body)<details class="mt-1 text-sm"><summary class="cursor-pointer text-xs text-slate-500">Show text</summary><p class="mt-2 whitespace-pre-line">{{ $c->body }}</p></details>@endif
                            @if ($c->documents->isNotEmpty())
                                <div class="mt-3 flex flex-wrap gap-2">@foreach ($c->documents as $d)
                                    <a href="{{ route('transfers.documents.show', $d) }}" target="_blank" class="flex items-center gap-2 rounded-lg bg-white px-2 py-1.5 text-xs ring-1 ring-slate-200 hover:ring-brand">{{ $d->isImage() ? '🖼' : '📄' }} <span class="max-w-40 truncate">{{ $d->original_name }}</span></a>
                                @endforeach</div>
                            @endif
                            <div class="mt-3 flex flex-wrap items-center gap-2 text-xs text-slate-500">
                                @if ($out)<a href="{{ route('transfers.communications.letter', $c) }}" target="_blank" class="btn-secondary btn-sm">🖨 Print letter</a>@endif
                                @if ($canManage)
                                    @if ($out && ! $c->replied_at)
                                        <a href="{{ route('transfers.show', [$tr, 'compose' => 'reply', 'ref' => $c->id]) }}#compose" class="btn-secondary btn-sm">📥 Record reply</a>
                                        <a href="{{ route('transfers.show', [$tr, 'compose' => 'reminder', 'ref' => $c->id]) }}#compose" class="btn-secondary btn-sm">⏰ Reminder</a>
                                    @endif
                                    @if ($out)<form method="POST" action="{{ route('transfers.communications.replied', $c) }}" class="inline">@csrf @method('PATCH')<button class="btn-secondary btn-sm">{{ $c->replied_at ? 'Mark awaiting reply' : 'Mark replied' }}</button></form>@endif
                                    <form method="POST" action="{{ route('transfers.communications.destroy', $c) }}" class="inline" data-confirm="Delete this entry?">@csrf @method('DELETE')<button class="hover:text-red-600">Delete</button></form>
                                @endif
                            </div>
                        </div>
                    </div>
                @empty
                    <p class="py-6 text-center text-sm text-slate-400">No letters yet — send the recommendation letter below.</p>
                @endforelse
            </div>
        </div>

        @if ($canManage)
            <form id="compose" method="POST" enctype="multipart/form-data" action="{{ route('transfers.communications.store', $tr) }}" class="card">
                @csrf
                @if ($ref && $compose === 'reply')<input type="hidden" name="in_reply_to" value="{{ $ref->id }}">@endif
                <div class="card-h">{{ ['reminder' => '⏰ Send a reminder', 'reply' => '📥 Record a reply'][$compose] ?? '✉️ Recommendation letter / reply' }}</div>
                <div class="card-b grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <div><label class="label">Type *</label><select name="direction" class="input"><option value="outgoing" @selected($direction === 'outgoing')>📤 Letter sent by us</option><option value="incoming" @selected($direction === 'incoming')>📥 Reply received</option></select></div>
                    <div class="lg:col-span-2"><label class="label">Department</label><select name="department_id" class="input"><option value="">—</option>@foreach ($departments as $d)<option value="{{ $d->id }}" @selected((string) old('department_id', $ref?->department_id ?? $tr->department_id) === (string) $d->id)>{{ $d->label() }}</option>@endforeach</select></div>
                    <div><label class="label">Date *</label><input type="date" name="comm_date" value="{{ old('comm_date', today()->format('Y-m-d')) }}" class="input" required></div>
                    <div><label class="label">Letter / reference no.</label><input name="letter_no" value="{{ old('letter_no', $direction === 'outgoing' ? $nextNo : '') }}" class="input"></div>
                    <div><label class="label">Mode</label><select name="mode" class="input"><option value="">—</option>@foreach ($modes as $k => $l)<option value="{{ $k }}" @selected(old('mode', 'letter') === $k)>{{ $l }}</option>@endforeach</select></div>
                    <div class="sm:col-span-2"><label class="label">Subject *</label><input name="subject" value="{{ old('subject', $defaultSubject) }}" class="input" required></div>
                    <div class="sm:col-span-2 lg:col-span-4"><label class="label">Letter text</label><textarea name="body" rows="9" class="input">{{ old('body', $defaultBody) }}</textarea></div>
                    <div class="sm:col-span-2"><label class="label">Scanned letter / attachments</label><input type="file" name="documents[]" multiple accept=".pdf,.doc,.docx,image/*" class="input"></div>
                    <div><label class="label">Reply due (outgoing)</label><input type="date" name="reply_due_on" class="input"><p class="mt-1 text-[11px] text-slate-500">Blank = {{ setting('transfer_reply_due_days', 21) }} days</p></div>
                    <div><label class="label">Update status</label><select name="status" class="input"><option value="">— no change —</option>@foreach ($statuses as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></div>
                </div>
                <div class="flex flex-wrap items-center gap-2 border-t border-slate-100 px-4 py-3"><button class="btn-primary">Save</button>
                    @if ($compose)<a href="{{ route('transfers.show', $tr) }}" class="btn-secondary">Cancel</a>@endif
                    <span class="text-xs text-slate-500">Then use <b>🖨 Print letter</b> for the letterhead copy.</span></div>
            </form>
        @endif
    </div>
</div>
@endsection
