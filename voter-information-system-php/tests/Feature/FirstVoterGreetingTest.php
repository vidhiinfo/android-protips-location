<?php

namespace Tests\Feature;

use App\Models\Voter;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FirstVoterGreetingTest extends TestCase
{
    use RefreshDatabase;

    public function test_age_filter_and_greeting_letters_all_and_one(): void
    {
        config(['voters.admin.username' => 'admin', 'voters.admin.password' => 'admin@123', 'voters.outreach.birthday_popup' => false,
            'voters.outreach.first_voter_heading' => 'नए मतदाता का स्वागत', 'voters.outreach.first_voter_letter' => "प्रिय {name}, आयु {age}, बूथ {booth}"]);
        (new DemoSeeder())->run(25);
        [$a, $b, $c] = Voter::where('assembly_no', 45)->orderBy('id')->limit(3)->get();
        Voter::where('assembly_no', 45)->update(['age' => 40]);
        $a->update(['age' => 18]); $b->update(['age' => 19]); $c->update(['age' => 21]);

        $this->post('/login', ['username' => 'admin', 'password' => 'admin@123']);
        $all = $this->get('/reports/first-time-voters?assemblyNo=45')->assertOk()->assertSee('name="ageMin"', false);
        $all->assertSee('/reports/first-time-voters/greeting/' . $c->id, false)->assertSee(t('fv.all', 3));
        $this->get('/reports/first-time-voters?assemblyNo=45&ageMin=18&ageMax=19')->assertOk()
            ->assertSee('/reports/first-time-voters/greeting/' . $a->id, false)->assertDontSee('/reports/first-time-voters/greeting/' . $c->id, false)
            ->assertSee('ageMin=18&amp;ageMax=19', false);   // the greetings / exports keep the age filter
        $this->get('/reports/first-time-voters?assemblyNo=45&ageMin=10&ageMax=60')->assertOk()->assertSee(t('fv.all', 3));   // kept within 18-21

        $pdf = $this->get('/reports/first-time-voters/greetings?assemblyNo=45&ageMin=21')->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
        $one = $this->get('/reports/first-time-voters/greeting/' . $a->id)->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $one->getContent());
        $this->get('/reports/first-time-voters/greetings?assemblyNo=45&boothNo=999')->assertRedirect();   // nobody: back with a message

        // on the letterhead when one is uploaded
        $m = new \Mpdf\Mpdf(['tempDir' => storage_path('app/mpdf')]); $m->WriteHTML('<p>MLA</p>');
        \App\Support\AppFiles::put('birthday_letterhead', $m->Output('', 'S'), 'lh.pdf', 'application/pdf', 'admin');
        $this->assertMatchesRegularExpression('#/Subtype\s*/Form#', $this->get('/reports/first-time-voters/greeting/' . $a->id)->getContent());

        // WhatsApp: chat with the greeting and a short link to the letter; not for refused contact / opted-out numbers
        $a->update(['mobile' => '9811000011', 'consent_contact' => null]);
        $b->update(['mobile' => '9811000012', 'consent_contact' => 'N']);
        $c->update(['mobile' => '9811000013']);
        \DB::table('message_optouts')->insert(['mobile' => '9811000013', 'channel' => 'WHATSAPP', 'created_at' => now()]);
        $html = $this->get('/reports/first-time-voters?assemblyNo=45')->getContent();
        $this->assertStringContainsString('https://wa.me/919811000011?text=', $html);
        $this->assertStringNotContainsString('wa.me/919811000012', $html);
        $this->assertStringNotContainsString('wa.me/919811000013', $html);
        preg_match('#https://wa.me/919811000011\?text=([^"]+)#', $html, $m);
        $text = rawurldecode(html_entity_decode($m[1]));
        $this->assertStringContainsString('पहली बार मतदाता', $text);
        preg_match('#/f/(\S+)#', $text, $l);
        $this->post('/logout');
        $this->get('/f/' . $l[1])->assertOk()->assertHeader('content-type', 'application/pdf');   // no login needed
        $this->get('/f/' . substr($l[1], 0, -1) . (substr($l[1], -1) === 'A' ? 'B' : 'A'))->assertStatus(403);
        $this->post('/login', ['username' => 'admin', 'password' => 'admin@123']);

        // senior voters get the age filter too
        $this->get('/reports/senior-voters?assemblyNo=45&ageMin=90')->assertOk()->assertSee('name="ageMax"', false);
    }
}
