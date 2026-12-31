<!DOCTYPE html>
<html lang="hi">
<head>
    <link rel="icon" href="{{ asset('favicon.ico') }}?v=2" sizes="any">
    <meta charset="utf-8">
    <title>{{ $c->letter_no ?: 'Letter' }} — {{ $c->subject }}</title>
    @vite(['resources/css/app.css'])
    <style>
        :root { --color-brand: {{ setting('theme_color', '#ea580c') }}; }
        @page { size: A4; margin: 14mm 16mm; }
        body { background: #f1f5f9; }
        .sheet { width: 210mm; min-height: 297mm; margin: 12px auto; background: #fff; padding: 14mm 16mm; box-shadow: 0 1px 4px rgba(0,0,0,.12); }
        @media print { body { background: #fff; } .sheet { margin: 0; padding: 0; width: auto; min-height: 0; box-shadow: none; } .no-print { display: none !important; } }
    </style>
</head>
@php $w = $c->work; $d = $c->department; @endphp
<body class="text-slate-900">
<div class="no-print mx-auto flex max-w-[210mm] items-center justify-between gap-2 px-2 pt-3">
    <a href="{{ route('mplads.show', $w) }}" class="text-sm text-slate-600 hover:text-brand">← Back to {{ $w->reference_no }}</a>
    <button onclick="window.print()" class="btn-primary">🖨 Print / Save as PDF</button>
</div>
<div class="sheet">
    {{-- Letterhead --}}
    <header class="flex items-center gap-4 border-b-4 border-brand pb-3">
        @if ($logo = branding_image_url('logo'))<img src="{{ $logo }}" alt="" class="h-16 w-16 object-contain">@endif
        <div class="flex-1">
            <div class="text-2xl font-bold">{{ setting('leader_name') }}</div>
            @foreach (leader_designations() as $line)<div class="text-sm font-medium text-slate-700">{{ $line }}</div>@endforeach
        </div>
        @if ($photo = branding_image_url('leader'))<img src="{{ $photo }}" alt="" class="h-20 w-16 rounded object-cover object-top">@endif
    </header>
    @if (filled(setting('letterhead_contact')))<div class="mt-1 text-right text-xs whitespace-pre-line text-slate-600">{{ setting('letterhead_contact') }}</div>@endif

    <div class="mt-6 flex justify-between text-sm">
        <div>पत्रांक / Ref. No.: <b>{{ $c->letter_no ?: '—' }}</b></div>
        <div>दिनांक / Date: <b>{{ $c->comm_date->format('d.m.Y') }}</b></div>
    </div>

    <div class="mt-6 text-sm leading-6">
        <div>सेवा में,</div>
        <div class="pl-8">
            @if ($d?->officer_name)<div>{{ $d->officer_name }}</div>@endif
            <div>{{ $d?->officer_designation ?: '' }}</div>
            <div>{{ $d?->name ?? '' }}</div>
            @if ($d?->address)<div class="whitespace-pre-line">{{ $d->address }}</div>@elseif ($w->district)<div>{{ $w->district->name }}{{ $w->state ? ', '.$w->state->name : '' }}</div>@endif
        </div>
    </div>

    <div class="mt-5 text-sm"><b>विषय:</b> {{ $c->subject }}</div>
    <div class="mt-1 text-xs text-slate-500">संदर्भ: {{ $w->reference_no }} · वित्तीय वर्ष {{ $w->financial_year }}</div>

    <div class="mt-5 text-[15px] leading-7 whitespace-pre-line">{{ $c->body }}</div>

    <div class="mt-16 ml-auto w-72 text-center text-sm">
        <div class="h-12"></div>
        <div class="font-bold">({{ setting('leader_name') }})</div>
        @foreach (leader_designations() as $line)<div>{{ $line }}</div>@endforeach
    </div>

    @if (filled(setting('letterhead_address')))
        <footer class="mt-16 border-t border-slate-300 pt-2 text-center text-xs whitespace-pre-line text-slate-600">{{ setting('letterhead_address') }}</footer>
    @endif
</div>
</body>
</html>
