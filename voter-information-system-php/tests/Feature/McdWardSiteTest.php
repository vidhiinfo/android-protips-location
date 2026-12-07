<?php

namespace Tests\Feature;

use App\Models\{Assembly, Voter};
use App\Support\{Lang, Level};
use Database\Seeders\McdDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

/** MCD ward site (BRAND_LEVEL=mcd): the Ward No is the key and the entry point of every screen. */
class McdWardSiteTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['voters.admin.username' => 'admin', 'voters.admin.password' => 'admin@123', 'voters.branding.level' => 'mcd']);
        Level::applyToConfig();
        (new McdDemoSeeder())->run(25);
    }

    private function login(?int $ward = 90)
    {
        return $this->post('/login', ['username' => 'admin', 'password' => 'admin@123', 'assemblyNo' => $ward]);
    }

    public function test_all_250_delhi_wards_are_loaded_with_ward_no_and_name(): void
    {
        $this->assertSame(250, Assembly::count());
        $this->assertSame('Narela', Assembly::where('assembly_no', 1)->value('name'));
        $this->assertSame('Moti Nagar', Assembly::where('assembly_no', 90)->value('name'));
        $this->assertSame('Sabapur', Assembly::where('assembly_no', 250)->value('name'));
        $rows = array_map('str_getcsv', file(base_path('db/delhi-mcd-wards.csv'), FILE_IGNORE_NEW_LINES));
        $this->assertSame(['Ward No', 'Ward Name', 'Ward Name (Hindi)'], $rows[0]);
        $this->assertSame(250, count(array_filter(array_slice($rows, 1), fn ($r) => trim($r[2] ?? '') !== '')), 'every ward has a Hindi name');
        $this->assertSame('नरेला', Assembly::where('assembly_no', 1)->value('name_local'));
        $this->assertSame('सबापुर', Assembly::where('assembly_no', 250)->value('name_local'));
        $this->assertSame(range(1, 250), array_map(fn ($r) => (int) $r[0], array_slice($rows, 1)));
    }

    public function test_login_page_asks_for_the_ward(): void
    {
        $html = html_entity_decode($this->get('/login')->assertOk()->getContent());
        $this->assertStringContainsString('login-banner-mcd', $html);
        $this->assertStringContainsString('MCD Election', $html);
        $this->assertMatchesRegularExpression('#<b>250</b>\s*Wards#', $html);
        $this->assertStringContainsString('delhi-skyline.svg', $html);
        $this->assertStringContainsString('MCD 2022 results built in', $html);
        $this->assertStringNotContainsString('WhatsApp', $html);
        $this->assertStringContainsString('>Ward</label>', $html);
        $this->assertStringContainsString('All Wards', $html);
        $this->assertStringContainsString('90 - Moti Nagar', $html);
        $this->assertStringNotContainsString('Assembl', strip_tags($html));
        $this->assertStringContainsString('90 - मोती नगर', html_entity_decode($this->get('/login?lang=hi')->getContent()));
        $this->assertStringNotContainsString('Lok Sabha', strip_tags($html));
    }

    public function test_every_screen_works_per_ward_without_assembly_or_lok_sabha(): void
    {
        $this->login(90)->assertRedirect();
        $in = Voter::where('assembly_no', 90)->count();
        $other = Voter::where('assembly_no', 91)->first();
        $list = $this->get('/voters')->assertOk()->getContent();
        $this->assertStringContainsString('90 - Moti Nagar', $list);
        $this->assertStringNotContainsString($other->epic_no, $list);
        $this->get('/voters/' . $other->id)->assertNotFound();
        $this->assertSame(1, substr_count(strip_tags($list), 'Ward No'), 'the ward is asked for once, not again inside the ward');
        foreach (['/voters', '/dashboard', '/reports/assembly-summary', '/reports/booth-summary', '/analytics', '/results/contest', '/results/entry',
                     '/pollday/live', '/organisation', '/workers', '/grievances', '/masters/assemblies', '/birthdays', '/survey'] as $url) {
            $text = strip_tags($this->get($url)->assertOk()->getContent());
            $this->assertDoesNotMatchRegularExpression('/Assembl|Vidhan Sabha|Lok Sabha/', $text, $url);
        }
        $this->get('/loksabha')->assertNotFound();
        $this->assertStringContainsString('Ward-wise Voter Summary', $this->get('/reports/assembly-summary')->getContent());
        $book = \PhpOffice\PhpSpreadsheet\IOFactory::load($this->get('/voters/export/excel')->baseResponse->getFile()->getPathname());
        $this->assertSame($in, $book->getActiveSheet()->getHighestRow() - 4);
        $this->assertContains('Ward No', $book->getActiveSheet()->rangeToArray('A4:Z4')[0]);
    }

    public function test_settings_offer_mcd_and_hide_what_a_ward_site_fixes(): void
    {
        $this->login(null);
        $html = $this->get('/admin/settings')->assertOk()->getContent();
        $this->assertStringContainsString('value="mcd"', $html);
        $this->assertStringNotContainsString('s[show_ward_no]', $html);
        $this->assertStringNotContainsString('s[mandals_follow_wards]', $html);
        $this->assertFalse(Voter::showWard());
        $this->assertNotContains('LS_INCHARGE', \App\Support\WorkerRoles::codes(true));
    }

    public function test_ward_wise_roll_import_puts_the_ward_in_the_key(): void
    {
        $this->login(null);
        $book = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $book->getActiveSheet()->fromArray([
            ['Ward', 'AC No', 'Booth', 'V.SNo.', 'VoterID', 'Name', 'Gender', "Relative's Name", 'Age', 'Houseno', 'Address'],
            [102, 29, 7, 1, 'MCD0000001', 'Kamal Arora', 'M', 'Ved Arora', 44, '12', 'Khyala'],
            ['Ward 102', 29, 7, 2, 'MCD0000002', 'Neetu Arora', 'F', 'Kamal Arora', 40, '12', 'Khyala'],
        ]);
        $path = tempnam(sys_get_temp_dir(), 'w') . '.xlsx';
        (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($book))->save($path);
        $this->post('/voters/import', ['file' => new UploadedFile($path, 'ward-102.xlsx', null, null, true)])->assertOk();
        $v = Voter::where('epic_no', 'MCD0000001')->firstOrFail();
        $this->assertSame(102, $v->assembly_no, 'Ward column = the key; the AC No column is not');
        $this->assertNull($v->ward_no);
        $this->assertSame(102, Voter::where('epic_no', 'MCD0000002')->value('assembly_no'));
        $this->assertNull(Voter::where('epic_no', 'MCD0000002')->value('village_ward'));
    }

    public function test_all_wards_only_for_the_super_admin(): void
    {
        $this->login(null)->assertRedirect('/dashboard');                       // admin (Administrator role) = super admin
        $this->post('/logout');
        $this->post('/login', ['username' => 'ward90', 'password' => 'ward90@123', 'assemblyNo' => ''])->assertRedirect();
        $this->assertFalse(app(\App\Services\Auth\CurrentUser::class)->check());
        $role = \App\Models\Role::where('code', 'OPERATOR')->value('id');
        $u = \App\Models\AppUser::create(['username' => 'floating', 'full_name' => 'No ward', 'enabled' => true, 'created_at' => now(), 'password_hash' => \App\Models\AppUser::hashPassword('secret@123')]);
        $u->roles()->attach($role);
        $this->post('/login', ['username' => 'floating', 'password' => 'secret@123', 'assemblyNo' => ''])->assertRedirect('/login?error=allwards');
        $this->get('/login?error=allwards')->assertSee('super admin only');
        $this->post('/login', ['username' => 'floating', 'password' => 'secret@123', 'assemblyNo' => 91])->assertRedirect('/dashboard');
        $this->post('/logout');
        // a new non-admin login must get a ward
        $this->login(null);
        $html = $this->post('/admin/users', ['username' => 'op2', 'full_name' => 'Operator 2', 'newPassword' => 'secret@123', 'enabled' => 1, 'roleIds' => [$role]])->getContent();
        $this->assertStringContainsString(t('admin.error.wardRequired'), $html);
        $this->assertFalse(\App\Models\AppUser::where('username', 'op2')->exists());
        $this->post('/admin/users', ['username' => 'op2', 'full_name' => 'Operator 2', 'newPassword' => 'secret@123', 'enabled' => 1, 'roleIds' => [$role], 'assembly_no' => 90])->assertRedirect('/admin/users');
        $this->assertSame(90, (int) \App\Models\AppUser::where('username', 'op2')->value('assembly_no'));
    }

    public function test_ward_wording_in_every_language_and_assembly_sites_unchanged(): void
    {
        $this->assertSame('वार्ड', Lang::get('login.assembly', [], 'hi'));
        $this->assertSame('सभी वार्ड', Lang::get('login.allAssemblies', [], 'hi'));
        foreach (array_keys(Lang::languages()) as $code) {
            $base = Lang::messages($code);
            foreach (array_keys(Lang::overlay('en')) as $key) {
                if ($key[0] === '_' || $key === 'election.type.ASSEMBLY' || !isset($base[$key])) continue;
                $this->assertArrayHasKey($key, Lang::overlay($code), "$code: $key has no ward text, the assembly text would show");
            }
            $this->assertNotSame(Lang::messages($code)['login.assembly'] ?? null, Lang::get('login.assembly', [], $code), $code);
        }
        config(['voters.branding.level' => 'assembly']);
        $this->assertSame('Assembly', Lang::get('login.assembly', [], 'en'));
        $this->assertSame('विधानसभा', Lang::get('login.assembly', [], 'hi'));
    }
}
