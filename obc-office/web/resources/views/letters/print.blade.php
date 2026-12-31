{{--
  Generic letter on the leader's letterhead.
  Vars: $letterNo, $date (Carbon), $department (GovDepartment|null), $toLines (array, optional — overrides department),
        $fallbackAddress, $subject, $refLine, $body, $backUrl, $backLabel, $extraHtml (optional, e.g. a passenger table)
--}}
<!DOCTYPE html>
<html lang="hi">
<head>
    <link rel="icon" href="{{ asset('favicon.ico') }}?v=2" sizes="any">
    <meta charset="utf-8">
    <title>{{ $letterNo ?: 'Letter' }} — {{ $subject }}</title>
    @vite(['resources/css/app.css'])
    <style>
        :root { --color-brand: {{ setting('theme_color', '#ea580c') }}; }
        @page { size: A4; margin: 14mm 16mm; }
        body { background: #f1f5f9; }
        .sheet { width: 210mm; min-height: 297mm; margin: 12px auto; background: #fff; padding: 14mm 16mm; box-shadow: 0 1px 4px rgba(0,0,0,.12); }
        .sheet table { border-collapse: collapse; width: 100%; } .sheet td, .sheet th { border: 1px solid #94a3b8; padding: 4px 8px; text-align: left; font-size: 13px; }
        @media print { body { background: #fff; } .sheet { margin: 0; padding: 0; width: auto; min-height: 0; box-shadow: none; } .no-print { display: none !important; } }
    </style>
</head>
<body class="text-slate-900">
<div class="no-print mx-auto flex max-w-[210mm] items-center justify-between gap-2 px-2 pt-3">
    <a href="{{ $backUrl }}" class="text-sm text-slate-600 hover:text-brand">← Back to {{ $backLabel }}</a>
    <button onclick="window.print()" class="btn-primary">🖨 Print / Save as PDF</button>
</div>
<div class="sheet">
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
        <div>पत्रांक / Ref. No.: <b>{{ $letterNo ?: '—' }}</b></div>
        <div>दिनांक / Date: <b>{{ $date->format('d.m.Y') }}</b></div>
    </div>

    <div class="mt-6 text-sm leading-6">
        <div>सेवा में,</div>
        <div class="pl-8">
            @if (! empty($toLines))
                @foreach ($toLines as $l)<div class="whitespace-pre-line">{{ $l }}</div>@endforeach
            @else
                @if ($department?->officer_name)<div>{{ $department->officer_name }}</div>@endif
                <div>{{ $department?->officer_designation }}</div>
                <div>{{ $department?->name }}</div>
                @if ($department?->address)<div class="whitespace-pre-line">{{ $department->address }}</div>@elseif (! empty($fallbackAddress))<div>{{ $fallbackAddress }}</div>@endif
            @endif
        </div>
    </div>

    <div class="mt-5 text-sm"><b>विषय:</b> {{ $subject }}</div>
    @if (! empty($refLine))<div class="mt-1 text-xs text-slate-500">{{ $refLine }}</div>@endif

    <div class="mt-5 text-[15px] leading-7 whitespace-pre-line">{{ $body }}</div>
    @if (! empty($extraHtml))<div class="mt-4">{!! $extraHtml !!}</div>@endif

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
