@extends('layouts.app', ['pageTitle' => $tr->exists ? 'Edit '.$tr->reference_no : 'New transfer request'])

@section('content')
@php
    $sel = function ($opts, $cur) { $h = '<option value="">—</option>'; foreach ($opts as $k => $l) { $h .= '<option value="'.e($k).'"'.((string) $cur === (string) $k ? ' selected' : '').'>'.e($l).'</option>'; } return $h; };
    $districtOpts = $districts->mapWithKeys(fn ($d) => [$d->id => $d->name.($d->state ? ', '.$d->state->name : '')])->all();
@endphp
<form method="POST" enctype="multipart/form-data" action="{{ $tr->exists ? route('transfers.update', $tr) : route('transfers.store') }}" class="space-y-6">
    @csrf @if ($tr->exists) @method('PUT') @endif
    <div class="card">
        <div class="card-h">Request received</div>
        <div class="card-b grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <div><label class="label">Received on *</label><input type="date" name="received_on" value="{{ old('received_on', $tr->received_on?->format('Y-m-d')) }}" class="input" required></div>
            <div><label class="label">Received via</label><select name="received_via" class="input">{!! $sel($sources, old('received_via', $tr->received_via)) !!}</select></div>
            <div><label class="label">Requested by</label><input name="requested_by" value="{{ old('requested_by', $tr->requested_by) }}" class="input" placeholder="Name of the person who approached"></div>
            <div><label class="label">Requester mobile</label><input name="requester_mobile" value="{{ old('requester_mobile', $tr->requester_mobile) }}" class="input" inputmode="tel"></div>
            <div class="sm:col-span-2"><label class="label">Recommended / forwarded by</label><input name="recommended_by" value="{{ old('recommended_by', $tr->recommended_by) }}" class="input" placeholder="e.g. District president, MLA"></div>
            <div><label class="label">Priority *</label><select name="priority" class="input">@foreach ($priorities as $k => $l)<option value="{{ $k }}" @selected(old('priority', $tr->priority) === $k)>{{ $l }}</option>@endforeach</select></div>
            <div><label class="label">Status *</label><select name="status" class="input">@foreach ($statuses as $k => $l)<option value="{{ $k }}" @selected(old('status', $tr->status) === $k)>{{ $l }}</option>@endforeach</select></div>
        </div>
    </div>
    <div class="card">
        <div class="card-h">Employee</div>
        <div class="card-b grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <div class="sm:col-span-2"><label class="label">Employee name *</label><input name="employee_name" value="{{ old('employee_name', $tr->employee_name) }}" class="input" required></div>
            <div><label class="label">Employee / service ID</label><input name="employee_code" value="{{ old('employee_code', $tr->employee_code) }}" class="input"></div>
            <div><label class="label">Employee mobile</label><input name="employee_mobile" value="{{ old('employee_mobile', $tr->employee_mobile) }}" class="input" inputmode="tel"></div>
            <div><label class="label">Post / designation</label><input name="employee_post" value="{{ old('employee_post', $tr->employee_post) }}" class="input" placeholder="e.g. Assistant Teacher"></div>
            <div><label class="label">Service / cadre</label><select name="service_type" class="input">{!! $sel($services, old('service_type', $tr->service_type)) !!}</select></div>
            <div class="sm:col-span-2"><label class="label">Department that decides the transfer</label>
                <select name="department_id" class="input"><option value="">—</option>@foreach ($departments as $d)<option value="{{ $d->id }}" @selected((string) old('department_id', $tr->department_id) === (string) $d->id)>{{ $d->label() }}</option>@endforeach</select>
                <p class="mt-1 text-xs text-slate-500">Not listed? <a href="{{ route('departments.create') }}" target="_blank" class="text-brand hover:underline">Add a department</a> (officer & address print on the letter).</p></div>
        </div>
    </div>
    <div class="card">
        <div class="card-h">Posting</div>
        <div class="card-b grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <div><label class="label">Current posting (office / place)</label><input name="current_posting" value="{{ old('current_posting', $tr->current_posting) }}" class="input"></div>
            <div><label class="label">Current district</label><select name="current_district_id" class="input">{!! $sel($districtOpts, old('current_district_id', $tr->current_district_id)) !!}</select></div>
            <div><label class="label">Wants to move to (office / place)</label><input name="desired_posting" value="{{ old('desired_posting', $tr->desired_posting) }}" class="input"></div>
            <div><label class="label">Desired district</label><select name="desired_district_id" class="input">{!! $sel($districtOpts, old('desired_district_id', $tr->desired_district_id)) !!}</select></div>
            <div><label class="label">Reason</label><select name="reason" class="input">{!! $sel($reasons, old('reason', $tr->reason)) !!}</select></div>
            <div class="sm:col-span-2 lg:col-span-3"><label class="label">Reason details</label><textarea name="reason_details" rows="2" class="input">{{ old('reason_details', $tr->reason_details) }}</textarea></div>
            <div class="sm:col-span-2"><label class="label">Application / medical certificate etc. (PDF or photos)</label><input type="file" name="documents[]" multiple accept=".pdf,.doc,.docx,image/*" class="input"></div>
            <div><label class="label">Outcome date</label><input type="date" name="outcome_on" value="{{ old('outcome_on', $tr->outcome_on?->format('Y-m-d')) }}" class="input"></div>
            <div><label class="label">Outcome notes</label><input name="outcome_notes" value="{{ old('outcome_notes', $tr->outcome_notes) }}" class="input"></div>
        </div>
    </div>
    <div class="flex gap-2"><button class="btn-primary">Save</button><a href="{{ $tr->exists ? route('transfers.show', $tr) : route('transfers.index') }}" class="btn-secondary">Cancel</a></div>
</form>
@if ($tr->exists)
    <form method="POST" action="{{ route('transfers.destroy', $tr) }}" data-confirm="Remove this request and its letters?" class="mt-4 text-right">@csrf @method('DELETE')<button class="btn-danger">Delete</button></form>
@endif
@endsection
