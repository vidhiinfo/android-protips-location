{{-- Birthdays popup for logins that can see reports, in their own area: today and the next 7 days, at most 10 rows.
     Opens by itself on the first page after login; minimized (–) it stays as a small button at the bottom-right on every
     page until closed (×), which hides it until the next login. Reports > Birthdays stays. Switch: Admin > Settings. --}}
@php($bdayPop = null)
@php($bdayState = session('bday_popup'))   {{-- null: not shown yet, seen: shown, closed: closed --}}
@if(config('voters.outreach.birthday_popup', true) && can('REPORT_VIEW') && $bdayState !== 'closed')
    @php($bdayKey = date('Y-m-d') . '|' . $me->restrict(null))
    @php($bdayData = session('bday_popup_data'))
    @if(($bdayData['key'] ?? null) !== $bdayKey)
        @php($all = rescue(fn () => app(\App\Services\Outreach\BirthdayService::class)->voters($me->restrict(null), null, null, 'week'), [], false))
        @php($bdayData = ['key' => $bdayKey, 'count' => count($all), 'rows' => array_slice($all, 0, 10)])
        @php(session(['bday_popup_data' => $bdayData]))
    @endif
    @php($bdayPop = $bdayData['count'] ? $bdayData['rows'] : null)
    @php($bdayCount = $bdayData['count'])
    @php($bdayAuto = $bdayState === null)
    @php(session(['bday_popup' => 'seen']))
@endif
@if($bdayPop)
@php($bdayLabel = app(\App\Services\Outreach\BirthdayService::class)->days('week')[1])
@php($bdayBlocked = \App\Services\Outreach\BirthdayService::blocked($bdayPop))
@php($todayDm = date('d-m'))
@push('modals')
<div class="modal fade" id="bdayPopup" tabindex="-1" aria-labelledby="bdayPopupTitle" aria-hidden="true" data-bday-popup data-auto="{{ $bdayAuto ? 1 : 0 }}" data-close-url="{{ url('/birthdays/popup/close') }}" data-token="{{ csrf_token() }}">
  <div class="modal-dialog modal-lg modal-dialog-scrollable"><div class="modal-content">
    <div class="modal-header"><h5 class="modal-title" id="bdayPopupTitle"><i class="bi bi-cake2 text-danger"></i> {{ t('bday.popTitle') }}
        <span class="small text-muted fw-normal">· {{ $bdayLabel }} · {{ t('bday.count', $bdayCount) }}</span></h5>
        <button type="button" class="btn btn-sm btn-light ms-auto me-2" data-bday-min title="{{ t('bday.popMin') }}" aria-label="{{ t('bday.popMin') }}"><i class="bi bi-dash-lg"></i></button>
        <button type="button" class="btn-close ms-0" data-bday-close aria-label="{{ t('common.close') }}" title="{{ t('common.close') }}"></button></div>
    <div class="modal-body p-0"><div class="table-responsive"><table class="table table-sm table-hover align-middle mb-0">
        <thead class="table-light"><tr><th>{{ t('report.occasion.birthday') }}</th><th>{{ t('col.name') }}</th><th>{{ t('col.boothNo') }}</th><th class="text-end">{{ t('bday.turns') }}</th><th></th></tr></thead>
        <tbody>@foreach($bdayPop as $r) @php($v = $r['voter']) @php($wa = \App\Services\Outreach\BirthdayService::whatsapp($r, $bdayBlocked))
            <tr @if($r['day'] === $todayDm) class="table-warning" @endif><td class="text-nowrap">{{ $r['day'] }}@if($r['day'] === $todayDm) <span class="badge text-bg-danger">{{ t('bday.p.today') }}</span>@endif</td>
                <td><a href="{{ url('/voters/' . $v->id) }}">{{ $v->name }}</a>@if($v->name_local)<div class="small text-muted">{{ $v->name_local }}</div>@endif</td>
                <td>{{ $v->booth_no }}</td><td class="text-end">{{ $r['age'] }}</td>
                <td class="text-end text-nowrap">@if($wa)<a class="btn btn-sm btn-success py-0" href="{{ $wa }}" target="_blank" rel="noopener" data-wa title="{{ t('bday.waTitle') }}"><i class="bi bi-whatsapp"></i></a>@endif</td></tr>
        @endforeach</tbody></table></div>
        @if($bdayCount > 10)<div class="small text-muted px-3 py-2">{{ t('bday.popMore', $bdayCount - 10) }}</div>@endif
    </div>
    <div class="modal-footer">
        <a class="btn btn-sm btn-danger" href="{{ url('/birthdays/letters?period=week') }}"><i class="bi bi-file-earmark-pdf"></i> {{ t('bday.letters') }}</a>
        <a class="btn btn-sm btn-primary" href="{{ url('/birthdays') }}"><i class="bi bi-list-ul"></i> {{ t('bday.popOpen') }}</a>
        <button type="button" class="btn btn-sm btn-outline-secondary" data-bday-min>{{ t('bday.popMin') }}</button>
    </div>
  </div></div>
</div>
<button type="button" class="btn btn-danger shadow rounded-pill bday-pill d-none no-print" data-bday-pill title="{{ t('bday.popTitle') }}">
    <i class="bi bi-cake2"></i> {{ t('bday.count', $bdayCount) }}</button>
@endpush
@endif
