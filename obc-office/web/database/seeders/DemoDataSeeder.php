<?php

namespace Database\Seeders;

use App\Models\Biodata;
use App\Models\Circular;
use App\Models\Contact;
use App\Models\Designation;
use App\Models\District;
use App\Models\GovDepartment;
use App\Models\Letter;
use App\Models\Member;
use App\Models\MpladsWork;
use App\Models\ParliamentQuestion;
use App\Models\Petition;
use App\Models\PetitionUpdate;
use App\Models\Program;
use App\Models\ProgramReport;
use App\Models\ScheduleItem;
use App\Models\State;
use App\Models\Task;
use App\Models\TransferRequest;
use App\Models\User;
use App\Models\Visitor;
use Illuminate\Database\Seeder;

/** Fictional sample data for demos and training (php artisan db:seed --class=DemoDataSeeder). */
class DemoDataSeeder extends Seeder
{
    private array $first = ['Ramesh', 'Suresh', 'Mahesh', 'Dinesh', 'Rajesh', 'Anil', 'Sunil', 'Vijay', 'Sanjay', 'Ajay',
        'Manoj', 'Pankaj', 'Rakesh', 'Mukesh', 'Ashok', 'Sunita', 'Kavita', 'Anita', 'Rekha', 'Pooja', 'Neha', 'Geeta', 'Meena', 'Seema'];

    private array $last = ['Yadav', 'Kushwaha', 'Maurya', 'Patel', 'Kurmi', 'Saini', 'Prajapati', 'Gupta', 'Verma', 'Chaurasia',
        'Nishad', 'Rajbhar', 'Pal', 'Sahu', 'Lodhi', 'Gurjar', 'Jat', 'Vishwakarma', 'Teli', 'Mali'];

    public function run(): void
    {
        $password = env('DEMO_PASSWORD', 'Demo@12345');
        $up = State::where('name', 'Uttar Pradesh')->first();
        $lko = District::where('name', 'Lucknow')->first();
        $raj = State::where('name', 'Rajasthan')->first();

        $staff = User::firstOrCreate(['username' => 'staff'], ['name' => 'Office Staff (Demo)', 'email' => 'staff@users.local', 'password' => $password, 'role' => 'national_staff']);
        $upAdmin = User::firstOrCreate(['username' => 'up_admin'], ['name' => 'UP State Admin (Demo)', 'email' => 'up_admin@users.local', 'password' => $password, 'role' => 'state_admin', 'state_id' => $up->id]);
        User::firstOrCreate(['username' => 'lucknow_admin'], ['name' => 'Lucknow District Admin (Demo)', 'email' => 'lko@users.local', 'password' => $password, 'role' => 'district_admin', 'state_id' => $up->id, 'district_id' => $lko->id]);
        User::firstOrCreate(['username' => 'rj_admin'], ['name' => 'Rajasthan State Admin (Demo)', 'email' => 'rj_admin@users.local', 'password' => $password, 'role' => 'state_admin', 'state_id' => $raj->id]);

        if (Member::count() > 0) {
            return;
        }

        mt_srand(42);
        $pick = fn (array $a) => $a[mt_rand(0, count($a) - 1)];
        $name = fn () => $pick($this->first).' '.$pick($this->last);
        $mobile = fn () => '9'.str_pad((string) mt_rand(0, 999999999), 9, '0', STR_PAD_LEFT);
        $desig = Designation::all()->groupBy('level');

        $make = function (array $attrs) use ($name, $mobile, $pick) {
            $n = $attrs['name'] ?? $name();

            return Member::create($attrs + [
                'name' => $n, 'type' => 'bearer', 'status' => 'active',
                'gender' => in_array(explode(' ', $n)[0], ['Sunita', 'Kavita', 'Anita', 'Rekha', 'Pooja', 'Neha', 'Geeta', 'Meena', 'Seema']) ? 'female' : 'male',
                'mobile' => $mobile(), 'dob' => now()->subYears(mt_rand(28, 65))->subDays(mt_rand(0, 364))->toDateString(),
                'profession' => $pick(['agriculture', 'business', 'advocate', 'teacher', 'social_worker']),
                'education' => $pick(['graduate', 'post_graduate', '12th']),
                'appointed_on' => now()->subMonths(mt_rand(1, 24))->toDateString(), 'consent' => true, 'consent_at' => now(),
            ]);
        };

        // National team
        foreach ($desig['national']->take(8) as $d) {
            foreach (range(1, min($d->max_count, 2)) as $_) {
                $make(['level' => 'national', 'designation_id' => $d->id]);
            }
        }
        // State teams (partially filled, so vacancies show up)
        foreach (State::whereIn('name', ['Uttar Pradesh', 'Bihar', 'Rajasthan', 'Madhya Pradesh', 'Maharashtra', 'Gujarat'])->get() as $i => $state) {
            foreach ($desig['state']->take(8 - $i) as $d) {
                $make(['level' => 'state', 'state_id' => $state->id, 'designation_id' => $d->id, 'photo_path' => null]);
            }
            foreach (District::where('state_id', $state->id)->get() as $dist) {
                foreach ($desig['district']->take(mt_rand(2, 5)) as $d) {
                    $make(['level' => 'district', 'state_id' => $state->id, 'district_id' => $dist->id, 'designation_id' => $d->id]);
                }
                foreach (range(1, mt_rand(2, 4)) as $_) {
                    $make(['type' => 'worker', 'level' => 'district', 'state_id' => $state->id, 'district_id' => $dist->id, 'skills' => $pick(['Social media', 'Booth management', 'Legal', 'Event management'])]);
                }
            }
        }
        // Someone with a birthday today, and a pending proposal from a state
        $make(['name' => 'Rajesh Kushwaha', 'level' => 'state', 'state_id' => $up->id, 'designation_id' => $desig['state']->firstWhere('title', 'Secretary')->id, 'dob' => now()->subYears(52)->toDateString()]);
        $make(['name' => 'Kavita Maurya', 'level' => 'district', 'state_id' => $up->id, 'district_id' => $lko->id, 'designation_id' => $desig['district']->firstWhere('title', 'Vice President')->id, 'status' => 'proposed']);

        // President's office
        $slots = [[10, 'meeting', 'Meeting with state presidents (VC)', 'National Office'], [12, 'media', 'Press interaction', 'Media Room'],
            [15, 'meeting', 'Delegation from Bihar', 'National Office'], [18, 'event', 'Samajik Nyay Sammelan', 'Talkatora Stadium, New Delhi']];
        foreach ($slots as [$h, $kind, $title, $loc]) {
            ScheduleItem::create(['title' => $title, 'kind' => $kind, 'start_at' => today()->setHour($h), 'end_at' => today()->setHour($h + 1), 'location' => $loc, 'status' => 'confirmed']);
        }
        ScheduleItem::create(['title' => 'Uttar Pradesh tour — Lucknow, Ayodhya', 'kind' => 'tour', 'start_at' => today()->addDays(3)->setHour(8), 'end_at' => today()->addDays(4)->setHour(20), 'location' => 'Lucknow', 'contact_person' => 'UP State President', 'status' => 'planned']);

        foreach (['Delegation from Varanasi' => 'met', 'Shri Mahesh Pal' => 'waiting', 'Students union representatives' => 'waiting'] as $n => $st) {
            Visitor::create(['name' => $n, 'mobile' => $mobile(), 'from_place' => $pick(['Varanasi', 'Patna', 'Jaipur', 'Bhopal']), 'purpose' => $pick(['Organisational matter', 'Courtesy call', 'Invitation for event']), 'visited_at' => now()->subMinutes(mt_rand(10, 200)), 'status' => $st]);
        }

        $subjects = ['Request for scholarship assistance', 'Inclusion of community in state OBC list', 'Medical help for treatment at AIIMS', 'Complaint regarding district office functioning', 'Invitation to state convention'];
        foreach ($subjects as $i => $subject) {
            $p = Petition::create(['petitioner_name' => $name(), 'mobile' => $mobile(), 'state_id' => $pick([$up->id, $raj->id]), 'subject' => $subject,
                'category' => $pick(['govt_scheme', 'health', 'organisational', 'education']), 'priority' => $pick(['normal', 'high']),
                'status' => $pick(['received', 'forwarded', 'in_progress', 'closed']), 'received_on' => today()->subDays($i * 4), 'due_date' => today()->subDays($i * 4)->addDays(15)]);
            PetitionUpdate::create(['petition_id' => $p->id, 'status' => 'received', 'note' => 'Petition registered.']);
        }

        Task::create(['title' => 'Send list of district presidents with photos', 'assigned_to' => $upAdmin->id, 'due_date' => today()->addDays(2), 'priority' => 'high', 'status' => 'open']);
        Task::create(['title' => 'Prepare speech notes for Sammelan', 'assigned_to' => $staff->id, 'due_date' => today(), 'priority' => 'urgent', 'status' => 'in_progress']);

        Contact::create(['name' => 'Shri Example MP', 'category' => 'mp', 'designation' => 'Member of Parliament', 'state_id' => $up->id, 'mobile' => $mobile(), 'dob' => now()->subYears(58)->addDay()->toDateString()]);
        Contact::create(['name' => 'Shri Example Journalist', 'category' => 'journalist', 'organisation' => 'Example News', 'mobile' => $mobile(), 'anniversary' => now()->subYears(20)->toDateString()]);

        Letter::create(['direction' => 'inward', 'ref_no' => 'UP/2026/114', 'letter_date' => today()->subDay(), 'party' => 'UP State Unit', 'subject' => 'Proposal for district office bearers', 'status' => 'pending']);

        Circular::create(['title' => 'Submit updated office-bearer lists with photos by month end', 'body' => "All state presidents are requested to update their state and district office-bearer data, including photographs, in the portal by the end of this month.\n\nThe national office will review completeness state-wise.", 'created_by' => User::where('role', 'super_admin')->value('id')]);

        // Biodata register (one person received twice, to show duplicate detection)
        $admin = User::where('role', 'super_admin')->value('id');
        $bios = [
            ['Ramesh Prajapati', 'Shiv Prajapati', $up->id, $lko->id, 'UP State President', 'state_office', 'for_post', 'received', '9810001001', 3],
            ['Sunita Maurya', 'Ram Maurya', $up->id, null, 'Shri Example MLA', 'by_hand', 'recommendation', 'under_consideration', '9810001002', 10],
            ['Mahendra Gurjar', 'Kalu Ram Gurjar', $raj->id, null, 'Rajasthan State Office', 'email', 'for_post', 'filed', '9810001003', 20],
            ['Vijay Kushwaha', 'Ramdeen Kushwaha', State::where('name', 'Bihar')->value('id'), null, 'Self', 'whatsapp', 'general', 'received', '9810001004', 1],
            ['Ramesh Prajapati', 'Shiv Prajapati', $up->id, $lko->id, 'Lucknow District President', 'district_office', 'for_post', 'received', '9810001001', 45],
        ];
        foreach ($bios as [$n, $f, $sid, $did, $from, $via, $cat, $st, $mob, $ago]) {
            $b = new Biodata(['name' => $n, 'father_name' => $f, 'state_id' => $sid, 'district_id' => $did, 'received_from' => $from,
                'received_via' => $via, 'category' => $cat, 'status' => $st, 'mobile' => $mob, 'received_on' => today()->subDays($ago),
                'gender' => $n === 'Sunita Maurya' ? 'female' : 'male', 'dob' => now()->subYears(mt_rand(30, 55))->toDateString(),
                'education' => 'graduate', 'profession' => 'social_worker',
                'background' => "Active party worker since 2012.\nFormer mandal president; organised Samajik Nyay programmes in the district."]);
            $b->created_by = $admin;
            $b->save();
        }

        // Transfer requests (demo)
        $edu = GovDepartment::where('name', 'Basic Education Department')->first();
        $hlt = GovDepartment::where('name', 'Health Department')->first();
        $agra = District::where('name', 'Agra')->first();
        foreach ([
            ['Sunita Devi', 'Assistant Teacher', 'teacher', $edu, 'Primary School, Barauli', $agra, 'Lucknow city', $lko, 'spouse', 'Husband posted in Lucknow Secretariat.', 'recommended', 30],
            ['Rakesh Kumar Pal', 'Staff Nurse', 'health', $hlt, 'CHC Etmadpur', $agra, 'District Hospital', $lko, 'parents', 'Mother (78) needs regular care.', 'received', 3],
        ] as [$name, $post, $svc, $dept, $cur, $curD, $des, $desD, $reason, $details, $status, $ago]) {
            $t = TransferRequest::create(['received_on' => today()->subDays($ago), 'received_via' => 'by_hand', 'requested_by' => $name,
                'requester_mobile' => '98100'.rand(10000, 99999), 'employee_name' => $name, 'employee_post' => $post, 'service_type' => $svc,
                'department_id' => $dept?->id, 'state_id' => $up->id, 'current_posting' => $cur, 'current_district_id' => $curD?->id,
                'desired_posting' => $des, 'desired_district_id' => $desD?->id, 'reason' => $reason, 'reason_details' => $details, 'status' => $status, 'priority' => 'normal']);
            if ($status === 'recommended') {
                $t->communications()->create(['direction' => 'outgoing', 'department_id' => $dept?->id, 'comm_date' => today()->subDays(28),
                    'letter_no' => 'TR/'.date('Y').'/'.$t->id.'/1', 'subject' => $name.', '.$post.' के स्थानांतरण के संबंध में',
                    'body' => 'नियमानुसार सहानुभूतिपूर्वक विचार करने का अनुरोध।', 'reply_due_on' => today()->subDays(7)]);
            }
        }

        // Parliament: demo Zero Hour mentions and questions
        foreach ([
            ['zero_hour', 'agriculture_farmers_welfare', 'छोटे किसानों के लिए फसल बीमा दावों के शीघ्र निपटान की मांग', 'माननीय सभापति महोदय, उत्तर प्रदेश के कई जनपदों में छोटे और सीमांत किसानों के फसल बीमा दावे महीनों से लंबित हैं। मैं सरकार से आग्रह करता हूँ कि दावों का निपटान 30 दिनों में सुनिश्चित किया जाए।', 'raised', 'किसान, फसल बीमा, PMFBY', 20],
            ['special_mention', 'railways', 'Need for a new railway halt between Gorakhpur and Deoria', 'Sir, lakhs of daily commuters travel between Gorakhpur and Deoria. A halt station at the midpoint would serve 40 villages. I urge the Ministry of Railways to sanction it.', 'answered', 'railway, Gorakhpur, halt station', 45],
            ['starred', 'social_justice_empowerment', 'OBC पोस्ट-मैट्रिक छात्रवृत्ति की राशि में वृद्धि', 'क्या सामाजिक न्याय एवं अधिकारिता मंत्री यह बताने की कृपा करेंगे कि OBC पोस्ट-मैट्रिक छात्रवृत्ति की राशि बढ़ाने का कोई प्रस्ताव विचाराधीन है?', 'answered', 'OBC, छात्रवृत्ति, scholarship', 70],
        ] as [$type, $ministry, $subject, $text, $status, $kw, $ago]) {
            ParliamentQuestion::create(['house' => 'rajya_sabha', 'q_type' => $type, 'session_name' => 'Winter Session 2026', 'raised_on' => today()->subDays($ago),
                'ministry' => $ministry, 'subject' => $subject, 'question_text' => $text, 'status' => $status, 'keywords' => $kw,
                'answer_text' => $status === 'answered' ? 'The matter is under examination by the Ministry and appropriate action will be taken.' : null,
                'answered_on' => $status === 'answered' ? today()->subDays($ago - 10) : null, 'question_no' => $type === 'starred' ? '*142' : null]);
        }

        // MPLADS demo works with correspondence
        $da = GovDepartment::where('name', 'like', 'District Magistrate%')->first();
        $red = GovDepartment::where('name', 'like', 'Rural Engineering%')->first();
        $fy = MpladsWork::fyFor();
        $works = [
            ['Construction of CC road from Rampur chauraha to primary school', 'road', 'Rampur, Block Mohanlalganj', 750000, 'sanctioned', 720000, 360000],
            ['Installation of 10 India Mark-II handpumps', 'drinking_water', 'Village Bakshi Ka Talab', 450000, 'recommended', null, null],
            ['Solar street lights in ward 12', 'electricity', 'Ward 12, Lucknow', 600000, 'proposed', null, null],
        ];
        foreach ($works as $i => [$title, $cat, $loc, $est, $status, $sanc, $rel]) {
            $w = MpladsWork::create(['financial_year' => $fy, 'title' => $title, 'category' => $cat, 'state_id' => $up->id, 'district_id' => $lko->id,
                'location' => $loc, 'requested_by' => 'Gram Pradhan / RWA', 'department_id' => $da?->id, 'estimated_cost' => $est, 'status' => $status,
                'sanctioned_amount' => $sanc, 'released_amount' => $rel]);
            if ($status === 'proposed') {
                continue;
            }
            $sent = $w->communications()->create(['direction' => 'outgoing', 'department_id' => $da?->id, 'comm_date' => today()->subDays(40 - $i * 10),
                'letter_no' => "MPL/$fy/{$w->id}/1", 'mode' => 'speed_post', 'subject' => 'MPLADS के अंतर्गत कार्य की संस्तुति: '.$title,
                'body' => 'सांसद निधि से उक्त कार्य की संस्तुति की जाती है।', 'reply_due_on' => today()->subDays(25 - $i * 10)]);
            $w->update(['recommended_on' => $sent->comm_date]);
            if ($status === 'sanctioned') {
                $w->communications()->create(['direction' => 'incoming', 'department_id' => $red?->id, 'comm_date' => today()->subDays(20),
                    'letter_no' => 'RED/'.date('Y').'/1187', 'mode' => 'letter', 'subject' => 'तकनीकी एवं वित्तीय स्वीकृति', 'in_reply_to' => $sent->id,
                    'body' => 'प्राक्कलन ₹7.20 लाख की स्वीकृति प्रदान की गई। प्रथम किस्त ₹3.60 लाख अवमुक्त।']);
                $sent->forceFill(['replied_at' => now()->subDays(20)])->save();
                $w->update(['sanctioned_on' => today()->subDays(20)]);
            }
        }

        $prog = Program::create(['name' => 'Samajik Nyay Pakhwada', 'description' => 'Fortnight of outreach programmes in every district.', 'start_date' => today()->subDays(5), 'end_date' => today()->addDays(10)]);
        foreach (District::where('state_id', $up->id)->take(4)->get() as $dist) {
            ProgramReport::forceCreate(['program_id' => $prog->id, 'state_id' => $up->id, 'district_id' => $dist->id, 'event_date' => today()->subDays(mt_rand(0, 4)),
                'venue' => $dist->name.' district office', 'attendance' => mt_rand(80, 600), 'summary' => 'Programme held successfully.', 'photos' => [], 'submitted_by' => $upAdmin->id]);
        }
    }
}
