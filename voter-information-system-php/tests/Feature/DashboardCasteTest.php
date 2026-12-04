<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\Voter;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardCasteTest extends TestCase
{
    use RefreshDatabase;

    public function test_caste_chart_from_recorded_caste_only_for_sensitive_reports(): void
    {
        config(['voters.admin.username' => 'admin', 'voters.admin.password' => 'admin@123', 'voters.lookup_cache_seconds' => 0, 'voters.outreach.birthday_popup' => false]);
        (new DemoSeeder())->run(25);
        Voter::where('assembly_no', 45)->update(['caste' => null]);
        $ids = Voter::where('assembly_no', 45)->orderBy('id')->pluck('id')->all();
        Voter::whereIn('id', array_slice($ids, 0, 5))->update(['caste' => 'Jat']);
        Voter::whereIn('id', array_slice($ids, 5, 3))->update(['caste' => ' Brahmin ']);
        foreach (range(1, 14) as $i) Voter::where('id', $ids[7 + $i])->update(['caste' => 'Caste ' . $i]);   // more than the top 12

        $this->post('/login', ['username' => 'admin', 'password' => 'admin@123']);
        $c = $this->get('/dashboard/data?assemblyNo=45')->json('caste');
        $this->assertSame('Jat', $c['labels'][0]);
        $this->assertSame(5, $c['series'][0]['data'][0]);
        $this->assertSame('Brahmin', $c['labels'][1]);   // spaces trimmed
        $this->assertSame(t('dash.casteOther', 4), $c['labels'][12]);
        $this->assertSame(t('dash.casteNone'), end($c['labels']));
        $this->assertSame(22, $c['recorded']);
        $this->assertSame(Voter::where('assembly_no', 45)->count(), $c['total']);
        $this->get('/dashboard?assemblyNo=45')->assertOk()->assertSee('chartCaste', false);

        // sub castes: across castes "sub (caste)"; narrowed to one caste; blank sub caste = not recorded
        Voter::whereIn('id', array_slice($ids, 0, 3))->update(['sub_caste' => 'Sangwan']);
        Voter::whereIn('id', array_slice($ids, 3, 1))->update(['sub_caste' => 'Dalal']);
        Voter::whereIn('id', array_slice($ids, 5, 2))->update(['sub_caste' => 'Gaur']);
        $sc = $this->get('/dashboard/data?assemblyNo=45')->json('subCaste');
        $this->assertSame(['Sangwan (Jat)', 'Gaur (Brahmin)', 'Dalal (Jat)'], array_slice($sc['labels'], 0, 3));
        $this->assertSame(6, $sc['recorded']);
        $this->assertSame(22, $sc['total']);   // voters with a caste
        $jat = $this->get('/dashboard/data?assemblyNo=45&subCasteOf=Jat')->json('subCaste');
        $this->assertSame(['Sangwan', 'Dalal', t('dash.casteNone')], $jat['labels']);
        $this->assertSame([3, 1, 1], $jat['series'][0]['data']);
        $this->get('/dashboard?assemblyNo=45&subCasteOf=Jat')->assertOk()->assertSee('chartSubCaste', false);

        // a viewer (no sensitive reports) gets neither the chart nor the numbers
        $this->post('/admin/users', ['username' => 'ravi', 'full_name' => 'Ravi', 'newPassword' => 'secret@123', 'enabled' => 1,
            'roleIds' => [Role::where('code', 'VIEWER')->value('id')]]);
        $this->post('/logout');
        $this->post('/login', ['username' => 'ravi', 'password' => 'secret@123']);
        $this->assertNull($this->get('/dashboard/data?assemblyNo=45')->json('caste'));
        $this->assertNull($this->get('/dashboard/data?assemblyNo=45&subCasteOf=Jat')->json('subCaste'));
        $this->get('/dashboard?assemblyNo=45')->assertOk()->assertDontSee('chartCaste', false)->assertDontSee('chartSubCaste', false);
    }
}
