<?php

namespace Tests\Feature;

use App\Models\{BoothResult, Candidate, Election, SeatPoll, SeatTotal};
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
}
