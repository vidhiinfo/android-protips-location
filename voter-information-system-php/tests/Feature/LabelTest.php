<?php

namespace Tests\Feature;

use App\Models\Voter;
use App\Services\Outreach\LabelService;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LabelTest extends TestCase
{
    use RefreshDatabase;

    public function test_address_labels_in_local_language_on_sticker_sheets(): void
    {
        config(['voters.admin.username' => 'admin', 'voters.admin.password' => 'admin@123', 'voters.outreach.label_state' => 'दिल्ली', 'voters.outreach.birthday_popup' => false]);
        (new DemoSeeder())->run(25);
        [$a, $b] = Voter::where('assembly_no', 45)->where('booth_no', 1)->orderBy('serial_no')->limit(2)->get();
        $a->update(['name_local' => 'रमेश कुमार', 'relative_name_local' => 'सुरेश कुमार', 'relation_type' => 'FATHER', 'gender' => 'MALE',
            'house_no' => '12', 'address_local' => 'गली नं. 3, उदाहरण नगर', 'pincode' => '110015']);
        $b->update(['name_local' => null, 'name' => 'Priya Sharma', 'relative_name_local' => null, 'relative_name' => 'Anil Sharma', 'relation_type' => 'HUSBAND',
            'gender' => 'FEMALE', 'house_no' => 'B-45', 'address_local' => null, 'address' => 'Sample Colony', 'pincode' => '110016']);

        $this->assertSame(['रमेश कुमार', 'S/o सुरेश कुमार', 'मकान नं. 12, गली नं. 3, उदाहरण नगर', 'दिल्ली, 110015'], LabelService::lines($a->fresh()));
        $this->assertSame(['Priya Sharma', 'W/o Anil Sharma', 'H.No. B-45, Sample Colony', 'दिल्ली, 110016'], LabelService::lines($b->fresh()));   // English where no local value

        $this->post('/login', ['username' => 'admin', 'password' => 'admin@123']);
        $this->get('/labels')->assertOk()->assertSee(t('label.pickArea'));
        $this->get('/labels?source=voters&assemblyNo=45&boothNo=1')->assertOk()->assertSee('S/o सुरेश कुमार')->assertSee('W/o Anil Sharma');
        foreach ([14, 16, 21, 24] as $sheet) {
            $pdf = $this->get("/labels/pdf?source=voters&assemblyNo=45&boothNo=1&sheet=$sheet&skip=3")->assertOk()->assertHeader('content-type', 'application/pdf');
            $this->assertStringStartsWith('%PDF', $pdf->getContent());
        }
        $this->get('/labels/pdf?source=houses&assemblyNo=45&boothNo=1')->assertOk();
        $this->get('/labels/pdf?source=voters&assemblyNo=45')->assertRedirect();   // a booth or ward is needed
    }
}
