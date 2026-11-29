<?php

namespace App\Support;

use App\Models\Voter;
use App\Models\Worker;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Panna (page) of the electoral roll: 30 serial numbers of a booth. Page 1 = serials 1-30, page 2 = 31-60 ...
 * A panna pramukh looks after one or more pages of one booth (workers.pages, e.g. "3-5, 8"); the voters on those
 * pages are theirs (voters.worker_id).
 */
class Panna
{
    public const SIZE = 30;

    public static function available(): bool
    {
        static $on = null;
        try { return $on ??= Schema::hasColumn('workers', 'pages'); } catch (\Throwable) { return false; }
    }

    public static function of(?int $serial): ?int { return $serial ? intdiv($serial - 1, self::SIZE) + 1 : null; }

    /** [first serial, last serial] of a page. */
    public static function serials(int $page): array { return [($page - 1) * self::SIZE + 1, $page * self::SIZE]; }

    /** SQL for the page of a serial-number column (whole-number division on MySQL and SQLite). */
    public static function sql(string $col = 'serial_no'): string
    {
        return DB::connection()->getDriverName() === 'sqlite' ? "(($col - 1) / " . self::SIZE . " + 1)" : "(($col - 1) DIV " . self::SIZE . " + 1)";
    }

    /** "1-3, 5" -> [1, 2, 3, 5]. */
    public static function parse(?string $s): array { return \App\Models\Mandal::parseBooths($s); }

    /** [1, 2, 3, 5] -> "1-3, 5". */
    public static function format(array $pages): string
    {
        sort($pages); $out = []; $start = $prev = null;
        foreach ($pages as $p) {
            if ($start === null) { $start = $prev = $p; continue; }
            if ($p === $prev + 1) { $prev = $p; continue; }
            $out[] = $start === $prev ? "$start" : "$start-$prev"; $start = $prev = $p;
        }
        if ($start !== null) $out[] = $start === $prev ? "$start" : "$start-$prev";
        return implode(', ', $out);
    }

    /** Number of pages of a booth (from its highest serial number). */
    public static function count(int $a, int $b): int
    {
        $max = (int) Voter::where('assembly_no', $a)->where('booth_no', $b)->max('serial_no');
        return $max ? self::of($max) : 0;
    }

    /** Pages of the booth already given to other active panna pramukhs: [page => worker name]. */
    public static function taken(int $a, int $b, ?int $exceptWorker = null): array
    {
        if (!self::available()) return [];
        $out = [];
        $others = Worker::where('assembly_no', $a)->where('booth_no', $b)->where('active', true)->whereIn('role', WorkerRoles::like('PANNA_PRAMUKH'))
            ->when($exceptWorker, fn ($q) => $q->where('id', '<>', $exceptWorker))->get(['id', 'name', 'pages'])->keyBy('id');
        foreach ($others as $w) foreach (self::parse($w->pages) as $p) $out[$p] = $w->name;
        // panna pramukhs given a serial range: the pages their voters are on
        if ($others->isNotEmpty()) {
            foreach (Voter::where('assembly_no', $a)->where('booth_no', $b)->whereIn('worker_id', $others->keys())->whereNotNull('serial_no')
                         ->selectRaw('worker_id, ' . self::sql() . ' as p')->distinct()->get() as $r) $out[(int) $r->p] ??= $others[$r->worker_id]->name;
        }
        ksort($out);
        return $out;
    }

    /**
     * Page coverage of every booth of an assembly: [booth => ['pages' => total, 'covered' => pages with a panna pramukh,
     * 'open' => "4-6, 9" pages without one]]. A page counts as covered when its voters are given to an active panna pramukh.
     */
    public static function coverage(int $a): array
    {
        $out = [];
        foreach (Voter::where('assembly_no', $a)->whereNotNull('booth_no')->selectRaw('booth_no, max(serial_no) as m')->groupBy('booth_no')->get() as $r) {
            $n = $r->m ? self::of((int) $r->m) : 0;
            $out[(int) $r->booth_no] = ['pages' => $n, 'covered' => 0, 'open' => $n ? self::format(range(1, $n)) : '', '_c' => []];
        }
        foreach (DB::table('voters as v')->join('workers as w', 'w.id', '=', 'v.worker_id')->where('v.assembly_no', $a)->where('w.active', true)
                     ->whereIn('w.role', WorkerRoles::like('PANNA_PRAMUKH'))->whereNotNull('v.serial_no')
                     ->selectRaw('v.booth_no, ' . self::sql('v.serial_no') . ' as p')->distinct()->get() as $r) {
            if (isset($out[(int) $r->booth_no])) $out[(int) $r->booth_no]['_c'][] = (int) $r->p;
        }
        foreach ($out as &$x) {
            $c = array_unique(array_filter($x['_c'], fn ($p) => $p <= $x['pages']));
            $x['covered'] = count($c);
            $x['open'] = $x['pages'] ? self::format(array_values(array_diff(range(1, $x['pages']), $c))) : '';
            unset($x['_c']);
        }
        return $out;
    }

    /**
     * Give serial numbers from..to of the booth to the worker (instead of pages). Returns null when done, else the
     * names of the other panna pramukhs who already have voters in that range.
     */
    public static function assignRange(Worker $w, int $from, int $to): ?string
    {
        $b = (int) $w->booth_no;
        $others = Worker::where('assembly_no', $w->assembly_no)->where('booth_no', $b)->where('active', true)->where('id', '<>', $w->id)
            ->whereIn('role', WorkerRoles::like('PANNA_PRAMUKH'))->pluck('name', 'id');
        $clash = $others->isEmpty() ? collect() : Voter::where('assembly_no', $w->assembly_no)->where('booth_no', $b)->whereBetween('serial_no', [$from, $to])
            ->whereIn('worker_id', $others->keys())->distinct()->pluck('worker_id');
        if ($clash->isNotEmpty()) return $clash->map(fn ($id) => $others[$id])->implode(', ');
        Voter::where('worker_id', $w->id)->where(fn ($q) => $q->where('booth_no', '<>', $b)->orWhereNull('serial_no')
            ->orWhere('serial_no', '<', $from)->orWhere('serial_no', '>', $to))->update(['worker_id' => null]);
        Voter::where('assembly_no', $w->assembly_no)->where('booth_no', $b)->whereBetween('serial_no', [$from, $to])->update(['worker_id' => $w->id]);
        return null;
    }

    /** Give these pages of the booth to the worker: their voters become the worker's, voters on other pages are released. */
    public static function assign(Worker $w, array $pages): int
    {
        $b = (int) $w->booth_no;
        Voter::where('worker_id', $w->id)->where(fn ($q) => $q->where('booth_no', '<>', $b)->orWhereNull('serial_no')
            ->orWhereRaw(self::sql() . ' not in (' . (implode(',', array_map('intval', $pages)) ?: '0') . ')'))->update(['worker_id' => null]);
        if (!$pages) return 0;
        return Voter::where('assembly_no', $w->assembly_no)->where('booth_no', $b)->whereNotNull('serial_no')
            ->whereRaw(self::sql() . ' in (' . implode(',', array_map('intval', $pages)) . ')')->update(['worker_id' => $w->id]);
    }
}
