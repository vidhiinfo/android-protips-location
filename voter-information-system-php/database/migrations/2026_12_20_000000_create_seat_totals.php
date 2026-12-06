<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Official seat (ward / assembly) totals from the return of election, for results that have no booth-wise rows,
 * e.g. MCD 2022 from SEC Delhi Form 18. Booth rows, when entered, take precedence.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('seat_totals')) {
            Schema::create('seat_totals', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('election_id');
                $t->integer('assembly_no')->comment('ward no in MCD mode');
                $t->unsignedBigInteger('candidate_id');
                $t->integer('votes');
                $t->unique(['election_id', 'candidate_id'], 'uk_seat_total');
                $t->index(['election_id', 'assembly_no'], 'idx_seat_total');
            });
        }
        if (!Schema::hasTable('seat_polls')) {
            Schema::create('seat_polls', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('election_id');
                $t->integer('assembly_no');
                $t->integer('valid_votes')->nullable();
                $t->integer('rejected_votes')->nullable();
                $t->integer('tendered_votes')->nullable();
                $t->string('source', 255)->nullable();
                $t->string('note', 255)->nullable();
                $t->unique(['election_id', 'assembly_no'], 'uk_seat_poll');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('seat_polls');
        Schema::dropIfExists('seat_totals');
    }
};
