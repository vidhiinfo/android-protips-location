<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Transfer / posting requests that people bring to the MP's office.
        Schema::create('transfer_requests', function (Blueprint $t) {
            $t->id();
            $t->string('reference_no')->nullable()->unique();
            $t->date('received_on');
            $t->string('received_via', 40)->nullable();       // lookup: biodata_source
            $t->string('requested_by')->nullable();           // who approached the office
            $t->string('requester_mobile', 15)->nullable();
            $t->string('recommended_by')->nullable();         // e.g. party leader / MLA who forwarded it
            $t->string('employee_name');
            $t->string('employee_code', 60)->nullable();      // service / employee ID
            $t->string('employee_post')->nullable();          // designation
            $t->string('employee_mobile', 15)->nullable();
            $t->string('service_type', 40)->nullable();       // lookup: transfer_service
            $t->foreignId('department_id')->nullable()->constrained('gov_departments')->nullOnDelete(); // department that decides the transfer
            $t->foreignId('state_id')->nullable()->constrained()->nullOnDelete();
            $t->string('current_posting')->nullable();
            $t->foreignId('current_district_id')->nullable()->constrained('districts')->nullOnDelete();
            $t->string('desired_posting')->nullable();
            $t->foreignId('desired_district_id')->nullable()->constrained('districts')->nullOnDelete();
            $t->string('reason', 40)->nullable();             // lookup: transfer_reason
            $t->text('reason_details')->nullable();
            $t->string('priority', 20)->default('normal');    // lookup: priority
            $t->string('status', 40)->default('received');    // lookup: transfer_status
            $t->date('outcome_on')->nullable();
            $t->text('outcome_notes')->nullable();
            $t->json('extra')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->softDeletes();
            $t->index(['status', 'received_on']);
        });

        Schema::create('transfer_communications', function (Blueprint $t) {
            $t->id();
            $t->foreignId('transfer_id')->constrained('transfer_requests')->cascadeOnDelete();
            $t->foreignId('department_id')->nullable()->constrained('gov_departments')->nullOnDelete();
            $t->string('direction', 10);                      // outgoing | incoming
            $t->date('comm_date');
            $t->string('letter_no')->nullable();
            $t->string('mode', 40)->nullable();               // lookup: comm_mode
            $t->string('subject');
            $t->text('body')->nullable();
            $t->date('reply_due_on')->nullable();
            $t->timestamp('replied_at')->nullable();
            $t->foreignId('in_reply_to')->nullable()->constrained('transfer_communications')->nullOnDelete();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        Schema::create('transfer_documents', function (Blueprint $t) {
            $t->id();
            $t->foreignId('communication_id')->nullable()->constrained('transfer_communications')->cascadeOnDelete();
            $t->foreignId('transfer_id')->constrained('transfer_requests')->cascadeOnDelete(); // also for the original application
            $t->string('path');
            $t->string('original_name');
            $t->string('mime', 100)->nullable();
            $t->unsignedInteger('size')->nullable();
            $t->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('transfer_documents');
        Schema::dropIfExists('transfer_communications');
        Schema::dropIfExists('transfer_requests');
    }
};
