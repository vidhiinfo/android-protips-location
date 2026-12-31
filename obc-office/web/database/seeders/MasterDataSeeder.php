<?php

namespace Database\Seeders;

use App\Models\Designation;
use App\Models\District;
use App\Models\GovDepartment;
use App\Models\Lookup;
use App\Models\State;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/** Reference data. Safe to re-run: only adds what is missing, never overwrites admin edits. */
class MasterDataSeeder extends Seeder
{
    public function run(): void
    {
        $states = [
            ['Andhra Pradesh', 'AP'], ['Arunachal Pradesh', 'AR'], ['Assam', 'AS'], ['Bihar', 'BR'], ['Chhattisgarh', 'CG'],
            ['Goa', 'GA'], ['Gujarat', 'GJ'], ['Haryana', 'HR'], ['Himachal Pradesh', 'HP'], ['Jharkhand', 'JH'],
            ['Karnataka', 'KA'], ['Kerala', 'KL'], ['Madhya Pradesh', 'MP'], ['Maharashtra', 'MH'], ['Manipur', 'MN'],
            ['Meghalaya', 'ML'], ['Mizoram', 'MZ'], ['Nagaland', 'NL'], ['Odisha', 'OD'], ['Punjab', 'PB'],
            ['Rajasthan', 'RJ'], ['Sikkim', 'SK'], ['Tamil Nadu', 'TN'], ['Telangana', 'TS'], ['Tripura', 'TR'],
            ['Uttar Pradesh', 'UP'], ['Uttarakhand', 'UK'], ['West Bengal', 'WB'],
        ];
        $uts = [
            ['Andaman and Nicobar Islands', 'AN'], ['Chandigarh', 'CH'], ['Dadra and Nagar Haveli and Daman and Diu', 'DH'],
            ['Delhi', 'DL'], ['Jammu and Kashmir', 'JK'], ['Ladakh', 'LA'], ['Lakshadweep', 'LD'], ['Puducherry', 'PY'],
        ];
        foreach ($states as [$n, $c]) {
            State::firstOrCreate(['name' => $n], ['code' => $c, 'is_ut' => false]);
        }
        foreach ($uts as [$n, $c]) {
            State::firstOrCreate(['name' => $n], ['code' => $c, 'is_ut' => true]);
        }

        // A starter set of districts; the full list is added from Masters (paste one per line) or via CSV import.
        $districts = [
            'Uttar Pradesh' => ['Agra', 'Ayodhya', 'Gorakhpur', 'Kanpur Nagar', 'Lucknow', 'Meerut', 'Prayagraj', 'Varanasi'],
            'Bihar' => ['Bhagalpur', 'Darbhanga', 'Gaya', 'Muzaffarpur', 'Patna'],
            'Rajasthan' => ['Ajmer', 'Bikaner', 'Jaipur', 'Jodhpur', 'Kota', 'Udaipur'],
            'Madhya Pradesh' => ['Bhopal', 'Gwalior', 'Indore', 'Jabalpur', 'Ujjain'],
            'Maharashtra' => ['Mumbai City', 'Nagpur', 'Nashik', 'Pune', 'Thane'],
            'Gujarat' => ['Ahmedabad', 'Rajkot', 'Surat', 'Vadodara'],
            'Delhi' => ['Central Delhi', 'New Delhi', 'North Delhi', 'South Delhi'],
        ];
        foreach ($districts as $state => $names) {
            $sid = State::where('name', $state)->value('id');
            foreach ($names as $n) {
                District::firstOrCreate(['state_id' => $sid, 'name' => $n]);
            }
        }

        // Posts per level with sanctioned seats — edit freely in Masters.
        $posts = [
            ['President', 1, 1], ['Vice President', 2, 6], ['General Secretary', 3, 3], ['Secretary', 4, 6],
            ['Treasurer', 5, 1], ['Spokesperson', 6, 2], ['Media In-charge', 7, 1], ['Social Media In-charge', 8, 1],
            ['Office Secretary', 9, 1], ['Executive Member', 20, 30],
        ];
        foreach (['national', 'state', 'district'] as $level) {
            foreach ($posts as [$title, $seniority, $max]) {
                Designation::firstOrCreate(['level' => $level, 'title' => $title], ['seniority' => $seniority, 'max_count' => $max]);
            }
        }
        foreach ([['President', 1, 1], ['General Secretary', 2, 2], ['Secretary', 3, 3], ['Member', 20, 15]] as [$title, $seniority, $max]) {
            Designation::firstOrCreate(['level' => 'mandal', 'title' => $title], ['seniority' => $seniority, 'max_count' => $max]);
        }

        // Common departments (edit in MPLADS → Departments)
        foreach ([
            ['District Magistrate / District Authority (MPLADS)', 'district_authority', 'District Magistrate'],
            ['Chief Development Officer (CDO)', 'district_authority', 'Chief Development Officer'],
            ['Public Works Department (PWD)', 'implementing_agency', 'Executive Engineer'],
            ['Rural Engineering Department (RED)', 'implementing_agency', 'Executive Engineer'],
            ['Jal Nigam', 'implementing_agency', 'Executive Engineer'],
            ['Basic Education Department', 'state_department', 'District Basic Education Officer'],
            ['Health Department', 'state_department', 'Chief Medical Officer'],
            ['Electricity Department', 'implementing_agency', 'Executive Engineer'],
            ['Nagar Nigam / Municipal Corporation', 'local_body', 'Municipal Commissioner'],
            ['Ministry of Statistics & Programme Implementation (MoSPI)', 'central_ministry', 'MPLADS Division'],
        ] as [$name, $type, $desig]) {
            GovDepartment::firstOrCreate(['name' => $name], ['dept_type' => $type, 'officer_designation' => $desig]);
        }

        // Dropdown lists. "locked" values are referenced by code; their labels can still be renamed.
        $lists = [
            'level' => [['national', 'National', true], ['state', 'State', true], ['district', 'District', true], ['mandal', 'Mandal / Block', true], ['booth', 'Booth', true]],
            'member_type' => [['bearer', 'Office Bearer', true], ['worker', 'Party Worker', true]],
            'member_status' => [['active', 'Active', true, 'green'], ['proposed', 'Proposed (awaiting approval)', true, 'amber'], ['removed', 'Removed', true, 'gray']],
            'gender' => [['male', 'Male'], ['female', 'Female'], ['other', 'Other']],
            'profession' => [['Agriculture'], ['Business'], ['Advocate'], ['Doctor'], ['Teacher'], ['Engineer'], ['Social Worker'], ['Student'], ['Government Service (Retd.)'], ['Private Service'], ['Other']],
            'education' => [['Below 10th'], ['10th'], ['12th'], ['Graduate'], ['Post Graduate'], ['Professional Degree'], ['Doctorate']],
            'petition_category' => [['organisational', 'Organisational'], ['govt_scheme', 'Government scheme'], ['police_legal', 'Police / Legal'], ['health', 'Health / Medical help'], ['education', 'Education'], ['employment', 'Employment'], ['recommendation', 'Recommendation letter'], ['other', 'Other']],
            'petition_status' => [['received', 'Received', true, 'blue'], ['forwarded', 'Forwarded', false, 'amber'], ['in_progress', 'In progress', false, 'amber'], ['closed', 'Closed', true, 'green']],
            'priority' => [['low', 'Low', false, 'gray'], ['normal', 'Normal', true, 'blue'], ['high', 'High', false, 'amber'], ['urgent', 'Urgent', false, 'red']],
            'schedule_kind' => [['meeting', 'Meeting', true], ['tour', 'Tour / Visit'], ['event', 'Event / Rally'], ['call', 'Call / VC'], ['media', 'Media / Interview'], ['personal', 'Personal']],
            'schedule_status' => [['planned', 'Planned', true, 'blue'], ['confirmed', 'Confirmed', false, 'green'], ['done', 'Done', false, 'gray'], ['cancelled', 'Cancelled', false, 'red']],
            'visitor_status' => [['waiting', 'Waiting', true, 'amber'], ['met', 'Met', false, 'green'], ['rescheduled', 'Rescheduled', false, 'blue'], ['left', 'Left without meeting', false, 'gray']],
            'task_status' => [['open', 'Open', true, 'blue'], ['in_progress', 'In progress', false, 'amber'], ['done', 'Done', true, 'green']],
            'contact_category' => [['mp', 'MP'], ['mla', 'MLA'], ['minister', 'Minister'], ['party_leader', 'Party leader'], ['official', 'Government official'], ['journalist', 'Journalist'], ['community', 'Community leader'], ['business', 'Business'], ['other', 'Other']],
            'eq_status' => [['requested', 'Request received', true, 'gray'], ['letter_sent', 'Letter sent', true, 'blue'], ['confirmed', 'Confirmed', true, 'green'], ['not_confirmed', 'Not confirmed', false, 'red'], ['cancelled', 'Cancelled', false, 'gray']],
            'rail_class' => [['1A', 'First AC (1A)'], ['2A', 'AC 2 Tier (2A)'], ['3A', 'AC 3 Tier (3A)'], ['3E', 'AC 3 Economy (3E)'], ['CC', 'AC Chair Car (CC)'], ['EC', 'Executive Chair Car (EC)'], ['SL', 'Sleeper (SL)'], ['2S', 'Second Sitting (2S)']],
            'rail_addressee' => [['crs', 'Chief Reservation Supervisor'], ['ccm_prs', 'Chief Commercial Manager (PRS)'], ['dcm', 'Divisional Commercial Manager'], ['sr_dcm', 'Senior Divisional Commercial Manager'], ['station_manager', 'Station Manager']],
            'transfer_status' => [['received', 'Received', true, 'gray'], ['recommended', 'Recommended (letter sent)', true, 'blue'], ['under_consideration', 'Under consideration', false, 'amber'], ['transferred', 'Transferred', true, 'green'], ['not_possible', 'Not possible', true, 'red'], ['withdrawn', 'Withdrawn', false, 'gray']],
            'transfer_reason' => [['medical', 'Medical grounds (self / family)'], ['spouse', 'Spouse posting (husband–wife)'], ['parents', 'Care of elderly parents'], ['disability', 'Disability'], ['hardship', 'Hardship / remote area completed'], ['mutual', 'Mutual transfer'], ['children', "Children's education"], ['administrative', 'Administrative / other']],
            'transfer_service' => [['state_govt', 'State government'], ['central_govt', 'Central government'], ['teacher', 'Teacher (basic / secondary)'], ['police', 'Police'], ['health', 'Health / medical staff'], ['railway', 'Railways'], ['bank_psu', 'Bank / PSU'], ['other', 'Other']],
            'parl_session' => [['budget_2027', 'Budget Session 2027'], ['winter_2026', 'Winter Session 2026'], ['monsoon_2026', 'Monsoon Session 2026'], ['budget_2026', 'Budget Session 2026'],
                ['winter_2025', 'Winter Session 2025'], ['monsoon_2025', 'Monsoon Session 2025'], ['budget_2025', 'Budget Session 2025']],
            'parl_house' => [['rajya_sabha', 'Rajya Sabha', true], ['lok_sabha', 'Lok Sabha', true]],
            'parl_q_type' => [['zero_hour', 'Zero Hour', true, 'amber'], ['special_mention', 'Special Mention', false, 'blue'], ['starred', 'Starred question', false, 'green'], ['unstarred', 'Unstarred question', false, 'gray'], ['calling_attention', 'Calling Attention', false, 'red'], ['short_duration', 'Short Duration Discussion', false, 'blue'], ['debate', 'Debate / speech', false, 'gray'], ['private_bill', 'Private Member Bill / Resolution', false, 'gray']],
            'parl_status' => [['draft', 'Draft', true, 'gray'], ['submitted', 'Notice submitted', false, 'blue'], ['admitted', 'Admitted / listed', false, 'blue'], ['raised', 'Raised in House', true, 'amber'], ['answered', 'Answered / replied', true, 'green'], ['not_admitted', 'Not admitted', false, 'red'], ['lapsed', 'Lapsed', false, 'gray']],
            'parl_ministry' => [['agriculture_farmers_welfare', 'Agriculture & Farmers Welfare'], ['ayush', 'AYUSH'], ['chemicals_fertilizers', 'Chemicals & Fertilizers'], ['civil_aviation', 'Civil Aviation'], ['coal', 'Coal'], ['commerce_industry', 'Commerce & Industry'], ['communications', 'Communications'], ['consumer_affairs_food_public_distribution', 'Consumer Affairs, Food & Public Distribution'], ['cooperation', 'Cooperation'], ['corporate_affairs', 'Corporate Affairs'], ['culture', 'Culture'], ['defence', 'Defence'], ['development_of_north_eastern_region', 'Development of North Eastern Region'], ['earth_sciences', 'Earth Sciences'], ['education', 'Education'], ['electronics_information_technology', 'Electronics & Information Technology'], ['environment_forest_climate_change', 'Environment, Forest & Climate Change'], ['external_affairs', 'External Affairs'], ['finance', 'Finance'], ['fisheries_animal_husbandry_dairying', 'Fisheries, Animal Husbandry & Dairying'], ['food_processing_industries', 'Food Processing Industries'], ['health_family_welfare', 'Health & Family Welfare'], ['heavy_industries', 'Heavy Industries'], ['home_affairs', 'Home Affairs'], ['housing_urban_affairs', 'Housing & Urban Affairs'], ['information_broadcasting', 'Information & Broadcasting'], ['jal_shakti', 'Jal Shakti'], ['labour_employment', 'Labour & Employment'], ['law_justice', 'Law & Justice'], ['micro_small_medium_enterprises', 'Micro, Small & Medium Enterprises'], ['mines', 'Mines'], ['minority_affairs', 'Minority Affairs'], ['new_renewable_energy', 'New & Renewable Energy'], ['panchayati_raj', 'Panchayati Raj'], ['parliamentary_affairs', 'Parliamentary Affairs'], ['personnel_public_grievances_pensions', 'Personnel, Public Grievances & Pensions'], ['petroleum_natural_gas', 'Petroleum & Natural Gas'], ['ports_shipping_waterways', 'Ports, Shipping & Waterways'], ['power', 'Power'], ['railways', 'Railways'], ['road_transport_highways', 'Road Transport & Highways'], ['rural_development', 'Rural Development'], ['science_technology', 'Science & Technology'], ['skill_development_entrepreneurship', 'Skill Development & Entrepreneurship'], ['social_justice_empowerment', 'Social Justice & Empowerment'], ['statistics_programme_implementation', 'Statistics & Programme Implementation'], ['steel', 'Steel'], ['textiles', 'Textiles'], ['tourism', 'Tourism'], ['tribal_affairs', 'Tribal Affairs'], ['women_child_development', 'Women & Child Development'], ['youth_affairs_sports', 'Youth Affairs & Sports'], ['other_multiple', 'Other / Multiple']],
            'mplads_category' => [['road', 'Road / pathway'], ['drinking_water', 'Drinking water / handpump'], ['education', 'School / education building'], ['health', 'Health facility'], ['community_hall', 'Community hall / Baraat ghar'], ['sanitation', 'Sanitation / drainage'], ['electricity', 'Street light / solar'], ['sports', 'Sports / gym'], ['other', 'Other']],
            'mplads_status' => [['proposed', 'Proposed', true, 'gray'], ['recommended', 'Recommended (letter sent)', true, 'blue'], ['under_process', 'Under process', false, 'amber'], ['sanctioned', 'Sanctioned', true, 'green'], ['work_started', 'Work started', false, 'blue'], ['completed', 'Completed', true, 'green'], ['on_hold', 'On hold', false, 'gray'], ['rejected', 'Rejected', true, 'red']],
            'comm_mode' => [['letter', 'Letter (by post)'], ['speed_post', 'Speed post / registered'], ['by_hand', 'By hand'], ['email', 'Email'], ['esakshi', 'e-SAKSHI portal'], ['fax', 'Fax'], ['phone', 'Phone call (note)']],
            'gov_dept_type' => [['district_authority', 'District Authority (DM / CDO)'], ['implementing_agency', 'Implementing agency'], ['state_department', 'State government department'], ['central_ministry', 'Central ministry'], ['local_body', 'Nagar Nigam / Panchayat'], ['other', 'Other']],
            'biodata_category' => [['for_post', 'For organisational post'], ['general', 'General / for record'], ['recommendation', 'Recommendation'], ['assistance', 'Request for assistance'], ['other', 'Other']],
            'biodata_source' => [['by_hand', 'By hand'], ['state_office', 'From state office'], ['district_office', 'From district office'], ['post', 'Post / courier'], ['email', 'Email'], ['whatsapp', 'WhatsApp']],
            'biodata_status' => [['received', 'Received', false, 'blue'], ['filed', 'Filed', false, 'gray'], ['forwarded', 'Forwarded', false, 'amber'], ['under_consideration', 'Under consideration', false, 'green']],
            'letter_status' => [['pending', 'Pending', true, 'amber'], ['replied', 'Replied', false, 'green'], ['filed', 'Filed', false, 'gray']],
        ];
        foreach ($lists as $group => $items) {
            foreach ($items as $i => $item) {
                $value = $item[0];
                $label = $item[1] ?? $item[0];
                Lookup::firstOrCreate(['group' => $group, 'value' => Str::slug($value, '_')], [
                    'label' => $label, 'locked' => $item[2] ?? false, 'color' => $item[3] ?? null, 'sort' => ($i + 1) * 10, 'active' => true,
                ]);
            }
        }

        // Full state → district → block master from the Local Government Directory (skipped in automated tests for speed).
        if (! app()->runningUnitTests()) {
            $this->call(LgdSeeder::class);
        }
    }
}
