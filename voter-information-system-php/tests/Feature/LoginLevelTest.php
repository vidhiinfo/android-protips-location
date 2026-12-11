<?php

namespace Tests\Feature;

use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LoginLevelTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['voters.admin.username' => 'admin', 'voters.admin.password' => 'admin@123']);
        (new DemoSeeder())->run(25);
    }

    public function test_assembly_site_keeps_the_usual_login_page(): void
    {
        $html = $this->get('/login')->assertOk()->getContent();
        $this->assertStringNotContainsString('login-banner-ls', $html);
        $this->assertStringContainsString(t('login.banner.title'), $html);
        $this->assertStringContainsString(t('login.assembly'), $html);
    }

    public function test_lok_sabha_site_set_on_the_settings_screen(): void
    {
        $this->post('/login', ['username' => 'admin', 'password' => 'admin@123']);
        $this->post('/admin/settings', ['s' => ['site_level' => 'loksabha', 'constituency' => 'New Delhi (PC 4)',
            'organisation' => 'Ms. Bansuri Swaraj, Member of Parliament, New Delhi Lok Sabha']])->assertRedirect();
        $this->get('/admin/settings')->assertOk()->assertSee(t('settings.s.site_level'))->assertSee('New Delhi (PC 4)');
        $this->post('/logout');
        \App\Support\Settings::applyToConfig();
        $html = html_entity_decode($this->get('/login')->assertOk()->getContent());
        $this->assertStringContainsString('login-banner-ls', $html);
        $this->assertStringContainsString(t('login.level.loksabha'), $html);
        $this->assertStringContainsString('New Delhi (PC 4)', $html);
        $this->assertStringContainsString('Ms. Bansuri Swaraj, Member of Parliament, New Delhi Lok Sabha', $html);
        $this->assertStringContainsString(t('login.banner.titleLs'), $html);
        $this->assertStringContainsString(t('login.segment'), $html);
        $this->assertStringContainsString(t('login.ls.org'), $html);                       // feature cards
        $this->assertStringNotContainsString(t('login.banner.point3'), $html);             // no SMS / WhatsApp line on the Lok Sabha page
    }

    public function test_representative_photo_circle_placeholder_then_upload(): void
    {
        $this->post('/login', ['username' => 'admin', 'password' => 'admin@123']);
        $this->post('/admin/settings', ['s' => ['organisation' => 'Ms. Bansuri Swaraj, Member of Parliament, New Delhi Lok Sabha']]);
        \App\Support\Settings::applyToConfig();
        $html = $this->get('/login')->getContent();
        $this->assertStringContainsString('login-rep-photo', $html);
        $this->assertStringContainsString('bi-person-fill', $html, 'placeholder until a photo is uploaded');
        // upload: any picture becomes a 400 x 400 JPEG under public/uploads/branding
        $img = imagecreatetruecolor(800, 500); imagefill($img, 0, 0, imagecolorallocate($img, 200, 30, 30));
        $tmp = tempnam(sys_get_temp_dir(), 'p') . '.png'; imagepng($img, $tmp);
        $this->post('/admin/settings', ['photo' => ['rep_photo' => new \Illuminate\Http\UploadedFile($tmp, 'mp.png', 'image/png', null, true)]])->assertRedirect();
        $path = (string) \Illuminate\Support\Facades\DB::table('app_settings')->where('name', 'rep_photo')->value('value');
        $this->assertMatchesRegularExpression('#^uploads/branding/rep_photo-\d{14}\.jpg$#', $path);
        $this->assertSame([400, 400, IMAGETYPE_JPEG], array_slice(getimagesize(public_path($path)), 0, 3));
        \App\Support\Settings::applyToConfig();
        $this->get('/login')->assertSee($path, false);
        // a file that is not a picture is refused
        $bad = tempnam(sys_get_temp_dir(), 'b') . '.jpg'; file_put_contents($bad, '<?php echo 1;');
        $this->post('/admin/settings', ['photo' => ['rep_photo' => new \Illuminate\Http\UploadedFile($bad, 'x.jpg', 'image/jpeg', null, true)]])
            ->assertRedirect()->assertSessionHas('error');
        @unlink(public_path($path));
    }

    public function test_own_login_theme_headline_and_tagline(): void
    {
        $this->assertStringContainsString('login-theme-blue', $this->get('/login')->getContent(), 'automatic: blue for an assembly site');
        $this->post('/login', ['username' => 'admin', 'password' => 'admin@123']);
        $this->post('/admin/settings', ['s' => ['site_level' => 'loksabha', 'login_theme' => 'saffron',
            'login_title' => 'Raipur Lok Sabha: every booth, every voter', 'login_title_local' => 'रायपुर लोकसभा: हर बूथ, हर मतदाता',
            'login_tagline' => 'Nine segments in one place', 'login_tagline_local' => 'नौ विधानसभा क्षेत्र, एक जगह',
            'organisation' => 'Shri Brijmohan Agrawal, Member of Parliament, Raipur Lok Sabha', 'organisation_local' => 'श्री बृजमोहन अग्रवाल, सांसद, रायपुर लोकसभा']])->assertRedirect();
        $this->post('/admin/settings', ['s' => ['login_theme' => 'purple']]);   // not a theme: ignored
        $this->post('/logout');
        \App\Support\Settings::applyToConfig();
        $html = html_entity_decode($this->get('/login?lang=en')->assertOk()->getContent());
        $this->assertStringContainsString('login-theme-saffron', $html);
        $this->assertStringContainsString('Raipur Lok Sabha: every booth, every voter', $html);
        $this->assertStringContainsString('Nine segments in one place', $html);
        $this->assertStringNotContainsString(t('login.banner.titleLs'), $html);
        $hi = html_entity_decode($this->get('/login?lang=hi')->assertOk()->getContent());
        $this->assertStringContainsString('रायपुर लोकसभा: हर बूथ, हर मतदाता', $hi);
        $this->assertStringContainsString('नौ विधानसभा क्षेत्र, एक जगह', $hi);
        $this->assertStringContainsString('श्री बृजमोहन अग्रवाल, सांसद, रायपुर लोकसभा', $hi);
        $this->assertStringContainsString('Shri Brijmohan Agrawal, Member of Parliament, Raipur Lok Sabha', $html);
    }

    public function test_caste_starting_list_can_be_switched_off(): void
    {
        \App\Models\SubCaste::query()->delete(); \App\Models\Caste::query()->delete();
        config(['voters.org.caste_default_list' => 'none']);
        $this->assertSame(0, \App\Models\Caste::seedDefaults());
        $this->assertSame(0, \App\Models\Caste::count());
        config(['voters.org.caste_default_list' => '../../.env']);   // only files in db/ are read
        $this->assertSame(0, \App\Models\Caste::seedDefaults());
        config(['voters.org.caste_default_list' => 'caste-masters-delhi.sql']);
        $this->assertGreaterThan(0, \App\Models\Caste::seedDefaults());
    }
}
