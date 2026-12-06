<?php

namespace App\Services\Export;

use App\Models\Voter;
use App\Services\Voters\VoterService;
use App\Support\Lang;
use App\Support\Text;
use App\Support\Validation;
use App\Support\FastValidator;
use Illuminate\Support\Facades\DB;
use OpenSpout\Reader\XLSX\Reader;

/**
 * Bulk upload from .xlsx. Headers and gender / relation values are recognised in every supported language,
 * so a file exported in Hindi or Urdu can be uploaded again. Matched on EPIC No: existing voters updated, others added.
 */
class ExcelImporter
{
    private const FIELD_BY_KEY = [
        'col.assemblyNo' => 'assembly_no', 'col.assemblyName' => 'assembly_name', 'col.boothNo' => 'booth_no', 'col.serialNo' => 'serial_no',
        'col.epicNo' => 'epic_no', 'col.name' => 'name', 'col.nameLocal' => 'name_local', 'col.relation' => 'relation_type',
        'col.relativeName' => 'relative_name', 'col.relativeNameLocal' => 'relative_name_local', 'col.gender' => 'gender', 'col.age' => 'age',
        'col.houseNo' => 'house_no', 'col.address' => 'address', 'col.addressLocal' => 'address_local', 'col.villageWard' => 'village_ward', 'col.wardNo' => 'ward_no',
        'col.district' => 'district', 'col.pincode' => 'pincode', 'col.mobile' => 'mobile', 'col.altMobile' => 'alt_mobile', 'col.email' => 'email',
        'col.boothName' => 'booth_name', 'col.category' => 'category', 'col.remarks' => 'remarks',
    ];

    /**
     * Other common column titles (compared without spaces, dots and brackets), e.g. a ward-wise list:
     * Ward | Booth | V.SNo. | VoterID | Name | Gender | Relative's Name | Age | Houseno | Address | Mobile(Original) | Mobile1 |
     * Membershipno | DOB | Marriage Anniv. | Deleted | Shift1 | Shift2 | Place of Origin | Current Place | Linked With |
     * Social Status | Political Status | Organisational Status | Beneficiary1-3 | Caste | Poling Station
     */
    /** Translated titles of the export's first / middle / last name columns (read back only to build the full names). */
    private const NAME_PART_KEYS = ['col.firstName' => '_first', 'col.middleName' => '_middle', 'col.lastName' => '_last',
        'col.relFirstName' => '_rfirst', 'col.relMiddleName' => '_rmiddle', 'col.relLastName' => '_rlast'];

    private const ALIASES = [
        'assembly' => 'assembly_no', 'assemblyno' => 'assembly_no', 'acno' => 'assembly_no', 'ac' => 'assembly_no', 'vidhansabha' => 'assembly_no',
        'ward' => 'ward', 'wardno' => 'ward_no', 'wardnumber' => 'ward_no', 'village' => 'village_ward', 'villageward' => 'village_ward',
        'booth' => 'booth_no', 'boothno' => 'booth_no', 'partno' => 'booth_no', 'part' => 'booth_no',
        'vsno' => 'serial_no', 'sno' => 'serial_no', 'slno' => 'serial_no', 'serialno' => 'serial_no', 'voterserialno' => 'serial_no',
        'voterid' => 'epic_no', 'epic' => 'epic_no', 'epicno' => 'epic_no', 'votercardno' => 'epic_no', 'idcardno' => 'epic_no',
        'name' => 'name', 'votername' => 'name', 'electorname' => 'name',
        // split names (used only to build Name / Father-Husband name when the sheet has no full-name column)
        'firstname' => '_first', 'middlename' => '_middle', 'lastname' => '_last', 'surname' => '_last',
        'fatherfirstname' => '_rfirst', 'fathermiddlename' => '_rmiddle', 'fatherlastname' => '_rlast', 'relativefirstname' => '_rfirst',
        'relativemiddlename' => '_rmiddle', 'relativelastname' => '_rlast',
        'relativesname' => 'relative_name', 'relativename' => 'relative_name', 'fathername' => 'relative_name', 'fathersname' => 'relative_name',
        'fatherhusbandname' => 'relative_name', 'guardianname' => 'relative_name',
        'gender' => 'gender', 'sex' => 'gender', 'age' => 'age', 'houseno' => 'house_no', 'house' => 'house_no', 'address' => 'address',
        'mobileoriginal' => 'mobile', 'mobile' => 'mobile', 'mobileno' => 'mobile', 'phone' => 'mobile',
        'mobile1' => 'alt_mobile', 'mobile2' => 'alt_mobile', 'altmobile' => 'alt_mobile', 'alternatemobile' => 'alt_mobile',
        'membershipno' => 'membership_no', 'membership' => 'membership_no',
        'dob' => 'dob', 'dateofbirth' => 'dob', 'birthdate' => 'dob',
        'marriageanniv' => 'anniversary', 'marriageanniversary' => 'anniversary', 'anniversary' => 'anniversary', 'annivdate' => 'anniversary',
        'deleted' => 'deleted', 'shift1' => 'shift1', 'shift2' => 'shift2',
        'placeoforigin' => 'place_of_origin', 'nativeplace' => 'place_of_origin', 'currentplace' => 'current_place',
        'linkedwith' => 'linked_with', 'socialstatus' => 'social_status', 'politicalstatus' => 'political_status',
        'organisationalstatus' => 'organisational_status', 'organizationalstatus' => 'organisational_status',
        'beneficiary1' => 'beneficiary1', 'beneficiary2' => 'beneficiary2', 'beneficiary3' => 'beneficiary3', 'beneficiary' => 'beneficiary1',
        'caste' => 'caste', 'subcaste' => 'sub_caste', 'subcast' => 'sub_caste', 'polingstation' => 'booth_name', 'pollingstation' => 'booth_name', 'boothname' => 'booth_name', 'pollingstationname' => 'booth_name',
        'category' => 'category', 'remarks' => 'remarks', 'email' => 'email', 'pincode' => 'pincode', 'district' => 'district',
    ];

    public function __construct(private VoterService $voters) {}

    private static function norm($s): string { return Text::lower((string) $s); }

    /** Header comparison: lower case, letters and digits only ("Mobile(Original)" = "mobile original"). */
    private static function headerKey($s): string { return (string) preg_replace('/[^\p{L}\p{M}\p{N}]+/u', '', Text::lower((string) $s)); }

    /** dd-mm-yyyy, dd/mm/yyyy, dd.mm.yyyy, yyyy-mm-dd, 15-Aug-1982, Excel date numbers -> yyyy-mm-dd; unknown text is returned unchanged (then rejected). */
    public static function parseDate($v): ?string
    {
        if ($v instanceof \DateTimeInterface) return $v->format('Y-m-d');
        $s = trim((string) Text::asciiDigits((string) $v));
        if ($s === '') return null;
        if (preg_match('/^\d{4,5}(\.0+)?$/', $s) && (int) $s > 366) {   // Excel serial day number
            return (new \DateTimeImmutable('1899-12-30'))->modify('+' . (int) $s . ' days')->format('Y-m-d');
        }
        foreach (['!d-m-Y', '!d/m/Y', '!d.m.Y', '!Y-m-d', '!Y/m/d', '!d-M-Y', '!d M Y', '!d-m-y', '!d/m/y', '!j-n-Y', '!j/n/Y'] as $fmt) {
            $d = \DateTimeImmutable::createFromFormat($fmt, $s);
            $errors = \DateTimeImmutable::getLastErrors();
            if ($d && (!$errors || ($errors['warning_count'] === 0 && $errors['error_count'] === 0))) return $d->format('Y-m-d');
        }
        return $s;
    }

    public function import(string $path, ?int $onlyAssembly, ?int $defaultAssembly = null): array
    {
        @set_time_limit(0);
        $inserted = 0; $updated = 0; $errors = []; $buf = [];
        $fields = array_flip(array_values(self::fieldKeys()));   // includes ward_no
        // saves 500 rows per transaction, looking up their EPIC numbers with one query
        $casteCategory = \App\Models\Caste::whereNotNull('category')->get()->mapWithKeys(fn ($c) => [mb_strtolower($c->name) => $c->category])->all();
        $save = function () use (&$buf, &$inserted, &$updated, &$errors, $onlyAssembly, $fields, $casteCategory) {
            $epic = fn ($d) => strtoupper((string) Text::asciiDigits($d['epic_no']));
            $existing = Voter::withoutGlobalScope('area')->whereIn('epic_no', array_map(fn ($b) => $epic($b[1]), $buf))->get()->keyBy('epic_no')->all();
            foreach ($buf as [$label, $data]) {
                $voter = $existing[$epic($data)] ?? new Voter();
                if ($onlyAssembly !== null && ($data['assembly_no'] !== $onlyAssembly || ($voter->exists && $voter->assembly_no !== $onlyAssembly))) {
                    $errors[] = t('import.row', $label) . ': ' . t('import.error.assembly', $onlyAssembly);
                    continue;
                }
                $isNew = !$voter->exists;
                if (($voter->exists && !\App\Support\Area::fits($voter)) || !\App\Support\Area::fits(array_intersect_key($data, $fields) + ($voter->exists ? $voter->only(['ward_no', 'booth_no', 'serial_no']) : []))) {
                    $errors[] = t('import.row', $label) . ': ' . t('area.outside');
                    continue;
                }
                $voter->fill(array_intersect_key($data, $fields));
                if ($voter->caste && !$voter->category) $voter->category = $casteCategory[mb_strtolower($voter->caste)] ?? null;   // from the Caste master
                try { $voter->save(); $isNew ? $inserted++ : $updated++; $existing[$voter->epic_no] = $voter; }
                catch (\Throwable $e) { $errors[] = t('import.row', $label) . ': ' . $e->getMessage(); }
            }
            $buf = [];
            DB::commit();
            DB::beginTransaction();
        };
        DB::beginTransaction();
        try {
            $found = $this->eachRow($path, $onlyAssembly, $defaultAssembly, function ($label, $data) use (&$buf, $save) {
                $buf[] = [$label, $data];
                if (count($buf) >= 500) $save();
            }, $errors);
            if ($buf) $save();
            DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();
            throw $e;
        }
        if (!$found) return ['inserted' => 0, 'updated' => 0, 'errors' => [t('import.error.header')]];
        return compact('inserted', 'updated', 'errors');
    }

    /** Header key => voter column, for every recognised column title. */
    private static function fieldKeys(): array
    {
        return self::FIELD_BY_KEY + array_combine(array_map(fn ($d) => 'col.' . $d[0], Voter::PROFILE), array_keys(Voter::PROFILE));
    }

    /**
     * Reads the first sheet row by row (lakhs of rows do not have to fit in memory) and calls $onRow(rowLabel, cleanData)
     * for every valid voter row. Invalid rows are added to $errors. Returns false when no header row (EPIC No + Name) was found.
     * Also used by the roll update (App\Services\Voters\RollUpdateService).
     */
    public function eachRow(string $path, ?int $onlyAssembly, ?int $defaultAssembly, callable $onRow, array &$errors): bool
    {
        $mcd = \App\Support\Level::mcd();
        $headerMap = self::ALIASES; $genders = [];
        // MCD ward site: the Ward is the key; an "AC" / "Assembly" column on a ward roll is not
        if ($mcd) foreach (['assembly', 'assemblyno', 'acno', 'ac', 'vidhansabha'] as $k) unset($headerMap[$k]); $relations = []; $yes = ['yes' => 1, 'y' => 1, '1' => 1, 'true' => 1, 'deleted' => 1, 'd' => 1, 'del' => 1];
        $keys = self::fieldKeys();
        foreach (array_keys(Lang::languages()) as $code) {
            foreach ($keys as $key => $field) $headerMap[self::headerKey(Lang::get($key, [], $code))] = $field;
            foreach (self::NAME_PART_KEYS as $key => $field) $headerMap[self::headerKey(Lang::get($key, [], $code))] = $field;
            $yes[self::norm(Lang::get('common.yes', [], $code))] = 1;
            $yes[self::norm(Lang::get('col.deleted', [], $code))] = 1;
            foreach (Voter::GENDERS as $g) $genders[self::norm(Lang::get("gender.$g", [], $code))] = $g;
            foreach (Voter::RELATIONS as $r) $relations[self::norm(Lang::get("relation.$r", [], $code))] = $r;
        }
        $reader = new Reader();
        $reader->open($path);
        $validator = null; $idx = null;
        try {
        foreach ($reader->getSheetIterator() as $sheet) {
        foreach ($sheet->getRowIterator() as $rowNo => $rowObj) {
            $row = array_map(fn ($c) => $c instanceof \DateTimeInterface ? $c->format('Y-m-d') : $c, $rowObj->toArray());
            if ($idx === null) {
                if ($rowNo > 6) break;
                $m = [];
                foreach ($row as $i => $cell) if (isset($headerMap[self::headerKey($cell)])) $m[$headerMap[self::headerKey($cell)]] ??= $i;
                if (isset($m['epic_no']) && (isset($m['name']) || isset($m['_first']))) $idx = $m;
                continue;
            }
            $r = $rowNo - 1;
            $get = fn ($f) => isset($idx[$f]) ? trim((string) ($row[$idx[$f]] ?? '')) : '';
            if ($get('epic_no') === '' && $get('name') === '' && $get('_first') === '') continue;
            $label = $r + 1;
            $data = [];
            foreach ($idx as $field => $i) $data[$field] = $get($field);
            $data['gender'] = $genders[self::norm($data['gender'] ?? '')] ?? match (strtoupper(substr($data['gender'] ?? '', 0, 1))) { 'M' => 'MALE', 'F' => 'FEMALE', 'O', 'T' => 'OTHER', default => null };
            if (isset($idx['relation_type'])) $data['relation_type'] = $relations[self::norm($data['relation_type'] ?? '')] ?? 'FATHER';   // no column: keep the voter's
            // a "Ward" column holds the ward number (e.g. 102) or a ward / locality name (e.g. "Ward 12", "Vishnu Garden")
            if (array_key_exists('ward', $data)) {
                $w = trim((string) Text::asciiDigits($data['ward']));
                if (preg_match('/^(?:ward\s*(?:no\.?)?\s*)?(\d{1,4})$/i', $w, $wm)) $data['ward_no'] ??= $wm[1];
                elseif ($w !== '') $data['village_ward'] = ($data['village_ward'] ?? '') !== '' ? $data['village_ward'] : $w;
                if (preg_match('/^ward\s*\d+$/i', $w) && ($data['village_ward'] ?? '') === '') $data['village_ward'] = $w;
                unset($data['ward']);
            }
            foreach (['age', 'assembly_no', 'booth_no', 'serial_no', 'ward_no'] as $n) {
                $v = Text::asciiDigits($data[$n] ?? '');
                $data[$n] = is_numeric($v) ? (int) $v : null;
            }
            if ($mcd) {
                // "Ward" / "Ward No" columns carry the key: the ward number is the constituency number of an MCD site
                $data['assembly_no'] ??= $data['ward_no'];
                $data['ward_no'] = null;
                if (preg_match('/^ward\s*\d+$/i', (string) ($data['village_ward'] ?? ''))) $data['village_ward'] = null;
            }
            // first / middle / last name columns: build the full names when the sheet has none (the split columns themselves are computed by the database)
            $join = fn (string $p) => trim(preg_replace('/\s+/u', ' ', implode(' ', [$data["_{$p}first"] ?? '', $data["_{$p}middle"] ?? '', $data["_{$p}last"] ?? ''])));
            if (($data['name'] ?? '') === '' && $join('') !== '') $data['name'] = $join('');
            if (($data['relative_name'] ?? '') === '' && $join('r') !== '') $data['relative_name'] = $join('r');
            foreach (['_first', '_middle', '_last', '_rfirst', '_rmiddle', '_rlast'] as $k) unset($data[$k]);
            foreach (['mobile', 'alt_mobile'] as $m) {
                $d = preg_replace('/[^0-9]/', '', (string) Text::asciiDigits($data[$m] ?? ''));
                $data[$m] = strlen($d) === 12 && str_starts_with($d, '91') ? substr($d, 2) : ($d ?: null);
            }
            // ward / booth lists usually have no assembly column: use the one chosen on the import page
            $data['assembly_no'] ??= $onlyAssembly ?? $defaultAssembly;
            foreach (array_keys(\App\Support\StatusMasters::COLUMNS) as $sf) if (isset($data[$sf])) $data[$sf] = \App\Support\StatusMasters::normalize($sf, $data[$sf]);   // Hindi name -> master name
            foreach (['dob', 'anniversary'] as $dField) if (isset($idx[$dField])) $data[$dField] = self::parseDate($row[$idx[$dField]] ?? '');
            if (isset($idx['deleted'])) $data['deleted'] = isset($yes[self::norm($data['deleted'] ?? '')]) ? 1 : 0;
            if ($data['age'] === null && !empty($data['dob']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $data['dob'])) {
                $data['age'] = (new \DateTimeImmutable($data['dob']))->diff(new \DateTimeImmutable('today'))->y ?: null;
            }
            $data = Validation::clean($data);
            $validator ??= new FastValidator(VoterService::rules(), Validation::messages());
            if ($err = $validator->firstError($data)) {
                $errors[] = t('import.row', $label) . ': ' . t('field.' . \Illuminate\Support\Str::camel($err[0])) . ' - ' . $err[1];
                continue;
            }
            $onRow($label, $data);
            if (count($errors) > 200) { $errors[] = t('import.error.tooMany'); break; }
        }
        break;   // first sheet only
        }
        } finally {
            $reader->close();
        }
        return $idx !== null;
    }
}
