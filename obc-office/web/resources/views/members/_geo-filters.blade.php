{{--
  State → District (→ Block) dropdowns, used by lists, forms and the generic CRUD pages.
  Optional: $prefix ('current_' gives current_state_id / current_district_id / current_block_id),
  $stateField/$districtField/$blockField, $labelPrefix ('Current '), $withBlock, $stateValue, $districtValue,
  $blockValue, $districtId (element id), $allLabel, $districtPlaceholder, $blockPlaceholder,
  $lockToUser (default true: state/district admins see only their own area), $states, $districtsByState.
--}}
@php
    $p = $prefix ?? '';
    $stateField ??= $p.'state_id';
    $districtField ??= $p.'district_id';
    $blockField ??= $p.'block_id';
    $labelPrefix ??= '';
    $lock = $lockToUser ?? true;
    $me = auth()->user();
    $scoped = $lock && $me && ! $me->isNational();
    $states = isset($states) && $lock ? $states : \App\Models\State::orderBy('name')->when($scoped, fn ($q) => $q->where('id', $me->state_id))->get(['id', 'name']);
    $districtsByState = isset($districtsByState) && $lock ? $districtsByState : \App\Models\District::orderBy('name')
        ->when($scoped, fn ($q) => $q->where('state_id', $me->state_id))
        ->when($scoped && $me->role === 'district_admin', fn ($q) => $q->where('id', $me->district_id))
        ->get(['id', 'state_id', 'name'])->groupBy('state_id');
    $districtJson = $districtsByState->map(fn ($ds) => $ds->map(fn ($d) => [$d->id, $d->name])->values());
    $elId = $districtId ?? ($p ? $p.'district' : 'filter_district');
    $stateLocked = $scoped && $states->count() === 1;
    $districtLocked = $scoped && $me->role === 'district_admin';
    $stateVal = $stateValue ?? request($stateField) ?? ($stateLocked ? $states->first()?->id : null);
    $districtVal = $districtValue ?? request($districtField) ?? ($districtLocked ? $me->district_id : null);
@endphp
<div>
    <label class="label">{{ $labelPrefix }}State</label>
    <select name="{{ $stateField }}" class="input" data-state-select="#{{ $elId }}" @if ($stateLocked) disabled @endif>
        @if (! $stateLocked)<option value="">{{ $allLabel ?? 'All states' }}</option>@endif
        @foreach ($states as $s)
            <option value="{{ $s->id }}" @selected((string) $stateVal === (string) $s->id)>{{ $s->name }}</option>
        @endforeach
    </select>
    @if ($stateLocked)<input type="hidden" name="{{ $stateField }}" value="{{ $stateVal }}">@endif
    @error($stateField)<p class="err">{{ $message }}</p>@enderror
</div>
<div>
    <label class="label">{{ $labelPrefix }}District</label>
    <select name="{{ $districtField }}" id="{{ $elId }}" class="input" data-districts='@json($districtJson)'
            data-value="{{ $districtVal }}" data-placeholder="{{ $districtPlaceholder ?? 'All districts' }}" @if ($districtLocked) disabled @endif>
        <option value="">{{ $districtPlaceholder ?? 'All districts' }}</option>
    </select>
    @if ($districtLocked)<input type="hidden" name="{{ $districtField }}" value="{{ $districtVal }}">@endif
    @error($districtField)<p class="err">{{ $message }}</p>@enderror
</div>
@if (! empty($withBlock))
<div>
    <label class="label">{{ $labelPrefix }}Block / Mandal</label>
    <select name="{{ $blockField }}" class="input" data-block-select="#{{ $elId }}" data-url="{{ url('districts/__ID__/blocks') }}"
            data-value="{{ $blockValue ?? request($blockField) }}" data-placeholder="{{ $blockPlaceholder ?? '— Block —' }}">
        <option value="">{{ $blockPlaceholder ?? '— Block —' }}</option>
    </select>
    @error($blockField)<p class="err">{{ $message }}</p>@enderror
</div>
@endif
