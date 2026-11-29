<?php

namespace Tests\Feature;

use App\Models\Mandal;
use App\Models\Voter;
use App\Models\Worker;
use App\Services\Org\AssemblyOverviewService;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AssemblyOverviewTest extends TestCase
{
    use RefreshDatabase;

    public function test_booths_side_by_side_with_flags_and_mandal_groups(): void
    {
        config(['voters.admin.username' => 'admin', 'voters.admin.password' => 'admin@123']);
        (new DemoSeeder())->run(25);
        Worker::query()->delete();
        $this->post('/login', ['username' => 'admin', 'password' => 'admin@123']);
        Worker::create(['name' => 'Pres One', 'assembly_no' => 45, 'booth_no' => 1, 'role' => 'BOOTH_PRESIDENT', 'active' => true]);
        $pp = Worker::create(['name' => 'Panna One', 'assembly_no' => 45, 'booth_no' => 1, 'role' => 'PANNA_PRAMUKH', 'active' => true]);
        $alive = fn () => Voter::where('assembly_no', 45)->where(fn ($q) => $q->where('deleted', false)->orWhereNull('deleted'));
        $b1 = $alive()->where('booth_no', 1)->pluck('id');
        Voter::whereIn('id', $b1->take(3))->update(['worker_id' => $pp->id]);
        Mandal::create(['assembly_no' => 45, 'name' => 'M North', 'booths' => '1, 2', 'active' => true]);

        $d = app(AssemblyOverviewService::class)->overview(45);
        $rows = collect($d['rows'])->keyBy('booth');
        $this->assertSame($alive()->count(), $d['total']['voters']);
        $this->assertSame($alive()->where('booth_no', 1)->count(), $rows[1]['voters']);
        $this->assertSame('Pres One', $rows[1]['president']->first()->name);
        $this->assertSame(1, $rows[1]['panna']);
        $this->assertSame(round(1000 * 3 / $rows[1]['voters']) / 10, $rows[1]['pannaPct']);
        $this->assertSame('red', $rows[2]['flag'], 'no president: behind');
        $this->assertSame(1, $d['total']['withPresident']);
        $this->assertSame('M North', $d['groups'][0]['mandal']->name);
        $this->assertSame([1, 2], array_column($d['groups'][0]['rows'], 'booth'));
        $this->assertSame($d['total']['voters'], array_sum(array_map(fn ($g) => $g['total']['voters'], $d['groups'])));

        $this->get('/assembly-overview?assemblyNo=45')->assertOk()->assertSee(t('aov.title'))->assertSee('Pres One')->assertSee(t('ls.flag.red'));
        $this->get('/assembly-overview?assemblyNo=45&by=mandal')->assertOk()->assertSee('M North')->assertSee(t('aov.mandalTotal'));
        $this->get('/organisation/45')->assertSee(url('/assembly-overview') . '?assemblyNo=45', false);
        // a login limited to booth 1 sees only booth 1
        $limited = app(AssemblyOverviewService::class)->overview(45, [1]);
        $this->assertSame([1], array_column($limited['rows'], 'booth'));
    }

    public function test_mandals_created_from_wards(): void
    {
        config(['voters.admin.username' => 'admin', 'voters.admin.password' => 'admin@123', 'voters.show_ward_no' => true]);
        (new DemoSeeder())->run(25);
        $this->post('/login', ['username' => 'admin', 'password' => 'admin@123']);
        Voter::where('assembly_no', 45)->update(['ward_no' => 90]);
        Voter::where('assembly_no', 45)->whereIn('booth_no', [1, 2, 3])->update(['ward_no' => 89]);
        // booth 4 mostly in ward 89 too: one voter of it stays in 90
        $b4 = Voter::where('assembly_no', 45)->where('booth_no', 4)->orderBy('id')->pluck('id');
        Voter::whereIn('id', $b4->slice(1))->update(['ward_no' => 89]);
        $this->get('/organisation/45')->assertOk()->assertSee(t('org.fromWards'))->assertSee('name="name[89]"', false);
        $this->post('/organisation/45/mandals-from-wards', ['ward' => [89, 90], 'name' => [89 => 'Karam Pura', 90 => '']])->assertRedirect()->assertSessionHas('success');
        $this->assertSame([1, 2, 3, 4], Mandal::where('name', 'Karam Pura')->firstOrFail()->boothList());
        $w90 = Mandal::where('name', t('org.wardMandal', 90))->firstOrFail()->boothList();
        $this->assertNotContains(4, $w90);
        $this->assertContains(5, $w90);
        // again: same names are updated, not duplicated
        $this->post('/organisation/45/mandals-from-wards', ['ward' => [89], 'name' => [89 => 'Karam Pura']]);
        $this->assertSame(1, Mandal::where('name', 'Karam Pura')->count());
    }
}
