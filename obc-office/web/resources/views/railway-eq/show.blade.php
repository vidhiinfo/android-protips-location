@extends('layouts.app', ['pageTitle' => $eq->reference_no.' · PNR '.$eq->pnr])

@section('actions')
    <a href="{{ route('railway-eq.letter', $eq) }}" target="_blank" class="btn-primary">🖨 Print EQ letter</a>
    @if (auth()->user()->canManage('railway_eq'))<a href="{{ route('railway-eq.edit', $eq) }}" class="btn-secondary">Edit</a>@endif
@endsection

@section('content')
@if ($eq->isPast())<div class="mb-4 rounded-lg bg-slate-100 px-4 py-2.5 text-sm text-slate-600">This journey date has passed.</div>
@elseif ($eq->journey_date->isToday())<div class="mb-4 rounded-lg bg-red-50 px-4 py-2.5 text-sm text-red-800 ring-1 ring-red-200">⏰ Journey is <b>today</b> — EQ letters must reach the railway office before the reservation chart is prepared.</div>@endif
<div class="grid gap-6 lg:grid-cols-[1fr_320px]">
    <div class="card">
        <div class="card-h">{{ trim($eq->train_no.' '.$eq->train_name) ?: 'Train' }} <span>@include('partials.badge', ['group' => 'eq_status', 'value' => $eq->status])</span></div>
        <div class="card-b">
            <dl class="grid grid-cols-2 gap-3 text-sm sm:grid-cols-4">
                @foreach (['PNR' => $eq->pnr, 'Journey' => fmt_date($eq->journey_date), 'Class' => lookup_label('rail_class', $eq->travel_class), 'Status on ticket' => $eq->current_status,
                           'From' => $eq->from_station, 'To' => $eq->to_station, 'Boarding' => $eq->boarding_station, 'Reason' => $eq->reason] as $k => $v)
                    <div><dt class="text-xs text-slate-500">{{ $k }}</dt><dd class="font-medium">{{ $v ?: '—' }}</dd></div>
                @endforeach
            </dl>
            <table class="table mt-5"><thead><tr><th>#</th><th>Passenger</th><th>Age</th><th>Gender</th><th>Status</th></tr></thead><tbody>
                @foreach ($eq->passengers ?? [] as $i => $p)<tr><td>{{ $i + 1 }}</td><td class="font-medium">{{ $p['name'] }}</td><td>{{ $p['age'] ?? '' }}</td><td>{{ $p['gender'] ?? '' }}</td><td>{{ ($p['status'] ?? '') ?: $eq->current_status }}</td></tr>@endforeach
            </tbody></table>
        </div>
    </div>
    <div class="space-y-4">
        <div class="card card-b text-sm">
            <dl class="space-y-3">
                @foreach (['Reference' => $eq->reference_no, 'Letter no.' => $eq->letter_no, 'Addressed to' => collect([lookup_label('rail_addressee', $eq->addressee), $eq->addressee_place, $eq->addressee_email])->filter()->implode(', '),
                           'Requested by' => collect([$eq->requested_by, $eq->requester_mobile])->filter()->implode(' · '), 'Received' => fmt_date($eq->received_on), 'Notes' => $eq->notes] as $k => $v)
                    <div><dt class="text-xs text-slate-500">{{ $k }}</dt><dd class="font-medium">{{ $v ?: '—' }}</dd></div>
                @endforeach
            </dl>
        </div>
        @if (auth()->user()->canManage('railway_eq'))
            <form method="POST" action="{{ route('railway-eq.email', $eq) }}" class="card card-b space-y-2">@csrf
                <div class="text-sm font-semibold">✉️ Email the letter</div>
                @if ($eq->emailed_at)<p class="text-xs text-green-700">Sent {{ $eq->emailed_at->format('d M Y, H:i') }} to {{ $eq->emailed_to }}</p>@endif
                @if (\App\Services\Integrations::mailConfigured())
                    <input name="to" value="{{ old('to', $eq->addressee_email) }}" class="input" placeholder="railway office email(s), comma separated" required>
                    <input name="cc_requester" value="{{ old('cc_requester') }}" class="input" placeholder="CC (optional)">
                    @error('to')<p class="err">{{ $message }}</p>@enderror
                    <button class="btn-primary w-full">{{ $eq->emailed_at ? 'Send again' : 'Send email' }}</button>
                @else
                    <p class="text-xs text-slate-500">Email is not set up. Super admin: <a href="{{ route('settings.index', ['tab' => 'integrations']) }}" class="text-brand hover:underline">Settings → Integrations</a>.</p>
                @endif
            </form>
            @if (\App\Services\Integrations::pnrConfigured())
                <form method="POST" action="{{ route('railway-eq.refresh-pnr', $eq) }}" class="card card-b">@csrf
                    <button class="btn-secondary w-full">⟳ Re-check PNR status</button>
                    @if ($eq->pnr_checked_at)<p class="mt-1 text-center text-xs text-slate-500">Last checked {{ $eq->pnr_checked_at->format('d M, H:i') }}</p>@endif
                    @error('pnr')<p class="err">{{ $message }}</p>@enderror
                </form>
            @endif
            <form method="POST" action="{{ route('railway-eq.status', $eq) }}" class="card card-b">@csrf @method('PATCH')
                <label class="label">Update status</label>
                <select name="status" class="input" data-autosubmit>@foreach ($statuses as $k => $l)<option value="{{ $k }}" @selected($eq->status === $k)>{{ $l }}</option>@endforeach</select>
            </form>
        @endif
        @if ($eq->requester_mobile && ($wa = wa_link($eq->requester_mobile, 'PNR '.$eq->pnr.': '.lookup_label('eq_status', $eq->status).' — '.setting('org_name'))))
            <a href="{{ $wa }}" target="_blank" rel="noopener" class="btn-secondary w-full">Send status on WhatsApp</a>
        @endif
    </div>
</div>
@endsection
