<?php

namespace Tests\Feature;

use App\Models\RailwayEqRequest;

class RailwayEqTest extends OfficeTestCase
{
    private function payload(array $over = []): array
    {
        return $over + ['received_on' => today()->toDateString(), 'pnr' => '2456789012', 'train_no' => '12230', 'train_name' => 'Lucknow Mail',
            'journey_date' => today()->addDay()->toDateString(), 'from_station' => 'NDLS', 'to_station' => 'LKO', 'travel_class' => '3a',
            'current_status' => 'RAC 12', 'reason' => 'Medical treatment', 'addressee' => 'crs', 'addressee_place' => 'New Delhi', 'status' => 'requested',
            'passengers' => [['name' => 'Ram Kumar', 'age' => 62, 'gender' => 'M', 'status' => 'RAC 12'], ['name' => 'Sita Devi', 'age' => 58, 'gender' => 'F', 'status' => 'RAC 13'], ['name' => '']]];
    }

    public function test_save_and_print_letter_marks_letter_sent(): void
    {
        $this->actingAs($this->admin())->post('/railway-eq', $this->payload(['after' => 'print']))->assertRedirect();
        $eq = RailwayEqRequest::first();
        $this->assertCount(2, $eq->passengers, 'empty passenger rows are dropped');
        $this->assertMatchesRegularExpression('/^EQ-\d{4}-\d{5}$/', $eq->reference_no);
        $this->get(route('railway-eq.letter', $eq))->assertOk()
            ->assertSee('श्री अमरपाल मौर्य')->assertSee('2456789012')->assertSee('Lucknow Mail')->assertSee('Ram Kumar')->assertSee('Sita Devi')
            ->assertSee('RAC 13')->assertSee('AC 3 Tier (3A)')->assertSee('Chief Reservation Supervisor')->assertSee('Medical treatment');
        $this->assertSame('letter_sent', $eq->fresh()->status);
    }

    public function test_validation_pnr_and_passengers(): void
    {
        $this->actingAs($this->admin());
        $this->post('/railway-eq', $this->payload(['pnr' => '12345']))->assertSessionHasErrors('pnr');
        $this->post('/railway-eq', $this->payload(['passengers' => [['name' => '']]]))->assertSessionHasErrors('passengers');
    }

    public function test_list_search_and_permissions(): void
    {
        $this->actingAs($this->admin())->post('/railway-eq', $this->payload());
        $this->get('/railway-eq?q=Sita')->assertSee('2456789012');
        $this->get('/railway-eq?when=past')->assertDontSee('2456789012');
        $this->actingAs($this->stateAdmin())->get('/railway-eq')->assertForbidden();
    }
}
