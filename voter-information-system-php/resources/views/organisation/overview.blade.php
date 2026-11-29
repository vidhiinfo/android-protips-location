@extends('layouts.app')
@section('title', t('aov.title') . ' - ' . $name)
@section('content')
@php($T = $data['total'])
@php($pollStarted = $data['pollStarted'])
<div class="container-fluid px-3" style="max-width:1500px">
    @include('partials.flash')
    <div class="d-flex flex-wrap gap-2 align-items-end mb-3">
        <div class="me-auto">
            <h4 class="mb-0"><i class="bi bi-grid-3x3-gap"></i> {{ t('aov.title') }} <span class="text-muted fw-normal">· {{ $a }} - {{ $name }}</span></h4>
            <div class="small text-muted">{{ t('aov.intro') }}@if($limited) {{ t('aov.limited') }}@endif</div>
        </div>
        @if(!$me->scoped() && count($assemblies) > 1)
        <form method="get" class="d-flex gap-2"><input type="hidden" name="by" value="{{ $byMandal ? 'mandal' : '' }}">
            <select name="assemblyNo" class="form-select form-select-sm" data-autosubmit>@foreach($assemblies as $no => $nm)<option value="{{ $no }}" @selected($no == $a)>{{ $no }} - {{ $nm }}</option>@endforeach</select></form>
        @endif
        <div class="btn-group btn-group-sm">
            <a class="btn btn-outline-primary @if(!$byMandal) active @endif" href="{{ url('/assembly-overview') }}?assemblyNo={{ $a }}">{{ t('aov.byBooth') }}</a>
            <a class="btn btn-outline-primary @if($byMandal) active @endif" href="{{ url('/assembly-overview') }}?assemblyNo={{ $a }}&by=mandal">{{ t('aov.byMandal') }}</a>
        </div>
        @if(can('WORKER_MANAGE') && \App\Services\Org\OrganisationService::available())<a class="btn btn-sm btn-outline-primary" href="{{ url('/organisation/' . $a) }}"><i class="bi bi-diagram-3"></i> {{ t('org.title') }}</a>@endif
        <button type="button" class="btn btn-sm btn-secondary" data-print><i class="bi bi-printer"></i> {{ t('common.print') }}</button>
    </div>
    @if($heads->isNotEmpty())<div class="small mb-2"><i class="bi bi-person-badge"></i> {{ role_label('AC_INCHARGE') }}: @foreach($heads as $h)<b>{{ $h->name }}</b>@if($h->mobile) ({{ $h->mobile }})@endif{{ !$loop->last ? ', ' : '' }}@endforeach</div>@endif

    <div class="row g-2 mb-3">
        @foreach([['dash.voters', number_format($T['voters'])], ['ls.booths', number_format($T['booths'])], ['ls.survey', $T['surveyPct'] . '%'], ['ls.support', $T['surveyPct'] ? $T['supportPct'] . '%' : '-'],
                  ['ls.president', $T['presidentPct'] . '%'], ['ls.panna', $T['pannaPct'] . '%'], ['ls.griev', $T['griev']]] as [$l, $v])
        <div class="col-6 col-md-3 col-xl"><div class="stat h-100"><div class="text-muted small">{{ t($l) }}</div><div class="num fs-5">{{ $v }}</div></div></div>
        @endforeach
        <div class="col-6 col-md-3 col-xl"><div class="stat h-100"><div class="text-muted small">{{ t('ls.flag') }}</div><div class="fs-6 mt-1">
            @foreach(['green' => 'success', 'amber' => 'warning', 'red' => 'danger'] as $f => $c)<span class="badge text-bg-{{ $c }} me-1" title="{{ t('ls.flag.' . $f) }}">{{ $T['flags'][$f] ?? 0 }}</span>@endforeach</div></div></div>
        @if($pollStarted)<div class="col-6 col-md-3 col-xl"><div class="stat h-100"><div class="text-muted small">{{ t('aov.turnout') }}</div><div class="num fs-5">{{ $T['turnoutPct'] }}%</div></div></div>@endif
    </div>

    <div class="card"><div class="table-responsive"><table class="table table-sm table-hover align-middle mb-0">
        <thead class="table-light"><tr>
            <th>{{ t('col.boothNo') }}</th>@unless($byMandal)<th>{{ t('org.mandal') }}</th>@endunless<th>{{ t('ls.flag') }}</th>
            <th class="text-end">{{ t('dash.voters') }}</th><th class="text-end">{{ t('an.womenPct') }}</th><th class="text-end">{{ t('an.age18') }}</th><th class="text-end">{{ t('report.mobilePct') }}</th>
            <th class="text-end">{{ t('ls.survey') }}</th><th class="text-end">{{ t('ls.support') }}</th><th class="text-center">{{ t('an.grade') }}</th>
            <th>{{ role_label('BOOTH_PRESIDENT') }}</th><th class="text-end">{{ t('org.pannaCount') }}</th><th class="text-end">{{ t('panna.coveredCol') }}</th><th class="text-end">{{ t('ls.panna') }}</th><th class="text-end">{{ t('ls.griev') }}</th>
            @if($pollStarted)<th class="text-end">{{ t('aov.turnout') }}</th><th class="text-end">{{ t('aov.supVoted') }}</th>@endif
        </tr></thead>
        <tbody>
        @if($byMandal)
            @foreach($data['groups'] as $g)
                <tr class="table-primary"><td colspan="{{ $pollStarted ? 16 : 14 }}" class="fw-semibold"><i class="bi bi-collection"></i> {{ $g['mandal']?->name ?? t('aov.noMandal') }}
                    @if($g['mandal'])<span class="small fw-normal ms-2">{{ role_label('MANDAL_INCHARGE') }}: {{ \App\Models\Worker::where('active', true)->where('mandal_id', $g['mandal']->id)->whereIn('role', \App\Support\WorkerRoles::like('MANDAL_INCHARGE'))->pluck('name')->implode(', ') ?: t('org.missing') }}</span>@endif</td></tr>
                @foreach($g['rows'] as $r)@include('organisation._overview-row', ['r' => $r])@endforeach
                @include('organisation._overview-total', ['t' => $g['total'], 'label' => t('aov.mandalTotal'), 'cls' => 'table-light'])
            @endforeach
        @else
            @forelse($data['rows'] as $r)@include('organisation._overview-row', ['r' => $r])@empty<tr><td colspan="15" class="text-muted">{{ t('ls.noRoll') }}</td></tr>@endforelse
        @endif
        </tbody>
        @if($data['rows'])<tfoot>@include('organisation._overview-total', ['t' => $T, 'label' => t('report.total')])</tfoot>@endif
    </table></div></div>
    <p class="small text-muted mt-2">{{ t('aov.note', \App\Services\Org\AssemblyOverviewService::GREEN_SURVEY, \App\Services\Org\AssemblyOverviewService::RED_SURVEY) }} {{ t('aov.gradeNote') }}</p>
</div>
@endsection
