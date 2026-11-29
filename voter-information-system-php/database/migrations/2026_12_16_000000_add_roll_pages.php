<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Roll pages a panna pramukh looks after (workers.pages, e.g. "3-5, 8"); a page = 30 serial numbers of the booth. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('workers') && !Schema::hasColumn('workers', 'pages')) {
            Schema::table('workers', fn (Blueprint $t) => $t->string('pages', 200)->nullable());
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('workers', 'pages')) Schema::table('workers', fn (Blueprint $t) => $t->dropColumn('pages'));
    }
};
