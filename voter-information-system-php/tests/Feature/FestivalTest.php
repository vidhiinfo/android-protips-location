<?php

namespace Tests\Feature;

use App\Models\Festival;
use App\Models\Voter;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class FestivalTest extends TestCase
{
    use RefreshDatabase;

    public function test_one_card_per_house_with_whatsapp_link_and_bell(): void
    {
        config(['voters.admin.username' => 'admin', 'voters.admin.password' => 'admin@123', 'voters.outreach.festival_bell_days' => 7]);
        (new DemoSeeder())->run(25);
        $this->assertGreaterThanOrEqual(20, Festival::count());   // starting list
        $diwali = Festival::where('name', 'Diwali')->first();
        $diwali->update(['fest_date' => now()->addDays(3)->format('Y-m-d')]);

        // one house of three voters in booth 1: the oldest man is the head; the house uses the first usable mobile
        [$w, $h, $s] = Voter::where('assembly_no', 45)->where('booth_no', 1)->orderBy('serial_no')->limit(3)->get();
        $w->update(['house_no' => 'RZ-154', 'gender' => 'FEMALE', 'age' => 70, 'mobile' => '9811000001', 'consent_contact' => 'N']);
        $h->update(['house_no' => 'RZ 154', 'gender' => 'MALE', 'age' => 66, 'mobile' => null, 'name_local' => 'रमेश कुमार']);
        $s->update(['house_no' => 'rz154', 'gender' => 'MALE', 'age' => 40, 'mobile' => '+91 98110 00003']);
        $houseNos = Voter::where('assembly_no', 45)->where('booth_no', 1)->whereNotIn('id', [$w->id, $h->id, $s->id])->pluck('house_no');

        $this->post('/login', ['username' => 'admin', 'password' => 'admin@123']);
        $this->get('/festivals?assemblyNo=45&festival=' . $diwali->id)->assertOk()->assertSee(t('fest.pickArea'));
        $this->get('/notifications/count')->assertOk();
        $this->assertSame(1, DB::table('notifications')->where('username', 'admin')->where('kind', 'FESTIVAL')->count());   // bell, once
        $html = $this->get('/festivals?assemblyNo=45&boothNo=1&festival=' . $diwali->id)->assertOk()->getContent();
        $this->assertSame(1, substr_count($html, '/voters/' . $h->id . '"'));            // the head
        $this->assertStringNotContainsString('/voters/' . $s->id . '"', $html);          // not a separate card
        $this->assertStringContainsString('श्री रमेश कुमार एवं परिवार', $html);
        $this->assertStringContainsString('https://wa.me/919811000003?text=', $html);    // wife refused contact: son's number
        $this->assertStringNotContainsString('wa.me/919811000001', $html);

        preg_match('#https://wa.me/919811000003\?text=([^"]+)#', $html, $m);
        $text = rawurldecode(html_entity_decode($m[1]));
        $this->assertStringContainsString('दीपावली की हार्दिक शुभकामनाएँ', $text);
        preg_match('#(\S+/g/(\S+))#', $text, $l);
        $this->assertLessThanOrEqual(16, strlen($l[2]));   // electionsoft.in/ndvis/g/ + 16 = 40 letters

        $this->assertStringContainsString('/festivals/card?festival=' . $diwali->id . '&voter=' . $h->id, $html);   // PDF button per house
        $one = $this->get('/festivals/card?festival=' . $diwali->id . '&voter=' . $s->id)->assertOk()->assertHeader('content-type', 'application/pdf');   // any member: the house's card
        $this->assertStringStartsWith('%PDF', $one->getContent());
        $pdf = $this->get('/festivals/cards?assemblyNo=45&boothNo=1&festival=' . $diwali->id)->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $pdf->getContent());

        // the card link works without login; a changed link does not; it stops a week after the festival
        $this->post('/logout');
        $this->get('/g/' . $l[2])->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->get('/g/' . substr($l[2], 0, -1) . (substr($l[2], -1) === 'A' ? 'B' : 'A'))->assertStatus(403);
        $this->travel(11)->days();
        $this->get('/g/' . $l[2])->assertStatus(403);
    }

    public function test_festival_master(): void
    {
        config(['voters.admin.username' => 'admin', 'voters.admin.password' => 'admin@123']);
        (new DemoSeeder())->run(5);
        $this->post('/login', ['username' => 'admin', 'password' => 'admin@123']);
        $this->get('/masters/festivals')->assertOk()->assertSee('Diwali');
        $this->post('/masters/festivals', ['name' => 'Teej', 'name_local' => 'तीज', 'fest_date' => '2027-08-08', 'color' => '#16A34A', 'greeting' => "पंक्ति एक\n\nपंक्ति दो", 'active' => '1'])->assertRedirect();
        $this->assertSame("पंक्ति एक\n\nपंक्ति दो", Festival::where('name', 'Teej')->value('greeting'));
        $this->get('/festivals')->assertOk()->assertSee('Teej');
    }
}
