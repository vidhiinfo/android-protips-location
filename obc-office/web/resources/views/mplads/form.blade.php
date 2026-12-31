@extends('layouts.app', ['pageTitle' => $work->exists ? 'Edit '.$work->reference_no : 'New MPLADS work'])

@section('content')
@php
    $sel = function ($opts, $current) { $h = '<option value="">—</option>'; foreach ($opts as $k => $l) { $h .= '<option value="'.e($k).'"'.((string) $current === (string) $k ? ' selected' : '').'>'.e($l).'</option>'; } return $h; };
@endphp
<form method="POST" action="{{ $work->exists ? route('mplads.update', $work) : route('mplads.store') }}" class="space-y-6">
    @csrf @if ($work->exists) @method('PUT') @endif
    <div class="card">
        <div class="card-h">Work</div>
        <div class="card-b grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <div class="sm:col-span-2 lg:col-span-3"><label class="label">Name of work *</label><input name="title" value="{{ old('title', $work->title) }}" class="input" required placeholder="e.g. Construction of CC road from … to …"></div>
            <div><label class="label">Financial year *</label><select name="financial_year" class="input">@foreach ($fyOptions as $k => $l)<option value="{{ $k }}" @selected(old('financial_year', $work->financial_year) === $k)>{{ $l }}</option>@endforeach</select></div>
            <div><label class="label">Category</label><select name="category" class="input">{!! $sel($categories, old('category', $work->category)) !!}</select></div>
            <div><label class="label">Status *</label><select name="status" class="input">@foreach ($statuses as $k => $l)<option value="{{ $k }}" @selected(old('status', $work->status) === $k)>{{ $l }}</option>@endforeach</select></div>
            <div class="sm:col-span-2"><label class="label">Department / district authority</label>
                <select name="department_id" class="input"><option value="">—</option>@foreach ($departments as $d)<option value="{{ $d->id }}" @selected((string) old('department_id', $work->department_id) === (string) $d->id)>{{ $d->label() }}</option>@endforeach</select>
                <p class="mt-1 text-xs text-slate-500">Not in the list? <a href="{{ route('departments.create') }}" target="_blank" class="text-brand hover:underline">Add a department</a>, then reload.</p></div>
            <div class="sm:col-span-2 lg:col-span-4"><label class="label">Description</label><textarea name="description" rows="3" class="input">{{ old('description', $work->description) }}</textarea></div>
        </div>
    </div>
    <div class="card">
        <div class="card-h">Location & requester</div>
        <div class="card-b grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            @include('members._geo-filters', ['stateValue' => old('state_id', $work->state_id), 'districtValue' => old('district_id', $work->district_id), 'districtId' => 'w_district', 'allLabel' => '— State —', 'districtPlaceholder' => '— District —', 'withBlock' => true, 'blockValue' => old('block_id', $work->block_id)])
            <div><label class="label">Village / ward / site</label><input name="location" value="{{ old('location', $work->location) }}" class="input"></div>
            <div class="sm:col-span-2"><label class="label">Requested by (person / organisation)</label><input name="requested_by" value="{{ old('requested_by', $work->requested_by) }}" class="input"></div>
            <div><label class="label">Requester mobile</label><input name="requester_mobile" value="{{ old('requester_mobile', $work->requester_mobile) }}" class="input" inputmode="tel"></div>
        </div>
    </div>
    <div class="card">
        <div class="card-h">Amounts & dates</div>
        <div class="card-b grid gap-4 sm:grid-cols-3 lg:grid-cols-6">
            <div><label class="label">Estimated cost (₹)</label><input type="number" step="0.01" min="0" name="estimated_cost" value="{{ old('estimated_cost', $work->estimated_cost) }}" class="input"></div>
            <div><label class="label">Sanctioned (₹)</label><input type="number" step="0.01" min="0" name="sanctioned_amount" value="{{ old('sanctioned_amount', $work->sanctioned_amount) }}" class="input"></div>
            <div><label class="label">Released (₹)</label><input type="number" step="0.01" min="0" name="released_amount" value="{{ old('released_amount', $work->released_amount) }}" class="input"></div>
            <div><label class="label">Recommended on</label><input type="date" name="recommended_on" value="{{ old('recommended_on', $work->recommended_on?->format('Y-m-d')) }}" class="input"></div>
            <div><label class="label">Sanctioned on</label><input type="date" name="sanctioned_on" value="{{ old('sanctioned_on', $work->sanctioned_on?->format('Y-m-d')) }}" class="input"></div>
            <div><label class="label">Completed on</label><input type="date" name="completed_on" value="{{ old('completed_on', $work->completed_on?->format('Y-m-d')) }}" class="input"></div>
            <div class="sm:col-span-3 lg:col-span-6"><label class="label">Remarks</label><textarea name="remarks" rows="2" class="input">{{ old('remarks', $work->remarks) }}</textarea></div>
        </div>
    </div>
    <div class="flex gap-2"><button class="btn-primary">Save</button><a href="{{ $work->exists ? route('mplads.show', $work) : route('mplads.index') }}" class="btn-secondary">Cancel</a></div>
</form>
@if ($work->exists)
    <form method="POST" action="{{ route('mplads.destroy', $work) }}" data-confirm="Remove this work and its correspondence?" class="mt-4 text-right">@csrf @method('DELETE')<button class="btn-danger">Delete work</button></form>
@endif
@endsection
