<?php

namespace App\Services\Reports;

use App\Models\Election;
use App\Services\Results\ResultService;
use Illuminate\Support\Facades\DB;

/** Data for the campaign dashboard charts (same JSON shape as the Java version, used by public/js/dashboard.js). */
class DashboardService
{
    public function __construct(private ReportService $reports, private ResultService $results) {}

    public const CASTE_TOP = 12;
    public const CASTE_BOOTH_TOP = 7;   // categorical slots; more castes fold into "Other castes"

    private static function pct($p, $w): float { return $w ? round(1000 * $p / $w) / 10 : 0.0; }
    private static function series(string $name, string $role, array $data): array { return compact('name', 'role', 'data'); }

    public function build(int $a, ?Election $e, ?string $focusParty, ?int $ward = null, ?string $subOf = null): array
    {
        $this->reports->ward = $ward;   // booth figures of the chosen ward only
        $w = fn ($q) => $q->when($ward !== null, fn ($q) => $q->where('ward_no', $ward));
        $booths = []; $male = []; $female = []; $other = []; $young = []; $mobile = []; $boothVoters = [];
        $total = $withMobile = $youngAll = $seniorAll = $otherAll = 0;
        foreach ($this->reports->boothRows($a) as $x) {
            $booths[] = (string) $x->booth_no;
            $boothVoters[$x->booth_no] = (int) $x->total;
            $male[] = (int) $x->male; $female[] = (int) $x->female; $other[] = (int) $x->other;
            $mobile[] = self::pct($x->with_mobile, $x->total); $young[] = (int) $x->young;
            $total += $x->total; $withMobile += $x->with_mobile; $youngAll += $x->young; $seniorAll += $x->senior; $otherAll += $x->other;
        }
        $bs = [self::series(t('gender.MALE'), 'male', $male), self::series(t('gender.FEMALE'), 'female', $female)];
        if ($otherAll) $bs[] = self::series(t('gender.OTHER'), 'other', $other);
        $out = [
            'boothVoters' => ['labels' => $booths, 'series' => $bs],
            'mobile' => ['labels' => $booths, 'series' => [self::series(t('report.mobilePct'), 'single', $mobile)]],
            'young' => ['labels' => $booths, 'series' => [self::series(t('dash.tile.young'), 'single', $young)]],
        ];
        $groups = [[18, 25], [26, 35], [36, 45], [46, 60], [61, 200]];
        $ag = array_fill(0, 5, ['MALE' => 0, 'FEMALE' => 0, 'OTHER' => 0]);
        foreach ($w(\App\Support\Area::voters()->selectRaw('age, gender, count(*) as c')->where('assembly_no', $a))->whereNotNull('age')->groupBy('age', 'gender')->get() as $x) {
            $gk = in_array($x->gender, ['MALE', 'FEMALE'], true) ? $x->gender : 'OTHER';   // any other value (third gender, blank) counts as Other
            foreach ($groups as $i => $g) if ($x->age >= $g[0] && $x->age <= $g[1]) { $ag[$i][$gk] += (int) $x->c; break; }
        }
        $as = [self::series(t('gender.MALE'), 'male', array_column($ag, 'MALE')), self::series(t('gender.FEMALE'), 'female', array_column($ag, 'FEMALE'))];
        if ($otherAll) $as[] = self::series(t('gender.OTHER'), 'other', array_column($ag, 'OTHER'));
        $out['ageGender'] = ['labels' => ['18-25', '26-35', '36-45', '46-60', '60+'], 'series' => $as];

        $sizes = array_fill(0, 6, 0); $houses = $big = $housed = 0;
        $rows = $w(\App\Support\Area::voters()->selectRaw('count(*) as c')->where('assembly_no', $a))->whereNotNull('house_no')->where('house_no', '<>', '')
            ->groupBy(DB::raw(\App\Support\Text::HOUSE_KEY_SQL), DB::raw("lower(trim(coalesce(address, '')))"), DB::raw("lower(trim(coalesce(village_ward, '')))"))->get();
        foreach ($rows as $x) { $n = (int) $x->c; $sizes[min($n, 6) - 1]++; $houses++; $housed += $n; if ($n >= 5) $big++; }
        $out['household'] = ['labels' => ['1', '2', '3', '4', '5', '6+'], 'series' => [self::series(t('dash.houses'), 'single', $sizes)]];

        // caste as recorded for each voter (caste census / survey): the largest castes, the rest together, and not recorded.
        // Sensitive: removed by the controller for logins without REPORT_SENSITIVE.
        $castes = []; $blank = 0;
        foreach ($w(\App\Support\Area::voters()->selectRaw("trim(coalesce(caste, '')) as k, count(*) as c")->where('assembly_no', $a))
                     ->groupBy(DB::raw("trim(coalesce(caste, ''))"))->get() as $x) {
            if ($x->k === '') $blank += (int) $x->c; else $castes[$x->k] = ($castes[$x->k] ?? 0) + (int) $x->c;
        }
        arsort($castes);
        $top = array_slice($castes, 0, self::CASTE_TOP, true);
        $rest = array_sum($castes) - array_sum($top);
        $labels = array_map('strval', array_keys($top)); $vals = array_values($top);
        if ($rest) { $labels[] = t('dash.casteOther', count($castes) - count($top)); $vals[] = $rest; }
        if ($blank) { $labels[] = t('dash.casteNone'); $vals[] = $blank; }
        $out['caste'] = $castes ? ['labels' => $labels, 'series' => [self::series(t('dash.voters'), 'single', $vals)],
            'recorded' => array_sum($castes), 'total' => array_sum($castes) + $blank] : null;

        // caste by booth: one stacked bar per booth, the 7 largest castes of the area each with a fixed colour, the rest, not recorded
        $out['casteBooth'] = null;
        if ($castes) {
            $bigCastes = array_slice(array_keys($castes), 0, self::CASTE_BOOTH_TOP);
            $cell = []; $boothList = [];
            foreach ($w(\App\Support\Area::voters()->selectRaw("booth_no, trim(coalesce(caste, '')) as k, count(*) as c")->where('assembly_no', $a))
                         ->groupBy('booth_no', DB::raw("trim(coalesce(caste, ''))"))->orderBy('booth_no')->get() as $x) {
                $b = (string) $x->booth_no; $boothList[$b] = true;
                $col = $x->k === '' ? '_none' : (in_array($x->k, $bigCastes, true) ? $x->k : '_other');
                $cell[$col][$b] = ($cell[$col][$b] ?? 0) + (int) $x->c;
            }
            $bl = array_keys($boothList);
            usort($bl, fn ($x, $y) => (int) $x <=> (int) $y);
            $series = [];
            foreach ($bigCastes as $i => $k) $series[] = self::series((string) $k, 'cat' . ($i + 1), array_map(fn ($b) => $cell[$k][$b] ?? 0, $bl));
            if (!empty($cell['_other'])) $series[] = self::series(t('dash.casteOther', max(0, count($castes) - count($bigCastes))), 'catOther', array_map(fn ($b) => $cell['_other'][$b] ?? 0, $bl));
            if (!empty($cell['_none'])) $series[] = self::series(t('dash.casteNone'), 'catNone', array_map(fn ($b) => $cell['_none'][$b] ?? 0, $bl));
            $out['casteBooth'] = ['labels' => array_map('strval', $bl), 'series' => $series];
        }

        // sub caste as recorded: across all castes ("sub (caste)"), or the sub castes of one caste ($subOf)
        $subOf = $subOf !== null && trim($subOf) !== '' && isset($castes[trim($subOf)]) ? trim($subOf) : null;
        $subs = []; $subBlank = 0;
        $sq = $w(\App\Support\Area::voters()->selectRaw("trim(coalesce(caste, '')) as ca, trim(coalesce(sub_caste, '')) as k, count(*) as c")->where('assembly_no', $a))
            ->when($subOf !== null, fn ($q) => $q->whereRaw("trim(coalesce(caste, '')) = ?", [$subOf]), fn ($q) => $q->whereRaw("trim(coalesce(caste, '')) <> ''"))
            ->groupBy(DB::raw("trim(coalesce(caste, ''))"), DB::raw("trim(coalesce(sub_caste, ''))"))->get();
        foreach ($sq as $x) {
            if ($x->k === '') { $subBlank += (int) $x->c; continue; }
            $label = $subOf !== null ? $x->k : $x->k . ' (' . $x->ca . ')';
            $subs[$label] = ($subs[$label] ?? 0) + (int) $x->c;
        }
        arsort($subs);
        $top = array_slice($subs, 0, self::CASTE_TOP, true);
        $rest = array_sum($subs) - array_sum($top);
        $labels = array_map('strval', array_keys($top)); $vals = array_values($top);
        if ($rest) { $labels[] = t('dash.subOther', count($subs) - count($top)); $vals[] = $rest; }
        if ($subBlank) { $labels[] = t('dash.casteNone'); $vals[] = $subBlank; }
        $out['subCaste'] = $subs ? ['labels' => $labels, 'series' => [self::series(t('dash.voters'), 'single', $vals)], 'of' => $subOf,
            'castes' => array_map('strval', array_keys($castes)), 'recorded' => array_sum($subs), 'total' => array_sum($subs) + $subBlank] : null;

        $scope = array_filter(['assemblyNo' => $a, 'wardNo' => $ward], fn ($v) => $v !== null);
        $to = fn (string $path, array $extra = []) => url($path) . '?' . http_build_query($scope + $extra);
        // every tile opens the list behind its number (same filters as the count)
        $links = [
            'list.totalVoters' => $to('/voters'),
            'report.booths' => $to('/reports/booth-summary'),
            'dash.tile.young' => $to('/voters', ['ageMin' => 18, 'ageMax' => 25]),
            'dash.tile.senior' => $to('/voters', ['ageMin' => 60]),
            'dash.tile.mobile' => $to('/voters', ['hasMobile' => 'true']),
            'dash.tile.households' => $to('/reports/households'),
            'dash.tile.avgHousehold' => $to('/reports/households'),
            'dash.tile.bigHouseholds' => $to('/reports/large-households'),
        ];
        $tiles = [
            'list.totalVoters' => $total, 'report.booths' => count($booths),
            'dash.tile.young' => $youngAll . ' (' . self::pct($youngAll, $total) . '%)',
            'dash.tile.senior' => $seniorAll . ' (' . self::pct($seniorAll, $total) . '%)',
            'dash.tile.mobile' => $withMobile . ' (' . self::pct($withMobile, $total) . '%)',
            'dash.tile.households' => $houses, 'dash.tile.avgHousehold' => $houses ? number_format($housed / $houses, 1) : '0',
            'dash.tile.bigHouseholds' => $big,
        ];

        $el = null;
        if ($e) {
            $c = $this->results->contest($e, $a, $ward);
            if ($c['total_votes'] > 0) {
                $parties = array_values(array_unique(array_map(fn ($t) => $t['candidate']->partyShort(), $c['totals'])));
                $focus = $focusParty && in_array($focusParty, $parties, true) ? $focusParty : $c['winner']['candidate']->partyShort();
                $focusIds = [];
                $pl = []; $ps = [];
                foreach ($c['totals'] as $t) {
                    $pl[] = $t['candidate']->partyShort() . ' - ' . $t['candidate']->name;
                    $ps[] = round($t['share'], 1);
                    if ($t['candidate']->partyShort() === $focus) $focusIds[$t['candidate']->id] = true;
                }
                $bl = []; $margin = []; $turnout = []; $ahead = 0; $focusVotes = 0;
                foreach ($c['booths'] as $b) {
                    $mine = 0; $rival = 0;
                    foreach ($b['votes'] as $cid => $v) { if (isset($focusIds[$cid])) $mine += $v; else $rival = max($rival, $v); }
                    $bl[] = (string) $b['booth_no']; $margin[] = $mine - $rival; if ($mine > $rival) $ahead++;
                    $turnout[] = self::pct($b['total'], $boothVoters[$b['booth_no']] ?? 0);
                }
                foreach ($c['totals'] as $t) if (isset($focusIds[$t['candidate']->id])) $focusVotes += $t['votes'];
                $el = ['name' => $e->name, 'parties' => $parties, 'focusParty' => $focus,
                    'partyShare' => ['labels' => $pl, 'series' => [self::series(t('result.voteSharePct'), 'single', $ps)]],
                    'margin' => ['labels' => $bl, 'series' => [self::series(t('result.margin'), 'diverging', $margin)]],
                    'turnout' => ['labels' => $bl, 'series' => [self::series(t('result.turnoutPct'), 'single', $turnout)]]];
                $tiles['dash.tile.share'] = self::pct($focusVotes, $c['total_votes']) . "% ($focus)";
                $tiles['dash.tile.boothsAhead'] = $ahead . ' / ' . count($c['booths']);
                $links['dash.tile.share'] = $links['dash.tile.boothsAhead'] = $to('/results/contest', ['electionId' => $e->id]);
            }
        }
        $out['election'] = $el;
        $out['tiles'] = array_map(fn ($k, $v) => ['label' => t($k), 'value' => $v, 'url' => $links[$k] ?? null], array_keys($tiles), $tiles);
        $out['text'] = ['booth' => t('col.boothNo'), 'voters' => t('dash.voters'), 'houses' => t('dash.houses'), 'lead' => t('dash.lead'),
            'trail' => t('dash.trail'), 'pct' => '%', 'ageGroup' => t('report.ageGroup'), 'table' => t('dash.showTable'), 'chart' => t('dash.showChart'),
            'party' => t('result.party'), 'caste' => t('col.caste'), 'subCaste' => t('col.subCaste')];
        return $out;
    }
}
