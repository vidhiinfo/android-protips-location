<?php

namespace Tests\Feature;

use App\Models\GovDepartment;
use App\Models\MpladsWork;
use App\Models\Setting;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

class MpladsTest extends OfficeTestCase
{
    private function work(array $over = []): MpladsWork
    {
        return MpladsWork::create($over + ['financial_year' => MpladsWork::fyFor(), 'title' => 'CC road in Rampur', 'status' => 'proposed',
            'state_id' => $this->up->id, 'district_id' => $this->lucknow->id, 'estimated_cost' => 750000]);
    }

    public function test_create_work_with_reference_and_fund_summary(): void
    {
        $this->actingAs($this->admin())->post('/mplads', [
            'financial_year' => MpladsWork::fyFor(), 'title' => 'Handpumps', 'status' => 'proposed', 'estimated_cost' => 450000,
            'state_id' => $this->up->id, 'district_id' => $this->lucknow->id, 'category' => 'drinking_water',
        ])->assertRedirect();
        $w = MpladsWork::first();
        $this->assertMatchesRegularExpression('/^MPL-\d{4}-\d{5}$/', $w->reference_no);
        $this->get('/mplads')->assertOk()->assertSee('Handpumps')->assertSee('₹5,00,00,000');
    }

    public function test_outgoing_letter_sets_due_date_and_status_and_reply_closes_it(): void
    {
        Storage::fake('local');
        $da = GovDepartment::where('name', 'like', 'District Magistrate%')->first();
        $w = $this->work();
        $this->actingAs($this->admin());

        $this->post(route('mplads.communications.store', $w), ['direction' => 'outgoing', 'department_id' => $da->id,
            'comm_date' => today()->toDateString(), 'letter_no' => 'MPL/1', 'subject' => 'Recommendation', 'body' => 'Text'])->assertRedirect();
        $sent = $w->communications()->first();
        $this->assertSame(today()->addDays(15)->toDateString(), $sent->reply_due_on->toDateString());
        $this->assertSame('recommended', $w->fresh()->status);
        $this->get(route('mplads.communications.letter', $sent))->assertOk()->assertSee('श्री अमरपाल मौर्य')->assertSee('MPL/1')->assertSee('Recommendation');

        // Reply with scanned letter + sanction
        $this->post(route('mplads.communications.store', $w), ['direction' => 'incoming', 'department_id' => $da->id,
            'comm_date' => today()->toDateString(), 'subject' => 'Sanction order', 'status' => 'sanctioned', 'sanctioned_amount' => 700000,
            'documents' => [UploadedFile::fake()->create('scan.pdf', 200, 'application/pdf'), UploadedFile::fake()->image('page2.jpg')]])->assertRedirect();
        $this->assertNotNull($sent->fresh()->replied_at);
        $w->refresh();
        $this->assertSame('sanctioned', $w->status);
        $this->assertEquals(700000, (float) $w->sanctioned_amount);
        $reply = $w->communications()->where('direction', 'incoming')->first();
        $this->assertSame($sent->id, $reply->in_reply_to);
        $this->assertCount(2, $reply->documents);
        $this->get(route('mplads.documents.show', $reply->documents->first()))->assertOk();
    }

    public function test_overdue_letters_are_flagged_and_reminder_is_prefilled(): void
    {
        $w = $this->work(['status' => 'recommended']);
        $c = $w->communications()->create(['direction' => 'outgoing', 'comm_date' => today()->subDays(30), 'reply_due_on' => today()->subDays(5),
            'subject' => 'Recommendation', 'letter_no' => 'MPL/9']);
        $this->assertTrue($c->isOverdue());
        $this->actingAs($this->admin())->get('/mplads?overdue=1')->assertSee('CC road in Rampur')->assertSee('1 overdue');
        $this->get(route('mplads.show', [$w, 'compose' => 'reminder', 'ref' => $c->id]))->assertOk()
            ->assertSee('स्मरण पत्र')->assertSee('MPL/9');
        $this->get('/')->assertSee('MPLADS replies overdue');
    }

    public function test_entitlement_and_templates_are_configurable(): void
    {
        Setting::put('mplads_annual_entitlement', 70000000);
        Setting::put('mplads_letter_template', 'Custom letter for {work} at {location}');
        $w = $this->work();
        $this->actingAs($this->admin())->get('/mplads')->assertSee('₹7,00,00,000');
        $this->get(route('mplads.show', $w))->assertSee('Custom letter for CC road in Rampur at');
    }

    public function test_state_admin_has_no_access_by_default_and_departments_directory(): void
    {
        $this->actingAs($this->stateAdmin())->get('/mplads')->assertForbidden();
        $this->actingAs($this->admin())->get('/departments')->assertOk()->assertSee('Rural Engineering Department');
        $this->post('/departments', ['name' => 'Irrigation Department', 'officer_designation' => 'Executive Engineer'])->assertRedirect();
        $this->assertDatabaseHas('gov_departments', ['name' => 'Irrigation Department']);
    }

    public function test_system_update_page_runs_migrations_for_super_admin_only(): void
    {
        $this->actingAs($this->makeUser('national_staff'))->post('/settings/system/update')->assertForbidden();
        $this->actingAs($this->admin())->get('/settings?tab=system')->assertOk()->assertSee('Up to date');
        $this->post('/settings/system/update')->assertRedirect()->assertSessionHas('ok', 'Database is up to date.');
    }

    public function test_api_lists_works_and_accepts_photographed_letter(): void
    {
        Storage::fake('local');
        $w = $this->work();
        $admin = $this->admin();
        $token = $this->postJson('/api/v1/login', ['username' => $admin->username, 'password' => 'Secret123', 'device_name' => 't'])->json('token');
        $h = ['Authorization' => "Bearer $token", 'Accept' => 'application/json'];

        $this->get('/api/v1/mplads', $h)->assertOk()->assertJsonPath('data.0.reference_no', $w->reference_no);
        $this->get('/api/v1/meta', $h)->assertOk()->assertJsonStructure(['departments' => [['id', 'name']]]);
        $this->post("/api/v1/mplads/{$w->id}/communications", ['direction' => 'incoming', 'comm_date' => today()->toDateString(),
            'subject' => 'Reply from DM', 'documents' => [UploadedFile::fake()->image('p1.jpg'), UploadedFile::fake()->image('p2.jpg')]], $h)->assertCreated();
        $detail = $this->get("/api/v1/mplads/{$w->id}", $h)->assertOk()->json();
        $this->assertSame('Reply from DM', $detail['communications'][0]['subject']);
        $this->assertCount(2, $detail['communications'][0]['documents']);
        $this->get($detail['communications'][0]['documents'][0]['url'], $h)->assertOk();

        $sa = $this->stateAdmin();
        $t2 = $this->postJson('/api/v1/login', ['username' => $sa->username, 'password' => 'Secret123', 'device_name' => 't'])->json('token');
        $this->app['auth']->forgetGuards();
        $this->get('/api/v1/mplads', ['Authorization' => "Bearer $t2", 'Accept' => 'application/json'])->assertForbidden();
    }

    public function test_dashboard_still_works_before_the_database_update(): void
    {
        Schema::drop('mplads_documents');
        Schema::drop('mplads_communications');
        $this->actingAs($this->admin())->get('/')->assertOk()->assertDontSee('MPLADS replies overdue');
        $this->get('/settings?tab=system')->assertOk();
    }
}
