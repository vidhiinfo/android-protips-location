<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/** Parliament "session" becomes a dropdown master: existing typed sessions are turned into list entries. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('parliament_questions')) {
            return;
        }
        $defaults = [['budget_2027', 'Budget Session 2027'], ['winter_2026', 'Winter Session 2026'], ['monsoon_2026', 'Monsoon Session 2026'], ['budget_2026', 'Budget Session 2026'],
            ['winter_2025', 'Winter Session 2025'], ['monsoon_2025', 'Monsoon Session 2025'], ['budget_2025', 'Budget Session 2025']];
        foreach ($defaults as $i => [$v, $l]) {
            DB::table('lookups')->insertOrIgnore(['group' => 'parl_session', 'value' => $v, 'label' => $l, 'sort' => ($i + 1) * 10, 'active' => true, 'locked' => false]);
        }
        $known = DB::table('lookups')->where('group', 'parl_session')->pluck('value', 'label');
        $sort = (int) DB::table('lookups')->where('group', 'parl_session')->max('sort');
        foreach (DB::table('parliament_questions')->whereNotNull('session_name')->where('session_name', '!=', '')->distinct()->pluck('session_name') as $text) {
            if (DB::table('lookups')->where('group', 'parl_session')->where('value', $text)->exists()) {
                continue; // already a code
            }
            $code = $known[$text] ?? null;
            if (! $code) {
                $code = Str::limit(Str::slug($text, '_'), 60, '') ?: 'session_'.md5($text);
                DB::table('lookups')->insertOrIgnore(['group' => 'parl_session', 'value' => $code, 'label' => $text, 'sort' => $sort += 10, 'active' => true, 'locked' => false]);
            }
            DB::table('parliament_questions')->where('session_name', $text)->update(['session_name' => $code]);
        }
        cache()->forget('office.lookups');
    }

    public function down(): void {}
};
