<?php

namespace Tests\Feature;

use App\Models\Lookup;
use App\Models\Petition;
use App\Models\Setting;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

class ConfigurationTest extends OfficeTestCase
{
    public function test_branding_settings_are_saved_and_rendered(): void
    {
        $this->actingAs($this->admin())->post('/settings/general', [
            'org_name' => 'Test Morcha HQ', 'org_short_name' => 'Test Morcha', 'president_name' => 'Shri Test', 'theme_color' => '#112233',
            'greeting_days_ahead' => 5, 'petition_prefix' => 'GRV', 'petition_default_due_days' => 10,
            'petition_closed_status' => 'closed', 'photo_max_px' => 500, 'date_format' => 'd/m/Y',
            'datetime_format' => 'd/m/Y H:i', 'per_page' => 20, 'member_required_fields' => ['mobile'],
            'biodata_prefix' => 'BIO', 'biodata_max_file_mb' => 10, 'biodata_required_fields' => ['mobile'],
        ])->assertRedirect();

        $this->assertSame('Test Morcha HQ', setting('org_name'));
        $this->assertSame(['name', 'level', 'mobile'], setting('member_required_fields'));
        $this->assertFalse(setting('require_consent'));
        $this->get('/')->assertSee('Test Morcha')->assertSee('#112233', false);
    }

    public function test_petition_prefix_is_configurable(): void
    {
        Setting::put('petition_prefix', 'GRV');
        $this->actingAs($this->admin())->post('/petitions', [
            'petitioner_name' => 'A', 'subject' => 'S', 'priority' => 'normal', 'status' => 'received', 'received_on' => today()->toDateString(),
        ]);
        $this->assertStringStartsWith('GRV-'.date('Y').'-', Petition::first()->tracking_no);
    }

    public function test_dropdown_options_can_be_added_and_used(): void
    {
        $this->actingAs($this->admin())->post('/settings/lookups', ['group' => 'contact_category', 'label' => 'Sarpanch'])->assertRedirect();
        $this->assertDatabaseHas('lookups', ['group' => 'contact_category', 'value' => 'sarpanch']);
        $this->post('/contacts', ['name' => 'Gram Pradhan', 'category' => 'sarpanch'])->assertSessionHasNoErrors();
        $this->post('/contacts', ['name' => 'X', 'category' => 'not_a_category'])->assertSessionHasErrors('category');
    }

    public function test_locked_options_cannot_be_deleted(): void
    {
        $locked = Lookup::where(['group' => 'petition_status', 'value' => 'closed'])->first();
        $this->actingAs($this->admin())->delete(route('settings.lookups.destroy', $locked))->assertStatus(422);
    }

    public function test_permission_matrix_controls_access(): void
    {
        $staff = $this->makeUser('national_staff');
        $this->actingAs($staff)->get('/petitions')->assertOk();
        $this->get('/settings')->assertForbidden();

        $perms = setting('permissions');
        $perms['national_staff']['petitions'] = 'view';
        Setting::put('permissions', $perms);
        $this->get('/petitions')->assertOk();
        $this->get('/petitions/create')->assertForbidden();

        $perms['national_staff']['petitions'] = 'none';
        Setting::put('permissions', $perms);
        $this->get('/petitions')->assertForbidden();
    }

    public function test_module_switch_hides_module_even_for_super_admin(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->get('/visitors')->assertOk();
        Setting::put('modules_enabled', array_merge(setting('modules_enabled'), ['visitors' => false]));
        $this->get('/visitors')->assertForbidden();
        $this->get('/')->assertDontSee('Visitors today');
    }

    public function test_access_form_round_trip_never_disables_settings(): void
    {
        $this->actingAs($this->admin())->post('/settings/access', ['enabled' => ['members' => 1], 'perm' => ['state_admin' => ['members' => 'view', 'users' => 'manage']]])->assertRedirect();
        $this->assertTrue(setting('modules_enabled')['settings']);
        $this->assertSame('view', setting('permissions')['state_admin']['members']);
        $this->assertSame('manage', setting('permissions')['state_admin']['users']);
        $this->assertSame('none', setting('permissions')['state_admin']['petitions']);
    }

    public function test_state_admin_cannot_see_presidents_office_modules_by_default(): void
    {
        $this->actingAs($this->stateAdmin());
        foreach (['/schedule', '/visitors', '/petitions', '/contacts', '/letters', '/users', '/settings', '/audit'] as $url) {
            $this->get($url)->assertForbidden();
        }
        $this->get('/tasks')->assertOk();
        $this->get('/circulars')->assertOk();
    }

    private function generalPayload(array $over = []): array
    {
        return $over + [
            'org_name' => 'Org', 'president_name' => 'P', 'theme_color' => '#112233', 'greeting_days_ahead' => 5,
            'petition_prefix' => 'PET', 'petition_default_due_days' => 10, 'petition_closed_status' => 'closed',
            'photo_max_px' => 600, 'date_format' => 'd M Y', 'datetime_format' => 'd M Y, h:i A', 'per_page' => 25,
            'biodata_prefix' => 'BIO', 'biodata_max_file_mb' => 10,
        ];
    }

    public function test_leader_profile_with_photo_shows_on_login_page(): void
    {
        Storage::fake('public');
        $this->actingAs($this->admin())->post('/settings/general', $this->generalPayload([
            'leader_name' => 'श्री अमरपाल मौर्य',
            'leader_designation' => "सांसद (राज्यसभा)\r\nराष्ट्रीय अध्यक्ष, भारतीय जनता पार्टी ओबीसी मोर्चा",
            'leader_on_login' => '1',
            'leader_photo' => UploadedFile::fake()->image('leader.jpg', 1600, 2000),
        ]))->assertSessionHasNoErrors();

        $this->assertSame(['सांसद (राज्यसभा)', 'राष्ट्रीय अध्यक्ष, भारतीय जनता पार्टी ओबीसी मोर्चा'], leader_designations());
        [$w, $h] = getimagesizefromstring(Storage::disk('public')->get(setting('leader_photo_path')));
        $this->assertLessThanOrEqual(800, max($w, $h), 'photo is resized');

        auth()->logout();
        $this->get('/login')->assertOk()
            ->assertSee('श्री अमरपाल मौर्य')->assertSee('सांसद (राज्यसभा)')
            ->assertSee('राष्ट्रीय अध्यक्ष, भारतीय जनता पार्टी ओबीसी मोर्चा')
            ->assertSee(route('branding.image', 'leader'), false);
        $this->get(route('branding.image', 'leader'))->assertOk(); // public, no login needed
    }

    public function test_leader_block_can_be_hidden_and_photo_removed(): void
    {
        Storage::fake('public');
        $admin = $this->admin();
        $this->actingAs($admin)->post('/settings/general', $this->generalPayload([
            'leader_name' => 'Leader X', 'leader_on_login' => '1', 'leader_photo' => UploadedFile::fake()->image('a.jpg'),
        ]));
        $this->post('/settings/general', $this->generalPayload(['leader_name' => 'Leader X', 'leader_on_login' => '0', 'remove_leader_photo' => '1']));
        $this->assertNull(setting('leader_photo_path'));
        auth()->logout();
        $this->get('/login')->assertOk()->assertDontSee('Leader X');
        $this->get(route('branding.image', 'leader'))->assertNotFound();
    }

    public function test_api_branding_includes_leader(): void
    {
        $sa = $this->stateAdmin();
        $this->postJson('/api/v1/login', ['username' => $sa->username, 'password' => 'Secret123', 'device_name' => 't'])
            ->assertOk()->assertJsonPath('user.branding.leader_name', 'श्री अमरपाल मौर्य')
            ->assertJsonCount(2, 'user.branding.leader_designations');
    }

    public function test_login_tagline_and_background_photo(): void
    {
        Storage::fake('public');
        $this->actingAs($this->admin())->post('/settings/general', $this->generalPayload([
            'leader_name' => 'श्री अमरपाल मौर्य', 'leader_on_login' => '1', 'login_tagline' => 'Test slogan',
            'login_bg' => UploadedFile::fake()->image('bg.jpg', 2400, 1400),
        ]))->assertSessionHasNoErrors();
        [$w] = getimagesizefromstring(Storage::disk('public')->get(setting('login_bg_path')));
        $this->assertLessThanOrEqual(1920, $w);

        auth()->logout();
        $this->get('/login')->assertOk()->assertSee('Test slogan')->assertSee(route('branding.image', 'login-bg'), false);
        $this->get(route('branding.image', 'login-bg'))->assertOk();
    }

    public function test_account_menu_in_header_shows_user_role_area_and_sign_out(): void
    {
        $sa = $this->makeUser('state_admin', ['state_id' => $this->up->id, 'name' => 'Ramesh Kumar']);
        $this->actingAs($sa)->get('/')->assertOk()
            ->assertSee('data-menu', false)->assertSee('Ramesh Kumar')->assertSee('RK')
            ->assertSee('State Admin')->assertSee('Uttar Pradesh')->assertSee('Sign out')
            ->assertDontSee('Change my password');   // only for users who can manage accounts
        $this->actingAs($this->admin())->get('/')->assertSee('Change my password');
    }
}
