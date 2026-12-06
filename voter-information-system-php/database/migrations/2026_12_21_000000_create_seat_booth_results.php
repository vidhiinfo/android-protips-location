<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Official booth-wise break-up of a seat's result (e.g. MCD 2022 from SEC Delhi Form 17), kept apart from booth_results,
 * which are entered against the current roll's booths. kind: booth (polling station), postal, combined (several booths
 * counted together when the per-booth sheet is not available).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('seat_booth_results')) return;
        Schema::create('seat_booth_results', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('election_id');
            $t->integer('assembly_no');
            $t->integer('seq')->comment('order on the result sheet');
            $t->string('booth_label', 20)->comment('polling station no as printed, e.g. 54A');
            $t->string('kind', 10)->default('booth');
            $t->string('note', 255)->nullable();
            $t->unsignedBigInteger('candidate_id');
            $t->integer('votes');
            $t->unique(['candidate_id', 'seq'], 'uk_seat_booth');
            $t->index(['election_id', 'assembly_no'], 'idx_seat_booth');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('seat_booth_results');
    }
};
