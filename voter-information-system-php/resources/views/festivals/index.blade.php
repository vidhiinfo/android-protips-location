@extends('layouts.app')
@section('title', t('fest.title'))
@section('content')
@php($qs = http_build_query(array_filter(['festival' => $fest?->id, 'assemblyNo' => $assemblyNo, 'wardNo' => $wardNo, 'boothNo' => $boothNo, 'who' => $who])))
<div class="container-fluid px-3" style="max-width:1300px">
    @include('partials.flash')
    <div class="d-flex flex-wrap gap-2 align-items-end mb-2">
        <div class="me-auto"><h4 class="mb-0"><i class="bi bi-stars"></i> {{ t('fest.title') }}</h4><div class="small text-muted">{{ t('fest.intro') }}</div></div>
        @if($houses)<a class="btn btn-sm btn-danger" href="{{ url('/festivals/cards') }}?{{ $qs }}"><i class="bi bi-file-earmark-pdf"></i> {{ t('fest.cards') }}</a>@endif
        @if(can('MASTER_VIEW'))<a class="btn btn-sm btn-outline-secondary" href="{{ url('/masters/festivals') }}"><i class="bi bi-calendar-event"></i> {{ t('master.festivals') }}</a>@endif
    </div>
    @if(!$festivals->count())
        <div class="alert alert-info">{{ t('fest.noFestivals') }}</div>
    @else
    <form method="get" class="card card-body py-2 mb-3"><div class="row g-2 align-items-end">
        <div class="col-12 col-md-3"><label class="form-label small mb-0">{{ t('fest.festival') }}</label><select name="festival" class="form-select form-select-sm" data-autosubmit>
            @foreach($festivals as $f)<option value="{{ $f->id }}" @selected($f->id === $fest?->id)>{{ $f->label() }}{{ $f->fest_date ? ' · ' . $f->fest_date->format('d-m-Y') : '' }}</option>@endforeach</select></div>
        <div class="col-6 col-md-2"><label class="form-label small mb-0">{{ t('col.assemblyNo') }}</label><select name="assemblyNo" class="form-select form-select-sm" data-autosubmit @disabled($me->scoped())>
            @unless($me->scoped())<option value="">{{ t('common.all') }}</option>@endunless
            @foreach($assemblies as $no => $nm)<option value="{{ $no }}" @selected($no == $assemblyNo)>{{ $no }} - {{ $nm }}</option>@endforeach</select></div>
        @include('partials.ward-booth', ['wards' => $wards, 'wardNo' => $wardNo, 'wardMap' => $wardMap, 'booths' => $booths, 'boothNo' => $boothNo, 'small' => true])
        <div class="col-6 col-md-2"><label class="form-label small mb-0">{{ t('fest.who') }}</label><select name="who" class="form-select form-select-sm" data-autosubmit>
            @foreach(\App\Services\Outreach\FestivalService::WHO as $w)<option value="{{ $w }}" @selected($w === $who)>{{ t('fest.who.' . $w) }}</option>@endforeach</select></div>
        <div class="col-auto"><button class="btn btn-sm btn-primary">{{ t('common.search') }}</button></div>
    </div></form>

    @php($tot = ['h' => array_sum(array_column($summary, 'houses')), 'm' => array_sum(array_column($summary, 'withMobile'))])
    <div class="mb-2"><b>{{ $fest->label() }}</b>@if($fest->fest_date) · {{ $fest->fest_date->format('d-m-Y') }}@endif
        · {{ t('fest.houses', number_format($tot['h'])) }} · {{ t('fest.withMobile', number_format($tot['m'])) }}</div>

    @if(!$boothNo && !$wardNo)
        <div class="alert alert-light border small">{{ t('fest.pickArea') }}</div>
        <div class="card"><div class="table-responsive"><table class="table table-sm table-hover align-middle mb-0">
            <thead class="table-light"><tr><th>{{ t('col.assemblyNo') }}</th><th>{{ t('col.boothNo') }}</th><th class="text-end">{{ t('fest.colHouses') }}</th><th class="text-end">{{ t('fest.colMobile') }}</th><th></th></tr></thead>
            <tbody>@forelse($summary as $s)
                <tr><td>{{ $s['assembly'] }}</td><td>{{ $s['booth'] }}</td><td class="text-end">{{ number_format($s['houses']) }}</td><td class="text-end">{{ number_format($s['withMobile']) }}</td>
                    <td class="text-end"><a class="btn btn-sm btn-outline-primary py-0" href="{{ url('/festivals') }}?{{ http_build_query(['festival' => $fest->id, 'assemblyNo' => $s['assembly'], 'boothNo' => $s['booth'], 'who' => $who]) }}">{{ t('fest.open') }}</a></td></tr>
            @empty<tr><td colspan="5" class="text-muted">{{ t('fest.none') }}</td></tr>@endforelse</tbody>
        </table></div></div>
    @else
        @if($more)<div class="alert alert-warning small">{{ t('fest.more', \App\Services\Outreach\FestivalService::MAX_HOUSES) }}</div>@endif
        <div class="card"><div class="table-responsive"><table class="table table-sm table-hover align-middle mb-0">
            <thead class="table-light"><tr><th>{{ t('col.boothNo') }}</th><th>{{ t('col.houseNo') }}</th><th>{{ t('fest.head') }}</th><th class="text-end">{{ t('fest.members') }}</th><th>{{ t('col.address') }}</th><th>{{ t('col.mobile') }}</th><th></th></tr></thead>
            <tbody>@forelse($houses as $h) @php($v = $h['head']) @php($wa = \App\Services\Outreach\FestivalService::whatsapp($fest, $h))
                <tr><td>{{ $v->booth_no }}</td><td>{{ $v->house_no }}</td>
                    <td><a href="{{ url('/voters/' . $v->id) }}">{{ $v->name }}</a>@if($v->name_local)<div class="small text-muted">{{ \App\Services\Outreach\FestivalService::addressee($v) }}</div>@endif</td>
                    <td class="text-end">{{ count($h['members']) }}</td><td class="small">{{ $v->fullAddress() }}</td><td>{{ $h['mobile']?->mobile }}</td>
                    <td class="text-nowrap">@if($wa)<a class="btn btn-sm btn-success py-0" href="{{ $wa }}" target="_blank" rel="noopener" data-wa title="{{ t('bday.waTitle') }}"><i class="bi bi-whatsapp"></i> {{ t('bday.wa') }}</a>@endif</td></tr>
            @empty<tr><td colspan="7" class="text-muted">{{ t('fest.none') }}</td></tr>@endforelse</tbody>
        </table></div></div>
    @endif
    <p class="small text-muted mt-2">{{ t('fest.note') }}</p>
    @endif
    <script>document.querySelectorAll('[data-wa]').forEach(function (a) { a.addEventListener('click', function () { a.classList.replace('btn-success', 'btn-outline-success'); a.innerHTML = '<i class="bi bi-check2"></i> ' + a.textContent.trim(); }); });</script>
</div>
@endsection
