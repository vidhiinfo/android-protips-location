<?php

namespace Database\Seeders;

use App\Models\Assembly;

/**
 * Fictional sample data for a ward-based (MCD) site, BRAND_LEVEL=mcd: three Delhi wards with voters, booths and an
 * MCD election with booth results, plus all 250 Delhi MCD wards (db/delhi-mcd-wards.csv) in Masters > Wards and the
 * login drop-down. On a ward site the Ward No is the key, so it goes where an assembly number goes on an assembly site.
 *
 *   php artisan db:seed --class=McdDemoSeeder
 */
class McdDemoSeeder extends DemoSeeder
{
    private const MALE = ['Ramesh:रमेश', 'Suresh:सुरेश', 'Rajesh:राजेश', 'Amit:अमित', 'Vikas:विकास', 'Sunil:सुनील', 'Anil:अनिल', 'Deepak:दीपक',
        'Manoj:मनोज', 'Rohit:रोहित', 'Sanjay:संजय', 'Harpreet:हरप्रीत', 'Gurpreet:गुरप्रीत', 'Rakesh:राकेश'];
    private const FEMALE = ['Sunita:सुनीता', 'Anita:अनीता', 'Kavita:कविता', 'Pooja:पूजा', 'Neha:नेहा', 'Priya:प्रिया', 'Rekha:रेखा', 'Seema:सीमा',
        'Geeta:गीता', 'Meena:मीना', 'Simran:सिमरन', 'Asha:आशा'];
    private const SURNAMES = ['Sharma:शर्मा', 'Verma:वर्मा', 'Saini:सैनी', 'Gupta:गुप्ता', 'Singh:सिंह', 'Arora:अरोड़ा', 'Kapoor:कपूर', 'Malhotra:मल्होत्रा',
        'Chopra:चोपड़ा', 'Jain:जैन', 'Yadav:यादव'];

    protected static function regions(): array
    {
        return [
            [90, 'Moti Nagar', 'मोती नगर', 'West Delhi', 'Delhi', self::MALE, self::FEMALE, self::SURNAMES,
                ['Moti Nagar:मोती नगर', 'Kirti Nagar:कीर्ति नगर', 'Sudarshan Park:सुदर्शन पार्क', 'Basai Darapur:बसई दारापुर'], 'गली'],
            [89, 'Karam Pura', 'करम पुरा', 'West Delhi', 'Delhi', self::MALE, self::FEMALE, self::SURNAMES,
                ['Karam Pura:करम पुरा', 'Shivaji Enclave:शिवाजी एन्क्लेव', 'Bali Nagar:बाली नगर'], 'गली'],
            [91, 'Ramesh Nagar', 'रमेश नगर', 'West Delhi', 'Delhi', self::MALE, self::FEMALE, self::SURNAMES,
                ['Ramesh Nagar:रमेश नगर', 'Raja Garden:राजा गार्डन', 'Mansarover Garden:मानसरोवर गार्डन'], 'गली'],
        ];
    }

    protected static function castes(): array
    {
        $c = ['Punjabi Khatri', 'Brahmin', 'Baniya', 'Jat', 'Saini', 'Valmiki', 'Jatav', 'Sikh', 'Gurjar', 'Kayastha'];
        return [90 => $c, 89 => $c, 91 => $c];
    }

    protected static function election(): array
    {
        return ['name' => 'MCD General Election 2022', 'type' => 'MUNICIPAL', 'election_year' => 2022, 'poll_date' => '2022-12-04'];
    }

    protected static function users(): array
    {
        // on a ward site only the super admin (admin) works on All Wards: every other login has its ward
        return [['operator', 'Data Entry Operator (Ward 89)', 'OPERATOR', 'operator@123', 89], ['viewer', 'Read-only Viewer (Ward 91)', 'VIEWER', 'viewer@123', 91],
            ['ward90', 'Ward 90 (Moti Nagar) Operator', 'OPERATOR', 'ward90@123', 90], ['agent', 'Booth Agent (Ward 91)', 'BOOTH_AGENT', 'agent@1234', 91]];
    }

    public function run(int $families = 220): void
    {
        parent::run($families);
        self::loadWards();
    }

    /** All Delhi MCD wards from db/delhi-mcd-wards.csv (Ward No, Ward Name, Ward Name (Hindi)): adds the missing ones, keeps names already set. */
    public static function loadWards(?string $csv = null): int
    {
        $csv ??= base_path('db/delhi-mcd-wards.csv');
        if (!is_file($csv) || !($fh = fopen($csv, 'r'))) return 0;
        $have = array_flip(Assembly::pluck('assembly_no')->all());
        $added = 0;
        fgetcsv($fh, null, ',', '"', '');   // header: Ward No, Ward Name, Ward Name (Hindi)
        while (($row = fgetcsv($fh, null, ',', '"', '')) !== false) {
            $no = (int) ($row[0] ?? 0);
            $name = trim((string) ($row[1] ?? ''));
            if ($no <= 0 || $name === '' || isset($have[$no])) continue;
            Assembly::create(['assembly_no' => $no, 'name' => $name, 'name_local' => trim((string) ($row[2] ?? '')) ?: null, 'state' => 'Delhi']);
            $added++;
        }
        fclose($fh);
        return $added;
    }
}
