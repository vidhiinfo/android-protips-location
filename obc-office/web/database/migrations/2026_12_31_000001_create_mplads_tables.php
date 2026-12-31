<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Directory of government departments / implementing agencies / district authorities.
        Schema::create('gov_departments', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('dept_type', 40)->nullable();      // lookup: gov_dept_type
            $t->string('officer_name')->nullable();
            $t->string('officer_designation')->nullable();
            $t->string('phone', 30)->nullable();
            $t->string('email')->nullable();
            $t->text('address')->nullable();
            $t->foreignId('state_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('district_id')->nullable()->constrained()->nullOnDelete();
            $t->text('notes')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        // MPLADS works / requests.
        Schema::create('mplads_works', function (Blueprint $t) {
            $t->id();
            $t->string('reference_no')->nullable()->unique();
            $t->string('financial_year', 9);               // e.g. 2026-27
            $t->string('title');
            $t->text('description')->nullable();
            $t->string('category', 40)->nullable();         // lookup: mplads_category
            $t->foreignId('state_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('district_id')->nullable()->constrained()->nullOnDelete();
            $t->string('location')->nullable();             // block / village / ward
            $t->string('requested_by')->nullable();         // person / organisation who asked for the work
            $t->string('requester_mobile', 15)->nullable();
            $t->foreignId('department_id')->nullable()->constrained('gov_departments')->nullOnDelete(); // district authority / implementing agency
            $t->decimal('estimated_cost', 14, 2)->nullable();
            $t->decimal('sanctioned_amount', 14, 2)->nullable();
            $t->decimal('released_amount', 14, 2)->nullable();
            $t->string('status', 40)->default('proposed');  // lookup: mplads_status
            $t->date('recommended_on')->nullable();
            $t->date('sanctioned_on')->nullable();
            $t->date('completed_on')->nullable();
            $t->text('remarks')->nullable();
            $t->json('extra')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->softDeletes();
            $t->index(['financial_year', 'status']);
        });

        // Letters / emails exchanged with departments about a work.
        Schema::create('mplads_communications', function (Blueprint $t) {
            $t->id();
            $t->foreignId('work_id')->constrained('mplads_works')->cascadeOnDelete();
            $t->foreignId('department_id')->nullable()->constrained('gov_departments')->nullOnDelete();
            $t->string('direction', 10);                    // outgoing | incoming
            $t->date('comm_date');
            $t->string('letter_no')->nullable();
            $t->string('mode', 40)->nullable();             // lookup: comm_mode
            $t->string('subject');
            $t->text('body')->nullable();                   // full text (outgoing letters can be printed)
            $t->date('reply_due_on')->nullable();           // outgoing only
            $t->timestamp('replied_at')->nullable();        // outgoing: set when a reply is recorded
            $t->foreignId('in_reply_to')->nullable()->constrained('mplads_communications')->nullOnDelete();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['direction', 'reply_due_on']);
        });

        Schema::create('mplads_documents', function (Blueprint $t) {
            $t->id();
            $t->foreignId('communication_id')->constrained('mplads_communications')->cascadeOnDelete();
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
        Schema::dropIfExists('mplads_documents');
        Schema::dropIfExists('mplads_communications');
        Schema::dropIfExists('mplads_works');
        Schema::dropIfExists('gov_departments');
    }
};
