<?php

namespace Tests\Feature;

use App\Models\Voter;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class BirthdayTest extends TestCase
{
    use RefreshDatabase;

    public function test_birthday_list_a_week_ahead_and_hindi_letters(): void
    {
        config(['voters.admin.username' => 'admin', 'voters.admin.password' => 'admin@123', 'voters.outreach.birthday_days_ahead' => 7, 'voters.outreach.birthday_popup' => false]);
        (new DemoSeeder())->run(25);
        $this->post('/login', ['username' => 'admin', 'password' => 'admin@123']);
        Voter::query()->update(['dob' => null]);
        [$in, $today, $later] = Voter::where('assembly_no', 45)->orderBy('id')->limit(3)->get();
        $in->update(['dob' => now()->addDays(9)->subYears(40)->format('Y-m-d'), 'name_local' => 'राम कुमार', 'pincode' => '110015']);
        $today->update(['dob' => now()->subYears(30)->format('Y-m-d')]);
        $later->update(['dob' => now()->addDays(20)->subYears(50)->format('Y-m-d')]);

        // default: today and the next 7 days (a birthday a week away is listed); "ahead": the 7 days starting a week from today
        $week = Voter::where('assembly_no', 45)->orderBy('id')->skip(3)->first();
        $week->update(['dob' => now()->addDays(7)->subYears(25)->format('Y-m-d')]);
        $u = fn ($v) => '/voters/' . $v->id . '"';
        $this->get('/birthdays?assemblyNo=45')->assertOk()->assertSee($u($today), false)->assertSee($u($week), false)->assertDontSee($u($in), false)->assertDontSee($u($later), false);
        $this->get('/birthdays?assemblyNo=45&period=ahead')->assertOk()->assertSee($u($in), false)->assertDontSee($u($today), false)->assertSee('40');
        $this->get('/birthdays?assemblyNo=45&period=today')->assertSee($today->name)->assertDontSee($in->name);
        $this->get('/birthdays?assemblyNo=45&period=month&month=' . now()->addDays(20)->format('n'))->assertSee($later->name);

        $pdf = $this->get('/birthdays/letters?assemblyNo=45&period=ahead')->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
        $this->get('/birthdays/letters?assemblyNo=45&period=tomorrow')->assertSessionHas('error', t('bday.none'));
    }

    public function test_birthday_reminder_in_the_bell(): void
    {
        config(['voters.admin.username' => 'admin', 'voters.admin.password' => 'admin@123', 'voters.outreach.birthday_days_ahead' => 7]);
        (new DemoSeeder())->run(25);
        Voter::query()->update(['dob' => null]);
        $v = Voter::orderBy('id')->first();
        $daily = now();
        $v->update(['dob' => $daily->copy()->subYears(35)->format('Y-m-d')]);

        // daily: today's birthdays; once only, even across sessions
        config(['voters.outreach.birthday_bell' => 'daily']);
        $this->post('/login', ['username' => 'admin', 'password' => 'admin@123']);
        $this->get('/birthdays')->assertOk()->assertSee('bi-gift', false)->assertSee(t('bday.bell', 1, $daily->format('d-m-Y')));
        $this->assertSame(1, \DB::table('notifications')->where('username', 'admin')->where('kind', 'BIRTHDAY')->count());
        $this->flushSession();
        $this->post('/login', ['username' => 'admin', 'password' => 'admin@123']);
        $this->get('/notifications/count')->assertOk();
        $this->assertSame(1, \DB::table('notifications')->where('kind', 'BIRTHDAY')->count());
        $url = \DB::table('notifications')->where('kind', 'BIRTHDAY')->value('url');
        $this->get($url)->assertOk()->assertSee($v->name);

        // weekly: this week, Monday to Sunday; off: nothing
        \DB::table('notifications')->delete();
        config(['voters.outreach.birthday_bell' => 'weekly']);
        $mon = now()->startOfWeek();
        $v->update(['dob' => $mon->copy()->addDays(3)->subYears(35)->format('Y-m-d')]);
        $this->flushSession();
        $this->post('/login', ['username' => 'admin', 'password' => 'admin@123']);
        $this->get('/notifications/count')->assertJson(['unread' => 1]);
        $this->assertStringContainsString('period=week&date=' . $mon->format('Y-m-d'), \DB::table('notifications')->where('kind', 'BIRTHDAY')->value('url'));

        \DB::table('notifications')->delete();
        config(['voters.outreach.birthday_bell' => 'none']);
        $this->flushSession();
        $this->post('/login', ['username' => 'admin', 'password' => 'admin@123']);
        $this->get('/notifications/count')->assertJson(['unread' => 0]);
    }

    public function test_whatsapp_button_opens_chat_with_letter_link(): void
    {
        config(['voters.admin.username' => 'admin', 'voters.admin.password' => 'admin@123']);
        (new DemoSeeder())->run(25);
        Voter::query()->update(['dob' => null]);
        [$a, $b, $c] = Voter::where('assembly_no', 45)->orderBy('id')->limit(3)->get();
        $dob = now()->subYears(40)->format('Y-m-d');
        $a->update(['dob' => $dob, 'mobile' => '+91 98110-12345', 'consent_contact' => null]);
        $b->update(['dob' => $dob, 'mobile' => '9811012346', 'consent_contact' => 'N']);       // refused contact
        $c->update(['dob' => $dob, 'mobile' => '9811012347', 'consent_contact' => null]);
        \DB::table('message_optouts')->insert(['mobile' => '9811012347', 'channel' => 'WHATSAPP', 'created_at' => now()]);   // opted out

        $this->assertSame('919811012345', \App\Services\Outreach\BirthdayService::waNumber('+91 98110-12345'));
        $this->assertSame('919811012345', \App\Services\Outreach\BirthdayService::waNumber('09811012345'));
        $this->assertNull(\App\Services\Outreach\BirthdayService::waNumber('12345'));

        $this->post('/login', ['username' => 'admin', 'password' => 'admin@123']);
        $html = $this->get('/birthdays?assemblyNo=45&period=today')->assertOk()->getContent();
        $this->assertStringContainsString('/birthdays/letter/' . $a->id, $html);   // PDF button per voter
        $this->get('/birthdays/letter/' . $a->id)->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->assertStringContainsString('https://wa.me/919811012345?text=', $html);
        $this->assertStringNotContainsString('wa.me/919811012346', $html);
        $this->assertStringNotContainsString('wa.me/919811012347', $html);

        preg_match('#https://wa.me/919811012345\?text=([^"]+)#', $html, $m);
        $text = rawurldecode(html_entity_decode($m[1]));
        $this->assertStringContainsString('जन्मदिन', $text);
        preg_match('#(\S+/b/(\S+))#', $text, $l);
        $this->assertSame($a->id, \App\Services\Outreach\BirthdayService::fromToken($l[2]));
        $this->assertLessThanOrEqual(13, strlen($l[2]));

        // the letter link works without login, and not when changed or expired
        $this->post('/logout');
        $pdf = $this->get('/b/' . $l[2])->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
        $sig = substr($l[2], 0, 8); $exp = substr($l[2], 8, 2);
        $this->get('/b/' . $sig . $exp . base_convert((string) $b->id, 10, 36))->assertStatus(403);   // other voter
        $this->get('/b/' . $sig . 'zz' . substr($l[2], 10))->assertStatus(403);                        // later expiry
        $this->travel(11)->days();
        $this->get('/b/' . $l[2])->assertStatus(403);
    }

    public function test_letterhead_uploaded_in_settings_is_kept_in_database_and_used(): void
    {
        config(['voters.admin.username' => 'admin', 'voters.admin.password' => 'admin@123']);
        (new DemoSeeder())->run(5);
        $v = Voter::orderBy('id')->first();
        $v->update(['dob' => now()->subYears(40)->format('Y-m-d')]);
        $this->post('/login', ['username' => 'admin', 'password' => 'admin@123']);

        // a blank one-page A4 PDF as the letterhead
        $m = new \Mpdf\Mpdf(['tempDir' => storage_path('app/mpdf')]);
        $m->WriteHTML('<p>LETTERHEAD</p>');
        $file = tempnam(sys_get_temp_dir(), 'lh') . '.pdf';
        file_put_contents($file, $m->Output('', 'S'));
        $up = new \Illuminate\Http\UploadedFile($file, 'letterhead.pdf', 'application/pdf', null, true);
        $this->post('/admin/settings', ['upload' => ['birthday_letterhead' => $up]])->assertRedirect('/admin/settings')->assertSessionHas('success');
        $row = DB::table('app_files')->where('name', 'birthday_letterhead')->first();
        $this->assertSame('application/pdf', $row->mime);
        $this->assertSame(sha1_file($file), sha1(base64_decode($row->data)));
        $this->get('/admin/settings')->assertOk()->assertSee('letterhead.pdf');
        $this->get('/admin/settings/file/birthday_letterhead')->assertOk();

        // the letters are printed on it (the letterhead page is imported as a template)
        $pdf = $this->get('/birthdays/letters?period=today')->assertOk()->getContent();
        $this->assertMatchesRegularExpression('#/Subtype\s*/Form#', $pdf);   // the imported letterhead page

        // a file that is not a PDF / image is refused; reset removes it
        $bad = \Illuminate\Http\UploadedFile::fake()->createWithContent('x.pdf', 'not a pdf');
        $this->post('/admin/settings', ['upload' => ['birthday_letterhead' => $bad]])->assertSessionHas('error');
        $this->post('/admin/settings', ['reset' => 'birthday_letterhead']);
        $this->assertSame(0, DB::table('app_files')->count());
    }

    public function test_birthdays_popup_once_after_login(): void
    {
        config(['voters.admin.username' => 'admin', 'voters.admin.password' => 'admin@123']);
        (new DemoSeeder())->run(5);
        Voter::query()->update(['dob' => null]);
        $v = Voter::orderBy('id')->first();
        $v->update(['dob' => now()->addDays(2)->subYears(30)->format('Y-m-d')]);

        $this->post('/login', ['username' => 'admin', 'password' => 'admin@123']);
        $this->get('/voters')->assertOk()->assertSee('data-auto="1"', false)->assertSee('/voters/' . $v->id . '"', false);   // opens by itself
        $this->get('/voters')->assertOk()->assertSee('data-auto="0"', false)->assertSee('data-bday-pill', false);        // later pages: small button
        $this->post('/birthdays/popup/close')->assertOk();
        $this->get('/voters')->assertOk()->assertDontSee('data-bday-popup', false);            // closed until the next login
        $this->get('/birthdays')->assertOk()->assertSee('/voters/' . $v->id . '"', false);      // the report stays

        $this->post('/logout');
        config(['voters.outreach.birthday_popup' => false]);
        $this->post('/login', ['username' => 'admin', 'password' => 'admin@123']);
        $this->get('/voters')->assertOk()->assertDontSee('data-bday-popup', false);            // switched off
    }
}
