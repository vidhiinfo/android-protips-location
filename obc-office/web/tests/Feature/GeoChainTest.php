<?php

namespace Tests\Feature;

use App\Models\Block;
use App\Models\District;
use App\Models\TransferRequest;
use App\Models\Visitor;

class GeoChainTest extends OfficeTestCase
{
    public function test_transfer_saves_current_and_desired_chain_and_checks_consistency(): void
    {
        $from = Block::create(['district_id' => $this->lucknow->id, 'name' => 'Bakshi Ka Talab']);
        $otherDistrict = District::where('state_id', '!=', $this->up->id)->first();
        $to = Block::create(['district_id' => $otherDistrict->id, 'name' => 'Far Block']);
        $base = ['received_on' => today()->toDateString(), 'employee_name' => 'Asha', 'priority' => 'normal', 'status' => 'received'];
        $this->actingAs($this->admin());

        $this->post('/transfers', $base + ['current_state_id' => $this->up->id, 'current_district_id' => $otherDistrict->id])->assertSessionHasErrors('current_district_id');
        $this->post('/transfers', $base + ['current_district_id' => $this->lucknow->id, 'current_block_id' => $to->id])->assertSessionHasErrors('current_block_id');
        $this->post('/transfers', $base + ['current_state_id' => $this->up->id, 'current_district_id' => $this->lucknow->id, 'current_block_id' => $from->id,
            'desired_district_id' => $otherDistrict->id, 'desired_block_id' => $to->id, 'desired_posting' => 'PHC'])->assertSessionHasNoErrors();
        $t = TransferRequest::first();
        $this->assertSame($otherDistrict->state_id, $t->desired_state_id, 'state filled from district');
        $this->assertSame($this->up->id, $t->state_id);
        $this->assertStringContainsString('Far Block', $t->desiredPlace());
        $this->get('/transfers?desired_district_id='.$otherDistrict->id)->assertSee('Asha');
        $this->get('/transfers/create')->assertSee('Present posting')->assertSee('Wants to move to')->assertSee('name="desired_block_id"', false);
    }

    public function test_generic_registers_have_the_chain(): void
    {
        $b = Block::create(['district_id' => $this->lucknow->id, 'name' => 'Malihabad']);
        $this->actingAs($this->admin());
        foreach (['/visitors/create', '/schedule/create', '/contacts/create', '/departments/create', '/petitions/create', '/parliament/create'] as $url) {
            $this->get($url)->assertOk()->assertSee('data-state-select', false)->assertSee('data-districts', false);
        }
        $this->post('/visitors', ['name' => 'Gopal', 'visited_at' => now()->format('Y-m-d H:i'), 'status' => 'waiting',
            'state_id' => $this->up->id, 'district_id' => $this->lucknow->id, 'block_id' => $b->id])->assertSessionHasNoErrors();
        $this->assertSame($b->id, Visitor::firstWhere('name', 'Gopal')->block_id);
        $this->get('/visitors?district_id='.$this->lucknow->id)->assertSee('Gopal')->assertSee('Lucknow');
        $this->post('/visitors', ['name' => 'Wrong', 'visited_at' => now()->format('Y-m-d H:i'), 'status' => 'waiting',
            'district_id' => District::where('id', '!=', $this->lucknow->id)->value('id'), 'block_id' => $b->id])->assertSessionHasErrors('block_id');
    }
}
