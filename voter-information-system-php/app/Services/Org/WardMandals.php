<?php

namespace App\Services\Org;

use App\Models\Mandal;
use App\Models\Ward;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Mandals that follow wards (Admin > Settings > Mandals follow wards, Delhi sites): each ward of an assembly is a
 * mandal, its booths taken from the voter list and its name from Masters > Wards. Kept in step automatically each
 * time the organisation pages, the assembly overview or the worker form are opened; nobody creates mandals by hand.
 */
class WardMandals
{
    private static array $done = [];

    public static function on(): bool
    {
        return (bool) config('voters.org.mandals_from_wards') && (bool) config('voters.show_ward_no', true)
            && Schema::hasColumn('voters', 'ward_no') && OrganisationService::available() && Schema::hasColumn('mandals', 'ward_no');
    }

    /**
     * Wards of the assembly from the voter list: [ward_no => [booths]]. A booth whose voters fall in several wards goes
     * to the ward holding most of them.
     */
    public static function wards(int $a): array
    {
        $best = [];
        foreach (DB::table('voters')->where('assembly_no', $a)->whereNotNull('ward_no')->whereNotNull('booth_no')
                     ->where(fn ($q) => $q->where('deleted', false)->orWhereNull('deleted'))
                     ->selectRaw('booth_no, ward_no, count(*) as n')->groupBy('booth_no', 'ward_no')->get() as $r) {
            $b = (int) $r->booth_no;
            if (!isset($best[$b]) || $r->n > $best[$b][1]) $best[$b] = [(int) $r->ward_no, (int) $r->n];
        }
        $wards = [];
        foreach ($best as $b => [$w]) $wards[$w][] = $b;
        ksort($wards);
        foreach ($wards as &$list) sort($list);
        return $wards;
    }

    /** Mandal name for a ward: "Ward 90 - Sudershan Park", or "Ward 90" until the ward has a name. */
    public static function name(int $w): string
    {
        $n = Ward::names()[$w] ?? null;
        return $n ? t('org.wardMandalNamed', $w, $n) : t('org.wardMandal', $w);
    }

    /** Bring the assembly's ward mandals in step with the voter list (once per request). */
    public static function sync(int $a): void
    {
        if (!self::on() || isset(self::$done[$a])) return;
        self::$done[$a] = true;
        $wards = self::wards($a);
        $mine = Mandal::where('assembly_no', $a)->whereNotNull('ward_no')->get()->keyBy('ward_no');
        foreach ($wards as $w => $booths) {
            $vals = ['name' => self::name($w), 'booths' => implode(', ', $booths), 'active' => true];
            $m = $mine[$w] ?? null;
            if (!$m) Mandal::create($vals + ['assembly_no' => $a, 'ward_no' => $w, 'created_at' => now()]);
            elseif ($m->name !== $vals['name'] || $m->booths !== $vals['booths'] || !$m->active) $m->update($vals);
        }
        // a ward no longer in the voter list: its mandal is switched off (its in-charge stays linked)
        foreach ($mine as $w => $m) if (!isset($wards[$w]) && $m->active) $m->update(['active' => false]);
    }

    public static function forget(): void { self::$done = []; }
}
