@extends('layouts.app', ['pageTitle' => 'Dashboard'])

@section('content')
@php $u = auth()->user(); @endphp
<p class="mb-4 text-sm text-slate-500">Namaskar, {{ $u->name }} · {{ now()->format('l, '.setting('date_format')) }} · {{ $u->jurisdictionLabel() }}</p>

{{-- ===== 1. Needs attention today ===== --}}
@php $urgent = collect($attention)->where('count', '>', 0); @endphp
<div class="mb-6">
    <div class="mb-2 flex items-center justify-between">
        <h2 class="text-sm font-semibold tracking-wide text-slate-700 uppercase">Needs attention today</h2>
        @if ($urgent->isEmpty())<span class="badge-green">✓ All clear</span>@endif
    </div>
    @if ($urgent->isNotEmpty())
        <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
            @foreach ($urgent as $a)
                @php $red = $a['tone'] === 'red'; @endphp
                <a href="{{ $a['href'] }}" class="group flex items-center gap-4 rounded-xl p-4 ring-1 transition hover:shadow-md"
                   style="background: {{ $red ? '#fef2f2' : '#fffbeb' }}; --tw-ring-color: {{ $red ? '#fecaca' : '#fde68a' }}">
                    <span class="flex h-12 w-12 shrink-0 items-center justify-center rounded-full text-xl font-bold text-white tabular-nums" style="background: {{ $red ? '#dc2626' : '#d97706' }}">{{ $a['count'] }}</span>
                    <span class="min-w-0 flex-1">
                        <span class="block font-semibold text-slate-900">{{ $a['label'] }}</span>
                        <span class="block text-xs text-slate-600">{{ $a['hint'] }}</span>
                    </span>
                    <span class="text-slate-400 transition group-hover:translate-x-1">→</span>
                </a>
            @endforeach
        </div>
    @else
        <div class="card card-b text-sm text-slate-500">Nothing overdue — no pending approvals, overdue replies, petitions or urgent rail requests.</div>
    @endif
</div>

<div class="grid grid-cols-2 gap-3 md:grid-cols-3 xl:grid-cols-6">
    @php
        $tiles = [
            ['Office bearers', $totals['bearers'], route('members.index', ['type' => 'bearer'])],
            ['Party workers', $totals['workers'], route('members.index', ['type' => 'worker'])],
            ['Pending approval', $totals['proposed'], route('members.index', ['status' => 'proposed'])],
            ['Missing photo', $totals['missing_photo'], route('members.index', ['missing' => 'photo'])],
            ['Missing mobile', $totals['missing_mobile'], route('members.index', ['missing' => 'mobile'])],
            ['Added this month', $totals['added_this_month'], route('members.index', ['sort' => 'recent'])],
        ];
    @endphp
    @foreach ($tiles as [$label, $value, $href])
        <a href="{{ $u->canView('members') ? $href : '#' }}" class="card card-b block hover:ring-brand">
            <div class="text-xs font-medium text-slate-500">{{ $label }}</div>
            <div class="mt-1 text-2xl font-semibold text-slate-900 tabular-nums">{{ number_format($value) }}</div>
        </a>
    @endforeach
</div>

{{-- ===== 2. President's Office ===== --}}
@if (! empty($officeCards))
    <h2 class="mt-8 mb-2 text-sm font-semibold tracking-wide text-slate-700 uppercase">President's Office</h2>
    <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
        @foreach ($officeCards as $key => $c)
            <a href="{{ $c['href'] }}" class="card block transition hover:shadow-md {{ $key === 'mplads' ? 'md:col-span-2' : '' }}">
                <div class="card-h">
                    <span>{{ $c['icon'] }} {{ $c['title'] }}</span>
                    <span class="text-xs font-normal text-slate-500">{{ $c['subtitle'] }}</span>
                </div>
                @if (isset($c['money']))
                    @php
                        $mo = $c['money']; $ent = max(1, $mo['entitlement']);
                        $crore = fn ($v) => '₹'.number_format($v / 10000000, 2).' Cr';
                    @endphp
                    <div class="card-b pb-0">
                        <div class="relative h-4 overflow-hidden rounded-full bg-slate-100">
                            <div class="absolute inset-y-0 left-0 rounded-full" style="width: {{ min(100, $mo['recommended'] / $ent * 100) }}%; background: #fed7aa"></div>
                            <div class="absolute inset-y-0 left-0 rounded-full" style="width: {{ min(100, $mo['sanctioned'] / $ent * 100) }}%; background: #fb923c"></div>
                            <div class="absolute inset-y-0 left-0 rounded-full" style="width: {{ min(100, $mo['released'] / $ent * 100) }}%; background: #c2410c"></div>
                        </div>
                        <div class="mt-2 grid grid-cols-2 gap-x-4 gap-y-1 text-xs sm:grid-cols-4">
                            <span><span class="inline-block h-2 w-2 rounded-full bg-slate-300"></span> Entitlement <b class="block text-sm text-slate-900">{{ $crore($mo['entitlement']) }}</b></span>
                            <span><span class="inline-block h-2 w-2 rounded-full" style="background:#fed7aa"></span> Recommended <b class="block text-sm text-slate-900">{{ $crore($mo['recommended']) }}</b></span>
                            <span><span class="inline-block h-2 w-2 rounded-full" style="background:#fb923c"></span> Sanctioned <b class="block text-sm text-slate-900">{{ $crore($mo['sanctioned']) }}</b></span>
                            <span><span class="inline-block h-2 w-2 rounded-full" style="background:#c2410c"></span> Released <b class="block text-sm text-slate-900">{{ $crore($mo['released']) }}</b></span>
                        </div>
                        <p class="mt-2 text-xs text-slate-500">Balance to recommend: <b class="text-slate-800">{{ $crore(max(0, $mo['entitlement'] - $mo['recommended'])) }}</b></p>
                    </div>
                @endif
                <div class="grid divide-x divide-slate-100 text-center" style="grid-template-columns: repeat({{ count($c['stats']) }}, minmax(0, 1fr))">
                    @foreach ($c['stats'] as $st)
                        @php $tone = $st[2] ?? null; $col = ['red' => '#dc2626', 'amber' => '#b45309', 'green' => '#15803d'][$tone] ?? '#0f172a'; @endphp
                        <div class="px-2 py-3">
                            <div class="text-2xl font-semibold tabular-nums" style="color: {{ $st[1] ? $col : '#94a3b8' }}">{{ number_format($st[1]) }}</div>
                            <div class="text-xs text-slate-500">{{ $st[0] }}</div>
                        </div>
                    @endforeach
                </div>
            </a>
        @endforeach
    </div>
@endif

<div class="mt-8 grid gap-6 xl:grid-cols-3">
    <div class="space-y-6 xl:col-span-2">
        {{-- ===== 4. Organisation health ===== --}}
        <h2 class="-mb-3 text-sm font-semibold tracking-wide text-slate-700 uppercase">Organisation health</h2>
        <div class="grid gap-6 lg:grid-cols-5">
            @if ($breakdown['by'] === 'State')
                @php
                    // Tile map of India: [code, column, row] by state name.
                    $tiles = [
                        'Jammu and Kashmir' => ['JK', 3, 0], 'Ladakh' => ['LA', 4, 0],
                        'Punjab' => ['PB', 2, 1], 'Himachal Pradesh' => ['HP', 3, 1], 'Uttarakhand' => ['UK', 4, 1],
                        'Chandigarh' => ['CH', 2, 2], 'Haryana' => ['HR', 3, 2], 'Delhi' => ['DL', 4, 2], 'Uttar Pradesh' => ['UP', 5, 2], 'Bihar' => ['BR', 6, 2], 'Sikkim' => ['SK', 7, 2], 'Arunachal Pradesh' => ['AR', 9, 2],
                        'Rajasthan' => ['RJ', 2, 3], 'Madhya Pradesh' => ['MP', 4, 3], 'Jharkhand' => ['JH', 6, 3], 'West Bengal' => ['WB', 7, 3], 'Assam' => ['AS', 8, 3], 'Nagaland' => ['NL', 9, 3],
                        'Gujarat' => ['GJ', 1, 4], 'Dadra and Nagar Haveli and Daman and Diu' => ['DD', 2, 4], 'Maharashtra' => ['MH', 3, 4], 'Chhattisgarh' => ['CG', 5, 4], 'Odisha' => ['OD', 6, 4], 'Meghalaya' => ['ML', 8, 4], 'Manipur' => ['MN', 9, 4],
                        'Goa' => ['GA', 2, 5], 'Karnataka' => ['KA', 3, 5], 'Telangana' => ['TG', 4, 5], 'Andhra Pradesh' => ['AP', 5, 5], 'Tripura' => ['TR', 8, 5], 'Mizoram' => ['MZ', 9, 5],
                        'Kerala' => ['KL', 3, 6], 'Tamil Nadu' => ['TN', 4, 6], 'Puducherry' => ['PY', 5, 6],
                        'Lakshadweep' => ['LD', 1, 7], 'Andaman and Nicobar Islands' => ['AN', 8, 7],
                    ];
                    $byName = collect($health['by_id'])->keyBy('name');
                @endphp
                <div class="card lg:col-span-3">
                    <div class="card-h"><span>🗺️ Strength by state</span><span class="text-xs font-normal text-slate-500">Active bearers · tap a state</span></div>
                    <div class="card-b">
                        <div class="grid gap-1" style="grid-template-columns: repeat(10, minmax(0, 1fr))">
                            @for ($row = 0; $row <= 7; $row++)
                                @for ($col = 0; $col <= 9; $col++)
                                    @php $hit = collect($tiles)->first(fn ($t) => $t[1] === $col && $t[2] === $row); $name = $hit ? array_search($hit, $tiles, true) : null; $r = $name ? $byName->get($name) : null; @endphp
                                    @if ($r)
                                        @php
                                            $v = $r['bearers'] / $health['max'];
                                            $bg = $r['bearers'] ? 'rgba(234, 88, 12, '.(0.18 + 0.82 * $v).')' : '#f1f5f9';
                                            $isStale = ! $r['last_update'] || $r['last_update'] < $health['stale_before'];
                                        @endphp
                                        <a href="{{ route('members.index', ['state_id' => $r['id']]) }}" title="{{ $name }}: {{ $r['bearers'] }} bearers, {{ $r['workers'] }} workers{{ $isStale ? ' · no update in 30 days' : '' }}"
                                           class="relative flex aspect-square flex-col items-center justify-center rounded-md text-center leading-tight transition hover:scale-110 hover:shadow"
                                           style="background: {{ $bg }}; color: {{ $v > .5 ? '#fff' : '#334155' }}">
                                            <span class="text-[11px] font-bold sm:text-xs">{{ $hit[0] }}</span>
                                            <span class="text-[10px] tabular-nums opacity-80">{{ $r['bearers'] }}</span>
                                            @if ($isStale)<span class="absolute -top-1 -right-1 h-2.5 w-2.5 rounded-full bg-red-500 ring-2 ring-white"></span>@endif
                                        </a>
                                    @else
                                        <span></span>
                                    @endif
                                @endfor
                            @endfor
                        </div>
                        <div class="mt-3 flex flex-wrap items-center gap-3 text-xs text-slate-500">
                            <span class="flex items-center gap-1">Fewer <span class="inline-block h-3 w-16 rounded" style="background: linear-gradient(90deg, rgba(234,88,12,.18), rgba(234,88,12,1))"></span> More</span>
                            <span class="flex items-center gap-1"><span class="h-2 w-2 rounded-full bg-red-500"></span> No update in 30 days ({{ $health['stale'] }})</span>
                        </div>
                    </div>
                </div>
            @endif

            <div class="space-y-6 {{ $breakdown['by'] === 'State' ? 'lg:col-span-2' : 'lg:col-span-5 lg:grid lg:grid-cols-3 lg:gap-6 lg:space-y-0' }}">
                <div class="card">
                    <div class="card-h"><span>💪 Strongest {{ strtolower($breakdown['by']) }}s</span></div>
                    <ul class="divide-y divide-slate-100">
                        @forelse ($health['top'] as $i => $r)
                            <li><a href="{{ route('members.index', [$breakdown['by'] === 'State' ? 'state_id' : 'district_id' => $r['id']]) }}" class="flex items-center gap-3 px-4 py-2 text-sm hover:bg-slate-50">
                                <span class="w-4 text-xs text-slate-400">{{ $i + 1 }}</span><span class="flex-1 truncate font-medium">{{ $r['name'] }}</span>
                                <span class="tabular-nums text-slate-700">{{ $r['bearers'] }}</span></a></li>
                        @empty
                            <li class="px-4 py-4 text-center text-sm text-slate-400">No bearers entered yet.</li>
                        @endforelse
                    </ul>
                </div>
                <div class="card">
                    <div class="card-h"><span>⚠️ Need strengthening</span></div>
                    <ul class="divide-y divide-slate-100">
                        @foreach ($health['weak'] as $r)
                            <li><a href="{{ route('members.index', [$breakdown['by'] === 'State' ? 'state_id' : 'district_id' => $r['id']]) }}" class="flex items-center gap-3 px-4 py-2 text-sm hover:bg-slate-50">
                                <span class="flex-1 truncate font-medium">{{ $r['name'] }}</span>
                                <span class="text-xs text-slate-500">{{ $r['bearers'] ? ($r['vacancies'] ? $r['vacancies'].' posts vacant' : 'all posts filled') : 'no bearers yet' }}</span>
                                <span class="tabular-nums {{ $r['bearers'] ? 'text-slate-700' : 'text-red-600' }}">{{ $r['bearers'] }}</span></a></li>
                        @endforeach
                    </ul>
                </div>
                <div class="card">
                    <div class="card-h"><span>✅ Data quality</span><span class="text-xs font-normal text-slate-500">{{ number_format($health['active_total']) }} active</span></div>
                    <div class="card-b space-y-3">
                        @foreach ($health['quality'] as [$label, $p, $missing])
                            @php $c = $p >= 90 ? '#16a34a' : ($p >= 60 ? '#d97706' : '#dc2626'); @endphp
                            <div>
                                <div class="mb-1 flex justify-between text-sm"><span>{{ $label }}</span>
                                    <span><b style="color: {{ $health['active_total'] ? $c : '#94a3b8' }}">{{ $p }}%</b>
                                        @if ($p < 100 && $health['active_total'] && $u->canView('members'))<a href="{{ route('members.index', ['missing' => $missing]) }}" class="ml-2 text-xs text-brand">fix →</a>@endif</span></div>
                                <div class="h-2 rounded-full bg-slate-100"><div class="h-2 rounded-full" style="width: {{ $p }}%; background: {{ $c }}"></div></div>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>
        </div>

        <details class="card">
            <summary class="card-b cursor-pointer text-sm font-medium text-brand">View all {{ strtolower($breakdown['by']) }}s ({{ $health['areas_total'] }}) — full organisation table</summary>
        <div class="card-h">
            <span>{{ $breakdown['by'] }}-wise organisation status</span>
            <span class="text-xs font-normal text-slate-500">Posts = {{ strtolower($breakdown['by']) }}-level bearers vs sanctioned seats</span>
        </div>
        <div class="max-h-[32rem] overflow-auto">
            @php $maxB = max(1, collect($breakdown['rows'])->max('bearers')); @endphp
            <table class="table">
                <thead class="sticky top-0"><tr><th>{{ $breakdown['by'] }}</th><th>Bearers</th><th class="text-right">Workers</th><th>Posts filled</th><th class="text-right">No photo</th><th>Last update</th></tr></thead>
                <tbody>
                @foreach ($breakdown['rows'] as $r)
                    <tr>
                        <td class="font-medium">
                            <a class="hover:text-brand" href="{{ route('members.index', [$breakdown['by'] === 'State' ? 'state_id' : 'district_id' => $r['id']]) }}">{{ $r['name'] }}</a>
                        </td>
                        <td class="w-40">
                            <div class="flex items-center gap-2">
                                <div class="h-2 flex-1 rounded bg-slate-100"><div class="h-2 rounded bg-brand" style="width: {{ round($r['bearers'] / $maxB * 100) }}%"></div></div>
                                <span class="w-8 text-right tabular-nums">{{ $r['bearers'] }}</span>
                            </div>
                        </td>
                        <td class="text-right tabular-nums">{{ $r['workers'] }}</td>
                        <td>
                            @if ($r['posts_sanctioned'])
                                <span class="{{ $r['vacancies'] ? 'badge-amber' : 'badge-green' }}">{{ $r['posts_filled'] }} / {{ $r['posts_sanctioned'] }}</span>
                            @endif
                        </td>
                        <td class="text-right tabular-nums {{ $r['no_photo'] ? 'text-amber-700' : 'text-slate-400' }}">{{ $r['no_photo'] }}</td>
                        <td class="text-xs text-slate-500">{{ $r['last_update'] ? \Illuminate\Support\Carbon::parse($r['last_update'])->diffForHumans() : 'No data' }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </details>
    </div>

    <div class="space-y-6">
        @php $fbMain = setting('facebook_feed_on_dashboard', true) ? (facebook_links()[0] ?? null) : null; @endphp
        @if ($fbMain)
            <div class="card overflow-hidden">
                <div class="card-h"><span class="flex items-center gap-2"><svg class="h-5 w-5" viewBox="0 0 24 24" fill="#1877f2" aria-hidden="true"><path d="M24 12.07C24 5.41 18.63 0 12 0S0 5.4 0 12.07C0 18.1 4.39 23.1 10.13 24v-8.44H7.08v-3.49h3.04V9.41c0-3.02 1.8-4.7 4.54-4.7 1.31 0 2.68.24 2.68.24v2.97h-1.5c-1.5 0-1.96.93-1.96 1.89v2.26h3.32l-.53 3.5h-2.8V24C19.62 23.1 24 18.1 24 12.07"/></svg>Latest on Facebook</span><a href="{{ route('facebook.index') }}" class="text-xs font-normal text-brand">All pages →</a></div>
                @if (! ($fbMain['embeddable'] ?? true))
                    <div class="flex items-start gap-3 p-4 text-sm" style="background:#fffbeb">
                        <span class="text-lg">⚠️</span>
                        <span class="text-slate-700"><b>Posts can't be shown for this link.</b> It is a Facebook share link, not the page's own address.
                            Open it, copy the address from the browser bar after the page opens (like <i>facebook.com/PageName</i>), and paste that in Settings → General → Facebook.
                            <a href="{{ $fbMain['url'] }}" target="_blank" rel="noopener" class="mt-1 block font-medium text-brand">Open the link ↗</a></span>
                    </div>
                @else
                <iframe title="{{ $fbMain['name'] }} on Facebook" loading="lazy" class="block w-full" style="height: 560px; border: 0"
                        src="https://www.facebook.com/plugins/page.php?{{ http_build_query(['href' => $fbMain['url'], 'tabs' => 'timeline,events', 'width' => 500, 'height' => 560, 'small_header' => 'true', 'adapt_container_width' => 'true', 'hide_cover' => 'false', 'show_facepile' => 'false']) }}"
                        allow="encrypted-media; clipboard-write; web-share"></iframe>
                <p class="px-4 py-2 text-xs text-slate-400">Posts and Events tabs. If nothing appears, the page may be a personal profile or the browser may block Facebook — <a href="{{ $fbMain['url'] }}" target="_blank" rel="noopener" class="text-brand">open on Facebook ↗</a></p>
                @endif
            </div>
        @endif
        @if (! empty($office))
            <div class="card">
                <div class="card-h"><span>Today's schedule</span>@if ($u->canView('schedule'))<a href="{{ route('schedule.index') }}" class="text-xs font-normal text-brand">All →</a>@endif</div>
                <ul class="divide-y divide-slate-100">
                    @forelse ($office['schedule'] as $s)
                        <li class="flex gap-3 px-4 py-2.5">
                            <span class="w-16 shrink-0 text-sm font-semibold text-brand tabular-nums">{{ $s->start_at->format('h:i A') }}</span>
                            <span class="min-w-0"><span class="block truncate text-sm font-medium">{{ $s->title }}</span><span class="block truncate text-xs text-slate-500">{{ $s->location }}</span></span>
                        </li>
                    @empty
                        <li class="px-4 py-6 text-center text-sm text-slate-400">No engagements today.</li>
                    @endforelse
                </ul>
                <div class="grid grid-cols-2 divide-x divide-y divide-slate-100 border-t border-slate-100 text-center text-xs sm:grid-cols-4 sm:divide-y-0 xl:grid-cols-2 xl:divide-y">
                    @if (! is_null($office['visitors_today']))<a href="{{ route('visitors.index') }}" class="py-2.5"><b class="block text-lg text-slate-900">{{ $office['visitors_today'] }}</b>Visitors today</a>@endif
                    @if (! is_null($office['petitions_open']))<a href="{{ route('petitions.index') }}" class="py-2.5"><b class="block text-lg text-slate-900">{{ $office['petitions_open'] }}</b>Open petitions</a>@endif
                    @if (! is_null($office['petitions_overdue']))<a href="{{ route('petitions.index', ['overdue' => 1]) }}" class="py-2.5"><b class="block text-lg {{ $office['petitions_overdue'] ? 'text-red-600' : 'text-slate-900' }}">{{ $office['petitions_overdue'] }}</b>Overdue petitions</a>@endif
                    @if (! is_null($office['mplads_overdue'] ?? null))<a href="{{ route('mplads.index', ['overdue' => 1, 'financial_year' => '']) }}" class="py-2.5"><b class="block text-lg {{ $office['mplads_overdue'] ? 'text-red-600' : 'text-slate-900' }}">{{ $office['mplads_overdue'] }}</b>MPLADS replies overdue</a>@endif
                    @if (! is_null($office['biodata_month'] ?? null))<a href="{{ route('biodata.index', ['from' => now()->startOfMonth()->toDateString()]) }}" class="py-2.5"><b class="block text-lg text-slate-900">{{ $office['biodata_month'] }}</b>Biodata this month</a>@endif
                </div>
            </div>
        @endif

        @if ($birthdays->isNotEmpty())
            <div class="card">
                <div class="card-h"><span>🎂 Today's greetings</span><a href="{{ route('greetings') }}" class="text-xs font-normal text-brand">All →</a></div>
                <ul class="divide-y divide-slate-100">
                    @foreach ($birthdays->take(6) as $b)
                        <li class="flex items-center justify-between gap-2 px-4 py-2">
                            <span class="min-w-0"><span class="block truncate text-sm font-medium">{{ $b['name'] }}</span><span class="block truncate text-xs text-slate-500">{{ collect([$b['designation'], $b['area']])->filter()->implode(' · ') }}</span></span>
                            @if ($b['whatsapp_url'])<a href="{{ $b['whatsapp_url'] }}" target="_blank" rel="noopener" class="btn-secondary btn-sm">WhatsApp</a>@endif
                        </li>
                    @endforeach
                </ul>
            </div>
        @endif

        @if ($myTasks->isNotEmpty())
            <div class="card">
                <div class="card-h"><span>My tasks</span><a href="{{ route('tasks.index') }}" class="text-xs font-normal text-brand">All →</a></div>
                <ul class="divide-y divide-slate-100">
                    @foreach ($myTasks as $t)
                        <li class="flex items-center justify-between gap-2 px-4 py-2 text-sm">
                            <span class="truncate">{{ $t->title }}</span>
                            <span class="text-xs whitespace-nowrap {{ $t->due_date?->isPast() ? 'text-red-600' : 'text-slate-500' }}">{{ fmt_date($t->due_date) }}</span>
                        </li>
                    @endforeach
                </ul>
            </div>
        @endif
    </div>
</div>
@endsection
