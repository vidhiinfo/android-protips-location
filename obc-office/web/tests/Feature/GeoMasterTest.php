<?php

namespace Tests\Feature;

use App\Models\Block;
use App\Models\Designation;
use App\Models\District;
use App\Models\Lookup;
use App\Models\Member;
use App\Models\ParliamentQuestion;
use App\Models\State;
use Database\Seeders\LgdSeeder;
use Illuminate\Support\Facades\DB;

class GeoMasterTest extends OfficeTestCase
{
    public function test_lgd_import_keeps_existing_districts_links_free_text_and_is_repeatable(): void
    {
        $central = District::firstOrCreate(['state_id' => State::where('name', 'Delhi')->value('id'), 'name' => 'Central Delhi']);
        $m = Member::create(['type' => 'bearer', 'name' => 'Old Record', 'level' => 'mandal', 'state_id' => $this->up->id, 'district_id' => $this->lucknow->id, 'mandal' => 'Mohanlalganj block', 'status' => 'active']);

        $this->seed(LgdSeeder::class);
        $this->assertGreaterThan(780, District::count());
        $this->assertGreaterThan(7000, Block::count());
        $this->assertSame('Central', $central->fresh()->name, 'old alias renamed to the official name, same id');
        $this->assertNotNull($this->lucknow->fresh()->lgd_code);
        $this->assertSame(Block::where('district_id', $this->lucknow->id)->where('name', 'Mohanlalganj')->value('id'), $m->fresh()->block_id);

        $counts = [District::count(), Block::count()];
        $this->seed(LgdSeeder::class);
        $this->assertSame($counts, [District::count(), Block::count()]);
    }

    public function test_member_form_saves_block_and_rejects_block_of_other_district(): void
    {
        $b = Block::create(['district_id' => $this->lucknow->id, 'name' => 'Sarojini Nagar']);
        $other = Block::create(['district_id' => District::where('id', '!=', $this->lucknow->id)->value('id'), 'name' => 'Elsewhere']);
        $this->actingAs($this->admin());
        $this->getJson("/districts/{$this->lucknow->id}/blocks")->assertOk()->assertExactJson([[$b->id, 'Sarojini Nagar']]);

        $base = ['designation_id' => Designation::where('level', 'mandal')->value('id'), 'type' => 'bearer', 'name' => 'Ram Lal', 'level' => 'mandal', 'state_id' => $this->up->id, 'district_id' => $this->lucknow->id, 'mobile' => '9811111111', 'consent' => 1];
        $this->post('/members', $base + ['block_id' => $other->id])->assertSessionHasErrors('block_id');
        $this->post('/members', $base + ['block_id' => $b->id])->assertSessionHasNoErrors();
        $m = Member::firstWhere('name', 'Ram Lal');
        $this->assertSame($b->id, $m->block_id);
        $this->assertSame('Sarojini Nagar', $m->mandal);
        $this->get('/members?block_id='.$b->id)->assertSee('Ram Lal');

        // masters: add blocks in bulk, rename keeps text copy in step
        $this->post(route('masters.blocks.store', $this->lucknow), ['names' => "Ward 1\nWard 2"])->assertRedirect();
        $this->assertSame(2, Block::where('district_id', $this->lucknow->id)->where('name', 'like', 'Ward %')->count());
        $this->put(route('masters.blocks.update', $b), ['name' => 'Sarojininagar'])->assertRedirect();
        $this->assertSame('Sarojininagar', $m->fresh()->mandal);
        $this->delete(route('masters.blocks.destroy', $b))->assertSessionHasErrors('block');
    }

    public function test_parliament_session_is_a_master_list(): void
    {
        $this->actingAs($this->admin());
        $this->get('/parliament/create')->assertSee('Winter Session 2026')->assertSee('Add a session');
        $this->post('/parliament', ['house' => 'rajya_sabha', 'q_type' => 'zero_hour', 'status' => 'raised', 'session_name' => 'typed text', 'subject' => 'x'])->assertSessionHasErrors('session_name');
        $this->post('/parliament', ['house' => 'rajya_sabha', 'q_type' => 'zero_hour', 'status' => 'raised', 'session_name' => 'monsoon_2026', 'subject' => 'Flood relief'])->assertSessionHasNoErrors();
        $this->get('/parliament?q=monsoon')->assertSee('Flood relief')->assertSee('Monsoon Session 2026');
    }

    public function test_session_migration_turns_typed_sessions_into_list_entries(): void
    {
        DB::table('parliament_questions')->insert(['house' => 'rajya_sabha', 'q_type' => 'zero_hour', 'status' => 'raised', 'subject' => 'a', 'session_name' => 'Winter Session 2026', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('parliament_questions')->insert(['house' => 'rajya_sabha', 'q_type' => 'zero_hour', 'status' => 'raised', 'subject' => 'b', 'session_name' => '267th Session', 'created_at' => now(), 'updated_at' => now()]);
        (require database_path('migrations/2026_12_31_000007_parliament_sessions_master.php'))->up();
        $this->assertSame(['267th_session', 'winter_2026'], ParliamentQuestion::orderBy('session_name')->pluck('session_name')->all());
        $this->assertSame('267th Session', lookup_label('parl_session', '267th_session'));
    }

    public function test_lookup_cache_heals_when_rows_are_added_directly(): void
    {
        Lookup::options('gender'); // warm cache
        DB::table('lookups')->insert(['group' => 'brand_new_group', 'value' => 'x', 'label' => 'X label', 'sort' => 1, 'active' => 1, 'locked' => 0]);
        $this->assertSame(['x' => 'X label'], Lookup::options('brand_new_group'));
    }
}
