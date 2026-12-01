<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Files kept in the database (Admin > Settings uploads such as the birthday letterhead), so they survive copying the code. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('app_files')) return;
        Schema::create('app_files', function (Blueprint $t) {
            $t->string('name', 64)->primary();
            $t->string('file_name', 200)->nullable();
            $t->string('mime', 100);
            $t->integer('size')->default(0);
            $t->char('sha1', 40);
            $t->longText('data')->comment('base64');
            $t->string('updated_by', 50)->nullable();
            $t->dateTime('updated_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('app_files');
    }
};
