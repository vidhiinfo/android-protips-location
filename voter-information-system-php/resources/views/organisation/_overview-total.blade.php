{{-- totals row (assembly or one mandal) --}}
@php($flagCls = ['green' => 'success', 'amber' => 'warning', 'red' => 'danger', 'none' => 'secondary'])
<tr class="{{ $cls ?? 'table-secondary' }} fw-semibold">
    <td colspan="{{ $byMandal ? 1 : 2 }}">{{ $label }}</td>
    <td>@foreach(['green', 'amber', 'red'] as $f)@if(($t['flags'][$f] ?? 0))<span class="badge text-bg-{{ $flagCls[$f] }} me-1">{{ $t['flags'][$f] }}</span>@endif @endforeach</td>
    <td class="text-end">{{ number_format($t['voters']) }}</td><td class="text-end">{{ $t['womenPct'] }}</td><td class="text-end">{{ number_format($t['first']) }}</td>
    <td class="text-end">{{ $t['mobilePct'] }}</td><td class="text-end">{{ $t['surveyPct'] }}</td><td class="text-end">{{ $t['surveyPct'] ? $t['supportPct'] : '-' }}</td>
    <td class="text-center small">{{ ($t['grades']['A'] ?? 0) }}/{{ ($t['grades']['B'] ?? 0) }}/{{ ($t['grades']['C'] ?? 0) }}</td>
    <td>{{ $t['withPresident'] }}/{{ $t['booths'] }} ({{ $t['presidentPct'] }}%)</td>
    <td class="text-end">{{ $t['panna'] }}</td><td class="text-end">{{ $t['pagesCovered'] }}/{{ $t['pages'] }}</td><td class="text-end">{{ $t['pannaPct'] }}</td><td class="text-end">{{ $t['griev'] }}</td>
    @if($pollStarted)<td class="text-end">{{ $t['turnoutPct'] }}</td><td class="text-end">{{ $t['supVotedPct'] }}</td>@endif
</tr>
