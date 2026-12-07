<?php

namespace Tests\Feature;

use App\Models\{BoothResult, Candidate, Election, SeatBoothResult, SeatPoll, SeatTotal};
use App\Services\Results\ResultService;
use App\Support\Level;
use Database\Seeders\{Mcd2022ResultsSeeder, McdDemoSeeder};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** MCD 2022 ward-wise official result (SEC Delhi Form 7 + Form 18) loaded into Results. */
class Mcd2022ResultsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['voters.admin.username' => 'admin', 'voters.admin.password' => 'admin@123', 'voters.branding.level' => 'mcd']);
        Level::applyToConfig();
        (new McdDemoSeeder())->run(25);
        (new Mcd2022ResultsSeeder())->run();
    }

    private function election(): Election { return Election::where('name', 'MCD General Election 2022')->sole(); }

    public function test_data_file_adds_up_ward_by_ward(): void
    {
        $d = json_decode(file_get_contents(base_path(Mcd2022ResultsSeeder::FILE)), true);
        $this->assertCount(250, $d['wards']);
        $this->assertSame(range(1, 250), array_column($d['wards'], 'ward_no'));
        foreach ($d['wards'] as $w) {
            $this->assertSame($w['valid'], array_sum(array_column($w['candidates'], 'votes')), "ward {$w['ward_no']}");
            $this->assertSame('NOTA', end($w['candidates'])['party']);
            $this->assertSame(range(1, count($w['candidates'])), array_column($w['candidates'], 'ballot_no'));
            foreach ($w['candidates'] as $i => $c) {
                if (isset($w['booths'])) $this->assertSame($c['votes'], array_sum(array_map(fn ($b) => $b['votes'][$i], $w['booths'])), "ward {$w['ward_no']} booth-wise");
            }
        }
    }

    public function test_all_250_wards_with_official_winners(): void
    {
        $e = $this->election();
        $this->assertSame(1599, Candidate::where('election_id', $e->id)->count());
        $this->assertSame(250, SeatPoll::where('election_id', $e->id)->count());
        $this->assertSame(0, BoothResult::where('election_id', $e->id)->count(), 'demo booth figures replaced by the real result');
        $seats = [];
        foreach (app(ResultService::class)->electionContests($e) as $c) {
            $this->assertTrue($c['complete']);
            $this->assertNotNull($c['official']);
            $this->assertSame($c['official']->valid_votes, $c['total_votes']);
            $p = $c['winner']['candidate']->partyShort();
            $seats[$p] = ($seats[$p] ?? 0) + 1;
        }
        ksort($seats);
        $this->assertSame(['AAP' => 134, 'BJP' => 104, 'INC' => 9, 'IND' => 3], $seats);
        $this->assertSame(250, count(app(ResultService::class)->seats($e)));
    }

    public function test_ward_90_moti_nagar_and_reload_is_idempotent(): void
    {
        $e = $this->election();
        $c = app(ResultService::class)->contest($e, 90);
        $this->assertSame('Moti Nagar', $c['assembly_name']);
        $this->assertNotEmpty($c['winner']['candidate']->name_local);
        (new Mcd2022ResultsSeeder())->run();
        $this->assertSame(1599, Candidate::where('election_id', $e->id)->count());
        $this->assertSame(1599, SeatTotal::where('election_id', $e->id)->count());
        $this->assertSame($c['margin'], app(ResultService::class)->contest($e, 90)['margin']);
    }

    public function test_booth_rows_take_precedence_and_screens_show_official_result(): void
    {
        $e = $this->election();
        $this->post('/login', ['username' => 'admin', 'password' => 'admin@123', 'assemblyNo' => 90])->assertRedirect();
        $html = $this->get("/results/contest?electionId={$e->id}&assemblyNo=90")->assertOk()->getContent();
        $this->assertStringContainsString('Official result', $html);
        $this->assertStringContainsString('SEC Delhi Form 18', $html);
        $this->get("/results?electionId={$e->id}")->assertOk()->assertSee('Official result');
        $cand = Candidate::where('election_id', $e->id)->where('assembly_no', 90)->orderBy('ballot_no')->first();
        BoothResult::create(['election_id' => $e->id, 'assembly_no' => 90, 'booth_no' => 1, 'candidate_id' => $cand->id, 'votes' => 7]);
        $c = app(ResultService::class)->contest($e, 90);
        $this->assertNull($c['official']);
        $this->assertSame(7, $c['total_votes']);
    }

    public function test_booth_wise_wards_from_form_17(): void
    {
        $e = $this->election();
        $svc = app(ResultService::class);
        foreach ([85 => [55, 5], 86 => [46, 16], 87 => [46, 12], 88 => [42, 1], 89 => [61, 12], 90 => [51, 3], 91 => [55, 13], 92 => [56, 48], 93 => [50, 55], 94 => [57, 26], 95 => [61, 11], 96 => [58, 18], 97 => [47, 12]] as $ward => [$booths, $postal]) {
            $c = $svc->contest($e, $ward);
            $this->assertCount($booths, $c['booths'], "ward $ward polling stations");
            $this->assertSame([$booths, $booths], [$c['booths_reported'], $c['booths_total']]);
            $all = array_merge($c['booths'], $c['booths_extra']);
            $this->assertSame($c['total_votes'], array_sum(array_column($all, 'total')), "ward $ward booth rows add up to the official total");
            foreach ($c['totals'] as $t) $this->assertSame($t['votes'], array_sum(array_map(fn ($b) => $b['votes'][$t['candidate']->id] ?? 0, $all)));
            $post = array_values(array_filter($c['booths_extra'], fn ($b) => $b['kind'] === 'postal'));
            $this->assertSame($postal, $post[0]['total']);
        }
        $c = $svc->contest($e, 89);
        $this->assertContains('54A', array_column($c['booths'], 'booth_no'));
        $b1 = $c['booths'][0];
        $this->assertSame(['1', 423], [$b1['booth_no'], $b1['total']]);
        $this->assertSame('AAP', $b1['leader']->partyShort());   // booth 1: RAKESH JOSHI (AAP) 205, RAJEEV GIROTRA (BJP) 185
        $this->assertSame(['56+'], array_column(array_filter($svc->contest($e, 91)['booths_extra'], fn ($b) => $b['kind'] === 'combined'), 'booth_no'));
        $this->assertSame([], $svc->contest($e, 1)['booths'], 'wards not read yet keep ward totals only');
        $this->post('/login', ['username' => 'admin', 'password' => 'admin@123', 'assemblyNo' => 90])->assertRedirect();
        $html = $this->get("/results/contest?electionId={$e->id}&assemblyNo=90")->assertOk()->getContent();
        $this->assertStringContainsString('Postal ballots', $html);
        $this->assertStringContainsString('booth-wise figures from the official result sheets', $html);
        (new Mcd2022ResultsSeeder())->run();
        $this->assertSame((56 * 6) + (47 * 6) + (47 * 4) + (43 * 5) + (62 * 5) + (52 * 6) + (57 * 8) + (57 * 5) + (51 * 8) + (58 * 4) + (62 * 8) + (59 * 5) + (48 * 7), SeatBoothResult::where('election_id', $e->id)->count(), 'reload replaces, not duplicates');
    }
}
