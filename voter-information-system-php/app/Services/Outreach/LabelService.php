<?php

namespace App\Services\Outreach;

use App\Models\Voter;
use App\Support\Area;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Address labels for envelopes (Reports > Address labels), in the local language (English where the local value is
 * missing): name / S/o, D/o, W/o + relative / house no., address / state, pincode.
 */
class LabelService
{
    public const SOURCES = ['voters', 'houses', 'birthdays'];
    public const MAX = 2000;
    /** A4 sticker sheets: labels => [columns, rows, label width, label height, left margin, top margin, column pitch] in mm. */
    public const SHEETS = [
        14 => [2, 7, 99.1, 38.1, 4.65, 15.15, 101.6],
        16 => [2, 8, 99.1, 33.9, 4.65, 12.9, 101.6],
        21 => [3, 7, 63.5, 38.1, 7.2, 15.15, 66.04],
        24 => [3, 8, 63.5, 33.9, 7.2, 12.9, 66.04],
    ];

    /** "S/o", "D/o", "W/o" (father / mother by the voter's gender, husband), else "C/o". */
    public static function relation(Voter $v): string
    {
        return match ($v->relation_type) {
            'HUSBAND' => 'W/o',
            'FATHER', 'MOTHER' => match (strtoupper((string) $v->gender)) { 'MALE' => 'S/o', 'FEMALE' => 'D/o', default => 'C/o' },
            default => 'C/o',
        };
    }

    /** State per assembly from Masters > Assemblies, unless Admin > Settings gives one (e.g. in Hindi). */
    private static function states(): array
    {
        static $s = null;
        if ($s !== null) return $s;
        try { $s = Schema::hasTable('assemblies') ? DB::table('assemblies')->pluck('state', 'assembly_no')->map(fn ($x) => (string) $x)->all() : []; } catch (\Throwable) { $s = []; }
        return $s;
    }

    /** The four lines of one label. */
    public static function lines(Voter $v, ?string $name = null): array
    {
        $rel = $v->relative_name_local ?: $v->relative_name;
        $local = trim((string) $v->address_local) !== '';
        $addr = trim(implode(', ', array_filter([$v->house_no ? ($local ? 'मकान नं. ' : 'H.No. ') . $v->house_no : null, $local ? $v->address_local : $v->address],
            fn ($x) => $x !== null && trim((string) $x) !== '')));
        $state = (string) (config('voters.outreach.label_state') ?: (self::states()[(int) $v->assembly_no] ?? ''));
        return [
            $name ?? ($v->name_local ?: $v->name),
            $rel ? self::relation($v) . ' ' . $rel : '',
            $addr,
            trim(implode(', ', array_filter([trim($state), trim((string) $v->pincode)], fn ($x) => $x !== ''))),
        ];
    }

    /**
     * Labels for an area: every voter, one per house (head of the house "एवं परिवार"), or the birthdays of today and the
     * next 7 days. Returns [list of 4-line labels, more-than-MAX flag].
     */
    public function labels(string $source, ?int $a, ?int $ward, ?int $booth): array
    {
        if ($source === 'houses') {
            $more = false;
            $houses = app(FestivalService::class)->houses($a, $ward, $booth, 'all', $more);
            return [array_map(fn ($h) => self::lines($h['head'], FestivalService::addressee($h['head'])), $houses), $more];
        }
        if ($source === 'birthdays') {
            $rows = app(BirthdayService::class)->voters($a, $ward, $booth, 'week');
            return [array_map(fn ($r) => self::lines($r['voter']), $rows), count($rows) >= BirthdayService::MAX];
        }
        $q = Area::apply(Voter::query())->where(fn ($w) => $w->where('deleted', false)->orWhereNull('deleted'))
            ->when($a, fn ($x) => $x->where('assembly_no', $a))->when($ward, fn ($x) => $x->where('ward_no', $ward))->when($booth, fn ($x) => $x->where('booth_no', $booth))
            ->orderBy('assembly_no')->orderBy('booth_no')->orderBy('serial_no')->limit(self::MAX + 1)->get();
        return [$q->take(self::MAX)->map(fn ($v) => self::lines($v))->all(), $q->count() > self::MAX];
    }
}
