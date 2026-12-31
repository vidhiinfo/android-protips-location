<?php

namespace Tests\Feature;

use App\Mail\LetterMail;
use App\Models\RailwayEqRequest;
use App\Models\Setting;
use App\Services\Integrations;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;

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

    public function test_integrations_saved_encrypted_and_email_sends_letter(): void
    {
        Mail::fake();
        $this->actingAs($this->admin())->post('/settings/integrations', ['mail_host' => 'mail.example.org', 'mail_port' => 465, 'mail_encryption' => 'ssl',
            'mail_username' => 'office@example.org', 'mail_password' => 'S3cret!', 'pnr_enabled' => 1, 'pnr_url' => 'https://pnr.example.org/status?pnr={pnr}',
            'pnr_headers' => 'X-Api-Key: abc123'])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertNotSame('S3cret!', setting('mail_password_enc'));
        $this->assertSame('S3cret!', Integrations::secret('mail_password_enc'));
        Integrations::applyMail();
        $this->assertSame('mail.example.org', config('mail.mailers.smtp.host'));
        $this->assertSame('smtps', config('mail.mailers.smtp.scheme'));

        // Saving again with a blank password keeps the saved one
        $this->post('/settings/integrations', ['mail_host' => 'mail.example.org', 'mail_username' => 'office@example.org', 'pnr_url' => 'https://pnr.example.org/status?pnr={pnr}']);
        $this->assertSame('S3cret!', Integrations::secret('mail_password_enc'));

        $this->post('/railway-eq', $this->payload());
        $eq = RailwayEqRequest::first();
        $this->post(route('railway-eq.email', $eq), ['to' => 'crs-ndls@example.org'])->assertSessionHas('ok');
        Mail::assertSent(LetterMail::class, fn ($m) => $m->hasTo('crs-ndls@example.org') && str_contains($m->render(), '2456789012') && str_contains($m->render(), 'Ram Kumar'));
        $eq->refresh();
        $this->assertNotNull($eq->emailed_at);
        $this->assertSame('letter_sent', $eq->status);
        $this->assertSame('crs-ndls@example.org', $eq->addressee_email);
        $this->post(route('railway-eq.email', $eq), ['to' => 'not-an-email'])->assertSessionHasErrors('to');
    }

    public function test_pnr_lookup_maps_provider_response(): void
    {
        Setting::put('pnr_enabled', true);
        Setting::put('pnr_url', 'https://pnr.example.org/status?pnr={pnr}');
        Integrations::putSecret('pnr_headers_enc', 'X-Api-Key: abc123');
        Http::fake(['pnr.example.org/*' => Http::response(['status' => true, 'data' => [
            'Pnr' => '2456789012', 'TrainNo' => '12230', 'TrainName' => 'LUCKNOW MAIL', 'Doj' => '05-01-2027', 'SourceStation' => 'NDLS',
            'DestinationStation' => 'LKO', 'BoardingPoint' => 'NDLS', 'Class' => '3A', 'ChartPrepared' => false,
            'PassengerStatus' => [['Number' => 1, 'BookingStatus' => 'RAC 20', 'CurrentStatus' => 'RAC 12'], ['Number' => 2, 'BookingStatus' => 'RAC 21', 'CurrentStatus' => 'CNF B3 45']],
        ]])]);
        $this->actingAs($this->admin())->getJson('/railway-eq/pnr/2456789012')->assertOk()
            ->assertJsonPath('train_no', '12230')->assertJsonPath('journey_date', '2027-01-05')->assertJsonPath('travel_class', '3a')
            ->assertJsonPath('from_station', 'NDLS')->assertJsonPath('to_station', 'LKO')
            ->assertJsonPath('passengers.0.status', 'RAC 12')->assertJsonPath('passengers.1.status', 'CNF B3 45');
        Http::assertSent(fn ($r) => $r->hasHeader('X-Api-Key', 'abc123') && str_contains($r->url(), 'pnr=2456789012'));

        $this->post('/railway-eq', $this->payload());
        $eq = RailwayEqRequest::first();
        $this->post(route('railway-eq.refresh-pnr', $eq))->assertSessionHas('ok');
        $this->assertSame('CNF B3 45', $eq->fresh()->passengers[1]['status']);
        $this->assertSame('requested', $eq->fresh()->status, 'one passenger still RAC, so not confirmed');
        $this->getJson('/railway-eq/pnr/123')->assertStatus(422);
    }
}
