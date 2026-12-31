<!DOCTYPE html>
<html lang="hi"><head><meta charset="utf-8"><title>{{ $subject }}</title></head>
<body style="margin:0;background:#f1f5f9;font-family:'Noto Sans Devanagari','Mangal',Arial,sans-serif;color:#0f172a">
<div style="max-width:720px;margin:16px auto;background:#fff;padding:28px 32px;border-top:6px solid {{ setting('theme_color', '#ea580c') }}">
    <div style="font-size:22px;font-weight:700">{{ setting('leader_name') }}</div>
    @foreach (leader_designations() as $line)<div style="font-size:13px;color:#334155">{{ $line }}</div>@endforeach
    @if (filled(setting('letterhead_contact')))<div style="font-size:12px;color:#64748b;white-space:pre-line;margin-top:4px">{{ setting('letterhead_contact') }}</div>@endif
    <hr style="border:0;border-top:2px solid {{ setting('theme_color', '#ea580c') }};margin:12px 0 18px">
    <table style="width:100%;font-size:14px"><tr><td>पत्रांक / Ref. No.: <b>{{ $letterNo ?: '—' }}</b></td><td style="text-align:right">दिनांक / Date: <b>{{ $date->format('d.m.Y') }}</b></td></tr></table>
    <div style="margin-top:18px;font-size:14px;line-height:1.6">सेवा में,<div style="padding-left:28px">
        @if (! empty($toLines))@foreach ($toLines as $l)<div>{{ $l }}</div>@endforeach
        @else<div>{{ $department?->officer_designation }}</div><div>{{ $department?->name }}</div>@endif
    </div></div>
    <p style="font-size:14px;margin-top:16px"><b>विषय:</b> {{ $subject }}</p>
    @if (! empty($refLine))<p style="font-size:12px;color:#64748b;margin-top:-8px">{{ $refLine }}</p>@endif
    <div style="font-size:15px;line-height:1.8;white-space:pre-line;margin-top:14px">{{ $body }}</div>
    @if (! empty($extraHtml))<div style="margin-top:14px;font-size:13px">{!! str_replace(['<th>', '<td>', '<td colspan'], ['<th style="border:1px solid #94a3b8;padding:4px 8px;text-align:left;background:#f8fafc">', '<td style="border:1px solid #94a3b8;padding:4px 8px">', '<td style="border:1px solid #94a3b8;padding:4px 8px" colspan'], $extraHtml) !!}</div>@endif
    <div style="margin-top:36px;text-align:right;font-size:14px"><b>({{ setting('leader_name') }})</b>@foreach (leader_designations() as $line)<div>{{ $line }}</div>@endforeach</div>
    @if (filled(setting('letterhead_address')))<div style="margin-top:28px;border-top:1px solid #cbd5e1;padding-top:8px;text-align:center;font-size:12px;color:#64748b;white-space:pre-line">{{ setting('letterhead_address') }}</div>@endif
</div>
</body></html>
