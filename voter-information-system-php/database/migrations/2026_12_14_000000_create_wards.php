<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Ward names (Masters > Wards): the roll prints only the ward number. Mandals can follow wards (mandals.ward_no). */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('wards')) {
            Schema::create('wards', function (Blueprint $t) {
                $t->id();
                $t->integer('ward_no')->unique();
                $t->string('name', 100);
                $t->string('name_local', 100)->nullable();
                $t->boolean('active')->default(true);
                $t->dateTime('created_at')->nullable();
            });
        }
        if (Schema::hasTable('mandals') && !Schema::hasColumn('mandals', 'ward_no')) {
            Schema::table('mandals', fn (Blueprint $t) => $t->integer('ward_no')->nullable());
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('wards');
        if (Schema::hasColumn('mandals', 'ward_no')) Schema::table('mandals', fn (Blueprint $t) => $t->dropColumn('ward_no'));
    }
};
