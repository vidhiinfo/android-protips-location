@extends('layouts.app', ['pageTitle' => 'Audit Log'])

@section('content')
@if (auth()->user()->isSuperAdmin())
    <details class="card mb-4" @if ($errors->has('confirm') || $errors->has('older_than')) open @endif>
        <summary class="card-b flex cursor-pointer items-center justify-between gap-3">
            <span class="font-medium text-slate-700">Clear audit log <span class="text-sm font-normal text-slate-500">· {{ number_format($total) }} {{ $total === 1 ? 'entry' : 'entries' }}</span></span>
            <span class="btn-secondary btn-sm text-red-700">🗑 Clear…</span>
        </summary>
        <form method="POST" action="{{ route('audit.clear') }}" class="card-b flex flex-wrap items-end gap-3 border-t border-slate-100"
              onsubmit="return confirm('Delete these audit log entries permanently? This cannot be undone.')">
            @csrf
            <div><label class="label">Delete</label>
                <select name="older_than" class="input">
                    <option value="all">All entries</option>
                    @foreach ([30 => '1 month', 90 => '3 months', 180 => '6 months', 365 => '1 year'] as $d => $l)
                        <option value="{{ $d }}" @selected(old('older_than') == $d)>Older than {{ $l }}</option>
                    @endforeach
                </select></div>
            <div><label class="label">Type CLEAR to confirm</label><input name="confirm" class="input w-40" autocomplete="off" placeholder="CLEAR" required>
                @error('confirm')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror</div>
            <button class="btn text-white hover:brightness-110" style="background:#dc2626">Clear permanently</button>
            <p class="w-full text-xs text-slate-500">This cannot be undone. A note of who cleared the log, and how many entries, is kept as the first new entry.</p>
        </form>
    </details>
@endif
<form class="mb-4 flex flex-wrap items-end gap-2">
    <div><label class="label">Action</label><select name="action" class="input" data-autosubmit><option value="">All</option>@foreach ($actions as $a)<option @selected(request('action') === $a)>{{ $a }}</option>@endforeach</select></div>
    <div><label class="label">Record type</label><select name="entity" class="input" data-autosubmit><option value="">All</option>@foreach ($entities as $e)<option @selected(request('entity') === $e)>{{ $e }}</option>@endforeach</select></div>
</form>
<div class="card overflow-x-auto">
    <table class="table">
        <thead><tr><th>When</th><th>User</th><th>Action</th><th>Record</th><th>Detail</th><th>IP</th></tr></thead>
        <tbody>
        @foreach ($logs as $l)
            <tr>
                <td class="text-xs whitespace-nowrap">{{ fmt_datetime($l->created_at) }}</td>
                <td class="text-sm">{{ $l->user?->name ?? '—' }}</td>
                <td><span class="{{ in_array($l->action, ['delete', 'export', 'reject', 'disable', 'clear']) ? 'badge-amber' : 'badge-gray' }}">{{ $l->action }}</span></td>
                <td class="text-xs">{{ $l->entity }} {{ $l->entity_id ? '#'.$l->entity_id : '' }}</td>
                <td class="max-w-md truncate text-xs text-slate-600">{{ $l->detail }}</td>
                <td class="font-mono text-xs text-slate-400">{{ $l->ip }}</td>
            </tr>
        @endforeach
        </tbody>
    </table>
</div>
<div class="mt-4">{{ $logs->links() }}</div>
@endsection
