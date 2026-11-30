<?php

namespace Tests\Feature;

use App\Models\Voter;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BirthdayTest extends TestCase
{
    use RefreshDatabase;

    public function test_birthday_list_a_week_ahead_and_hindi_letters(): void
    {
        config(['voters.admin.username' => 'admin', 'voters.admin.password' => 'admin@123', 'voters.outreach.birthday_days_ahead' => 7]);
        (new DemoSeeder())->run(25);
        $this->post('/login', ['username' => 'admin', 'password' => 'admin@123']);
        Voter::query()->update(['dob' => null]);
        [$in, $today, $later] = Voter::where('assembly_no', 45)->orderBy('id')->limit(3)->get();
        $in->update(['dob' => now()->addDays(9)->subYears(40)->format('Y-m-d'), 'name_local' => 'राम कुमार', 'pincode' => '110015']);
        $today->update(['dob' => now()->subYears(30)->format('Y-m-d')]);
        $later->update(['dob' => now()->addDays(20)->subYears(50)->format('Y-m-d')]);

        // default: the 7 days starting a week from today
        $this->get('/birthdays?assemblyNo=45')->assertOk()->assertSee($in->name)->assertDontSee($today->name)->assertDontSee($later->name)->assertSee('40');
        $this->get('/birthdays?assemblyNo=45&period=today')->assertSee($today->name)->assertDontSee($in->name);
        $this->get('/birthdays?assemblyNo=45&period=month&month=' . now()->addDays(20)->format('n'))->assertSee($later->name);

        $pdf = $this->get('/birthdays/letters?assemblyNo=45')->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
        $this->get('/birthdays/letters?assemblyNo=45&period=tomorrow')->assertSessionHas('error', t('bday.none'));
    }

    public function test_birthday_reminder_in_the_bell(): void
    {
        config(['voters.admin.username' => 'admin', 'voters.admin.password' => 'admin@123', 'voters.outreach.birthday_days_ahead' => 7]);
        (new DemoSeeder())->run(25);
        Voter::query()->update(['dob' => null]);
        $v = Voter::orderBy('id')->first();
        $daily = now()->addDays(7);
        $v->update(['dob' => $daily->copy()->subYears(35)->format('Y-m-d')]);

        // daily: the day a week from today; once only, even across sessions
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

        // weekly: the 7 days from Monday + 7; off: nothing
        \DB::table('notifications')->delete();
        config(['voters.outreach.birthday_bell' => 'weekly']);
        $mon = now()->startOfWeek()->addDays(7);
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
        $this->assertStringContainsString('https://wa.me/919811012345?text=', $html);
        $this->assertStringNotContainsString('wa.me/919811012346', $html);
        $this->assertStringNotContainsString('wa.me/919811012347', $html);

        preg_match('#https://wa.me/919811012345\?text=([^"]+)#', $html, $m);
        $text = rawurldecode(html_entity_decode($m[1]));
        $this->assertStringContainsString('जन्मदिन', $text);
        preg_match('#(http\S+/b/(\S+))#', $text, $l);
        $this->assertSame($a->id, \App\Services\Outreach\BirthdayService::fromToken($l[2]));
        $this->assertLessThan(60, strlen($l[1]));

        // the letter link works without login, and not when changed or expired
        $this->post('/logout');
        $pdf = $this->get($l[1])->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
        [$id, $exp, $sig] = explode('.', $l[2]);
        $this->get(str_replace($l[2], base_convert((string) $b->id, 10, 36) . ".$exp.$sig", $l[1]))->assertStatus(403);   // other voter
        $this->get(str_replace($l[2], $id . '.' . base_convert((string) (intdiv(now()->getTimestamp(), 86400) + 400), 10, 36) . ".$sig", $l[1]))->assertStatus(403);   // longer expiry
        $this->travel(11)->days();
        $this->get($l[1])->assertStatus(403);
    }
}
