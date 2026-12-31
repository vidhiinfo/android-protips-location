@extends('layouts.app', ['pageTitle' => 'Transfer Requests'])

@section('actions')
    <a href="{{ route('transfers.export', request()->query()) }}" class="btn-secondary hidden sm:inline-flex">⬇ Export</a>
    @if (auth()->user()->canManage('transfers'))<a href="{{ route('transfers.create') }}" class="btn-primary">+ New request</a>@endif
@endsection

@section('content')
<div class="mb-4 grid grid-cols-2 gap-3 sm:grid-cols-4 lg:grid-cols-7">
    <a href="{{ route('transfers.index') }}" class="card card-b block hover:ring-brand"><div class="text-xs text-slate-500">All</div><div class="text-xl font-semibold">{{ $counts->sum() }}</div></a>
    @foreach ($statuses as $k => $l)
        <a href="{{ route('transfers.index', ['status' => $k]) }}" class="card card-b block hover:ring-brand {{ request('status') === $k ? 'ring-2 ring-brand' : '' }}"><div class="truncate text-xs text-slate-500">{{ $l }}</div><div class="text-xl font-semibold">{{ $counts[$k] ?? 0 }}</div></a>
    @endforeach
</div>
@if ($overdue)
    <a href="{{ route('transfers.index', ['overdue' => 1]) }}" class="mb-4 block rounded-lg bg-red-50 px-4 py-2.5 text-sm text-red-800 ring-1 ring-red-200">⏰ <b>{{ $overdue }}</b> letter(s) to departments are past their reply date — view</a>
@endif

<form class="no-print card card-b mb-4 grid grid-cols-2 gap-3 md:grid-cols-4 xl:grid-cols-6">
    <div class="col-span-2"><label class="label">Search</label><input name="q" value="{{ request('q') }}" class="input" placeholder="Employee, ID, post, place, requester, mobile…"></div>
    <div><label class="label">Status</label><select name="status" class="input"><option value="">All</option>@foreach ($statuses as $k => $l)<option value="{{ $k }}" @selected(request('status') === $k)>{{ $l }}</option>@endforeach</select></div>
    <div><label class="label">Reason</label><select name="reason" class="input"><option value="">All</option>@foreach ($reasons as $k => $l)<option value="{{ $k }}" @selected(request('reason') === $k)>{{ $l }}</option>@endforeach</select></div>
    <div><label class="label">Service</label><select name="service_type" class="input"><option value="">All</option>@foreach ($services as $k => $l)<option value="{{ $k }}" @selected(request('service_type') === $k)>{{ $l }}</option>@endforeach</select></div>
    @include('members._geo-filters', ['prefix' => 'current_', 'labelPrefix' => 'From: ', 'withBlock' => true, 'blockPlaceholder' => 'All blocks', 'states' => null, 'districtsByState' => null])
    @include('members._geo-filters', ['prefix' => 'desired_', 'labelPrefix' => 'To: ', 'withBlock' => true, 'blockPlaceholder' => 'All blocks', 'lockToUser' => false, 'states' => null, 'districtsByState' => null])
    <div><label class="label">Department</label><select name="department_id" class="input"><option value="">All</option>@foreach ($departments as $d)<option value="{{ $d->id }}" @selected(request('department_id') == $d->id)>{{ $d->name }}</option>@endforeach</select></div>
    <div class="col-span-2 flex items-end gap-2 md:col-span-4 xl:col-span-6">
        <label class="mr-2 flex items-center gap-1.5 text-sm"><input type="checkbox" name="overdue" value="1" @checked(request('overdue'))> Reply overdue</label>
        <button class="btn-primary">Apply</button><a href="{{ route('transfers.index') }}" class="btn-secondary">Reset</a>
        <span class="ml-auto text-sm text-slate-500">{{ number_format($rows->total()) }} requests</span>
    </div>
</form>

<div class="card overflow-x-auto">
    <table class="table">
        <thead><tr><th>Ref. no.</th><th>Employee</th><th>From → To</th><th>Reason</th><th>Department</th><th>Status</th><th></th></tr></thead>
        <tbody>
        @forelse ($rows as $r)
            <tr>
                <td><a href="{{ route('transfers.show', $r) }}" class="font-mono text-xs font-semibold whitespace-nowrap text-brand hover:underline">{{ $r->reference_no }}</a><div class="text-xs text-slate-400">{{ fmt_date($r->received_on) }}</div></td>
                <td><a href="{{ route('transfers.show', $r) }}" class="font-medium text-slate-900 hover:text-brand">{{ $r->employee_name }}</a>
                    <div class="text-xs text-slate-500">{{ collect([$r->employee_post, lookup_label('transfer_service', $r->service_type)])->filter()->implode(' · ') }}</div></td>
                <td class="text-sm">{{ $r->currentPlace() ?: '—' }} <span class="text-brand">→</span> {{ $r->desiredPlace() ?: '—' }}</td>
                <td class="text-xs">{{ lookup_label('transfer_reason', $r->reason) }}</td>
                <td class="max-w-44 truncate text-sm">{{ $r->department?->name ?? '—' }}</td>
                <td>@include('partials.badge', ['group' => 'transfer_status', 'value' => $r->status]) @if ($r->priority !== 'normal')@include('partials.badge', ['group' => 'priority', 'value' => $r->priority])@endif</td>
                <td>@if ($r->overdue_count)<span class="badge-red">⏰ {{ $r->overdue_count }}</span>@endif</td>
            </tr>
        @empty
            <tr><td colspan="99" class="py-10 text-center text-slate-400">No transfer requests.</td></tr>
        @endforelse
        </tbody>
    </table>
</div>
<div class="mt-4">{{ $rows->links() }}</div>
@endsection
