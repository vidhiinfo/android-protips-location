<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class Lookup extends Model
{
    public $timestamps = false;

    protected $fillable = ['group', 'value', 'label', 'color', 'sort', 'active', 'locked'];

    protected $casts = ['active' => 'boolean', 'locked' => 'boolean'];

    /** Groups shown on the Settings → Dropdown lists screen. */
    public const GROUPS = [
        'level' => 'Organisation levels',
        'member_type' => 'Member types',
        'member_status' => 'Member statuses',
        'gender' => 'Gender',
        'profession' => 'Professions',
        'education' => 'Education',
        'petition_category' => 'Petition categories',
        'petition_status' => 'Petition statuses',
        'priority' => 'Priorities',
        'schedule_kind' => 'Schedule entry types',
        'schedule_status' => 'Schedule statuses',
        'visitor_status' => 'Visitor statuses',
        'task_status' => 'Task statuses',
        'contact_category' => 'VIP contact categories',
        'letter_status' => 'Letter statuses',
        'eq_status' => 'Railway EQ: statuses',
        'rail_class' => 'Railway EQ: travel classes',
        'rail_addressee' => 'Railway EQ: letter addressed to',
        'transfer_status' => 'Transfer request statuses',
        'transfer_reason' => 'Transfer reasons',
        'transfer_service' => 'Transfer: service / cadre',
        'parl_session' => 'Parliament: sessions',
        'parl_house' => 'Parliament: houses',
        'parl_q_type' => 'Parliament: question / intervention types',
        'parl_status' => 'Parliament: question statuses',
        'parl_ministry' => 'Parliament: ministries',
        'mplads_category' => 'MPLADS work categories',
        'mplads_status' => 'MPLADS work statuses',
        'comm_mode' => 'Letter / communication modes',
        'gov_dept_type' => 'Government department types',
        'biodata_category' => 'Biodata categories',
        'biodata_source' => 'Biodata received via',
        'biodata_status' => 'Biodata statuses',
    ];

    protected static function booted(): void
    {
        static::saved(fn () => Cache::forget('office.lookups'));
        static::deleted(fn () => Cache::forget('office.lookups'));
    }

    private static bool $reloaded = false;

    /**
     * All lists, cached. If a list that is asked for is not in the cache (e.g. rows were added straight
     * into the database through phpMyAdmin), the cache is rebuilt once per request.
     */
    private static function cached(?string $group = null): array
    {
        $all = static::loadAll();
        if ($group !== null && ! isset($all[$group]) && ! static::$reloaded) {
            static::$reloaded = true;
            Cache::forget('office.lookups');
            $all = static::loadAll();
        }

        return $all;
    }

    /** All lookups grouped, as plain arrays (cache-safe). */
    private static function loadAll(): array
    {
        return Cache::rememberForever('office.lookups', fn () => static::query()
            ->orderBy('sort')->orderBy('label')->get(['group', 'value', 'label', 'color', 'active'])
            ->map(fn ($l) => ['group' => $l->group, 'value' => $l->value, 'label' => $l->label, 'color' => $l->color, 'active' => (bool) $l->active])
            ->groupBy('group')->map(fn ($g) => $g->values()->all())->all());
    }

    /** @return array<string,string> value => label, active only, in configured order */
    public static function options(string $group, bool $includeInactive = false): array
    {
        $all = static::cached($group);

        return collect($all[$group] ?? [])
            ->filter(fn ($l) => $includeInactive || $l['active'])
            ->pluck('label', 'value')->all();
    }

    public static function color(string $group, ?string $value): string
    {
        $all = static::cached($group);
        $c = collect($all[$group] ?? [])->firstWhere('value', $value)['color'] ?? null;

        return in_array($c, ['gray', 'blue', 'green', 'amber', 'red'], true) ? $c : 'gray';
    }

    public static function label(string $group, ?string $value): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        return static::options($group, true)[$value] ?? $value;
    }
}
