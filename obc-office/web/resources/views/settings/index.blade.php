@extends('layouts.app', ['pageTitle' => 'Settings'])

@section('content')
@php
    $tabs = ['general' => 'General & branding', 'lists' => 'Dropdown lists', 'fields' => 'Custom fields', 'access' => 'Roles & permissions', 'integrations' => 'Integrations', 'system' => 'System'];
    $colors = ['' => 'Default', 'gray' => 'Gray', 'blue' => 'Blue', 'green' => 'Green', 'amber' => 'Amber', 'red' => 'Red'];
@endphp
<nav class="mb-6 flex gap-1 overflow-x-auto border-b border-slate-200">
    @foreach ($tabs as $k => $l)
        <a href="{{ route('settings.index', ['tab' => $k]) }}" class="-mb-px border-b-2 px-4 py-2 text-sm whitespace-nowrap {{ $tab === $k ? 'border-brand font-semibold text-brand' : 'border-transparent text-slate-600 hover:text-slate-900' }}">{{ $l }}</a>
    @endforeach
</nav>

@if ($tab === 'general')
<form method="POST" action="{{ route('settings.general') }}" enctype="multipart/form-data" class="space-y-6">
    @csrf
    <div class="card">
        <div class="card-h">Organisation & branding</div>
        <div class="card-b grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            <div class="sm:col-span-2"><label class="label">Organisation name</label><input name="org_name" value="{{ old('org_name', setting('org_name')) }}" class="input" required></div>
            <div><label class="label">Short name (sidebar, app)</label><input name="org_short_name" value="{{ old('org_short_name', setting('org_short_name')) }}" class="input"></div>
            <div><label class="label">President's name / title</label><input name="president_name" value="{{ old('president_name', setting('president_name')) }}" class="input" required></div>
            <div><label class="label">Theme colour</label><div class="flex gap-2"><input type="color" name="theme_color" value="{{ old('theme_color', setting('theme_color')) }}" class="h-9 w-14 rounded border border-slate-300"><span class="pt-2 text-xs text-slate-500">Used across web and mobile apps</span></div></div>
            <div><label class="label">Footer text</label><input name="footer_text" value="{{ old('footer_text', setting('footer_text')) }}" class="input"></div>
            <div class="sm:col-span-2 lg:col-span-3 flex items-center gap-4">
                <img src="{{ branding_image_url('logo') }}" class="h-14 w-14 rounded-full bg-white object-contain ring-1 ring-slate-200" alt="">
                <div><label class="label">Logo (PNG/JPG, square)</label><input type="file" name="logo" accept="image/*" class="input"></div>
                @if (setting('logo_path'))<label class="flex items-center gap-1 pt-5 text-sm"><input type="checkbox" name="remove_logo" value="1"> Remove uploaded logo (use the built-in BJP logo)</label>@endif
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-h">Leader profile <span class="text-xs font-normal text-slate-500">Shown on the login page</span></div>
        <div class="card-b grid gap-5 lg:grid-cols-[200px_1fr]">
            <div class="text-center">
                @php $zoom = (int) setting('leader_photo_zoom', 100); $posY = (int) setting('leader_photo_y', 100); @endphp
                <div class="mx-auto h-40 w-40 overflow-hidden rounded-full bg-white ring-4 ring-orange-300">
                    <img id="leader-preview" src="{{ branding_image_url('leader') }}" alt="" class="{{ setting('leader_photo_path') ? '' : 'hidden' }} h-full w-full object-contain"
                         style="object-position: 50% {{ $posY }}%; transform: scale({{ $zoom / 100 }}); transform-origin: 50% {{ $posY }}%; padding-top: 7%">
                    @unless (setting('leader_photo_path'))<div class="flex h-full items-center justify-center text-xs text-slate-400">No photo</div>@endunless
                </div>
                <label class="btn-secondary btn-sm mt-2 cursor-pointer">📷 {{ setting('leader_photo_path') ? 'Change photo' : 'Upload photo' }}
                    <input type="file" name="leader_photo" accept="image/*" class="hidden" data-preview="#leader-preview">
                </label>
                @if (setting('leader_photo_path'))
                    <label class="mt-2 flex items-center justify-center gap-1 text-xs text-slate-500"><input type="checkbox" name="remove_leader_photo" value="1"> Remove photo</label>
                @endif
                <p class="mt-1 text-[11px] text-slate-400">Portrait photo, JPG/PNG up to 5 MB</p>
                <div class="mt-3 space-y-2 text-left text-xs text-slate-600">
                    <label class="block">Zoom <span id="zoom-val">{{ $zoom }}%</span>
                        <input type="range" name="leader_photo_zoom" min="50" max="200" step="5" value="{{ $zoom }}" class="w-full accent-orange-600" data-photo-adjust></label>
                    <label class="block">Position (top ↔ bottom)
                        <input type="range" name="leader_photo_y" min="0" max="100" step="5" value="{{ $posY }}" class="w-full accent-orange-600" data-photo-adjust></label>
                </div>
                <script>
                    document.querySelectorAll('[data-photo-adjust]').forEach((el) => el.addEventListener('input', () => {
                        const z = document.querySelector('[name=leader_photo_zoom]').value, y = document.querySelector('[name=leader_photo_y]').value, img = document.getElementById('leader-preview');
                        img.style.transform = 'scale(' + z / 100 + ')'; img.style.transformOrigin = '50% ' + y + '%'; img.style.objectPosition = '50% ' + y + '%';
                        document.getElementById('zoom-val').textContent = z + '%';
                    }));
                </script>
            </div>
            <div class="space-y-4">
                <div><label class="label">Name</label><input name="leader_name" value="{{ old('leader_name', setting('leader_name')) }}" class="input" placeholder="श्री अमरपाल मौर्य"></div>
                <div>
                    <label class="label">Designation — one per line</label>
                    <textarea name="leader_designation" rows="3" class="input" placeholder="सांसद (राज्यसभा)&#10;राष्ट्रीय अध्यक्ष, भारतीय जनता पार्टी ओबीसी मोर्चा">{{ old('leader_designation', setting('leader_designation')) }}</textarea>
                </div>
                <div class="sm:col-span-2"><label class="label">Login page highlights — one per line, shown one after another (leave blank for the built-in OBC milestones). Optional "Title | detail".</label>
                    <textarea name="login_highlights" rows="4" class="input" placeholder="संवैधानिक दर्जा | राष्ट्रीय पिछड़ा वर्ग आयोग — 102वाँ संशोधन, 2018">{{ old('login_highlights', setting('login_highlights')) }}</textarea></div>
                <div><label class="label">Slogan / tagline (optional, shown under the designation)</label><input name="login_tagline" value="{{ old('login_tagline', setting('login_tagline')) }}" class="input"></div>
                <div class="flex flex-wrap items-center gap-3">
                    @if (setting('login_bg_path'))<img src="{{ branding_image_url('login-bg') }}" alt="" class="h-14 w-24 rounded-md object-cover ring-1 ring-slate-200">@endif
                    <div><label class="label">Login background photo (optional, e.g. an event photo — wide image)</label><input type="file" name="login_bg" accept="image/*" class="input"></div>
                    @if (setting('login_bg_path'))<label class="flex items-center gap-1 pt-5 text-sm"><input type="checkbox" name="remove_login_bg" value="1"> Remove</label>@endif
                </div>
                <label class="flex items-center gap-2 text-sm"><input type="hidden" name="leader_on_login" value="0"><input type="checkbox" name="leader_on_login" value="1" @checked(setting('leader_on_login'))> Show photo, name and designation on the login page</label>
            </div>
        </div>
    </div>

    <div class="card" id="facebook">
        <div class="card-h">Facebook <span class="text-xs font-normal text-slate-500">Shown on the login page, in the app and on the dashboard</span></div>
        <div class="card-b grid gap-4 sm:grid-cols-2">
            <div class="sm:col-span-2"><label class="label">Facebook pages — one per line: Name | address. The first page is the main one.</label>
                <textarea name="facebook_links" rows="5" class="input font-mono text-sm" placeholder="BJP OBC Morcha | https://www.facebook.com/your-page&#10;श्री अमरपाल मौर्य | https://www.facebook.com/leader-page&#10;OBC Morcha Uttar Pradesh | https://www.facebook.com/state-page">{{ old('facebook_links', setting('facebook_links')) }}</textarea>
                <p class="mt-1 text-xs text-slate-500">Put the name first, then | and the address. Open the page on Facebook and copy the address from the browser bar (e.g. facebook.com/PageName) — a “facebook.com/share/…” link works as a link, but its posts can't be shown on the dashboard.</p></div>
            <div><label class="label">Section heading on the login page</label><input name="facebook_section_title" value="{{ old('facebook_section_title', setting('facebook_section_title')) }}" class="input" placeholder="हमसे जुड़ें · Follow us on Facebook"></div>
            <div class="space-y-2 pt-6 text-sm">
                <label class="flex items-center gap-2"><input type="hidden" name="facebook_on_login" value="0"><input type="checkbox" name="facebook_on_login" value="1" @checked(setting('facebook_on_login', true))> Show the Facebook pages on the login page and in the app</label>
                <label class="flex items-center gap-2"><input type="hidden" name="facebook_feed_on_dashboard" value="0"><input type="checkbox" name="facebook_feed_on_dashboard" value="1" @checked(setting('facebook_feed_on_dashboard', true))> Show the main page's latest posts on the dashboard</label>
            </div>
            @if ($fb = facebook_links())
                <div class="sm:col-span-2 flex flex-wrap gap-2">
                    @foreach ($fb as $l)<a href="{{ $l['url'] }}" target="_blank" rel="noopener" class="rounded-full bg-[#1877f2]/10 px-3 py-1 text-xs font-medium text-[#1877f2]">{{ $l['name'] }} ↗</a>@endforeach
                </div>
            @endif
        </div>
    </div>

    <div class="card">
        <div class="card-h">Greeting messages</div>
        <div class="card-b grid gap-4 lg:grid-cols-2">
            <p class="text-xs text-slate-500 lg:col-span-2">Placeholders: <code>{name}</code> <code>{designation}</code> <code>{signature}</code> <code>{org}</code></p>
            <div><label class="label">Birthday message</label><textarea name="birthday_template" rows="5" class="input">{{ old('birthday_template', setting('birthday_template')) }}</textarea></div>
            <div><label class="label">Anniversary message</label><textarea name="anniversary_template" rows="5" class="input">{{ old('anniversary_template', setting('anniversary_template')) }}</textarea></div>
            <div><label class="label">Signature</label><input name="greeting_signature" value="{{ old('greeting_signature', setting('greeting_signature')) }}" class="input"></div>
            <div><label class="label">Show greetings for next (days)</label><input type="number" name="greeting_days_ahead" value="{{ old('greeting_days_ahead', setting('greeting_days_ahead')) }}" class="input" min="0" max="31"></div>
        </div>
    </div>

    <div class="card">
        <div class="card-h">Member records</div>
        <div class="card-b space-y-4">
            <div>
                <label class="label">Mandatory fields (name and level are always required)</label>
                <div class="grid grid-cols-2 gap-2 sm:grid-cols-3 lg:grid-cols-4">
                    @foreach ($memberFields as $k => $l)
                        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="member_required_fields[]" value="{{ $k }}" @checked(in_array($k, (array) setting('member_required_fields')))> {{ $l }}</label>
                    @endforeach
                </div>
            </div>
            <div class="grid gap-2 sm:grid-cols-3">
                <label class="flex items-start gap-2 text-sm"><input type="checkbox" name="require_consent" value="1" class="mt-0.5" @checked(setting('require_consent'))> <span>Require recorded consent (DPDP Act)</span></label>
                <label class="flex items-start gap-2 text-sm"><input type="checkbox" name="state_entries_need_approval" value="1" class="mt-0.5" @checked(setting('state_entries_need_approval'))> <span>Entries by state/district admins need national approval</span></label>
                <label class="flex items-start gap-2 text-sm"><input type="checkbox" name="duplicate_check_mobile" value="1" class="mt-0.5" @checked(setting('duplicate_check_mobile'))> <span>Warn on duplicate mobile numbers</span></label>
            </div>
            <div class="w-48"><label class="label">Photo size (px, long side)</label><input type="number" name="photo_max_px" value="{{ setting('photo_max_px') }}" class="input" min="200" max="2000"></div>
        </div>
    </div>

    <div class="card">
        <div class="card-h">Biodata register</div>
        <div class="card-b space-y-4">
            <div>
                <label class="label">Mandatory fields when recording a biodata (name and received-on date are always required)</label>
                <div class="grid grid-cols-2 gap-2 sm:grid-cols-3 lg:grid-cols-4">
                    @foreach ($biodataFields as $k => $l)
                        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="biodata_required_fields[]" value="{{ $k }}" @checked(in_array($k, (array) setting('biodata_required_fields')))> {{ $l }}</label>
                    @endforeach
                </div>
            </div>
            <div class="grid gap-4 sm:grid-cols-3">
                <div><label class="label">Reference number prefix</label><input name="biodata_prefix" value="{{ old('biodata_prefix', setting('biodata_prefix')) }}" class="input"><p class="mt-1 text-xs text-slate-500">e.g. {{ setting('biodata_prefix') }}-{{ date('Y') }}-00001</p></div>
                <div><label class="label">Max size per file (MB)</label><input type="number" name="biodata_max_file_mb" value="{{ setting('biodata_max_file_mb') }}" class="input" min="1" max="50"></div>
            </div>
            <p class="text-xs text-slate-500">Categories, "received via" options and statuses are edited under <b>Dropdown lists</b>; extra biodata fields under <b>Custom fields</b>.</p>
        </div>
    </div>

    <div class="card">
        <div class="card-h">Letterhead & MPLADS</div>
        <div class="card-b grid gap-4 lg:grid-cols-2">
            <div><label class="label">Letterhead contact line (phone / email, under the name)</label><textarea name="letterhead_contact" rows="2" class="input">{{ old('letterhead_contact', setting('letterhead_contact')) }}</textarea></div>
            <div><label class="label">Letterhead address (footer of printed letters)</label><textarea name="letterhead_address" rows="2" class="input">{{ old('letterhead_address', setting('letterhead_address')) }}</textarea></div>
            <div class="grid grid-cols-3 gap-3 lg:col-span-2">
                <div><label class="label">MPLADS reference prefix</label><input name="mplads_prefix" value="{{ old('mplads_prefix', setting('mplads_prefix')) }}" class="input"></div>
                <div><label class="label">Annual entitlement (₹)</label><input type="number" name="mplads_annual_entitlement" value="{{ old('mplads_annual_entitlement', setting('mplads_annual_entitlement')) }}" class="input"></div>
                <div><label class="label">Reply due after (days)</label><input type="number" name="mplads_reply_due_days" value="{{ old('mplads_reply_due_days', setting('mplads_reply_due_days')) }}" class="input"></div>
            </div>
            <p class="text-xs text-slate-500 lg:col-span-2">Placeholders: <code>{work}</code> <code>{location}</code> <code>{amount}</code> <code>{fy}</code> and, in reminders, <code>{letter_no}</code> <code>{letter_date}</code></p>
            <div><label class="label">Recommendation letter text</label><textarea name="mplads_letter_template" rows="8" class="input">{{ old('mplads_letter_template', setting('mplads_letter_template')) }}</textarea></div>
            <div><label class="label">Reminder letter text</label><textarea name="mplads_reminder_template" rows="8" class="input">{{ old('mplads_reminder_template', setting('mplads_reminder_template')) }}</textarea></div>
            <div class="border-t border-slate-100 pt-4 lg:col-span-2"><div class="font-semibold">Transfer requests</div>
                <p class="text-xs text-slate-500">Placeholders: <code>{employee}</code> <code>{post}</code> <code>{department}</code> <code>{current}</code> <code>{desired}</code> <code>{reason}</code> · reminders also <code>{letter_no}</code> <code>{letter_date}</code></p></div>
            <div><label class="label">Transfer recommendation letter</label><textarea name="transfer_letter_template" rows="8" class="input">{{ old('transfer_letter_template', setting('transfer_letter_template')) }}</textarea></div>
            <div><label class="label">Transfer reminder letter</label><textarea name="transfer_reminder_template" rows="8" class="input">{{ old('transfer_reminder_template', setting('transfer_reminder_template')) }}</textarea></div>
            <div class="lg:col-span-2"><label class="label">Railway EQ letter text (passenger & ticket table is added automatically) · <code>{reason}</code> <code>{pnr}</code> <code>{train}</code></label><textarea name="railway_eq_template" rows="5" class="input">{{ old('railway_eq_template', setting('railway_eq_template')) }}</textarea></div>
            <div class="w-48"><label class="label">Transfer reply due after (days)</label><input type="number" name="transfer_reply_due_days" value="{{ old('transfer_reply_due_days', setting('transfer_reply_due_days')) }}" class="input"></div>
        </div>
    </div>

    <div class="card">
        <div class="card-h">Petitions & formats</div>
        <div class="card-b grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            <div><label class="label">Tracking number prefix</label><input name="petition_prefix" value="{{ old('petition_prefix', setting('petition_prefix')) }}" class="input"><p class="mt-1 text-xs text-slate-500">e.g. {{ setting('petition_prefix') }}-{{ date('Y') }}-00001</p></div>
            <div><label class="label">Default follow-up due (days)</label><input type="number" name="petition_default_due_days" value="{{ setting('petition_default_due_days') }}" class="input"></div>
            <div>
                <label class="label">Status that means "closed"</label>
                <select name="petition_closed_status" class="input">@foreach (\App\Models\Lookup::options('petition_status', true) as $k => $l)<option value="{{ $k }}" @selected(setting('petition_closed_status') === $k)>{{ $l }}</option>@endforeach</select>
            </div>
            <div>
                <label class="label">Date format</label>
                <select name="date_format" class="input">@foreach (['d M Y', 'd/m/Y', 'd-m-Y', 'Y-m-d'] as $f)<option value="{{ $f }}" @selected(setting('date_format') === $f)>{{ now()->format($f) }}</option>@endforeach</select>
            </div>
            <div>
                <label class="label">Date-time format</label>
                <select name="datetime_format" class="input">@foreach (['d M Y, h:i A', 'd/m/Y H:i', 'd-m-Y h:i A', 'Y-m-d H:i'] as $f)<option value="{{ $f }}" @selected(setting('datetime_format') === $f)>{{ now()->format($f) }}</option>@endforeach</select>
            </div>
            <div><label class="label">Rows per page</label><input type="number" name="per_page" value="{{ setting('per_page') }}" class="input" min="10" max="200"></div>
        </div>
    </div>
    <button class="btn-primary">Save settings</button>
</form>

@elseif ($tab === 'lists')
<div class="grid gap-6 lg:grid-cols-[240px_1fr]">
    <div class="card divide-y divide-slate-100 self-start">
        @foreach ($groups as $g => $l)
            <a href="{{ route('settings.index', ['tab' => 'lists', 'group' => $g]) }}" class="block px-4 py-2 text-sm {{ $group === $g ? 'bg-brand/10 font-semibold text-brand' : 'hover:bg-slate-50' }}">{{ $l }}</a>
        @endforeach
    </div>
    <div class="card">
        <div class="card-h">{{ $groups[$group] ?? $group }}</div>
        <div class="overflow-x-auto">
            <table class="table">
                <thead><tr><th>Label (shown to users)</th><th>Code</th><th>Colour</th><th>Order</th><th>Active</th><th></th></tr></thead>
                <tbody>
                @foreach ($lookups as $l)
                    <tr>
                        <td colspan="1">
                            <form id="lk{{ $l->id }}" method="POST" action="{{ route('settings.lookups.update', $l) }}">@csrf @method('PUT')</form>
                            <input form="lk{{ $l->id }}" name="label" value="{{ $l->label }}" class="input py-1 text-sm">
                        </td>
                        <td class="font-mono text-xs text-slate-500">{{ $l->value }} @if ($l->locked)<span title="Used by the system: can be renamed, not deleted">🔒</span>@endif</td>
                        <td><select form="lk{{ $l->id }}" name="color" class="input py-1 text-xs">@foreach ($colors as $k => $c)<option value="{{ $k }}" @selected($l->color === $k)>{{ $c }}</option>@endforeach</select></td>
                        <td><input form="lk{{ $l->id }}" name="sort" type="number" value="{{ $l->sort }}" class="input w-20 py-1 text-sm"></td>
                        <td><input form="lk{{ $l->id }}" type="checkbox" name="active" value="1" @checked($l->active) @disabled($l->locked)></td>
                        <td class="text-right whitespace-nowrap">
                            <button form="lk{{ $l->id }}" class="btn-secondary btn-sm">Save</button>
                            @unless ($l->locked)
                                <form method="POST" action="{{ route('settings.lookups.destroy', $l) }}" class="inline" data-confirm="Delete '{{ $l->label }}'? Existing records keep the code.">@csrf @method('DELETE')<button class="btn-danger btn-sm">✕</button></form>
                            @endunless
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
        <form method="POST" action="{{ route('settings.lookups.store') }}" class="grid grid-cols-2 items-end gap-2 border-t border-slate-100 p-3 sm:grid-cols-5">@csrf
            <input type="hidden" name="group" value="{{ $group }}">
            <div class="sm:col-span-2"><label class="label">New option label</label><input name="label" class="input" required></div>
            <div><label class="label">Code (optional)</label><input name="value" class="input" placeholder="auto"></div>
            <div><label class="label">Colour</label><select name="color" class="input">@foreach ($colors as $k => $c)<option value="{{ $k }}">{{ $c }}</option>@endforeach</select></div>
            <button class="btn-primary">Add option</button>
        </form>
    </div>
</div>

@elseif ($tab === 'fields')
<div class="mb-4 inline-flex rounded-lg bg-white p-1 ring-1 ring-slate-200">
    @foreach (['member' => 'Bearers & Workers', 'biodata' => 'Biodata Register'] as $k => $l)
        <a href="{{ route('settings.index', ['tab' => 'fields', 'entity' => $k]) }}" class="rounded-md px-3 py-1.5 text-sm {{ $entity === $k ? 'bg-brand text-white' : 'text-slate-600' }}">{{ $l }}</a>
    @endforeach
</div>
<div class="card">
    <div class="card-h">Custom fields — {{ $entity === 'biodata' ? 'Biodata Register' : 'Bearers & Workers' }}</div>
    <p class="px-4 pt-3 text-sm text-slate-600">Add any information your office wants to collect (e.g. Voter ID, Assembly constituency, Blood group). Fields appear on the form, profile, print, CSV and the mobile app.</p>
    <div class="overflow-x-auto">
        <table class="table mt-3">
            <thead><tr><th>Label</th><th>Key</th><th>Type</th><th>Options (one per line)</th><th>Order</th><th>Required</th><th>In list</th><th>Active</th><th></th></tr></thead>
            <tbody>
            @forelse ($customFields as $f)
                <tr>
                    <td><form id="cf{{ $f->id }}" method="POST" action="{{ route('settings.fields.update', $f) }}">@csrf @method('PUT')</form>
                        <input form="cf{{ $f->id }}" name="label" value="{{ $f->label }}" class="input py-1 text-sm"></td>
                    <td class="font-mono text-xs text-slate-500">{{ $f->key }}</td>
                    <td><select form="cf{{ $f->id }}" name="type" class="input py-1 text-xs">@foreach (\App\Models\CustomField::TYPES as $k => $t)<option value="{{ $k }}" @selected($f->type === $k)>{{ $t }}</option>@endforeach</select></td>
                    <td><textarea form="cf{{ $f->id }}" name="options" rows="2" class="input py-1 text-xs">{{ $f->options }}</textarea></td>
                    <td><input form="cf{{ $f->id }}" name="sort" type="number" value="{{ $f->sort }}" class="input w-16 py-1 text-sm"></td>
                    <td><input form="cf{{ $f->id }}" type="checkbox" name="required" value="1" @checked($f->required)></td>
                    <td><input form="cf{{ $f->id }}" type="checkbox" name="show_in_list" value="1" @checked($f->show_in_list)></td>
                    <td><input form="cf{{ $f->id }}" type="checkbox" name="active" value="1" @checked($f->active)></td>
                    <td class="whitespace-nowrap text-right">
                        <button form="cf{{ $f->id }}" class="btn-secondary btn-sm">Save</button>
                        <form method="POST" action="{{ route('settings.fields.destroy', $f) }}" class="inline" data-confirm="Remove field? Stored values are kept and come back if re-added.">@csrf @method('DELETE')<button class="btn-danger btn-sm">✕</button></form>
                    </td>
                </tr>
            @empty
                <tr><td colspan="99" class="py-6 text-center text-sm text-slate-400">No custom fields yet.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <form method="POST" action="{{ route('settings.fields.store') }}" class="grid grid-cols-2 items-end gap-2 border-t border-slate-100 p-3 lg:grid-cols-6">@csrf
        <input type="hidden" name="entity" value="{{ $entity }}">
        <div class="lg:col-span-2"><label class="label">Label</label><input name="label" class="input" required placeholder="e.g. Voter ID"></div>
        <div><label class="label">Type</label><select name="type" class="input">@foreach (\App\Models\CustomField::TYPES as $k => $t)<option value="{{ $k }}">{{ $t }}</option>@endforeach</select></div>
        <div class="lg:col-span-2"><label class="label">Dropdown options (one per line)</label><textarea name="options" rows="1" class="input"></textarea></div>
        <div class="flex flex-col gap-1 text-xs">
            <label><input type="checkbox" name="required" value="1"> Required</label>
            <label><input type="checkbox" name="show_in_list" value="1"> Show in list</label>
            <input type="hidden" name="active" value="1">
        </div>
        <button class="btn-primary col-span-2 lg:col-span-6 lg:w-40">Add field</button>
    </form>
</div>

@elseif ($tab === 'access')
<form method="POST" action="{{ route('settings.access') }}" class="card">
    @csrf
    <div class="card-h">Modules & role permissions</div>
    <p class="px-4 pt-3 text-sm text-slate-600"><b>View</b> = can see; <b>Manage</b> = can add / edit / delete. Super Admin always has full access. State and district users are always limited to their own area's data. Switching a module off hides it for everyone.</p>
    <div class="overflow-x-auto">
        <table class="table mt-3">
            <thead><tr><th>Module</th><th class="text-center">Enabled</th>@foreach ($roles as $r => $label)<th>{{ $label }}</th>@endforeach</tr></thead>
            <tbody>
            @foreach ($modules as $key => $m)
                <tr>
                    <td class="font-medium whitespace-nowrap">{{ $m['icon'] }} {{ $m['label'] }}<div class="text-xs font-normal text-slate-400">{{ $m['group'] }}</div></td>
                    <td class="text-center"><input type="checkbox" name="enabled[{{ $key }}]" value="1" @checked(setting('modules_enabled')[$key] ?? true) @disabled(in_array($key, ['settings', 'dashboard']))>
                        @if (in_array($key, ['settings', 'dashboard']))<input type="hidden" name="enabled[{{ $key }}]" value="1">@endif</td>
                    @foreach ($roles as $r => $label)
                        @php $cur = setting('permissions')[$r][$key] ?? 'none'; @endphp
                        <td>
                            <select name="perm[{{ $r }}][{{ $key }}]" class="input py-1 text-xs {{ $cur === 'manage' ? 'text-green-700' : ($cur === 'view' ? 'text-blue-700' : 'text-slate-400') }}">
                                @foreach ($m['levels'] as $lvl)<option value="{{ $lvl }}" @selected($cur === $lvl)>{{ ucfirst($lvl) }}</option>@endforeach
                            </select>
                        </td>
                    @endforeach
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
    <div class="border-t border-slate-100 px-4 py-3"><button class="btn-primary">Save permissions</button></div>
</form>
@elseif ($tab === 'integrations')
@php $su = auth()->user()->isSuperAdmin(); @endphp
<form method="POST" action="{{ route('settings.integrations') }}" class="space-y-6">@csrf
    <fieldset @disabled(! $su) class="space-y-6">
    <div class="card">
        <div class="card-h">✉️ Outgoing email (SMTP) {!! \App\Services\Integrations::mailConfigured() ? '<span class="badge-green">Set up</span>' : '<span class="badge-gray">Not set up</span>' !!}</div>
        <div class="card-b grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <p class="text-sm text-slate-600 sm:col-span-2 lg:col-span-4">Used to email EQ letters to railway offices. Create a mailbox in cPanel → <b>Email Accounts</b> (e.g. <code>office@electionsoft.in</code>), then use cPanel's <b>Connect Devices</b> settings here. Gmail works too with an <i>App password</i> (smtp.gmail.com, 587, TLS).</p>
            <div class="sm:col-span-2"><label class="label">SMTP server</label><input name="mail_host" value="{{ old('mail_host', setting('mail_host')) }}" class="input" placeholder="mail.electionsoft.in"></div>
            <div><label class="label">Port</label><input type="number" name="mail_port" value="{{ old('mail_port', setting('mail_port')) }}" class="input" placeholder="465 or 587"></div>
            <div><label class="label">Security</label><select name="mail_encryption" class="input">@foreach (['ssl' => 'SSL (port 465)', 'tls' => 'TLS / STARTTLS (587)', 'none' => 'None'] as $k => $l)<option value="{{ $k }}" @selected(old('mail_encryption', setting('mail_encryption', 'ssl')) === $k)>{{ $l }}</option>@endforeach</select></div>
            <div class="sm:col-span-2"><label class="label">Username (full email)</label><input name="mail_username" value="{{ old('mail_username', setting('mail_username')) }}" class="input" autocomplete="off"></div>
            <div class="sm:col-span-2"><label class="label">Password</label><input type="password" name="mail_password" class="input" autocomplete="new-password" placeholder="{{ setting('mail_password_enc') ? '•••••••• saved — leave blank to keep' : '' }}">
                @if (setting('mail_password_enc'))<label class="mt-1 flex items-center gap-1.5 text-xs text-slate-500"><input type="checkbox" name="mail_password_clear" value="1"> Remove saved password</label>@endif</div>
            <div class="sm:col-span-2"><label class="label">From address</label><input name="mail_from_address" value="{{ old('mail_from_address', setting('mail_from_address')) }}" class="input" placeholder="same as username"></div>
            <div><label class="label">From name</label><input name="mail_from_name" value="{{ old('mail_from_name', setting('mail_from_name')) }}" class="input" placeholder="{{ setting('leader_name') }}"></div>
            <div><label class="label">Replies go to</label><input name="mail_reply_to" value="{{ old('mail_reply_to', setting('mail_reply_to')) }}" class="input" placeholder="optional"></div>
        </div>
    </div>
    <div class="card">
        <div class="card-h">🚆 PNR status lookup {!! \App\Services\Integrations::pnrConfigured() ? '<span class="badge-green">On</span>' : '<span class="badge-gray">Off</span>' !!}</div>
        <div class="card-b grid gap-4 lg:grid-cols-2">
            <p class="text-sm text-slate-600 lg:col-span-2">Fills train, date, class, route and each passenger's RAC / WL status from the PNR, and re-checks it later. Indian Railways has no open API for this, so it uses a PNR-status service you subscribe to (for example one listed on <b>RapidAPI</b>: search "PNR status"). Paste that service's request URL with <code>{pnr}</code> where the number goes, and its key headers below.</p>
            <label class="flex items-center gap-2 text-sm lg:col-span-2"><input type="checkbox" name="pnr_enabled" value="1" @checked(old('pnr_enabled', setting('pnr_enabled')))> Enable PNR lookup</label>
            <div class="lg:col-span-2"><label class="label">Request URL</label><input name="pnr_url" value="{{ old('pnr_url', setting('pnr_url')) }}" class="input font-mono text-xs" placeholder="https://provider.example.com/pnr-status?pnr={pnr}"></div>
            <div><label class="label">Key headers (one per line, <code>Name: value</code>)</label><textarea name="pnr_headers" rows="3" class="input font-mono text-xs" autocomplete="off" placeholder="{{ setting('pnr_headers_enc') ? '•••••••• saved — leave blank to keep' : "X-RapidAPI-Key: your-key\nX-RapidAPI-Host: provider-host" }}"></textarea>
                @if (setting('pnr_headers_enc'))<label class="mt-1 flex items-center gap-1.5 text-xs text-slate-500"><input type="checkbox" name="pnr_headers_clear" value="1"> Remove saved key</label>@endif</div>
            <p class="self-end text-xs text-slate-500">The password and key are stored encrypted in the database. Nothing goes in the .env file.</p>
        </div>
    </div>
    </fieldset>
    @if ($su)<button class="btn-primary">Save integrations</button>@else<p class="text-sm text-slate-500">Only the super admin can change these.</p>@endif
</form>
@if ($su)
<div class="mt-6 grid gap-4 md:grid-cols-2">
    <form method="POST" action="{{ route('settings.integrations.test-mail') }}" class="card card-b flex items-end gap-2">@csrf
        <div class="flex-1"><label class="label">Send a test email to</label><input type="email" name="test_to" value="{{ old('test_to', auth()->user()->email) }}" class="input" required>@error('test_to')<p class="err">{{ $message }}</p>@enderror</div><button class="btn-secondary">Send test</button></form>
    <form method="POST" action="{{ route('settings.integrations.test-pnr') }}" class="card card-b flex items-end gap-2">@csrf
        <div class="flex-1"><label class="label">Test PNR lookup</label><input name="test_pnr" value="{{ old('test_pnr') }}" class="input font-mono" maxlength="10" inputmode="numeric" required>@error('test_pnr')<p class="err">{{ $message }}</p>@enderror</div><button class="btn-secondary">Check</button></form>
</div>
@endif
@elseif ($tab === 'system')
<div class="grid gap-6 lg:grid-cols-2">
    <div class="card">
        <div class="card-h">Database update {!! $system['pending'] ? '<span class="badge-amber">'.count($system['pending']).' pending</span>' : '<span class="badge-green">Up to date</span>' !!}</div>
        <div class="card-b space-y-3 text-sm">
            <p class="text-slate-600">After uploading a new version of the portal files, click <b>Update database</b> to create any new tables and add new dropdown options. Your existing data is not changed.</p>
            @if ($system['pending'])
                <ul class="list-inside list-disc text-xs text-slate-600">@foreach ($system['pending'] as $m)<li class="font-mono">{{ $m }}</li>@endforeach</ul>
            @endif
            @if (auth()->user()->isSuperAdmin())
                <form method="POST" action="{{ route('settings.system.update') }}" data-confirm="Update the database now? Take a database backup first if you have not.">@csrf
                    <button class="btn-primary">⟳ Update database</button>
                </form>
            @else
                <p class="text-xs text-slate-500">Only the super admin can run the update.</p>
            @endif
            @if (session('system_output'))<pre class="max-h-60 overflow-auto rounded-lg bg-slate-900 p-3 text-xs text-slate-100">{{ session('system_output') }}</pre>@endif
        </div>
    </div>
    <div class="card card-b text-sm">
        <div class="mb-2 font-semibold">About this installation</div>
        <dl class="grid grid-cols-2 gap-2">
            <dt class="text-slate-500">PHP</dt><dd>{{ $system['php'] }}</dd>
            <dt class="text-slate-500">Laravel</dt><dd>{{ $system['laravel'] }}</dd>
            <dt class="text-slate-500">Database</dt><dd>{{ $system['db'] }}</dd>
        </dl>
    </div>
</div>
@endif
@endsection
