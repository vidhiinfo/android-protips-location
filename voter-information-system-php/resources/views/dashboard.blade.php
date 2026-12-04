@extends('layouts.app')
@section('title', t('dash.title'))
@section('content')
<div class="container-fluid px-3" style="max-width:1400px" id="dashboard" data-url="{{ url('/dashboard/data') }}">
    @include('partials.flash')
    <div class="d-flex flex-wrap gap-2 align-items-end mb-3">
        <div class="me-auto"><h4 class="mb-0"><i class="bi bi-speedometer2"></i> {{ t('dash.title') }}</h4><div class="small text-muted">{{ t('dash.subtitle') }}</div></div>
        <form method="get" class="d-flex flex-wrap gap-2 align-items-end no-print">
            @unless($me->scoped())
            <div><label class="form-label small mb-0">{{ t('col.assemblyNo') }}</label>
                <select name="assemblyNo" class="form-select form-select-sm" data-autosubmit>
                    @foreach($assemblies as $no => $name)<option value="{{ $no }}" @selected($no == $assemblyNo)>{{ $no }} - {{ $name }}</option>@endforeach
                </select></div>
            @endunless
            @if($wards)
            <div><label class="form-label small mb-0">{{ t('col.wardNo') }}</label>
                <select name="wardNo" class="form-select form-select-sm" data-autosubmit><option value="">{{ t('common.all') }}</option>
                    @foreach($wards as $w)<option value="{{ $w }}" @selected($w == $wardNo)>{{ $w }}</option>@endforeach
                </select></div>
            @endif
            <div><label class="form-label small mb-0">{{ t('master.election') }}</label>
                <select name="electionId" class="form-select form-select-sm" data-autosubmit>
                    @foreach($elections as $e)<option value="{{ $e->id }}" @selected($election && $e->id == $election->id)>{{ $e->name }}</option>@endforeach
                </select></div>
            @if($data && $data['election'])
            <div><label class="form-label small mb-0">{{ t('dash.focusParty') }}</label>
                <select name="party" class="form-select form-select-sm" data-autosubmit>
                    @foreach($data['election']['parties'] as $p)<option value="{{ $p }}" @selected($p === $data['election']['focusParty'])>{{ $p }}</option>@endforeach
                </select></div>
            @endif
            <button type="button" class="btn btn-sm btn-secondary" data-print><i class="bi bi-printer"></i> {{ t('common.print') }}</button>
        </form>
    </div>
    @if(!$data)
        <div class="alert alert-info">{{ t('dash.pickAssembly') }}</div>
    @else
        <div class="row g-2 mb-3">
            @foreach($data['tiles'] as $tile)
            <div class="col-6 col-md-4 col-xl-2"><div class="stat h-100 position-relative {{ !empty($tile['url']) ? 'stat-link' : '' }}"><div class="text-muted small">{{ $tile['label'] }}</div>
                <div class="num fs-5">@if(!empty($tile['url']))<a href="{{ $tile['url'] }}" class="stretched-link text-decoration-none">{{ $tile['value'] }}</a>@else{{ $tile['value'] }}@endif</div></div></div>
            @endforeach
        </div>
        <div class="row g-3 mb-3">
            @include('partials.chart-card', ['id' => 'chartAgeGender', 'key' => 'ageGender'])
            @include('partials.chart-card', ['id' => 'chartBoothVoters', 'key' => 'boothVoters'])
        </div>
        @if(!$data['election'])<div class="alert alert-light border">{{ t('dash.noElection') }}</div>
        @else
        <div class="row g-3 mb-3">
            @include('partials.chart-card', ['id' => 'chartMargin', 'key' => 'margin'])
            @include('partials.chart-card', ['id' => 'chartPartyShare', 'key' => 'partyShare'])
            @include('partials.chart-card', ['id' => 'chartTurnout', 'key' => 'turnout'])
            @include('partials.chart-card', ['id' => 'chartMobile', 'key' => 'mobile'])
        </div>
        @endif
        <div class="row g-3 mb-4">
            @if(!$data['election'])@include('partials.chart-card', ['id' => 'chartMobile', 'key' => 'mobile'])@endif
            @include('partials.chart-card', ['id' => 'chartYoung', 'key' => 'young'])
            @include('partials.chart-card', ['id' => 'chartHousehold', 'key' => 'household'])
        </div>
        @if($showCaste && !empty($data['caste']))
        <div class="row g-3 mb-4">
            @include('partials.chart-card', ['id' => 'chartCaste', 'key' => 'caste', 'wide' => true,
                'note' => t('dash.casteRecorded', number_format($data['caste']['recorded']), number_format($data['caste']['total']), $data['caste']['total'] ? round(100 * $data['caste']['recorded'] / $data['caste']['total']) : 0)])
        </div>
        @endif
        @if($showCaste && !empty($data['casteBooth']))
        <div class="row g-3 mb-4">
            @include('partials.chart-card', ['id' => 'chartCasteBooth', 'key' => 'casteBooth', 'wide' => true])
        </div>
        @endif
        @if($showCaste && !empty($data['subCaste']))
        @php($sc = $data['subCaste'])
        <div class="row g-3 mb-4"><div class="col-12"><div class="card h-100 chart-card"><div class="card-body">
            <div class="d-flex flex-wrap align-items-start gap-2"><div class="me-auto">
                <h6 class="mb-0">{{ t('dash.chart.subCaste') }}@if($sc['of']) · {{ $sc['of'] }}@endif</h6>
                <p class="small text-muted mb-2">{{ t('dash.chart.subCaste.desc') }} · {{ t('dash.subRecorded', number_format($sc['recorded']), number_format($sc['total']), $sc['total'] ? round(100 * $sc['recorded'] / $sc['total']) : 0) }}</p></div>
                <form method="get" class="no-print">
                    @foreach(request()->except('subCasteOf') as $k => $v)@if(is_scalar($v))<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endif @endforeach
                    <select name="subCasteOf" class="form-select form-select-sm" data-autosubmit aria-label="{{ t('col.caste') }}">
                        <option value="">{{ t('dash.subAll') }}</option>
                        @foreach($sc['castes'] as $c)<option value="{{ $c }}" @selected($c === $sc['of'])>{{ $c }}</option>@endforeach</select></form>
                <button type="button" class="btn btn-sm btn-outline-secondary no-print" data-toggle-table="chartSubCaste">{{ t('dash.showTable') }}</button></div>
            <div class="chart-box" style="height: 430px"><canvas id="chartSubCaste" role="img" aria-label="{{ t('dash.chart.subCaste') }}"></canvas></div>
            <div class="chart-table d-none" id="chartSubCaste-table"></div>
        </div></div></div></div>
        @endif
    @endif
</div>
@endsection
@push('scripts')
<script src="{{ asset('vendor/chartjs/chart.umd.js') }}"></script>
<script src="{{ versioned_asset('js/dashboard.js') }}"></script>
@endpush
