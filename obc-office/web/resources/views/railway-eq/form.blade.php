@extends('layouts.app', ['pageTitle' => $eq->exists ? 'Edit '.$eq->reference_no : 'New Railway EQ request'])

@section('content')
@php $pax = old('passengers', $eq->passengers ?: []); $sel = function ($opts, $cur) { $h = '<option value="">—</option>'; foreach ($opts as $k => $l) { $h .= '<option value="'.e($k).'"'.((string) $cur === (string) $k ? ' selected' : '').'>'.e($l).'</option>'; } return $h; }; @endphp
<form method="POST" action="{{ $eq->exists ? route('railway-eq.update', $eq) : route('railway-eq.store') }}" class="space-y-6">
    @csrf @if ($eq->exists) @method('PUT') @endif
    <div class="card">
        <div class="card-h">Ticket</div>
        <div class="card-b grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <div><label class="label">PNR (10 digits) *</label>
                <div class="flex gap-2"><input name="pnr" id="eq-pnr" value="{{ old('pnr', $eq->pnr) }}" class="input font-mono" inputmode="numeric" maxlength="10" required>
                @if (\App\Services\Integrations::pnrConfigured())<button type="button" class="btn-secondary whitespace-nowrap" data-pnr-fetch="{{ url('railway-eq/pnr') }}">⟳ Fetch</button>@endif</div>
                <p id="eq-pnr-msg" class="mt-1 text-xs text-slate-500">{{ \App\Services\Integrations::pnrConfigured() ? 'Fetch fills the train, date, route and passengers.' : '' }}</p></div>
            <div><label class="label">Journey date *</label><input type="date" name="journey_date" value="{{ old('journey_date', $eq->journey_date?->format('Y-m-d')) }}" class="input" required></div>
            <div><label class="label">Train no.</label><input name="train_no" value="{{ old('train_no', $eq->train_no) }}" class="input" inputmode="numeric"></div>
            <div><label class="label">Train name</label><input name="train_name" value="{{ old('train_name', $eq->train_name) }}" class="input"></div>
            <div><label class="label">From station</label><input name="from_station" value="{{ old('from_station', $eq->from_station) }}" class="input" placeholder="e.g. NDLS"></div>
            <div><label class="label">To station</label><input name="to_station" value="{{ old('to_station', $eq->to_station) }}" class="input" placeholder="e.g. LKO"></div>
            <div><label class="label">Boarding station (if different)</label><input name="boarding_station" value="{{ old('boarding_station', $eq->boarding_station) }}" class="input"></div>
            <div><label class="label">Class</label><select name="travel_class" class="input">{!! $sel($classes, old('travel_class', $eq->travel_class)) !!}</select></div>
            <div class="sm:col-span-2"><label class="label">Current status (as on ticket)</label><input name="current_status" value="{{ old('current_status', $eq->current_status) }}" class="input" placeholder="e.g. RAC 12, RAC 13 / WL 4"></div>
            <div class="sm:col-span-2"><label class="label">Reason for travel (printed in letter)</label><input name="reason" value="{{ old('reason', $eq->reason) }}" class="input" placeholder="e.g. medical treatment at AIIMS / official work"></div>
        </div>
    </div>
    <div class="card">
        <div class="card-h">Passengers (up to 6)</div>
        <div class="card-b overflow-x-auto">
            <table class="table"><thead><tr><th>#</th><th>Name</th><th>Age</th><th>Gender</th><th>Current status (RAC / WL)</th></tr></thead><tbody>
            @for ($i = 0; $i < 6; $i++)
                <tr><td class="text-slate-400">{{ $i + 1 }}</td>
                    <td><input name="passengers[{{ $i }}][name]" value="{{ $pax[$i]['name'] ?? '' }}" class="input"></td>
                    <td class="w-24"><input type="number" name="passengers[{{ $i }}][age]" value="{{ $pax[$i]['age'] ?? '' }}" class="input" min="0" max="120"></td>
                    <td class="w-28"><select name="passengers[{{ $i }}][gender]" class="input"><option value="">—</option>@foreach (['M' => 'Male', 'F' => 'Female', 'T' => 'Other'] as $k => $l)<option value="{{ $k }}" @selected(($pax[$i]['gender'] ?? '') === $k)>{{ $l }}</option>@endforeach</select></td>
                    <td><input name="passengers[{{ $i }}][status]" value="{{ $pax[$i]['status'] ?? '' }}" class="input" placeholder="RAC 12"></td></tr>
            @endfor
            </tbody></table>
            @error('passengers')<p class="err">{{ $message }}</p>@enderror
        </div>
    </div>
    <div class="card">
        <div class="card-h">Request & letter</div>
        <div class="card-b grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <div><label class="label">Received on *</label><input type="date" name="received_on" value="{{ old('received_on', $eq->received_on?->format('Y-m-d')) }}" class="input" required></div>
            <div><label class="label">Requested by</label><input name="requested_by" value="{{ old('requested_by', $eq->requested_by) }}" class="input"></div>
            <div><label class="label">Requester mobile</label><input name="requester_mobile" value="{{ old('requester_mobile', $eq->requester_mobile) }}" class="input" inputmode="tel"></div>
            <div><label class="label">Status *</label><select name="status" class="input">@foreach ($statuses as $k => $l)<option value="{{ $k }}" @selected(old('status', $eq->status) === $k)>{{ $l }}</option>@endforeach</select></div>
            <div><label class="label">Letter addressed to</label><select name="addressee" class="input">{!! $sel($addressees, old('addressee', $eq->addressee)) !!}</select></div>
            <div><label class="label">Station / division / zone</label><input name="addressee_place" value="{{ old('addressee_place', $eq->addressee_place) }}" class="input" placeholder="e.g. New Delhi / Lucknow Division, Northern Railway"></div>
            <div class="sm:col-span-2"><label class="label">Office email (to email the letter)</label><input type="email" name="addressee_email" value="{{ old('addressee_email', $eq->addressee_email) }}" class="input" list="eq-emails" placeholder="e.g. crs office email">
                <datalist id="eq-emails">@foreach (\App\Models\RailwayEqRequest::whereNotNull('addressee_email')->distinct()->orderBy('addressee_email')->limit(50)->pluck('addressee_email') as $em)<option value="{{ $em }}">@endforeach</datalist></div>
            <div><label class="label">Letter no.</label><input name="letter_no" value="{{ old('letter_no', $eq->letter_no) }}" class="input" placeholder="auto"></div>
            <div><label class="label">Notes</label><input name="notes" value="{{ old('notes', $eq->notes) }}" class="input"></div>
        </div>
    </div>
    <div class="flex flex-wrap gap-2">
        <button name="after" value="print" class="btn-primary">💾 Save & print letter</button>
        <button class="btn-secondary">Save</button>
        <a href="{{ $eq->exists ? route('railway-eq.show', $eq) : route('railway-eq.index') }}" class="btn-secondary">Cancel</a>
    </div>
</form>
@if ($eq->exists)
    <form method="POST" action="{{ route('railway-eq.destroy', $eq) }}" data-confirm="Delete this request?" class="mt-4 text-right">@csrf @method('DELETE')<button class="btn-danger">Delete</button></form>
@endif
@push('scripts')
<script>
document.querySelector('[data-pnr-fetch]')?.addEventListener('click', async (ev) => {
    const btn = ev.currentTarget, pnr = document.getElementById('eq-pnr').value.trim(), msg = document.getElementById('eq-pnr-msg');
    if (!/^\d{10}$/.test(pnr)) { msg.textContent = 'Enter the 10-digit PNR first.'; msg.className = 'mt-1 text-xs text-red-600'; return; }
    btn.disabled = true; msg.textContent = 'Checking PNR…'; msg.className = 'mt-1 text-xs text-slate-500';
    try {
        const r = await fetch(btn.dataset.pnrFetch + '/' + pnr, { headers: { Accept: 'application/json' } });
        const d = await r.json();
        if (!r.ok) throw new Error(d.message || 'Lookup failed');
        const set = (n, v) => { const el = document.querySelector(`[name="${n}"]`); if (el && v !== null && v !== undefined && v !== '') el.value = v; };
        ['train_no', 'train_name', 'journey_date', 'from_station', 'to_station', 'boarding_station', 'travel_class', 'current_status'].forEach(k => set(k, d[k]));
        (d.passengers || []).slice(0, 6).forEach((p, i) => { ['name', 'age', 'gender', 'status'].forEach(k => set(`passengers[${i}][${k}]`, p[k])); });
        msg.textContent = '✓ Filled from PNR' + (d.current_status ? ' — ' + d.current_status : '') + (d.chart_prepared ? ' (chart prepared)' : ''); msg.className = 'mt-1 text-xs text-green-700';
    } catch (e) { msg.textContent = e.message; msg.className = 'mt-1 text-xs text-red-600'; }
    btn.disabled = false;
});
</script>
@endpush
@endsection
