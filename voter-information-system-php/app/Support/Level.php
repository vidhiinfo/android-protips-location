<?php

namespace App\Support;

/**
 * Which kind of constituency this installation works on (BRAND_LEVEL in .env, or Admin > Settings > Site level):
 *   assembly = assembly constituencies (Vidhan Sabha), the default
 *   loksabha = a Lok Sabha seat with its assembly segments
 *   mcd      = municipal wards (MCD election): the Ward No is the key and the entry point.
 *
 * In mcd mode the constituency key (the assembly_no column of every table) holds the ward number, so every
 * screen, login, access area, report, analysis, poll day, result and export works per ward without any data
 * conversion. The screens say "Ward" instead of "Assembly" (lang/messages/mcd/*.json), there is no Lok Sabha
 * screen, and the old "Ward No inside an assembly" field is switched off so a ward is never asked for twice.
 */
class Level
{
    public const LEVELS = ['assembly', 'loksabha', 'mcd'];

    /** Admin > Settings that a ward site fixes itself: not shown, not saved (so switching back keeps them as they were). */
    public const MCD_FIXED_SETTINGS = ['show_ward_no', 'mandals_follow_wards'];

    public static function fixedSetting(string $name): bool { return self::mcd() && in_array($name, self::MCD_FIXED_SETTINGS, true); }

    public static function current(): string
    {
        $l = function_exists('config') && app()->bound('config') ? (string) config('voters.branding.level', 'assembly') : 'assembly';
        return in_array($l, self::LEVELS, true) ? $l : 'assembly';
    }

    public static function mcd(): bool { return self::current() === 'mcd'; }

    /** Super admin = a login with the Administrator role (ADMIN). On a ward site only a super admin works on "All Wards". */
    public static function superAdmin(array $roleCodes): bool { return in_array('ADMIN', $roleCodes, true); }

    /** May a login with these roles work without choosing a ward (All Wards)? Always true outside a ward site. */
    public static function mayUseAllWards(array $roleCodes): bool { return !self::mcd() || self::superAdmin($roleCodes); }

    public static function lokSabha(): bool { return self::current() === 'loksabha'; }

    /** Runs at start-up after Admin > Settings: settings that cannot apply to a ward-based site. */
    public static function applyToConfig(): void
    {
        if (!self::mcd()) return;
        config([
            // the ward is the constituency itself: no second "Ward No" inside it (filters, forms, exports, access areas)
            'voters.show_ward_no' => false,
            'voters.org.mandals_from_wards' => false,
        ]);
    }
}
