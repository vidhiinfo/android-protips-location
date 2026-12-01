@extends('layouts.app')
@section('title', t('label.title'))
@section('content')
@php($qs = http_build_query(array_filter(['source' => $source, 'assemblyNo' => $assemblyNo, 'wardNo' => $wardNo, 'boothNo' => $boothNo, 'sheet' => $sheet, 'skip' => $skip])))
<div class="container-fluid px-3" style="max-width:1300px">
    @include('partials.flash')
    <div class="d-flex flex-wrap gap-2 align-items-end mb-2">
        <div class="me-auto"><h4 class="mb-0"><i class="bi bi-envelope-paper"></i> {{ t('label.title') }}</h4><div class="small text-muted">{{ t('label.intro') }}</div></div>
        @if($count)<a class="btn btn-sm btn-danger" href="{{ url('/labels/pdf') }}?{{ $qs }}"><i class="bi bi-printer"></i> {{ t('label.print', number_format($count)) }}</a>@endif
    </div>
    <form method="get" class="card card-body py-2 mb-3"><div class="row g-2 align-items-end">
        <div class="col-12 col-md-3"><label class="form-label small mb-0">{{ t('label.source') }}</label><select name="source" class="form-select form-select-sm" data-autosubmit>
            @foreach(\App\Services\Outreach\LabelService::SOURCES as $s)<option value="{{ $s }}" @selected($s === $source)>{{ t('label.src.' . $s) }}</option>@endforeach</select></div>
        <div class="col-6 col-md-2"><label class="form-label small mb-0">{{ t('col.assemblyNo') }}</label><select name="assemblyNo" class="form-select form-select-sm" data-autosubmit @disabled($me->scoped())>
            @unless($me->scoped())<option value="">{{ t('common.all') }}</option>@endunless
            @foreach($assemblies as $no => $nm)<option value="{{ $no }}" @selected($no == $assemblyNo)>{{ $no }} - {{ $nm }}</option>@endforeach</select></div>
        @include('partials.ward-booth', ['wards' => $wards, 'wardNo' => $wardNo, 'wardMap' => $wardMap, 'booths' => $booths, 'boothNo' => $boothNo, 'small' => true])
        <div class="col-6 col-md-2"><label class="form-label small mb-0">{{ t('label.sheet') }}</label><select name="sheet" class="form-select form-select-sm">
            @foreach(\App\Services\Outreach\LabelService::SHEETS as $n => $d)<option value="{{ $n }}" @selected($n === $sheet)>{{ t('label.sheetOpt', $n, $d[0], $d[1], round($d[2]), round($d[3])) }}</option>@endforeach</select></div>
        <div class="col-6 col-md-1"><label class="form-label small mb-0" title="{{ t('label.skipHelp') }}">{{ t('label.skip') }}</label>
            <input type="number" name="skip" min="0" max="23" value="{{ $skip }}" class="form-control form-control-sm" title="{{ t('label.skipHelp') }}"></div>
        <div class="col-auto"><button class="btn btn-sm btn-primary">{{ t('common.search') }}</button></div>
    </div></form>

    @if(!$ready)
        <div class="alert alert-light border small">{{ t('label.pickArea') }}</div>
    @elseif(!$count)
        <div class="alert alert-light border small">{{ t('label.none') }}</div>
    @else
        <div class="mb-2"><b>{{ t('label.count', number_format($count)) }}</b> · {{ t('label.pages', (int) ceil(($count + $skip) / $sheet)) }}
            @if($more)<span class="text-danger">· {{ t('label.more', number_format(\App\Services\Outreach\LabelService::MAX)) }}</span>@endif</div>
        <div class="row g-2">@foreach($labels as $l)
            <div class="col-6 col-md-4 col-xl-3"><div class="border rounded bg-white p-2 small h-100" dir="auto"><b>{{ $l[0] }}</b>@foreach(array_slice($l, 1) as $line)@if($line !== '')<br>{{ $line }}@endif @endforeach</div></div>
        @endforeach</div>
        @if($count > count($labels))<div class="small text-muted mt-2">{{ t('label.preview', count($labels)) }}</div>@endif
    @endif
    <p class="small text-muted mt-3">{{ t('label.note') }}</p>
</div>
@endsection
