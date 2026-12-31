<?php

namespace Tests\Feature;

use App\Models\GovDepartment;
use App\Models\TransferRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

class TransferTest extends OfficeTestCase
{
    private function payload(array $over = []): array
    {
        return $over + ['received_on' => today()->toDateString(), 'employee_name' => 'Sunita Devi', 'employee_post' => 'Assistant Teacher',
            'service_type' => 'teacher', 'department_id' => GovDepartment::where('name', 'Basic Education Department')->value('id'),
            'current_posting' => 'PS Barauli', 'desired_posting' => 'Lucknow city', 'desired_district_id' => $this->lucknow->id,
            'reason' => 'spouse', 'priority' => 'normal', 'status' => 'received', 'requested_by' => 'Sunita Devi', 'requester_mobile' => '9810011122'];
    }

    public function test_request_letter_reply_and_outcome(): void
    {
        Storage::fake('local');
        $this->actingAs($this->admin())->post('/transfers', $this->payload(['documents' => [UploadedFile::fake()->create('application.pdf', 40, 'application/pdf')]]))->assertRedirect();
        $tr = TransferRequest::first();
        $this->assertMatchesRegularExpression('/^TR-\d{4}-\d{5}$/', $tr->reference_no);
        $this->assertCount(1, $tr->applicationDocuments);

        // First letter is pre-filled from the template with the request's details
        $this->get(route('transfers.show', $tr))->assertOk()->assertSee('Sunita Devi, Assistant Teacher')->assertSee('Lucknow city');

        $this->post(route('transfers.communications.store', $tr), ['direction' => 'outgoing', 'comm_date' => today()->toDateString(),
            'department_id' => $tr->department_id, 'letter_no' => 'TR/1', 'subject' => 'Transfer request', 'body' => 'Please consider.'])->assertRedirect();
        $sent = $tr->communications()->first();
        $this->assertSame(today()->addDays(21)->toDateString(), $sent->reply_due_on->toDateString());
        $this->assertSame('recommended', $tr->fresh()->status);
        $this->get(route('transfers.communications.letter', $sent))->assertOk()->assertSee('श्री अमरपाल मौर्य')->assertSee('TR/1')->assertSee('Basic Education Department');

        $this->post(route('transfers.communications.store', $tr), ['direction' => 'incoming', 'comm_date' => today()->toDateString(),
            'department_id' => $tr->department_id, 'subject' => 'Transfer order issued', 'status' => 'transferred',
            'documents' => [UploadedFile::fake()->create('order.pdf', 30, 'application/pdf')]])->assertRedirect();
        $this->assertNotNull($sent->fresh()->replied_at);
        $this->assertSame('transferred', $tr->fresh()->status);
        $this->assertNotNull($tr->fresh()->outcome_on);
    }

    public function test_search_filters_overdue_and_reminder(): void
    {
        $this->actingAs($this->admin())->post('/transfers', $this->payload());
        $this->post('/transfers', $this->payload(['employee_name' => 'Rakesh Pal', 'reason' => 'parents', 'employee_post' => 'Staff Nurse']));
        $tr = TransferRequest::firstWhere('employee_name', 'Sunita Devi');
        $c = $tr->communications()->create(['direction' => 'outgoing', 'comm_date' => today()->subDays(30), 'reply_due_on' => today()->subDays(2), 'subject' => 'x', 'letter_no' => 'TR/7']);

        $this->get('/transfers?q=nurse')->assertSee('Rakesh Pal')->assertDontSee('Sunita Devi');
        $this->get('/transfers?reason=spouse')->assertSee('Sunita Devi')->assertDontSee('Rakesh Pal');
        $this->get('/transfers?overdue=1')->assertSee('Sunita Devi')->assertDontSee('Rakesh Pal');
        $this->get(route('transfers.show', [$tr, 'compose' => 'reminder', 'ref' => $c->id]))->assertSee('स्मरण पत्र')->assertSee('TR/7');
        $this->assertStringContainsString('Rakesh Pal', $this->get('/transfers/export')->streamedContent());
    }

    public function test_state_admin_has_no_access_by_default(): void
    {
        $this->actingAs($this->stateAdmin())->get('/transfers')->assertForbidden();
    }
}
