{{-- Generic field renderer: $name, $f (definition), $value, $options (array|null) --}}
@php
    $type = $f['type'] ?? 'text';
    $geoFields = collect($fields ?? [])->filter(fn ($x) => in_array($x['type'] ?? '', ['district', 'block'], true));
@endphp
@if (in_array($type, ['district', 'block'], true) && collect($fields ?? [])->contains(fn ($x) => ($x['type'] ?? '') === 'state'))
    {{-- rendered together with the State field --}}
@elseif ($type === 'state' && $geoFields->isNotEmpty())
    @include('members._geo-filters', [
        'stateValue' => old($name, $value), 'districtValue' => old('district_id', $record->district_id ?? null), 'blockValue' => old('block_id', $record->block_id ?? null),
        'withBlock' => $geoFields->contains(fn ($x) => $x['type'] === 'block'), 'districtId' => 'f_district_id', 'lockToUser' => false,
        'allLabel' => '—', 'districtPlaceholder' => '—', 'blockPlaceholder' => '—', 'states' => null, 'districtsByState' => null,
    ])
@else
@php
    $required = str_contains($f['rules'] ?? '', 'required');
    $val = old($name, $value);
    if ($val instanceof \Carbon\CarbonInterface) {
        $val = $type === 'datetime' ? $val->format('Y-m-d\TH:i') : $val->format('Y-m-d');
    }
    $isSelect = str_starts_with($type, 'lookup:') || in_array($type, ['state', 'user', 'select'], true);
@endphp
<div class="{{ $type === 'textarea' ? 'sm:col-span-2' : '' }}">
    <label class="label" for="f_{{ $name }}">{{ $f['label'] }} @if ($required)<span class="text-red-500">*</span>@endif</label>
    @if ($type === 'textarea')
        <textarea id="f_{{ $name }}" name="{{ $name }}" rows="4" class="input @error($name) input-error @enderror">{{ $val }}</textarea>
    @elseif ($isSelect)
        <select id="f_{{ $name }}" name="{{ $name }}" class="input @error($name) input-error @enderror">
            <option value="">—</option>
            @foreach ($options as $k => $label)
                <option value="{{ $k }}" @selected((string) $val === (string) $k)>{{ $label }}</option>
            @endforeach
        </select>
    @else
        <input id="f_{{ $name }}" name="{{ $name }}" value="{{ $val }}"
               type="{{ ['datetime' => 'datetime-local', 'tel' => 'tel', 'email' => 'email', 'date' => 'date', 'number' => 'number'][$type] ?? 'text' }}"
               class="input @error($name) input-error @enderror" @if ($type === 'tel') inputmode="tel" @endif>
    @endif
    @error($name)<p class="err">{{ $message }}</p>@enderror
</div>
@endif
