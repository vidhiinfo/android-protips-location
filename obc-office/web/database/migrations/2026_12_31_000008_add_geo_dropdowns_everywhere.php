<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** State → District → Block on every form that records a place. */
return new class extends Migration
{
    /** table => [column => referenced table] */
    private const COLUMNS = [
        'transfer_requests' => ['current_state_id' => 'states', 'current_block_id' => 'blocks', 'desired_state_id' => 'states', 'desired_block_id' => 'blocks'],
        'visitors' => ['state_id' => 'states', 'district_id' => 'districts', 'block_id' => 'blocks'],
        'schedule_items' => ['state_id' => 'states', 'district_id' => 'districts', 'block_id' => 'blocks'],
        'contacts' => ['district_id' => 'districts', 'block_id' => 'blocks'],
        'gov_departments' => ['block_id' => 'blocks'],
        'petitions' => ['block_id' => 'blocks'],
        'parliament_questions' => ['district_id' => 'districts', 'block_id' => 'blocks'],
        'program_reports' => ['block_id' => 'blocks'],
    ];

    public function up(): void
    {
        foreach (self::COLUMNS as $table => $cols) {
            foreach ($cols as $col => $ref) {
                if (Schema::hasTable($table) && ! Schema::hasColumn($table, $col)) {
                    Schema::table($table, fn (Blueprint $t) => $t->foreignId($col)->nullable()->constrained($ref)->nullOnDelete());
                }
            }
        }
        // Transfers: the old single state was the current posting's state; desired state from the desired district
        if (Schema::hasColumn('transfer_requests', 'current_state_id')) {
            DB::table('transfer_requests')->whereNull('current_state_id')->update(['current_state_id' => DB::raw('state_id')]);
            foreach (DB::table('transfer_requests')->whereNotNull('desired_district_id')->whereNull('desired_state_id')->get(['id', 'desired_district_id']) as $r) {
                DB::table('transfer_requests')->where('id', $r->id)->update(['desired_state_id' => DB::table('districts')->where('id', $r->desired_district_id)->value('state_id')]);
            }
        }
    }

    public function down(): void
    {
        foreach (self::COLUMNS as $table => $cols) {
            foreach (array_keys($cols) as $col) {
                if (Schema::hasColumn($table, $col)) {
                    Schema::table($table, fn (Blueprint $t) => $t->dropConstrainedForeignId($col));
                }
            }
        }
    }
};
