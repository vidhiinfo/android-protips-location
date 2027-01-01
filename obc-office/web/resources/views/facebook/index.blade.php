@extends('layouts.app', ['pageTitle' => 'Facebook updates'])
@section('content')
@php $pages = facebook_links(); @endphp
<div class="mb-4 flex flex-wrap items-center justify-between gap-3">
    <p class="text-sm text-slate-500">Latest posts and events from the office's Facebook pages · refreshes each time you open this page</p>
    @if (auth()->user()->isSuperAdmin())<a href="{{ route('settings.index', ['tab' => 'general']) }}#facebook" class="btn-secondary text-sm">Edit pages</a>@endif
</div>

@if (! $pages)
    <div class="card card-b text-sm text-slate-500">No Facebook pages added yet. A super admin can add them in Settings → General → Facebook.</div>
@else
    <div class="grid gap-6 md:grid-cols-2 2xl:grid-cols-3">
        @foreach ($pages as $p)
            <div class="card overflow-hidden">
                <div class="card-h">
                    <span class="flex min-w-0 items-center gap-2"><svg class="h-5 w-5 shrink-0" viewBox="0 0 24 24" fill="#1877f2" aria-hidden="true"><path d="M24 12.07C24 5.41 18.63 0 12 0S0 5.4 0 12.07C0 18.1 4.39 23.1 10.13 24v-8.44H7.08v-3.49h3.04V9.41c0-3.02 1.8-4.7 4.54-4.7 1.31 0 2.68.24 2.68.24v2.97h-1.5c-1.5 0-1.96.93-1.96 1.89v2.26h3.32l-.53 3.5h-2.8V24C19.62 23.1 24 18.1 24 12.07"/></svg><span class="truncate">{{ $p['name'] }}</span></span>
                    <a href="{{ $p['url'] }}" target="_blank" rel="noopener" class="shrink-0 text-xs font-normal text-brand">Open ↗</a>
                </div>
                @if (! ($p['embeddable'] ?? true))
                    <div class="flex items-start gap-3 p-4 text-sm" style="background:#fffbeb">
                        <span class="text-lg">⚠️</span>
                        <span class="text-slate-700"><b>Posts can't be shown for this link.</b> It is a Facebook share link, not the page's own address.
                            Open it, copy the address from the browser bar after the page opens (like <i>facebook.com/PageName</i>), and paste that in Settings → General → Facebook.
                            <a href="{{ $p['url'] }}" target="_blank" rel="noopener" class="mt-1 block font-medium text-brand">Open the link ↗</a></span>
                    </div>
                @else
                <iframe title="{{ $p['name'] }} on Facebook" loading="lazy" class="block w-full" style="height: 700px; border: 0"
                        src="https://www.facebook.com/plugins/page.php?{{ http_build_query(['href' => $p['url'], 'tabs' => 'timeline,events', 'width' => 500, 'height' => 700, 'small_header' => 'false', 'adapt_container_width' => 'true', 'hide_cover' => 'false', 'show_facepile' => 'false']) }}"
                        allow="encrypted-media; clipboard-write; web-share"></iframe>
                @endif
            </div>
        @endforeach
    </div>
    <p class="mt-4 text-xs text-slate-400">Facebook shows posts only for public Pages. Personal profiles and groups can't be shown here — use “Open”. Some browsers or ad-blockers hide Facebook boxes.</p>
@endif
@endsection
