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

        // a viewer (no sensitive reports) gets neither the chart nor the numbers
        $this->post('/admin/users', ['username' => 'ravi', 'full_name' => 'Ravi', 'newPassword' => 'secret@123', 'enabled' => 1,
            'roleIds' => [Role::where('code', 'VIEWER')->value('id')]]);
        $this->post('/logout');
        $this->post('/login', ['username' => 'ravi', 'password' => 'secret@123']);
        $this->assertNull($this->get('/dashboard/data?assemblyNo=45')->json('caste'));
        $this->get('/dashboard?assemblyNo=45')->assertOk()->assertDontSee('chartCaste', false);
    }
}
