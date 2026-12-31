@extends('layouts.app', ['pageTitle' => 'MPLADS Works'])

@section('actions')
    <a href="{{ route('departments.index') }}" class="btn-secondary hidden sm:inline-flex">🏛 Departments</a>
    <a href="{{ route('mplads.export', request()->query()) }}" class="btn-secondary hidden md:inline-flex">⬇ Export</a>
    @if (auth()->user()->canManage('mplads'))<a href="{{ route('mplads.create') }}" class="btn-primary">+ New work</a>@endif
@endsection

@section('content')
@php $used = $totals['entitlement'] > 0 ? min(100, round($totals['recommended'] / $totals['entitlement'] * 100)) : 0; @endphp
<div class="card card-b mb-6">
    <div class="flex flex-wrap items-baseline justify-between gap-2">
        <div class="font-semibold text-slate-800">Fund position · FY {{ $fy ?: 'all years' }}</div>
        <div class="text-xs text-slate-500">Annual entitlement {{ inr($totals['entitlement']) }} (Settings)</div>
    </div>
    <div class="mt-3 h-3 overflow-hidden rounded-full bg-slate-100"><div class="h-3 rounded-full {{ $used >= 100 ? 'bg-red-500' : 'bg-brand' }}" style="width: {{ $used }}%"></div></div>
    <div class="mt-4 grid grid-cols-2 gap-3 text-sm sm:grid-cols-3 lg:grid-cols-6">
        @foreach ([['Works', number_format($totals['works']), ''], ['Recommended', inr($totals['recommended'], true), ''], ['Sanctioned', inr($totals['sanctioned'], true), ''],
                   ['Released', inr($totals['released'], true), ''], ['Balance', inr($totals['balance'], true), $totals['balance'] < 0 ? 'text-red-600' : 'text-green-700'],
                   ['Replies overdue', number_format($totals['overdue']), $totals['overdue'] ? 'text-red-600' : '']] as [$label, $value, $cls])
            <div class="rounded-lg bg-slate-50 px-3 py-2">
                <div class="text-xs text-slate-500">{{ $label }}</div>
                <div class="text-lg font-semibold tabular-nums {{ $cls ?: 'text-slate-900' }}">{{ $value }}</div>
            </div>
        @endforeach
    </div>
</div>

<form class="no-print card card-b mb-4 grid grid-cols-2 gap-3 md:grid-cols-4 xl:grid-cols-8">
    <div class="col-span-2"><label class="label">Search</label><input name="q" value="{{ request('q') }}" class="input" placeholder="Work, ref. no., place, requested by…"></div>
    <div><label class="label">Financial year</label>
        <select name="financial_year" class="input"><option value="">All years</option>@foreach ($fyOptions as $k => $l)<option value="{{ $k }}" @selected(request('financial_year') === $k)>{{ $l }}</option>@endforeach</select></div>
    <div><label class="label">Status</label>
        <select name="status" class="input"><option value="">All</option>@foreach ($statuses as $k => $l)<option value="{{ $k }}" @selected(request('status') === $k)>{{ $l }}</option>@endforeach</select></div>
    <div><label class="label">Category</label>
        <select name="category" class="input"><option value="">All</option>@foreach ($categories as $k => $l)<option value="{{ $k }}" @selected(request('category') === $k)>{{ $l }}</option>@endforeach</select></div>
    <div class="col-span-2"><label class="label">Department</label>
        <select name="department_id" class="input"><option value="">All</option>@foreach ($departments as $d)<option value="{{ $d->id }}" @selected(request('department_id') == $d->id)>{{ $d->name }}</option>@endforeach</select></div>
    @include('members._geo-filters', ['withBlock' => true, 'states' => null, 'districtsByState' => null, 'districtId' => 'mf_district', 'blockPlaceholder' => 'All blocks'])
    <label class="flex items-end gap-2 pb-2 text-sm"><input type="checkbox" name="overdue" value="1" @checked(request('overdue'))> Reply overdue</label>
    <div class="col-span-2 flex items-end gap-2 md:col-span-4 xl:col-span-8">
        <button class="btn-primary">Apply</button><a href="{{ route('mplads.index') }}" class="btn-secondary">Reset</a>
        <span class="ml-auto text-sm text-slate-500">{{ number_format($works->total()) }} works</span>
    </div>
</form>

<div class="card overflow-x-auto">
    <table class="table">
        <thead><tr><th>Ref. no.</th><th>Work</th><th>Area</th><th>Department</th><th class="text-right">Amount</th><th>Status</th><th></th></tr></thead>
        <tbody>
        @forelse ($works as $w)
            <tr>
                <td><a href="{{ route('mplads.show', $w) }}" class="font-mono text-xs font-semibold whitespace-nowrap text-brand hover:underline">{{ $w->reference_no }}</a><div class="text-xs text-slate-400">FY {{ $w->financial_year }}</div></td>
                <td class="max-w-sm"><a href="{{ route('mplads.show', $w) }}" class="font-medium text-slate-900 hover:text-brand">{{ $w->title }}</a><div class="text-xs text-slate-500">{{ lookup_label('mplads_category', $w->category) }}</div></td>
                <td class="text-sm">{{ $w->area() ?: '—' }}</td>
                <td class="max-w-48 truncate text-sm">{{ $w->department?->name ?? '—' }}</td>
                <td class="text-right text-sm whitespace-nowrap tabular-nums">{{ inr($w->sanctioned_amount ?? $w->estimated_cost) }}
                    @if ($w->sanctioned_amount)<div class="text-[11px] text-green-700">sanctioned</div>@elseif ($w->estimated_cost)<div class="text-[11px] text-slate-400">estimated</div>@endif</td>
                <td>@include('partials.badge', ['group' => 'mplads_status', 'value' => $w->status])</td>
                <td>@if ($w->overdue_count)<span class="badge-red" title="Outgoing letters past their reply date">⏰ {{ $w->overdue_count }} overdue</span>@endif</td>
            </tr>
        @empty
            <tr><td colspan="99" class="py-10 text-center text-slate-400">No MPLADS works for this selection.</td></tr>
        @endforelse
        </tbody>
    </table>
</div>
<div class="mt-4">{{ $works->links() }}</div>
@endsection
