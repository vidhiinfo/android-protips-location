@extends('layouts.app')
@section('title', t('bday.title'))
@section('content')
@php($qs = http_build_query(array_filter(['assemblyNo' => $assemblyNo, 'wardNo' => $wardNo, 'boothNo' => $boothNo, 'period' => $period, 'date' => $date, 'month' => $month])))
<div class="container-fluid px-3" style="max-width:1300px">
    @include('partials.flash')
    <div class="d-flex flex-wrap gap-2 align-items-end mb-2">
        <div class="me-auto"><h4 class="mb-0"><i class="bi bi-cake2"></i> {{ t('bday.title') }}</h4><div class="small text-muted">{{ t('bday.intro') }}</div></div>
        @if($rows)<a class="btn btn-sm btn-danger" href="{{ url('/birthdays/letters') }}?{{ $qs }}"><i class="bi bi-file-earmark-pdf"></i> {{ t('bday.letters') }}</a>@endif
        <button type="button" class="btn btn-sm btn-secondary" data-print><i class="bi bi-printer"></i> {{ t('common.print') }}</button>
    </div>
    <form method="get" class="card card-body py-2 mb-3 no-print"><div class="row g-2 align-items-end">
        <div class="col-6 col-md-2"><label class="form-label small mb-0">{{ t('col.assemblyNo') }}</label><select name="assemblyNo" class="form-select form-select-sm" data-autosubmit @disabled($me->scoped())>
            @unless($me->scoped())<option value="">{{ t('common.all') }}</option>@endunless
            @foreach($assemblies as $no => $nm)<option value="{{ $no }}" @selected($no == $assemblyNo)>{{ $no }} - {{ $nm }}</option>@endforeach</select></div>
        @include('partials.ward-booth', ['wards' => $wards, 'wardNo' => $wardNo, 'wardMap' => $wardMap, 'booths' => $booths, 'boothNo' => $boothNo, 'small' => true])
        <div class="col-6 col-md-3"><label class="form-label small mb-0">{{ t('bday.period') }}</label><select name="period" class="form-select form-select-sm" data-autosubmit>
            @foreach(\App\Services\Outreach\BirthdayService::PERIODS as $p)<option value="{{ $p }}" @selected($p === $period)>{{ t('bday.p.' . $p, config('voters.outreach.birthday_days_ahead', 7)) }}</option>@endforeach</select></div>
        @if($period === 'month')<div class="col-6 col-md-2"><label class="form-label small mb-0">{{ t('bday.p.month') }}</label><select name="month" class="form-select form-select-sm" data-autosubmit>
            @for($i = 1; $i <= 12; $i++)<option value="{{ $i }}" @selected($i == ($month ?: (int) date('n')))>{{ t('bday.monthName.' . $i) }}</option>@endfor</select></div>@endif
        @if(in_array($period, ['date', 'week'], true))<div class="col-6 col-md-2"><label class="form-label small mb-0">{{ t('bday.p.date') }}</label><input type="date" name="date" class="form-control form-control-sm" value="{{ $date ?: date('Y-m-d') }}" data-autosubmit></div>@endif
        <div class="col-auto"><button class="btn btn-sm btn-primary">{{ t('common.search') }}</button></div>
    </div></form>
    <div class="mb-2"><b>{{ $label }}</b> · {{ t('bday.count', count($rows)) }}@if(count($rows) >= \App\Services\Outreach\BirthdayService::MAX) (max) @endif</div>
    <div class="card"><div class="table-responsive"><table class="table table-sm table-hover align-middle mb-0">
        <thead class="table-light"><tr><th>{{ t('report.occasion.birthday') }}</th><th class="text-end">{{ t('bday.turns') }}</th><th>{{ t('col.boothNo') }}</th><th>{{ t('col.serialNo') }}</th>
            <th>{{ t('col.name') }}</th><th>{{ t('col.relativeName') }}</th><th>{{ t('col.houseNo') }}</th><th>{{ t('col.address') }}</th><th>{{ t('col.mobile') }}</th><th></th></tr></thead>
        @php($blocked = \App\Services\Outreach\BirthdayService::blocked($rows))
        <tbody>@forelse($rows as $r) @php($v = $r['voter']) @php($wa = \App\Services\Outreach\BirthdayService::whatsapp($r, $blocked))
            <tr><td class="text-nowrap">{{ $r['day'] }}</td><td class="text-end">{{ $r['age'] }}</td><td>{{ $v->booth_no }}</td><td>{{ $v->serial_no }}</td>
                <td><a href="{{ url('/voters/' . $v->id) }}">{{ $v->name }}</a>@if($v->name_local)<div class="small text-muted">{{ $v->name_local }}</div>@endif</td>
                <td class="small">{{ $v->relative_name }}</td><td>{{ $v->house_no }}</td><td class="small">{{ $v->fullAddress() }}</td><td>{{ $v->mobile }}</td>
                <td class="text-nowrap">@if($wa)<a class="btn btn-sm btn-success py-0" href="{{ $wa }}" target="_blank" rel="noopener" data-wa title="{{ t('bday.waTitle') }}"><i class="bi bi-whatsapp"></i> {{ t('bday.wa') }}</a>@endif</td></tr>
        @empty<tr><td colspan="10" class="text-muted">{{ t('bday.none') }}</td></tr>@endforelse</tbody>
    </table></div></div>
    <p class="small text-muted mt-2">{{ t('bday.noDob') }} {{ t('bday.letterNote') }} {{ t('bday.waNote', config('voters.outreach.birthday_link_days', 10)) }}</p>
    <script>document.querySelectorAll('[data-wa]').forEach(function (a) { a.addEventListener('click', function () { a.classList.replace('btn-success', 'btn-outline-success'); a.innerHTML = '<i class="bi bi-check2"></i> ' + a.textContent.trim(); }); });</script>
</div>
@endsection
