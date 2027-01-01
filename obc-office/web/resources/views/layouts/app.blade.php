<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ isset($pageTitle) ? $pageTitle.' · ' : '' }}{{ setting('org_short_name') ?: setting('org_name') }}</title>
    <link rel="icon" href="{{ asset('favicon.ico') }}?v=2" sizes="any">
    <link rel="icon" type="image/png" href="{{ asset('images/icon-192.png') }}?v=2">
    <link rel="apple-touch-icon" href="{{ asset('apple-touch-icon.png') }}?v=2">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <style>:root { --color-brand: {{ setting('theme_color', '#ea580c') }}; }</style>
</head>
<body class="min-h-screen bg-slate-100 text-slate-800 antialiased" data-voice-lang="{{ setting('voice_language', 'hi-IN') }}">
@php
    $user = auth()->user();
    $navGroups = collect(config('office.modules'))
        ->filter(fn ($m, $key) => ($m['nav'] ?? true) && $user->canView($key))
        ->groupBy('group', true);
@endphp

<aside id="sidebar" class="no-print fixed inset-y-0 left-0 z-40 flex w-64 -translate-x-full flex-col bg-slate-900 transition lg:translate-x-0">
    <a href="{{ route('dashboard') }}" class="flex items-center gap-3 border-b border-white/10 px-4 py-4">
        @if (branding_image_url('logo'))
            <img src="{{ branding_image_url('logo') }}" alt="" class="h-10 w-10 rounded-full bg-white object-contain">
        @else
            <span class="flex h-10 w-10 items-center justify-center rounded-full bg-brand text-lg font-bold text-white">{{ mb_substr(setting('org_short_name') ?: setting('org_name'), 0, 1) }}</span>
        @endif
        <span class="min-w-0">
            <span class="block truncate text-sm font-semibold text-white">{{ setting('org_short_name') ?: setting('org_name') }}</span>
            <span class="block truncate text-xs text-slate-400">{{ setting('president_name') }}</span>
        </span>
    </a>
    <nav class="flex-1 space-y-4 overflow-y-auto px-3 py-4">
        @foreach ($navGroups as $group => $modules)
            <div>
                <div class="px-3 pb-1 text-[11px] font-semibold tracking-wider text-slate-500 uppercase">{{ $group }}</div>
                @foreach ($modules as $key => $m)
                    @php $base = \Illuminate\Support\Str::beforeLast($m['route'], '.'); @endphp
                    <a href="{{ route($m['route']) }}"
                       class="nav-link {{ request()->routeIs($m['route']) || (str_contains($m['route'], '.') && request()->routeIs($base.'.*')) ? 'active' : '' }}">
                        <span class="w-5 text-center">{{ $m['icon'] }}</span> {{ $m['label'] }}
                    </a>
                @endforeach
                @if ($loop->first && facebook_links())
                    <a href="{{ route('facebook.index') }}" class="nav-link {{ request()->routeIs('facebook.*') ? 'active' : '' }}">
                        <span class="w-5 text-center"><svg class="inline h-4 w-4" viewBox="0 0 24 24" fill="#1877f2" aria-hidden="true"><path d="M24 12.07C24 5.41 18.63 0 12 0S0 5.4 0 12.07C0 18.1 4.39 23.1 10.13 24v-8.44H7.08v-3.49h3.04V9.41c0-3.02 1.8-4.7 4.54-4.7 1.31 0 2.68.24 2.68.24v2.97h-1.5c-1.5 0-1.96.93-1.96 1.89v2.26h3.32l-.53 3.5h-2.8V24C19.62 23.1 24 18.1 24 12.07"/></svg></span> Facebook updates
                    </a>
                @endif
            </div>
        @endforeach
    </nav>
</aside>

<div class="lg:pl-64">
    <header class="no-print sticky top-0 z-30 flex items-center gap-3 border-b border-slate-200 bg-white/90 px-4 py-3 backdrop-blur">
        <button id="nav-toggle" class="rounded-md p-1.5 ring-1 ring-slate-300 lg:hidden" aria-label="Menu">☰</button>
        <h1 class="min-w-0 flex-1 truncate text-lg font-semibold text-slate-900">{{ $pageTitle ?? '' }}</h1>
        @yield('actions')

        {{-- Account menu (top right) --}}
        @php
            $parts = preg_split('/\s+/', trim($user->name));
            $userInitials = mb_strtoupper(mb_substr($parts[0] ?? '', 0, 1).(count($parts) > 1 ? mb_substr(end($parts), 0, 1) : ''));
        @endphp
        <details class="relative shrink-0" data-menu>
            <summary class="flex cursor-pointer list-none items-center gap-2.5 rounded-full py-1 pr-2 pl-1 ring-1 ring-transparent hover:bg-slate-100 hover:ring-slate-200 [&::-webkit-details-marker]:hidden" aria-label="Account menu">
                <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-brand text-sm font-semibold text-white">{{ $userInitials }}</span>
                <span class="hidden min-w-0 text-left leading-tight md:block">
                    <span class="block max-w-48 truncate text-sm font-semibold text-slate-900">{{ $user->name }}</span>
                    <span class="block max-w-60 truncate text-xs text-slate-500">{{ $user->roleLabel() }} · {{ $user->jurisdictionLabel() }}</span>
                </span>
                <svg class="hidden h-4 w-4 text-slate-400 md:block" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M5.23 7.21a.75.75 0 011.06.02L10 11.06l3.71-3.83a.75.75 0 111.08 1.04l-4.25 4.39a.75.75 0 01-1.08 0L5.21 8.27a.75.75 0 01.02-1.06z" clip-rule="evenodd"/></svg>
            </summary>
            <div class="absolute right-0 z-50 mt-2 w-72 overflow-hidden rounded-xl bg-white shadow-lg ring-1 ring-slate-200">
                <div class="flex items-center gap-3 border-b border-slate-100 px-4 py-3">
                    <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-full bg-brand text-base font-semibold text-white">{{ $userInitials }}</span>
                    <span class="min-w-0">
                        <span class="block truncate font-semibold text-slate-900">{{ $user->name }}</span>
                        <span class="block truncate text-xs text-slate-500">{{ $user->roleLabel() }}</span>
                        <span class="block truncate text-xs text-slate-500">📍 {{ $user->jurisdictionLabel() }} · &#64;{{ $user->username }}</span>
                    </span>
                </div>
                <div class="p-1.5">
                    @if ($user->canManage('users'))
                        <a href="{{ route('users.edit', $user) }}" class="flex items-center gap-2 rounded-lg px-3 py-2 text-sm text-slate-700 hover:bg-slate-50">🔑 Change my password</a>
                    @endif
                    @if ($user->canView('mobile_app'))
                        <a href="{{ route('mobile-app.index') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 text-sm text-slate-700 hover:bg-slate-50">📱 Mobile app</a>
                    @endif
                    <form method="POST" action="{{ route('logout') }}">@csrf
                        <button class="flex w-full items-center gap-2 rounded-lg px-3 py-2 text-left text-sm font-medium text-red-600 hover:bg-red-50">↪ Sign out</button>
                    </form>
                </div>
            </div>
        </details>
    </header>

    <main class="mx-auto max-w-7xl p-4 sm:p-6">
        @if (session('ok'))
            <div class="no-print mb-4 rounded-lg bg-green-50 px-4 py-3 text-sm text-green-800 ring-1 ring-green-200">{{ session('ok') }}</div>
        @endif
        @if (session('error'))
            <div class="no-print mb-4 rounded-lg bg-amber-50 px-4 py-3 text-sm text-amber-900 ring-1 ring-amber-200">{{ session('error') }}</div>
        @endif
        @if ($errors->any() && ! ($hideErrorSummary ?? false))
            <div class="no-print mb-4 rounded-lg bg-red-50 px-4 py-3 text-sm text-red-800 ring-1 ring-red-200">
                <div class="font-medium">Please check the form:</div>
                <ul class="mt-1 list-inside list-disc">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
            </div>
        @endif
        @yield('content')
    </main>
    <footer class="no-print px-6 pb-6 text-center text-xs text-slate-400">{{ setting('footer_text') }}</footer>
</div>
@stack('scripts')
</body>
</html>
