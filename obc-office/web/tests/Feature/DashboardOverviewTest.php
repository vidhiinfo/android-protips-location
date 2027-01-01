<?php

namespace Tests\Feature;

use App\Models\District;
use App\Models\Petition;
use App\Models\RailwayEqRequest;
use App\Models\State;
use App\Models\TransferCommunication;
use App\Models\TransferRequest;
use Laravel\Sanctum\Sanctum;

class DashboardOverviewTest extends OfficeTestCase
{
    public function test_dashboard_shows_attention_office_cards_and_health(): void
    {
        RailwayEqRequest::create(['received_on' => today(), 'requested_by' => 'Ram', 'pnr' => '2412345678', 'train_no' => '12004', 'journey_date' => today()->addDay(),
            'from_station' => 'LKO', 'to_station' => 'NDLS', 'travel_class' => '3a', 'status' => 'requested', 'passengers' => []]);
        $t = TransferRequest::create(['received_on' => today(), 'employee_name' => 'Asha', 'priority' => 'normal', 'status' => 'recommended',
            'current_state_id' => $this->up->id, 'state_id' => $this->up->id, 'current_district_id' => $this->lucknow->id]);
        TransferCommunication::create(['transfer_id' => $t->id, 'direction' => 'outgoing', 'comm_date' => today()->subDays(30), 'subject' => 'x', 'reply_due_on' => today()->subDay()]);
        Petition::create(['petitioner_name' => 'P', 'received_on' => today(), 'subject' => 's', 'due_date' => today()->subDay(), 'status' => 'received', 'priority' => 'normal', 'state_id' => $this->up->id]);

        $this->actingAs($this->admin())->get('/')->assertOk()
            ->assertSee('Needs attention today')->assertSee('Railway EQ — journey soon, no letter')->assertSee('Transfer replies overdue')
            ->assertSee('Petitions past due date')->assertSee("President's Office")->assertSee('Organisation health')
            ->assertSee('Strength by state')->assertSee('Data quality')->assertSee('full organisation table');
    }

    public function test_state_and_district_admins_see_only_their_area(): void
    {
        $other = State::where('id', '!=', $this->up->id)->first();
        $t = TransferRequest::create(['received_on' => today(), 'employee_name' => 'Far', 'priority' => 'normal', 'status' => 'recommended',
            'current_state_id' => $other->id, 'state_id' => $other->id, 'current_district_id' => District::where('state_id', $other->id)->value('id')]);
        TransferCommunication::create(['transfer_id' => $t->id, 'direction' => 'outgoing', 'comm_date' => today()->subDays(30), 'subject' => 'x', 'reply_due_on' => today()->subDay()]);

        $this->actingAs($this->stateAdmin())->get('/')->assertOk()->assertDontSee('Transfer replies overdue')->assertDontSee('Strength by state');
        $this->actingAs($this->makeUser('district_admin', ['state_id' => $this->up->id, 'district_id' => $this->lucknow->id]))->get('/')->assertOk();
    }

    public function test_app_dashboard_api_includes_new_sections(): void
    {
        Sanctum::actingAs($this->admin());
        $this->getJson('/api/v1/dashboard')->assertOk()
            ->assertJsonStructure(['attention' => [['module', 'label', 'count', 'href', 'tone']], 'office_cards' => [['key', 'title', 'stats']], 'health' => ['top', 'weak', 'quality', 'stale_ids', 'max']])
            ->assertJsonMissingPath('health.by_id');
    }
}
