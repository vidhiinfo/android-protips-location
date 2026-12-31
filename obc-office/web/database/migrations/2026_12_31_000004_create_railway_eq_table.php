<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Requests for confirmation of RAC / waitlisted tickets under the railway Emergency Quota (EQ).
        Schema::create('railway_eq_requests', function (Blueprint $t) {
            $t->id();
            $t->string('reference_no')->nullable()->unique();
            $t->date('received_on');
            $t->string('requested_by')->nullable();
            $t->string('requester_mobile', 15)->nullable();
            $t->string('pnr', 10);
            $t->string('train_no', 10)->nullable();
            $t->string('train_name')->nullable();
            $t->date('journey_date');
            $t->string('from_station')->nullable();
            $t->string('to_station')->nullable();
            $t->string('boarding_station')->nullable();
            $t->string('travel_class', 10)->nullable();      // lookup: rail_class
            $t->string('current_status')->nullable();         // e.g. "RAC 12, WL 3"
            $t->json('passengers')->nullable();               // [{name, age, gender, status}]
            $t->string('reason')->nullable();                 // medical / official / urgent family…
            $t->string('addressee', 40)->nullable();          // lookup: rail_addressee
            $t->string('addressee_place')->nullable();        // station / division / zone
            $t->string('letter_no')->nullable();
            $t->string('status', 40)->default('requested');   // lookup: eq_status
            $t->text('notes')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->softDeletes();
            $t->index(['journey_date', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('railway_eq_requests');
    }
};
