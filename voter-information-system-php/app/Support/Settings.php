<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Settings the administrator changes on screen (Admin > Settings). They take priority over .env. */
class Settings
{
    private const CACHE = 'vis.app_settings';

    /**
     * Everything an administrator can change on screen: name => [group, config key, type, rule].
     * type: int (rule = [min, max]), bool, enum (rule = choices), text (rule = max length), image (uploaded file, path under public/).
     * Secrets (database, API keys, webhook token) stay in .env on purpose.
     */
    public const SPEC = [
        'messaging_enabled'       => ['messaging', 'voters.messaging.enabled', 'bool', null],
        'task_reminder_channel'   => ['messaging', 'voters.tasks.reminder_channel', 'enum', ['none', 'sms', 'whatsapp']],
        'grievance_alert_channel' => ['messaging', 'voters.grievance.alert_channel', 'enum', ['none', 'sms', 'whatsapp']],
        'offline_keep_days'       => ['offline', 'voters.survey.offline_days', 'int', [1, 30]],
        'field_max_booths'        => ['offline', 'voters.survey.field_max_booths', 'int', [1, 20]],
        'field_session_days'      => ['login', 'voters.security.field_session_days', 'int', [1, 30]],
        'office_session_minutes'  => ['login', 'voters.security.office_session_minutes', 'int', [15, 1440]],
        'otp_required'            => ['login', 'voters.security.otp_required', 'enum', ['none', 'admins', 'all']],
        'show_ward_no'            => ['display', 'voters.show_ward_no', 'bool', null],
        'mandals_follow_wards'    => ['display', 'voters.org.mandals_from_wards', 'bool', null],
        'birthday_days_ahead'     => ['display', 'voters.outreach.birthday_days_ahead', 'int', [0, 60]],
        'birthday_bell'           => ['display', 'voters.outreach.birthday_bell', 'enum', ['weekly', 'daily', 'none']],
        'birthday_whatsapp'       => ['display', 'voters.outreach.birthday_whatsapp', 'longtext', 700],
        'birthday_link_days'      => ['display', 'voters.outreach.birthday_link_days', 'int', [1, 60]],
        'festival_whatsapp'       => ['display', 'voters.outreach.festival_whatsapp', 'longtext', 700],
        'festival_bell_days'      => ['display', 'voters.outreach.festival_bell_days', 'int', [0, 30]],
        'birthday_popup'          => ['display', 'voters.outreach.birthday_popup', 'bool', null],
        'birthday_letterhead'     => ['display', 'voters.outreach.birthday_letterhead', 'file', ['application/pdf', 'image/png', 'image/jpeg']],
        'letterhead_top_mm'       => ['display', 'voters.outreach.letterhead_top_mm', 'int', [0, 150]],
        'letterhead_bottom_mm'    => ['display', 'voters.outreach.letterhead_bottom_mm', 'int', [0, 100]],
        'label_sheet'             => ['display', 'voters.outreach.label_sheet', 'enum', ['14', '16', '21', '24']],
        'label_state'             => ['display', 'voters.outreach.label_state', 'text', 100],
        'first_voter_heading'     => ['display', 'voters.outreach.first_voter_heading', 'text', 200],
        'first_voter_letter'      => ['display', 'voters.outreach.first_voter_letter', 'longtext', 2000],
        'first_voter_whatsapp'    => ['display', 'voters.outreach.first_voter_whatsapp', 'longtext', 700],
        'birthday_from'           => ['display', 'voters.outreach.birthday_from', 'text', 200],
        'birthday_letter'         => ['display', 'voters.outreach.birthday_letter', 'longtext', 2000],
        'app_name'                => ['display', 'voters.branding.app_name', 'text', 100],
        'app_name_local'          => ['display', 'voters.branding.app_name_local', 'text', 100],
        'short_name'              => ['display', 'voters.branding.short_name', 'text', 20],
        'owner'                   => ['display', 'voters.branding.owner', 'text', 100],
        'site_level'              => ['display', 'voters.branding.level', 'enum', ['assembly', 'loksabha']],
        'constituency'            => ['display', 'voters.branding.constituency', 'text', 100],
        'organisation'            => ['display', 'voters.branding.organisation', 'text', 150],
        'organisation_local'      => ['display', 'voters.branding.organisation_local', 'text', 150],
        'rep_photo'               => ['display', 'voters.branding.rep_photo', 'image', null],
        'login_theme'             => ['display', 'voters.branding.login_theme', 'enum', ['auto', 'blue', 'teal', 'saffron', 'maroon', 'green']],
        'login_title'             => ['display', 'voters.branding.login_title', 'text', 120],
        'login_title_local'       => ['display', 'voters.branding.login_title_local', 'text', 120],
        'login_tagline'           => ['display', 'voters.branding.login_tagline', 'text', 250],
        'login_tagline_local'     => ['display', 'voters.branding.login_tagline_local', 'text', 250],
        'app_icon'                => ['display', 'voters.branding.app_icon', 'image', null],
        'scan_enabled'            => ['smart', 'voters.tools.scan', 'bool', null],
        'voice_enabled'           => ['smart', 'voters.tools.voice', 'bool', null],
        'voice_names_lang'        => ['smart', 'voters.tools.voice_names', 'enum', ['en-IN', 'hi-IN', 'pa-IN']],
        'planner_enabled'         => ['planner', 'voters.planner.enabled', 'bool', null],
        'planner_our_party'       => ['planner', 'voters.planner.our_party', 'text', 20],
        'planner_safety_margin'   => ['planner', 'voters.planner.safety_margin', 'int', [0, 30]],
        'planner_supporter_turnout' => ['planner', 'voters.planner.supporter_turnout', 'int', [10, 100]],
        'planner_default_turnout' => ['planner', 'voters.planner.default_turnout', 'int', [20, 95]],
    ];

    /** The value from .env / config files, before any screen setting (shown as the default on the page). */
    private static array $defaults = [];

    public static function envDefault(string $name)
    {
        return array_key_exists($name, self::$defaults) ? self::$defaults[$name] : config(self::SPEC[$name][1]);
    }

    /** Runs at start-up: screen settings override .env. */
    public static function applyToConfig(): void
    {
        foreach (self::SPEC as $name => [$group, $key]) self::$defaults[$name] ??= config($key);
        foreach (self::all() as $name => $raw) {
            if (!isset(self::SPEC[$name]) || $raw === null) continue;
            [, $key, $type] = self::SPEC[$name];
            config([$key => match ($type) { 'int' => (int) $raw, 'bool' => $raw === '1', default => (string) $raw }]);
        }
    }
    public static function all(): array
    {
        // kept for the current request only (one cache read per page)
        if (app()->bound('vis.settings')) return app('vis.settings');
        try {
            $all = Cache::rememberForever(self::CACHE, fn () => Schema::hasTable('app_settings')
                ? DB::table('app_settings')->pluck('value', 'name')->all() : []);
        } catch (\Throwable) {
            $all = [];
        }
        app()->instance('vis.settings', $all);
        return $all;
    }

    public static function get(string $name, ?string $default = null): ?string
    {
        return array_key_exists($name, self::all()) ? self::all()[$name] : $default;
    }

    public static function set(string $name, ?string $value, ?string $by): void
    {
        DB::table('app_settings')->updateOrInsert(['name' => $name], ['value' => $value, 'updated_by' => $by, 'updated_at' => now()]);
        self::flush();
        if (isset(self::SPEC[$name])) {
            self::$defaults[$name] ??= config(self::SPEC[$name][1]);
            [, $key, $type] = self::SPEC[$name];
            config([$key => match ($type) { 'int' => (int) $value, 'bool' => $value === '1', default => (string) $value }]);
        }
    }

    public static function flush(): void { Cache::forget(self::CACHE); app()->forgetInstance('vis.settings'); }

    /** Back to the .env value for one setting. */
    public static function forget(string $name): void
    {
        DB::table('app_settings')->where('name', $name)->delete();
        self::flush();
        if (isset(self::SPEC[$name])) config([self::SPEC[$name][1] => self::envDefault($name)]);
    }
}
