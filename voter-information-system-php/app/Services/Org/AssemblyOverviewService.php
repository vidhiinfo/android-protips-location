<?php

namespace App\Services\Org;

use App\Models\Mandal;
use App\Models\Worker;
use App\Services\Reports\AnalyticsService;
use App\Support\WorkerRoles;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Assembly overview: one row per booth (roll, survey, grade, organisation, grievances, poll-day turnout) with the same
 * on track / needs work / behind flag as the Lok Sabha overview, the assembly totals, and the booths grouped by mandal.
 */
class AssemblyOverviewService
{
    /** Booth flag: on track needs both, behind when the survey is below its floor or the booth has no president. */
    public const GREEN_SURVEY = LokSabhaService::GREEN_SURVEY, RED_SURVEY = LokSabhaService::RED_SURVEY;

    private static function pct($a, $b): float { return $b ? round(1000 * $a / $b) / 10 : 0.0; }

    /**
     * @param int $a assembly
     * @param int[] $limit booths the user may see (empty = all)
     */
    public function overview(int $a, array $limit = []): array
    {
        $alive = fn ($q) => $q->where(fn ($x) => $x->where('deleted', false)->orWhereNull('deleted'));
        $voters = [];
        foreach ($alive(DB::table('voters'))->where('assembly_no', $a)->when($limit, fn ($q) => $q->whereIn('booth_no', $limit))
                     ->selectRaw("booth_no, count(*) as n,
                        sum(case when gender = 'FEMALE' then 1 else 0 end) as f,
                        sum(case when mobile is not null and mobile <> '' then 1 else 0 end) as mobile,
                        sum(case when political_status is not null and political_status <> '' then 1 else 0 end) as surveyed,
                        sum(case when " . AnalyticsService::SENTIMENT_SQL . " = 'S' then 1 else 0 end) as s,
                        sum(case when " . AnalyticsService::SENTIMENT_SQL . " = 'O' then 1 else 0 end) as o,
                        sum(case when age between 18 and 19 then 1 else 0 end) as first")
                     ->groupBy('booth_no')->get() as $r) {
            if ($r->booth_no !== null) $voters[(int) $r->booth_no] = (array) $r;
        }
        ksort($voters);
        $booths = array_keys($voters);

        // organisation: presidents and panna pramukh coverage per booth
        $people = Worker::where('active', true)->where('assembly_no', $a)->when($limit, fn ($q) => $q->whereIn('booth_no', $limit))->get();
        $presidents = $people->whereIn('role', WorkerRoles::like('BOOTH_PRESIDENT'))->groupBy(fn ($w) => (int) $w->booth_no);
        $pannaCount = $people->whereIn('role', WorkerRoles::like('PANNA_PRAMUKH'))->groupBy(fn ($w) => (int) $w->booth_no)->map->count();
        $pannaVoters = [];
        foreach ($alive(DB::table('voters as v'))->join('workers as w', 'w.id', '=', 'v.worker_id')->where('v.assembly_no', $a)
                     ->whereIn('w.role', WorkerRoles::like('PANNA_PRAMUKH'))->where('w.active', true)
                     ->when($limit, fn ($q) => $q->whereIn('v.booth_no', $limit))
                     ->selectRaw('v.booth_no, count(*) as c')->groupBy('v.booth_no')->get() as $r) $pannaVoters[(int) $r->booth_no] = (int) $r->c;

        $griev = [];
        if (Schema::hasTable('grievances')) {
            foreach (DB::table('grievances')->where('assembly_no', $a)->whereIn('status', ['OPEN', 'IN_PROGRESS'])->whereNotNull('booth_no')
                         ->selectRaw('booth_no, count(*) as c')->groupBy('booth_no')->get() as $r) $griev[(int) $r->booth_no] = (int) $r->c;
        }

        // poll day: only when marking has started for the current election
        $voted = []; $supVoted = [];
        $e = Schema::hasTable('elections') ? DB::table('elections')->where('current', true)->first() : null;
        if ($e && Schema::hasTable('poll_marks')) {
            foreach (DB::table('poll_marks as pm')->join('voters as v', 'v.id', '=', 'pm.voter_id')->where('pm.election_id', $e->id)->where('v.assembly_no', $a)
                         ->selectRaw("v.booth_no, count(*) as c, sum(case when " . preg_replace('/\bpolitical_status\b/', 'v.political_status', AnalyticsService::SENTIMENT_SQL) . " = 'S' then 1 else 0 end) as s")
                         ->groupBy('v.booth_no')->get() as $r) { $voted[(int) $r->booth_no] = (int) $r->c; $supVoted[(int) $r->booth_no] = (int) $r->s; }
        }
        $pollStarted = array_sum($voted) > 0;

        $mandalOf = [];
        if (OrganisationService::available()) WardMandals::sync($a);
        $mandals = OrganisationService::available() ? Mandal::inUse()->where('assembly_no', $a)->where('active', true)->orderBy(WardMandals::on() ? 'ward_no' : 'name')->get() : collect();
        foreach ($mandals as $m) foreach ($m->boothList() as $b) $mandalOf[$b] ??= $m;

        $cov = \App\Support\Panna::coverage($a);
        $rows = [];
        foreach ($booths as $b) {
            $v = $voters[$b]; $n = (int) $v['n']; $sv = (int) $v['surveyed'];
            $survey = self::pct($sv, $n);
            $pres = $presidents[$b] ?? collect();
            $grade = $sv && $survey >= AnalyticsService::MIN_SURVEYED_PCT
                ? ((100 * ($v['s'] - $v['o']) / $sv) >= AnalyticsService::STRONG ? 'A' : ((100 * ($v['s'] - $v['o']) / $sv) <= AnalyticsService::WEAK ? 'C' : 'B')) : '-';
            $flag = !$n ? 'none' : (($survey < self::RED_SURVEY || $pres->isEmpty()) ? 'red' : ($survey >= self::GREEN_SURVEY ? 'green' : 'amber'));
            $rows[] = ['booth' => $b, 'mandal' => $mandalOf[$b] ?? null, 'voters' => $n, 'womenPct' => self::pct($v['f'], $n), 'first' => (int) $v['first'],
                'mobilePct' => self::pct($v['mobile'], $n), 'surveyPct' => $survey, 'supportPct' => self::pct($v['s'], $sv), 'grade' => $grade,
                'president' => $pres->values(), 'panna' => (int) ($pannaCount[$b] ?? 0), 'pannaPct' => self::pct($pannaVoters[$b] ?? 0, $n),
                'pages' => $cov[$b]['pages'] ?? 0, 'pagesCovered' => $cov[$b]['covered'] ?? 0, 'pagesOpen' => $cov[$b]['open'] ?? '',
                'griev' => $griev[$b] ?? 0, 'turnoutPct' => self::pct($voted[$b] ?? 0, $n), 'supVotedPct' => self::pct($supVoted[$b] ?? 0, (int) $v['s']),
                'flag' => $flag, '_raw' => $v + ['panV' => $pannaVoters[$b] ?? 0, 'voted' => $voted[$b] ?? 0, 'supVoted' => $supVoted[$b] ?? 0]];
        }
        return ['rows' => $rows, 'total' => $this->sum($rows), 'groups' => $this->byMandal($rows, $mandals), 'pollStarted' => $pollStarted];
    }

    /** Totals of a set of booth rows (assembly, or one mandal). */
    public function sum(array $rows): array
    {
        $t = array_fill_keys(['n', 'f', 'first', 'mobile', 'surveyed', 's', 'panV', 'voted', 'supVoted'], 0);
        $withPres = 0; $panna = 0; $griev = 0; $pages = 0; $pagesCovered = 0;
        foreach ($rows as $r) {
            foreach ($t as $k => $_) $t[$k] += (int) ($r['_raw'][$k] ?? 0);
            $withPres += $r['president']->isNotEmpty() ? 1 : 0; $panna += $r['panna']; $griev += $r['griev'];
            $pages += $r['pages']; $pagesCovered += $r['pagesCovered'];
        }
        return ['booths' => count($rows), 'voters' => $t['n'], 'womenPct' => self::pct($t['f'], $t['n']), 'first' => $t['first'],
            'mobilePct' => self::pct($t['mobile'], $t['n']), 'surveyPct' => self::pct($t['surveyed'], $t['n']), 'supportPct' => self::pct($t['s'], $t['surveyed']),
            'withPresident' => $withPres, 'presidentPct' => self::pct($withPres, count($rows)), 'panna' => $panna, 'pannaPct' => self::pct($t['panV'], $t['n']),
            'pages' => $pages, 'pagesCovered' => $pagesCovered, 'griev' => $griev, 'turnoutPct' => self::pct($t['voted'], $t['n']), 'supVotedPct' => self::pct($t['supVoted'], $t['s']),
            'flags' => array_count_values(array_column($rows, 'flag')), 'grades' => array_count_values(array_column($rows, 'grade'))];
    }

    /** Booths grouped by mandal (mandals in name order, then booths in no mandal). */
    private function byMandal(array $rows, $mandals): array
    {
        $groups = [];
        foreach ($mandals as $m) {
            $mine = array_values(array_filter($rows, fn ($r) => $r['mandal'] && $r['mandal']->id === $m->id));
            if ($mine) $groups[] = ['mandal' => $m, 'rows' => $mine, 'total' => $this->sum($mine)];
        }
        $rest = array_values(array_filter($rows, fn ($r) => !$r['mandal']));
        if ($rest) $groups[] = ['mandal' => null, 'rows' => $rest, 'total' => $this->sum($rest)];
        return $groups;
    }
}
