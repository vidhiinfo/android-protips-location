{{-- one booth of the assembly overview --}}
@php($flagCls = ['green' => 'success', 'amber' => 'warning', 'red' => 'danger', 'none' => 'secondary'])
@php($gradeCls = ['A' => 'success', 'B' => 'warning', 'C' => 'danger', '-' => 'secondary'])
<tr>
    <td class="fw-semibold"><a href="{{ url('/voters') }}?assemblyNo={{ $a }}&boothNo={{ $r['booth'] }}">{{ $r['booth'] }}</a></td>
    @unless($byMandal)<td class="small">{{ $r['mandal']?->name ?? '-' }}</td>@endunless
    <td><span class="badge text-bg-{{ $flagCls[$r['flag']] }}">{{ t('ls.flag.' . $r['flag']) }}</span></td>
    <td class="text-end">{{ number_format($r['voters']) }}</td>
    <td class="text-end">{{ $r['womenPct'] }}</td><td class="text-end">{{ number_format($r['first']) }}</td><td class="text-end">{{ $r['mobilePct'] }}</td>
    <td class="text-end">{{ $r['surveyPct'] }}</td><td class="text-end">{{ $r['surveyPct'] ? $r['supportPct'] : '-' }}</td>
    <td class="text-center"><span class="badge text-bg-{{ $gradeCls[$r['grade']] }}" title="{{ t('an.grade' . ($r['grade'] === '-' ? 'None' : $r['grade'])) }}">{{ $r['grade'] }}</span></td>
    <td>@forelse($r['president'] as $p)@if(can('WORKER_MANAGE'))<a href="{{ url('/workers/' . $p->id) }}">{{ $p->name }}</a>@else{{ $p->name }}@endif{{ !$loop->last ? ', ' : '' }}@empty<span class="text-danger small"><i class="bi bi-exclamation-circle"></i> {{ t('org.missing') }}</span>@if(can('WORKER_MANAGE'))<a class="small ms-1 text-nowrap" href="{{ url('/workers/new') }}?assemblyNo={{ $a }}&role=BOOTH_PRESIDENT&boothNo={{ $r['booth'] }}"><i class="bi bi-plus-circle"></i> {{ t('org.addHere') }}</a>@endif @endforelse</td>
    <td class="text-end">{{ $r['panna'] }}@if(can('WORKER_MANAGE'))<a class="small ms-1" href="{{ url('/workers/new') }}?assemblyNo={{ $a }}&role=PANNA_PRAMUKH&boothNo={{ $r['booth'] }}" title="{{ t('org.addHere') }}"><i class="bi bi-plus-circle"></i></a>@endif</td>
    <td class="text-end">@if($r['pages'])<span class="{{ $r['pagesCovered'] < $r['pages'] ? 'text-danger' : 'text-success' }}" @if($r['pagesOpen']) title="{{ t('panna.open') }}: {{ $r['pagesOpen'] }}" @endif>{{ $r['pagesCovered'] }}/{{ $r['pages'] }}</span>@else - @endif</td>
    <td class="text-end">{{ $r['pannaPct'] }}</td>
    <td class="text-end">@if($r['griev'])<a href="{{ url('/grievances') }}?assemblyNo={{ $a }}&boothNo={{ $r['booth'] }}">{{ $r['griev'] }}</a>@else 0 @endif</td>
    @if($pollStarted)<td class="text-end fw-semibold">{{ $r['turnoutPct'] }}</td><td class="text-end">{{ $r['supVotedPct'] }}</td>@endif
</tr>
