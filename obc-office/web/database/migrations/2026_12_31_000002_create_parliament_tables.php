<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Zero Hour mentions, special mentions, starred / unstarred questions and other parliamentary interventions.
        Schema::create('parliament_questions', function (Blueprint $t) {
            $t->id();
            $t->string('reference_no')->nullable()->unique();
            $t->string('house', 30)->default('rajya_sabha');   // lookup: parl_house
            $t->string('q_type', 40)->default('zero_hour');    // lookup: parl_q_type
            $t->string('session_name')->nullable();            // e.g. "Winter Session 2026"
            $t->date('raised_on')->nullable();
            $t->string('question_no', 50)->nullable();
            $t->string('ministry', 60)->nullable();            // lookup: parl_ministry
            $t->string('subject');
            $t->longText('question_text')->nullable();
            $t->longText('answer_text')->nullable();
            $t->date('answered_on')->nullable();
            $t->string('status', 40)->default('draft');        // lookup: parl_status
            $t->string('keywords')->nullable();
            $t->foreignId('state_id')->nullable()->constrained()->nullOnDelete();
            $t->string('video_url')->nullable();
            $t->text('notes')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->softDeletes();
            $t->index(['q_type', 'raised_on']);
        });

        Schema::create('parliament_documents', function (Blueprint $t) {
            $t->id();
            $t->foreignId('question_id')->constrained('parliament_questions')->cascadeOnDelete();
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
        Schema::dropIfExists('parliament_documents');
        Schema::dropIfExists('parliament_questions');
    }
};
