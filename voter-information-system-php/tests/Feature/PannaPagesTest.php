<?php

namespace Tests\Feature;

use App\Models\Voter;
use App\Models\Worker;
use App\Support\Panna;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PannaPagesTest extends TestCase
{
    use RefreshDatabase;

    private int $pick = 0;

    /** EPIC No. of the next voter of booth 1 (a panna pramukh is a voter of the booth). */
    private function epic(int $booth = 1): string
    {
        return Voter::where('assembly_no', 45)->where('booth_no', $booth)->orderByDesc('id')->skip($this->pick++)->value('epic_no');
    }

    public function test_panna_pramukh_gets_pages_of_30_serials(): void
    {
        config(['voters.admin.username' => 'admin', 'voters.admin.password' => 'admin@123']);
        (new DemoSeeder())->run(25);
        Worker::query()->delete();
        $this->post('/login', ['username' => 'admin', 'password' => 'admin@123']);
        // booth 1 with serials spread over 5 pages: 10, 20, 30 ... 
        $ids = Voter::where('assembly_no', 45)->where('booth_no', 1)->orderBy('id')->pluck('id');
        foreach ($ids as $i => $id) Voter::where('id', $id)->update(['serial_no' => ($i + 1) * 10, 'worker_id' => null]);
        $pages = Panna::of(count($ids) * 10);
        $this->assertSame($pages, Panna::count(45, 1));
        $this->assertSame([31, 60], Panna::serials(2));
        $this->assertSame('1-3, 5', Panna::format([5, 1, 2, 3]));

        $this->post('/workers', ['epic_no' => $this->epic(), 'name' => 'Panna A', 'assembly_no' => 45, 'booth_no' => 1, 'role' => 'PANNA_PRAMUKH', 'pages' => '1-2', 'active' => 1])->assertRedirect();
        $a = Worker::orderBy('id')->firstOrFail();
        $this->assertSame('1-2', $a->pages);
        $this->assertSame(Voter::where('booth_no', 1)->where('assembly_no', 45)->whereBetween('serial_no', [1, 60])->count(), Voter::where('worker_id', $a->id)->count());
        // pages already given are refused, other pages are fine
        $this->post('/workers', ['epic_no' => $this->epic(), 'name' => 'Panna B', 'assembly_no' => 45, 'booth_no' => 1, 'role' => 'PANNA_PRAMUKH', 'pages' => '2-3', 'active' => 1])
            ->assertSessionHas('error', t('panna.taken', '2', $a->name));
        $this->post('/workers', ['epic_no' => $this->epic(), 'name' => 'Panna B', 'assembly_no' => 45, 'booth_no' => 1, 'role' => 'PANNA_PRAMUKH', 'pages' => '3', 'active' => 1])->assertRedirect();
        $b = Worker::orderByDesc('id')->firstOrFail();
        $this->assertSame(3, Panna::coverage(45)[1]['covered']);
        $this->assertSame(Panna::format(range(4, $pages)), Panna::coverage(45)[1]['open']);
        $this->get('/organisation/45')->assertSee('3/' . $pages);
        $this->get('/workers/new?assemblyNo=45&role=PANNA_PRAMUKH&boothNo=1')->assertSee(t('panna.free') . ': ' . Panna::format(range(4, $pages)));
        // changing pages moves the voters; clearing them releases the voters
        $this->post('/workers/' . $a->id, ['epic_no' => $this->epic(), 'name' => 'Panna A', 'assembly_no' => 45, 'booth_no' => 1, 'role' => 'PANNA_PRAMUKH', 'pages' => '1', 'active' => 1]);
        $this->assertSame(0, Voter::where('worker_id', $a->id)->where('serial_no', '>', 30)->count());
        $this->post('/workers/' . $b->id, ['epic_no' => $this->epic(), 'name' => 'Panna B', 'assembly_no' => 45, 'booth_no' => 1, 'role' => 'PANNA_PRAMUKH', 'pages' => '', 'active' => 1]);
        $this->assertSame(0, Voter::where('worker_id', $b->id)->count());
        // split: the free pages (2 .. last) go to the panna pramukhs without pages
        $this->post('/workers/panna', ['assemblyNo' => 45, 'boothNo' => 1])->assertSessionHas('success');
        $this->assertSame(Panna::format(range(2, $pages)), $b->fresh()->pages);
        $this->assertSame('1', $a->fresh()->pages);
        $this->assertSame($pages, Panna::coverage(45)[1]['covered']);
    }

    public function test_panna_pramukh_with_a_serial_range(): void
    {
        config(['voters.admin.username' => 'admin', 'voters.admin.password' => 'admin@123']);
        (new DemoSeeder())->run(25);
        Worker::query()->delete();
        $this->post('/login', ['username' => 'admin', 'password' => 'admin@123']);
        $ids = Voter::where('assembly_no', 45)->where('booth_no', 1)->orderBy('id')->pluck('id');
        foreach ($ids as $i => $id) Voter::where('id', $id)->update(['serial_no' => $i + 1, 'worker_id' => null]);
        $this->post('/workers', ['epic_no' => $this->epic(), 'name' => 'Range One', 'assembly_no' => 45, 'booth_no' => 1, 'role' => 'PANNA_PRAMUKH', 'serial_from' => 1, 'serial_to' => 5, 'active' => 1])->assertRedirect();
        $w = Worker::orderBy('id')->firstOrFail();
        $this->assertNull($w->pages);
        $this->assertEquals(range(1, 5), Voter::where('worker_id', $w->id)->orderBy('serial_no')->pluck('serial_no')->all());
        $this->get('/workers/' . $w->id . '/edit')->assertSee('name="serial_from" class="form-control" min="1" value="1"', false);
        // page 1 now counts as taken; an overlapping range is refused
        $this->assertSame([1 => $w->name], Panna::taken(45, 1));
        $this->post('/workers', ['epic_no' => $this->epic(), 'name' => 'Range Two', 'assembly_no' => 45, 'booth_no' => 1, 'role' => 'PANNA_PRAMUKH', 'serial_from' => 4, 'serial_to' => 8, 'active' => 1])
            ->assertSessionHas('error', t('panna.rangeTaken', 4, 8, $w->name));
        $this->post('/workers', ['epic_no' => $this->epic(), 'name' => 'Range Three', 'assembly_no' => 45, 'booth_no' => 1, 'role' => 'PANNA_PRAMUKH', 'serial_from' => 6, 'serial_to' => 8, 'active' => 1])->assertRedirect();
        $this->assertSame(3, Voter::where('worker_id', Worker::orderByDesc('id')->value('id'))->count());
        // an outsider cannot be a panna pramukh: not typed in, not a voter of another booth
        $this->post('/workers', ['name' => 'Typed Name', 'assembly_no' => 45, 'booth_no' => 1, 'role' => 'PANNA_PRAMUKH', 'active' => 1])->assertSessionHas('error', t('panna.mustBeVoter'));
        $v2 = Voter::where('assembly_no', 45)->where('booth_no', 2)->first();
        $this->post('/workers', ['epic_no' => $v2->epic_no, 'assembly_no' => 45, 'booth_no' => 1, 'role' => 'PANNA_PRAMUKH', 'active' => 1])
            ->assertSessionHas('error', t('panna.otherBooth', $v2->name, 2, 1));
        $this->getJson('/voters/pick?q=' . substr($v2->epic_no, 0, 4) . '&assemblyNo=45&boothNo=1&onlyBooth=1')->assertJsonMissing(['epic' => $v2->epic_no]);
    }
}
