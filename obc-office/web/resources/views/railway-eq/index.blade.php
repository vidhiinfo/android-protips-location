@extends('layouts.app', ['pageTitle' => 'Railway EQ Requests'])

@section('actions')
    @if (auth()->user()->canManage('railway_eq'))<a href="{{ route('railway-eq.create') }}" class="btn-primary">+ New EQ request</a>@endif
@endsection

@section('content')
<div class="mb-4 grid grid-cols-2 gap-3 sm:grid-cols-4">
    <div class="card card-b"><div class="text-xs text-slate-500">Journeys today</div><div class="text-2xl font-semibold {{ $todayCount ? 'text-red-600' : '' }}">{{ $todayCount }}</div></div>
    <div class="card card-b"><div class="text-xs text-slate-500">Journeys tomorrow</div><div class="text-2xl font-semibold">{{ $tomorrowCount }}</div></div>
</div>
<form class="no-print card card-b mb-4 flex flex-wrap items-end gap-3">
    <div class="min-w-56 flex-1"><label class="label">Search</label><input name="q" value="{{ request('q') }}" class="input" placeholder="PNR, train, passenger, requester…"></div>
    <div><label class="label">Journeys</label><select name="when" class="input" data-autosubmit>@foreach (['upcoming' => 'Upcoming', 'past' => 'Past', 'all' => 'All'] as $k => $l)<option value="{{ $k }}" @selected(request('when', 'upcoming') === $k)>{{ $l }}</option>@endforeach</select></div>
    <div><label class="label">Status</label><select name="status" class="input" data-autosubmit><option value="">All</option>@foreach ($statuses as $k => $l)<option value="{{ $k }}" @selected(request('status') === $k)>{{ $l }}</option>@endforeach</select></div>
    <button class="btn-secondary">Search</button>
</form>
<div class="card overflow-x-auto">
    <table class="table">
        <thead><tr><th>Journey</th><th>PNR</th><th>Train</th><th>Route</th><th>Passengers</th><th>Status</th><th></th></tr></thead>
        <tbody>
        @forelse ($rows as $r)
            <tr>
                <td class="whitespace-nowrap"><b class="{{ $r->journey_date->isToday() ? 'text-red-600' : '' }}">{{ fmt_date($r->journey_date) }}</b><div class="text-xs text-slate-400">{{ $r->reference_no }}</div></td>
                <td class="font-mono text-sm">{{ $r->pnr }}</td>
                <td class="text-sm">{{ trim($r->train_no.' '.$r->train_name) }}<div class="text-xs text-slate-500">{{ strtoupper((string) $r->travel_class) }} {{ $r->current_status ? '· '.$r->current_status : '' }}</div></td>
                <td class="text-sm">{{ $r->route() ?: '—' }}</td>
                <td class="text-sm">{{ collect($r->passengers)->pluck('name')->filter()->implode(', ') }}</td>
                <td>@include('partials.badge', ['group' => 'eq_status', 'value' => $r->status])</td>
                <td class="text-right whitespace-nowrap"><a href="{{ route('railway-eq.letter', $r) }}" target="_blank" class="btn-secondary btn-sm">🖨 Letter</a> <a href="{{ route('railway-eq.show', $r) }}" class="btn-secondary btn-sm">Open</a></td>
            </tr>
        @empty
            <tr><td colspan="99" class="py-10 text-center text-slate-400">No EQ requests.</td></tr>
        @endforelse
        </tbody>
    </table>
</div>
<div class="mt-4">{{ $rows->links() }}</div>
@endsection
