<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('states', fn (Blueprint $t) => $t->unsignedInteger('lgd_code')->nullable()->index());
        Schema::table('districts', fn (Blueprint $t) => $t->unsignedInteger('lgd_code')->nullable()->index());

        // Blocks / mandals (development blocks from the Local Government Directory, plus any the office adds).
        Schema::create('blocks', function (Blueprint $t) {
            $t->id();
            $t->foreignId('district_id')->constrained()->cascadeOnDelete();
            $t->string('name');
            $t->unsignedInteger('lgd_code')->nullable()->index();
            $t->unique(['district_id', 'name']);
        });

        foreach (['members', 'biodata', 'mplads_works'] as $table) {
            Schema::table($table, fn (Blueprint $t) => $t->foreignId('block_id')->nullable()->after('district_id')->constrained('blocks')->nullOnDelete());
        }
    }

    public function down(): void
    {
        foreach (['members', 'biodata', 'mplads_works'] as $table) {
            Schema::table($table, fn (Blueprint $t) => $t->dropConstrainedForeignId('block_id'));
        }
        Schema::dropIfExists('blocks');
        Schema::table('districts', fn (Blueprint $t) => $t->dropColumn('lgd_code'));
        Schema::table('states', fn (Blueprint $t) => $t->dropColumn('lgd_code'));
    }
};
