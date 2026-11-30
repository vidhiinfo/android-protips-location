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
}
