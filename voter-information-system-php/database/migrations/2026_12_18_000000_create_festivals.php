<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Festivals for house-wise greeting cards (Masters > Festivals, Reports > Festival greetings). */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('festivals')) {
            Schema::create('festivals', function (Blueprint $t) {
                $t->id();
                $t->string('name', 100);
                $t->string('name_local', 100)->nullable();
                $t->date('fest_date')->nullable();
                $t->string('greeting', 2000)->nullable();
                $t->string('color', 7)->nullable();
                $t->boolean('active')->default(true);
                $t->dateTime('created_at')->nullable();
                $t->index('fest_date', 'idx_festival_date');
            });
        }
        \App\Models\Festival::seedDefaults();
    }

    public function down(): void
    {
        Schema::dropIfExists('festivals');
    }
};
