<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\CustomField;
use App\Models\Lookup;
use App\Models\Setting;
use App\Models\User;
use App\Services\BiodataService;
use App\Services\Integrations;
use App\Services\PhotoService;
use Database\Seeders\MasterDataSeeder;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Everything an administrator can configure without a developer:
 *  - General: branding, logo, colours, message templates, formats, member-form rules
 *  - Lists: every dropdown in the app
 *  - Fields: extra custom fields on member records
 *  - Access: module on/off switches and the role → module permission matrix
 */
class SettingsController extends Controller implements HasMiddleware
{
    /** Member fields an admin may mark as mandatory. */
    public const MEMBER_FIELDS = [
        'photo' => 'Photo', 'mobile' => 'Mobile', 'whatsapp' => 'WhatsApp', 'email' => 'Email', 'father_name' => "Father's / Husband's name",
        'gender' => 'Gender', 'dob' => 'Date of birth', 'address' => 'Address', 'profession' => 'Profession',
        'education' => 'Education', 'designation_id' => 'Designation', 'appointed_on' => 'Appointment date',
    ];

    public static function middleware(): array
    {
        return [new Middleware('module:settings,manage')];
    }

    public function index(Request $request)
    {
        $tab = $request->query('tab', 'general');

        return view('settings.index', [
            'tab' => $tab,
            'memberFields' => self::MEMBER_FIELDS,
            'groups' => Lookup::GROUPS,
            'group' => $request->query('group', 'petition_category'),
            'lookups' => Lookup::where('group', $request->query('group', 'petition_category'))->orderBy('sort')->orderBy('label')->get(),
            'entity' => $entity = $request->query('entity') === 'biodata' ? 'biodata' : 'member',
            'customFields' => CustomField::where('entity', $entity)->orderBy('sort')->get(),
            'biodataFields' => BiodataService::OPTIONAL_FIELDS,
            'modules' => config('office.modules'),
            'roles' => collect(User::ROLES)->except('super_admin'),
            'system' => $tab === 'system' ? $this->systemInfo() : null,
        ]);
    }

    /** Settings → Integrations: outgoing email (SMTP) and PNR status lookup. Super admin only. */
    public function saveIntegrations(Request $request)
    {
        abort_unless($request->user()->isSuperAdmin(), 403, 'Only the super admin can change integrations.');
        $data = $request->validate([
            'mail_host' => 'nullable|string|max:150',
            'mail_port' => 'nullable|integer|min:1|max:65535',
            'mail_encryption' => 'nullable|in:tls,ssl,none',
            'mail_username' => 'nullable|string|max:150',
            'mail_password' => 'nullable|string|max:300',
            'mail_from_address' => 'nullable|email|max:150',
            'mail_from_name' => 'nullable|string|max:150',
            'mail_reply_to' => 'nullable|email|max:150',
            'pnr_enabled' => 'nullable|boolean',
            'pnr_url' => ['nullable', 'max:500', 'regex:/^https?:\/\/[^\s]+\{pnr\}/'],
            'pnr_headers' => 'nullable|string|max:2000',
        ], ['pnr_url.regex' => 'The PNR URL must start with https:// and contain {pnr} where the PNR number goes.']);
        foreach (['mail_host', 'mail_port', 'mail_encryption', 'mail_username', 'mail_from_address', 'mail_from_name', 'mail_reply_to', 'pnr_url'] as $k) {
            Setting::put($k, $data[$k] ?? null);
        }
        Setting::put('pnr_enabled', $request->boolean('pnr_enabled'));
        if ($request->boolean('mail_password_clear')) {
            Integrations::putSecret('mail_password_enc', null);
        } elseif (filled($data['mail_password'] ?? null)) {
            Integrations::putSecret('mail_password_enc', $data['mail_password']);
        }
        if ($request->boolean('pnr_headers_clear')) {
            Integrations::putSecret('pnr_headers_enc', null);
        } elseif (filled($data['pnr_headers'] ?? null)) {
            Integrations::putSecret('pnr_headers_enc', $data['pnr_headers']);
        }
        AuditLog::record('settings', null, 'integrations');

        return redirect()->route('settings.index', ['tab' => 'integrations'])->with('ok', 'Integrations saved.');
    }

    public function testMail(Request $request)
    {
        abort_unless($request->user()->isSuperAdmin(), 403);
        $to = $request->validate(['test_to' => 'required|email'])['test_to'];
        Integrations::applyMail();
        try {
            Mail::raw('Test email from '.setting('org_name').' office portal. Email is working.', fn ($m) => $m->to($to)->subject('Test email — '.setting('org_name')));
        } catch (\Throwable $e) {
            return back()->withErrors(['test_to' => 'Sending failed: '.Str::limit($e->getMessage(), 250)]);
        }

        return back()->with('ok', "Test email sent to $to. Check the inbox (and spam folder).");
    }

    public function testPnr(Request $request)
    {
        abort_unless($request->user()->isSuperAdmin(), 403);
        $pnr = $request->validate(['test_pnr' => ['required', 'regex:/^\d{10}$/']])['test_pnr'];
        try {
            $d = Integrations::lookupPnr($pnr);
        } catch (\Throwable $e) {
            return back()->withErrors(['test_pnr' => Str::limit($e->getMessage(), 250)]);
        }

        return back()->with('ok', 'PNR lookup works: '.collect([$d['train_no'], $d['train_name'], $d['journey_date'], $d['current_status']])->filter()->implode(' · '));
    }

    /** Settings → System: pending database updates (run from the browser; no terminal needed). */
    private function systemInfo(): array
    {
        $migrator = app('migrator');
        $files = $migrator->getMigrationFiles(database_path('migrations'));
        $ran = $migrator->repositoryExists() ? $migrator->getRepository()->getRan() : [];

        return [
            'pending' => array_values(array_diff(array_keys($files), $ran)),
            'php' => PHP_VERSION,
            'laravel' => app()->version(),
            'db' => config('database.default'),
        ];
    }

    public function runSystemUpdate(Request $request)
    {
        abort_unless($request->user()->isSuperAdmin(), 403, 'Only the super admin can update the database.');
        $out = [];
        Artisan::call('migrate', ['--force' => true]);
        $out[] = trim(Artisan::output());
        // Adds new dropdown options / departments; never overwrites existing ones.
        Artisan::call('db:seed', ['--class' => MasterDataSeeder::class, '--force' => true]);
        foreach (['config:clear', 'route:clear', 'view:clear'] as $cmd) {
            Artisan::call($cmd);
        }
        Setting::flush();
        Cache::forget('office.lookups');
        AuditLog::record('system_update', null, mb_substr(implode(' ', $out), 0, 240));

        return redirect()->route('settings.index', ['tab' => 'system'])->with('ok', 'Database is up to date.')->with('system_output', implode("\n", $out));
    }

    public function saveGeneral(Request $request)
    {
        $data = $request->validate([
            'org_name' => 'required|string|max:150',
            'org_short_name' => 'nullable|string|max:60',
            'president_name' => 'required|string|max:150',
            'theme_color' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'footer_text' => 'nullable|string|max:255',
            'greeting_signature' => 'nullable|string|max:255',
            'birthday_template' => 'nullable|string|max:2000',
            'anniversary_template' => 'nullable|string|max:2000',
            'greeting_days_ahead' => 'required|integer|min:0|max:31',
            'petition_prefix' => 'required|alpha_dash|max:10',
            'petition_default_due_days' => 'required|integer|min:1|max:365',
            'petition_closed_status' => ['required', Rule::in(array_keys(Lookup::options('petition_status', true)))],
            'member_required_fields' => 'nullable|array',
            'member_required_fields.*' => Rule::in(array_keys(self::MEMBER_FIELDS)),
            'photo_max_px' => 'required|integer|min:200|max:2000',
            'date_format' => ['required', Rule::in(['d M Y', 'd/m/Y', 'd-m-Y', 'Y-m-d'])],
            'datetime_format' => ['required', Rule::in(['d M Y, h:i A', 'd/m/Y H:i', 'd-m-Y h:i A', 'Y-m-d H:i'])],
            'per_page' => 'required|integer|min:10|max:200',
            'logo' => 'nullable|image|max:2048',
            'leader_name' => 'nullable|string|max:150',
            'leader_designation' => 'nullable|string|max:600',
            'leader_photo' => 'nullable|image|max:5120',
            'leader_photo_zoom' => 'nullable|integer|min:50|max:200',
            'leader_photo_y' => 'nullable|integer|min:0|max:100',
            'login_tagline' => 'nullable|string|max:200',
            'login_highlights' => 'nullable|string|max:3000',
            'facebook_links' => ['nullable', 'string', 'max:3000', function ($attr, $value, $fail) {
                if ($bad = facebook_invalid_lines($value)) {
                    $fail('These lines are not Facebook page addresses: '.implode(' · ', array_slice($bad, 0, 3)));
                }
            }],
            'facebook_section_title' => 'nullable|string|max:100',
            'letterhead_address' => 'nullable|string|max:500',
            'letterhead_contact' => 'nullable|string|max:300',
            'mplads_prefix' => 'nullable|alpha_dash|max:10',
            'mplads_annual_entitlement' => 'nullable|numeric|min:0|max:100000000000',
            'mplads_reply_due_days' => 'nullable|integer|min:1|max:365',
            'mplads_letter_template' => 'nullable|string|max:5000',
            'mplads_reminder_template' => 'nullable|string|max:5000',
            'transfer_reply_due_days' => 'nullable|integer|min:1|max:365',
            'railway_eq_template' => 'nullable|string|max:5000',
            'transfer_letter_template' => 'nullable|string|max:5000',
            'transfer_reminder_template' => 'nullable|string|max:5000',
            'login_bg' => 'nullable|image|max:8192',
            'biodata_prefix' => 'required|alpha_dash|max:10',
            'biodata_max_file_mb' => 'required|integer|min:1|max:50',
            'biodata_required_fields' => 'nullable|array',
            'biodata_required_fields.*' => Rule::in(array_keys(BiodataService::OPTIONAL_FIELDS)),
        ]);
        $data['biodata_required_fields'] = array_values($data['biodata_required_fields'] ?? []);

        // Leader profile (login page)
        Setting::put('leader_on_login', $request->boolean('leader_on_login'));
        if ($request->hasFile('leader_photo')) {
            $old = setting('leader_photo_path');
            Setting::put('leader_photo_path', PhotoService::store($request->file('leader_photo'), 'branding', 'public', 800));
            if ($old) {
                Storage::disk('public')->delete($old);
            }
        } elseif ($request->boolean('remove_leader_photo')) {
            Storage::disk('public')->delete((string) setting('leader_photo_path'));
            Setting::put('leader_photo_path', null);
        }
        unset($data['leader_photo']);
        if ($request->hasFile('login_bg')) {
            $old = setting('login_bg_path');
            Setting::put('login_bg_path', PhotoService::store($request->file('login_bg'), 'branding', 'public', 1920));
            if ($old) {
                Storage::disk('public')->delete($old);
            }
        } elseif ($request->boolean('remove_login_bg')) {
            Storage::disk('public')->delete((string) setting('login_bg_path'));
            Setting::put('login_bg_path', null);
        }
        unset($data['login_bg']);
        $data['leader_designation'] = trim(preg_replace("/\r\n?/", "\n", (string) ($data['leader_designation'] ?? '')));

        foreach (['require_consent', 'state_entries_need_approval', 'duplicate_check_mobile', 'facebook_on_login', 'facebook_feed_on_dashboard'] as $flag) {
            Setting::put($flag, $request->boolean($flag));
        }
        // name, level and type are always required by the system.
        Setting::put('member_required_fields', array_values(array_unique(array_merge(['name', 'level'], $data['member_required_fields'] ?? []))));
        unset($data['member_required_fields']);

        if ($request->hasFile('logo')) {
            $old = setting('logo_path');
            Setting::put('logo_path', $request->file('logo')->store('branding', 'public'));
            if ($old) {
                Storage::disk('public')->delete($old);
            }
        } elseif ($request->boolean('remove_logo')) {
            Storage::disk('public')->delete((string) setting('logo_path'));
            Setting::put('logo_path', null);
        }
        unset($data['logo']);

        foreach ($data as $key => $value) {
            Setting::put($key, $value);
        }
        AuditLog::record('settings', null, 'general');

        return redirect()->route('settings.index', ['tab' => 'general'])->with('ok', 'Settings saved.');
    }

    public function saveAccess(Request $request)
    {
        $modules = config('office.modules');
        $enabled = collect($modules)->keys()->mapWithKeys(fn ($m) => [$m => $request->boolean("enabled.$m")])->all();
        $enabled['settings'] = true; // never lock everyone out of Settings
        $enabled['dashboard'] = true;

        $perms = [];
        foreach (array_keys(User::ROLES) as $role) {
            if ($role === 'super_admin') {
                continue;
            }
            foreach ($modules as $key => $m) {
                $val = $request->input("perm.$role.$key", 'none');
                $perms[$role][$key] = in_array($val, $m['levels'], true) ? $val : 'none';
            }
        }

        Setting::put('modules_enabled', $enabled);
        Setting::put('permissions', $perms);
        AuditLog::record('settings', null, 'access');

        return redirect()->route('settings.index', ['tab' => 'access'])->with('ok', 'Access settings saved.');
    }

    public function storeLookup(Request $request)
    {
        $data = $request->validate([
            'group' => ['required', Rule::in(array_keys(Lookup::GROUPS))],
            'label' => 'required|string|max:100',
            'value' => 'nullable|alpha_dash|max:60',
            'color' => 'nullable|string|max:20',
            'sort' => 'nullable|integer|min:0|max:999',
        ]);
        $data['value'] = ($data['value'] ?? null) ?: Str::slug($data['label'], '_');
        validator($data, ['value' => [Rule::unique('lookups')->where('group', $data['group'])]])->validate();
        Lookup::create($data + ['sort' => $data['sort'] ?? 100, 'active' => true]);

        return redirect()->route('settings.index', ['tab' => 'lists', 'group' => $data['group']])->with('ok', 'Option added.');
    }

    public function updateLookup(Request $request, Lookup $lookup)
    {
        $data = $request->validate([
            'label' => 'required|string|max:100',
            'color' => 'nullable|string|max:20',
            'sort' => 'nullable|integer|min:0|max:999',
        ]);
        $data['active'] = $lookup->locked ? true : $request->boolean('active');
        $lookup->update($data);

        return redirect()->route('settings.index', ['tab' => 'lists', 'group' => $lookup->group])->with('ok', 'Option updated.');
    }

    public function destroyLookup(Lookup $lookup)
    {
        abort_if($lookup->locked, 422, 'This option is used by the system and cannot be deleted. You can rename it.');
        $group = $lookup->group;
        $lookup->delete();

        return redirect()->route('settings.index', ['tab' => 'lists', 'group' => $group])->with('ok', 'Option deleted.');
    }

    public function storeField(Request $request)
    {
        $data = $this->validateField($request);
        $entity = $request->input('entity') === 'biodata' ? 'biodata' : 'member';
        $data['key'] = Str::slug($request->input('key') ?: $data['label'], '_');
        validator($data, ['key' => ['required', 'max:40', Rule::unique('custom_fields')->where('entity', $entity)]])->validate();
        CustomField::create($data + ['entity' => $entity]);
        AuditLog::record('settings', null, "custom field {$entity}.{$data['key']} added");

        return redirect()->route('settings.index', ['tab' => 'fields', 'entity' => $entity])->with('ok', 'Field added.');
    }

    public function updateField(Request $request, CustomField $field)
    {
        $field->update($this->validateField($request));

        return redirect()->route('settings.index', ['tab' => 'fields', 'entity' => $field->entity])->with('ok', 'Field updated.');
    }

    public function destroyField(CustomField $field)
    {
        $field->delete(); // existing values stay in the record's "extra" data and reappear if the key is re-added

        return redirect()->route('settings.index', ['tab' => 'fields', 'entity' => $field->entity])->with('ok', 'Field removed.');
    }

    private function validateField(Request $request): array
    {
        $data = $request->validate([
            'label' => 'required|string|max:100',
            'type' => ['required', Rule::in(array_keys(CustomField::TYPES))],
            'options' => 'nullable|required_if:type,select|string|max:5000',
            'sort' => 'nullable|integer|min:0|max:999',
        ]);
        foreach (['required', 'show_in_list', 'active'] as $flag) {
            $data[$flag] = $request->boolean($flag);
        }
        $data['sort'] ??= 100;

        return $data;
    }
}
