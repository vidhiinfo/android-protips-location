<!DOCTYPE html>
<html lang="hi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <meta name="theme-color" content="#f57c00">
    <title>Sign in · {{ setting('org_name') }}</title>
    <link rel="icon" href="{{ asset('favicon.ico') }}?v=2" sizes="any">
    <link rel="icon" type="image/png" href="{{ asset('images/icon-192.png') }}?v=2">
    <link rel="apple-touch-icon" href="{{ asset('apple-touch-icon.png') }}?v=2">
    @vite(['resources/css/app.css'])
    <style>
        :root { --color-brand: {{ setting('theme_color', '#ea580c') }}; --bhagwa: #ff9933; --bhagwa-deep: #e65100; --kesar: #ffb347; --hara: #138808; }
        .bhagwa-bg { background: radial-gradient(120% 90% at 20% 10%, #ffb347 0%, #ff9933 30%, #f57c00 60%, #d84315 100%); }
        .bhagwa-text { background: linear-gradient(90deg, #e65100, #ff9933, #e65100); background-size: 200% auto; -webkit-background-clip: text; background-clip: text; color: transparent; animation: shimmer 6s linear infinite; }
        .dots { background-image: radial-gradient(rgba(255,255,255,.16) 1px, transparent 1px); background-size: 22px 22px; }

        @keyframes rise { from { opacity: 0; transform: translateY(16px); } to { opacity: 1; transform: none; } }
        .rise { animation: rise .7s cubic-bezier(.2,.7,.2,1) both; }
        .rise-2 { animation-delay: .15s; } .rise-3 { animation-delay: .3s; } .rise-4 { animation-delay: .45s; }

        @keyframes spin { to { transform: rotate(360deg); } }
        .chakra { animation: spin 60s linear infinite; }
        .chakra-rev { animation: spin 90s linear infinite reverse; }
        .ring-spin { animation: spin 20s linear infinite; }

        @keyframes halo { 0%, 100% { opacity: .55; transform: scale(1); } 50% { opacity: .9; transform: scale(1.04); } }
        .halo { animation: halo 4s ease-in-out infinite; }

        @keyframes float-up { 0% { transform: translateY(0) scale(1); opacity: 0; } 10% { opacity: .9; } 100% { transform: translateY(-110vh) scale(.6); opacity: 0; } }
        .ember { position: absolute; bottom: -12px; border-radius: 9999px; background: radial-gradient(circle, #fff7d6 0%, #ffd27a 40%, rgba(255,210,122,0) 70%); animation: float-up linear infinite; }

        @keyframes shimmer { to { background-position: 200% center; } }
        @keyframes sheen { 0% { transform: translateX(-120%) skewX(-20deg); } 60%, 100% { transform: translateX(260%) skewX(-20deg); } }
        .btn-sheen { position: relative; overflow: hidden; }
        .btn-sheen::after { content: ""; position: absolute; inset: 0; width: 35%; background: linear-gradient(90deg, transparent, rgba(255,255,255,.45), transparent); animation: sheen 3.2s ease-in-out infinite; }

        @keyframes wave { 0%, 100% { d: path("M0 18 Q 50 6 100 18 T 200 18 T 300 18 T 400 18 V40 H0Z"); } 50% { d: path("M0 18 Q 50 30 100 18 T 200 18 T 300 18 T 400 18 V40 H0Z"); } }
        .wave { animation: wave 6s ease-in-out infinite; }

        @keyframes bloom { 0% { transform: scale(.6) rotate(-8deg); opacity: 0; } 100% { transform: none; opacity: 1; } }
        .lotus { transform-origin: 50% 90%; animation: bloom 1.4s cubic-bezier(.2,.7,.2,1) .3s both; }

        .slide { transition: opacity .7s ease, transform .7s ease; }
        .slide[hidden] { display: block; opacity: 0; transform: translateY(8px); pointer-events: none; position: absolute; inset: 0; padding: 1rem 1.25rem; }

        @media (prefers-reduced-motion: reduce) {
            .rise, .chakra, .chakra-rev, .ring-spin, .halo, .ember, .bhagwa-text, .btn-sheen::after, .wave, .lotus { animation: none !important; }
            .ember { display: none; }
        }
    </style>
</head>
@php
    $showLeader = setting('leader_on_login') && filled(setting('leader_name'));
    $leaderPhoto = branding_image_url('leader');
    $background = branding_image_url('login-bg');
    $logo = branding_image_url('logo');
    $appLink = setting('app_public') && setting('app_apk_path') ? route('app.public') : null;
    $initial = mb_substr(trim(str_replace(['श्री', 'Shri', 'Shri.'], '', (string) setting('leader_name'))), 0, 1);

    $highlights = collect(login_highlights());
    $embers = collect(range(1, 18))->map(fn ($i) => [
        'left' => ($i * 37) % 100, 'size' => 4 + ($i * 7) % 9, 'dur' => 9 + ($i * 5) % 11, 'delay' => -(($i * 3) % 14),
    ]);
@endphp
<body class="min-h-screen bg-white text-slate-800 antialiased">
<div class="grid min-h-screen lg:grid-cols-[1.15fr_1fr]">

    {{-- ===== Left / top: leader & organisation ===== --}}
    <section class="bhagwa-bg relative isolate flex flex-col overflow-hidden text-white">
        @if ($background)
            <img src="{{ $background }}" alt="" class="absolute inset-0 -z-20 h-full w-full object-cover opacity-35 mix-blend-multiply">
        @endif
        <div class="dots absolute inset-0 -z-10 opacity-60"></div>
        <div class="absolute -top-40 -right-40 -z-10 h-[30rem] w-[30rem] rounded-full bg-yellow-200/25 blur-3xl"></div>
        <div class="absolute -bottom-48 -left-32 -z-10 h-[32rem] w-[32rem] rounded-full bg-red-900/25 blur-3xl"></div>

        {{-- rising embers (diya glow) --}}
        <div class="pointer-events-none absolute inset-0 -z-10 overflow-hidden" aria-hidden="true">
            @foreach ($embers as $e)
                <span class="ember" style="left: {{ $e['left'] }}%; width: {{ $e['size'] }}px; height: {{ $e['size'] }}px; animation-duration: {{ $e['dur'] }}s; animation-delay: {{ $e['delay'] }}s"></span>
            @endforeach
        </div>

        {{-- top bar --}}
        <header class="rise flex items-center gap-4 px-6 pt-6 sm:px-10 sm:pt-8">
            @if ($logo)
                <img src="{{ $logo }}" alt="" style="width: 4rem; height: 4rem" class="h-16 w-16 rounded-full bg-white object-contain p-1 shadow-lg ring-2 ring-white/60">
            @else
                <span class="flex h-12 w-12 items-center justify-center rounded-full bg-white/20 text-lg font-bold ring-1 ring-white/40">{{ mb_substr(setting('org_short_name') ?: setting('org_name'), 0, 1) }}</span>
            @endif
            <div class="leading-tight">
                <div class="font-bold tracking-wide" style="font-size: clamp(1.15rem, 2.2vw, 1.5rem); line-height: 1.25">{{ setting('org_name') }}</div>
                <div class="text-white/85" style="font-size: clamp(.9rem, 1.6vw, 1.125rem); line-height: 1.4">सामाजिक न्याय · सम्मान · सहभागिता</div>
            </div>
        </header>

        {{-- leader --}}
        <div class="flex flex-1 flex-col items-center justify-center px-6 py-8 text-center sm:px-10 lg:py-4">
            @if ($showLeader)
                <div class="rise relative">
                    {{-- turning chakra behind the photo --}}
                    <svg class="chakra pointer-events-none absolute top-1/2 left-1/2 -z-10 h-[160%] w-[160%] -translate-x-1/2 -translate-y-1/2 text-white/25" viewBox="0 0 200 200" aria-hidden="true">
                        <circle cx="100" cy="100" r="96" fill="none" stroke="currentColor" stroke-width="1.5"/>
                        <circle cx="100" cy="100" r="80" fill="none" stroke="currentColor" stroke-width="1" stroke-dasharray="2 5"/>
                        @for ($i = 0; $i < 24; $i++)
                            <line x1="100" y1="100" x2="{{ 100 + 96 * cos(deg2rad($i * 15)) }}" y2="{{ 100 + 96 * sin(deg2rad($i * 15)) }}" stroke="currentColor" stroke-width=".8"/>
                        @endfor
                    </svg>
                    <svg class="chakra-rev pointer-events-none absolute top-1/2 left-1/2 -z-10 h-[132%] w-[132%] -translate-x-1/2 -translate-y-1/2 text-yellow-100/20" viewBox="0 0 200 200" aria-hidden="true">
                        @for ($i = 0; $i < 12; $i++)
                            <ellipse cx="100" cy="30" rx="9" ry="28" fill="currentColor" transform="rotate({{ $i * 30 }} 100 100)"/>
                        @endfor
                    </svg>
                    <div class="halo absolute -inset-5 rounded-full bg-yellow-100/45 blur-xl"></div>
                    {{-- golden ring --}}
                    <div class="ring-spin absolute -inset-2 rounded-full" style="background: conic-gradient(from 0deg, #fff3c4, #ffd166, #e65100, #ffd166, #fff3c4, #ffd166, #e65100, #ffd166, #fff3c4)"></div>
                    <div class="relative overflow-hidden rounded-full {{ $leaderPhoto ? 'bg-white' : 'bg-gradient-to-b from-orange-300 to-orange-500' }} shadow-2xl shadow-red-950/30 ring-4 ring-white" style="width: clamp(8.5rem, 24vh, 13rem); height: clamp(8.5rem, 24vh, 13rem); border-radius: 9999px; overflow: hidden">
                        @if ($leaderPhoto)
                            <img src="{{ $leaderPhoto }}" alt="{{ setting('leader_name') }}" class="h-full w-full object-contain"
                                 style="object-position: 50% {{ (int) setting('leader_photo_y', 100) }}%; transform: scale({{ (int) setting('leader_photo_zoom', 100) / 100 }}); transform-origin: 50% {{ (int) setting('leader_photo_y', 100) }}%; padding-top: 7%">
                        @else
                            <div class="flex h-full items-center justify-center text-7xl font-bold text-white/90">{{ $initial }}</div>
                        @endif
                    </div>
                </div>
                <h1 class="rise rise-2 mt-8 text-3xl font-extrabold leading-tight drop-shadow-[0_2px_8px_rgba(120,30,0,.45)] sm:text-4xl lg:mt-7 xl:text-5xl">{{ setting('leader_name') }}</h1>
                <div class="rise rise-2 mt-3 flex flex-col items-center gap-2">
                    @foreach (leader_designations() as $line)
                        <span class="rounded-full bg-white/15 font-semibold ring-1 ring-white/30 backdrop-blur-sm" style="font-size: clamp(1.05rem, 1.6vw, 1.45rem); line-height: 1.35; padding: .35em 1em">{{ $line }}</span>
                    @endforeach
                </div>
                @if (filled(setting('login_tagline')))
                    <p class="rise rise-3 mt-5 max-w-xl text-lg font-semibold text-white/95 italic sm:text-xl">“{{ setting('login_tagline') }}”</p>
                @endif
            @else
                <div class="rise flex h-28 w-28 items-center justify-center rounded-full bg-white/15 ring-4 ring-white/70">
                    @if ($logo)<img src="{{ $logo }}" alt="" class="h-20 w-20 object-contain">@else<span class="text-5xl font-bold">{{ mb_substr(setting('org_short_name') ?: setting('org_name'), 0, 1) }}</span>@endif
                </div>
                <h1 class="rise rise-2 mt-6 text-3xl font-extrabold sm:text-4xl">{{ setting('org_name') }}</h1>
            @endif

            {{-- OBC highlights carousel --}}
            <div class="rise rise-4 mt-7 w-full max-w-2xl">
                <div class="relative min-h-[5.5rem] rounded-2xl bg-black/15 px-5 py-4 text-left ring-1 ring-white/25 backdrop-blur-md" id="highlights" aria-live="polite">
                    @foreach ($highlights as $i => [$title, $detail])
                        <div class="slide" @if ($i) hidden @endif>
                            <div class="flex items-start gap-3">
                                <span class="mt-0.5 flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-white text-[#e65100] shadow">
                                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="currentColor"><path d="M12 2l2.6 6.3 6.8.6-5.2 4.5 1.6 6.6L12 16.6 6.2 20l1.6-6.6L2.6 8.9l6.8-.6z"/></svg>
                                </span>
                                <div>
                                    <div class="font-bold" style="font-size: 1.35rem; line-height: 1.35">{{ $title }}</div>
                                    @if ($detail)<div class="text-white/90" style="font-size: 1.2rem; line-height: 1.45">{{ $detail }}</div>@endif
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>
                @if ($highlights->count() > 1)
                    <div class="mt-3 flex justify-center gap-1.5" id="highlight-dots">
                        @foreach ($highlights as $i => $h)
                            <button type="button" data-i="{{ $i }}" aria-label="Highlight {{ $i + 1 }}" class="h-1.5 rounded-full bg-white transition-all {{ $i ? 'w-1.5 opacity-50' : 'w-6' }}"></button>
                        @endforeach
                    </div>
                @endif
            </div>
        </div>

        {{-- waving tricolour strip --}}
        <svg class="h-6 w-full" viewBox="0 0 400 40" preserveAspectRatio="none" aria-hidden="true">
            <path class="wave" fill="rgba(255,255,255,.18)" d="M0 18 Q 50 6 100 18 T 200 18 T 300 18 T 400 18 V40 H0Z"/>
        </svg>
        <footer class="hidden bg-white/10 px-10 py-3 text-xs text-white/80 lg:flex lg:justify-between">
            <span>© {{ date('Y') }} {{ setting('org_name') }}</span>
            <span>एक भारत · श्रेष्ठ भारत</span>
        </footer>
    </section>

    {{-- ===== Right / bottom: sign in ===== --}}
    <section class="relative flex items-center justify-center overflow-hidden bg-gradient-to-b from-orange-50 via-white to-white px-6 py-10 sm:px-12">
        <div class="absolute inset-x-0 top-0 h-1.5 bg-gradient-to-r from-[#ff9933] via-[#f57c00] to-[#d84315]"></div>
        {{-- lotus watermark --}}
        <svg class="lotus pointer-events-none absolute -right-16 -bottom-10 h-80 w-80 text-orange-200/50" viewBox="0 0 120 100" aria-hidden="true">
            <g fill="currentColor">
                <path d="M60 88C52 70 52 44 60 18c8 26 8 52 0 70z"/>
                <path d="M60 88C46 76 36 56 34 34c16 12 26 32 26 54z"/>
                <path d="M60 88C74 76 84 56 86 34 70 46 60 66 60 88z"/>
                <path d="M60 88C40 84 22 72 12 56c20 0 38 12 48 32z"/>
                <path d="M60 88c20-4 38-16 48-32-20 0-38 12-48 32z"/>
                <rect x="20" y="90" width="80" height="4" rx="2"/>
            </g>
        </svg>

        <div class="relative w-full max-w-md">
            <div class="rise">
                <p class="inline-flex items-center gap-2 rounded-full bg-orange-100 px-3 py-1 text-xs font-bold tracking-wider text-[#e65100] uppercase">
                    <span class="h-1.5 w-1.5 animate-pulse rounded-full bg-[#e65100]"></span> Office Portal
                </p>
                <h2 class="bhagwa-text mt-3 text-4xl font-extrabold">स्वागत है 🙏</h2>
                <p class="mt-1 text-slate-500">Welcome — please sign in with your office account.</p>
            </div>

            @if (session('error'))
                <div class="mt-6 rounded-xl bg-amber-50 px-4 py-3 text-sm text-amber-900 ring-1 ring-amber-200">{{ session('error') }}</div>
            @endif
            <form method="POST" action="{{ url('/login') }}" class="rise rise-2 mt-8 space-y-5">
                @csrf
                <div>
                    <label class="mb-1.5 block text-sm font-medium text-slate-700" for="username">Username or email</label>
                    <div class="relative">
                        <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3.5 text-orange-400">
                            <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M20 21a8 8 0 0 0-16 0"/><circle cx="12" cy="7" r="4"/></svg>
                        </span>
                        <input id="username" name="username" value="{{ old('username') }}" required autofocus autocomplete="username"
                               class="block w-full rounded-xl border-0 bg-white py-3 pr-4 pl-11 text-base text-slate-900 shadow-sm ring-1 ring-orange-200 transition placeholder:text-slate-400 focus:ring-2 focus:ring-[#f57c00] focus:outline-none @error('username') ring-red-400 @enderror"
                               placeholder="e.g. obcadmin">
                    </div>
                    @error('username')<p class="mt-1.5 text-sm text-red-600">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="mb-1.5 block text-sm font-medium text-slate-700" for="password">Password</label>
                    <div class="relative">
                        <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3.5 text-orange-400">
                            <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/></svg>
                        </span>
                        <input id="password" type="password" name="password" required autocomplete="current-password"
                               class="block w-full rounded-xl border-0 bg-white py-3 pr-12 pl-11 text-base text-slate-900 shadow-sm ring-1 ring-orange-200 transition focus:ring-2 focus:ring-[#f57c00] focus:outline-none">
                        <button type="button" id="toggle-pw" class="absolute inset-y-0 right-0 flex items-center px-3.5 text-slate-400 hover:text-[#e65100]" aria-label="Show password">
                            <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></svg>
                        </button>
                    </div>
                </div>
                <label class="flex items-center gap-2 text-sm text-slate-600"><input type="checkbox" name="remember" class="h-4 w-4 rounded border-slate-300 accent-[#f57c00]"> Keep me signed in</label>
                <button class="btn-sheen w-full rounded-xl bg-gradient-to-r from-[#ff9933] via-[#f57c00] to-[#e65100] py-3.5 text-base font-bold text-white shadow-lg shadow-orange-600/30 transition hover:-translate-y-0.5 hover:shadow-xl hover:shadow-orange-600/40 focus:ring-2 focus:ring-[#f57c00] focus:ring-offset-2 focus:outline-none active:translate-y-0">
                    Sign in · प्रवेश करें
                </button>
            </form>

            @php $fbLinks = setting('facebook_on_login', true) ? facebook_links() : []; @endphp
            @if ($fbLinks)
                <section class="rise rise-3 mt-8" aria-labelledby="fb-title">
                    <h2 id="fb-title" class="mb-3 flex items-center gap-2 text-sm font-semibold text-slate-700">
                        <span class="h-px flex-1 bg-gradient-to-r from-transparent to-orange-200"></span>
                        {{ setting('facebook_section_title') ?: 'हमसे जुड़ें · Follow us on Facebook' }}
                        <span class="h-px flex-1 bg-gradient-to-l from-transparent to-orange-200"></span>
                    </h2>
                    <div class="grid gap-2 {{ count($fbLinks) > 1 ? 'sm:grid-cols-2' : '' }}">
                        @foreach ($fbLinks as $l)
                            <a href="{{ $l['url'] }}" target="_blank" rel="noopener"
                               class="group flex items-center gap-3 rounded-xl border border-slate-200 bg-white/90 px-3 py-2.5 shadow-sm transition hover:-translate-y-0.5 hover:border-[#1877f2] hover:shadow-md">
                                <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full text-white" style="background:#1877f2"><span class="block h-5 w-5"><svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M24 12.07C24 5.41 18.63 0 12 0S0 5.4 0 12.07C0 18.1 4.39 23.1 10.13 24v-8.44H7.08v-3.49h3.04V9.41c0-3.02 1.8-4.7 4.54-4.7 1.31 0 2.68.24 2.68.24v2.97h-1.5c-1.5 0-1.96.93-1.96 1.89v2.26h3.32l-.53 3.5h-2.8V24C19.62 23.1 24 18.1 24 12.07"/></svg></span></span>
                                <span class="min-w-0 flex-1">
                                    <span class="block text-sm leading-snug font-semibold text-slate-900">{{ $l['name'] }}</span>
                                    <span class="block truncate text-xs text-slate-500">{{ $l['handle'] }}</span>
                                </span>
                                <span class="text-xs font-medium transition group-hover:translate-x-0.5" style="color:#1877f2">↗</span>
                            </a>
                        @endforeach
                    </div>
                </section>
            @endif

            @if ($appLink)
                <a href="{{ $appLink }}" class="rise rise-3 group mt-8 flex items-center gap-4 rounded-2xl border border-orange-100 bg-white/90 p-4 shadow-sm backdrop-blur transition hover:-translate-y-0.5 hover:border-[#f57c00] hover:shadow-md">
                    <span class="flex h-12 w-12 shrink-0 items-center justify-center rounded-xl bg-gradient-to-br from-[#ff9933] to-[#e65100] text-white shadow">
                        <svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="6" y="2" width="12" height="20" rx="2.5"/><path d="M11 18h2"/></svg>
                    </span>
                    <span class="min-w-0 flex-1">
                        <span class="block font-semibold text-slate-900">Get the mobile app</span>
                        <span class="block text-sm text-slate-500">Install on your Android phone{{ setting('app_version') ? ' · v'.setting('app_version') : '' }}</span>
                    </span>
                    <span class="text-[#f57c00] transition group-hover:translate-x-1">→</span>
                </a>
            @endif

            <p class="mt-10 text-center text-xs text-slate-400">{{ setting('footer_text') }}</p>
        </div>
    </section>
</div>
<script>
    // Page left open longer than the session lasts: reload it before sign-in so the form is fresh.
    (() => {
        const opened = Date.now(), maxAge = {{ max(5, (int) config('session.lifetime') - 5) }} * 60000;
        document.querySelector('form[action$="/login"]')?.addEventListener('submit', (e) => {
            if (Date.now() - opened > maxAge) { e.preventDefault(); sessionStorage.setItem('obc-user', document.getElementById('username').value); location.reload(); }
        });
        const u = sessionStorage.getItem('obc-user'); if (u) { document.getElementById('username').value = u; sessionStorage.removeItem('obc-user'); document.getElementById('password').focus(); }
    })();
    document.getElementById('toggle-pw')?.addEventListener('click', () => {
        const pw = document.getElementById('password');
        pw.type = pw.type === 'password' ? 'text' : 'password';
    });
    (() => {
        const slides = [...document.querySelectorAll('#highlights .slide')];
        const dots = [...document.querySelectorAll('#highlight-dots button')];
        if (slides.length < 2) return;
        let i = 0, timer;
        const show = (n) => {
            i = (n + slides.length) % slides.length;
            slides.forEach((s, k) => { s.hidden = k !== i; });
            dots.forEach((d, k) => { d.classList.toggle('w-6', k === i); d.classList.toggle('w-1.5', k !== i); d.classList.toggle('opacity-50', k !== i); });
        };
        const start = () => { clearInterval(timer); timer = setInterval(() => show(i + 1), 4500); };
        dots.forEach((d) => d.addEventListener('click', () => { show(+d.dataset.i); start(); }));
        if (! matchMedia('(prefers-reduced-motion: reduce)').matches) start();
    })();
</script>
</body>
</html>
