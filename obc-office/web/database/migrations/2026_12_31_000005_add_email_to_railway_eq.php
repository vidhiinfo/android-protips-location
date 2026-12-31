<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('railway_eq_requests', function (Blueprint $t) {
            $t->string('addressee_email')->nullable()->after('addressee_place');
            $t->timestamp('emailed_at')->nullable()->after('letter_no');
            $t->string('emailed_to')->nullable()->after('emailed_at');
            $t->timestamp('pnr_checked_at')->nullable()->after('current_status');
        });
    }

    public function down(): void
    {
        Schema::table('railway_eq_requests', fn (Blueprint $t) => $t->dropColumn(['addressee_email', 'emailed_at', 'emailed_to', 'pnr_checked_at']));
    }
};
