<?php

namespace Database\Seeders;

use App\Models\Block;
use App\Models\District;
use App\Models\State;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Loads all states, districts and blocks from the Local Government Directory snapshot
 * (database/data/lgd-*.json). Safe to run again: existing records are matched by LGD code or name,
 * so their ids — and every member / biodata / work linked to them — stay the same. Nothing is deleted.
 * Afterwards, old free-text "Mandal / Block" values are linked to the matching block.
 */
class LgdSeeder extends Seeder
{
    /** Older names used in this app → official LGD names. */
    private const DISTRICT_ALIASES = [
        'centraldelhi' => 'central', 'northdelhi' => 'north', 'southdelhi' => 'south', 'eastdelhi' => 'east', 'westdelhi' => 'west',
        'mumbaicity' => 'mumbai', 'allahabad' => 'prayagraj', 'faizabad' => 'ayodhya', 'gurgaon' => 'gurugram', 'aurangabad(mh)' => 'chhatrapatisambhajinagar',
        'ahmednagar' => 'ahilyanagar', 'osmanabad' => 'dharashiv',
    ];

    public static function norm(?string $s): string
    {
        $s = mb_strtolower(trim((string) $s));
        $s = preg_replace('/^the\s+/', '', $s);
        $s = str_replace('&', 'and', $s);

        return preg_replace('/[^\p{L}\p{N}]/u', '', $s);
    }

    public function run(): void
    {
        if (! Schema::hasTable('blocks')) {
            return;
        }
        $file = collect(glob(database_path('data/lgd-*.json')))->sort()->last();
        if (! $file) {
            return;
        }
        $data = json_decode(file_get_contents($file), true)['states'];
        $created = ['states' => 0, 'districts' => 0, 'blocks' => 0];

        DB::transaction(function () use ($data, &$created) {
            $states = State::all();
            foreach ($data as [$sCode, $sName, $districts]) {
                $state = $states->firstWhere('lgd_code', $sCode) ?? $states->first(fn ($s) => self::norm($s->name) === self::norm($sName));
                if (! $state) {
                    $state = State::create(['name' => preg_replace('/\bAnd\b/', 'and', $sName), 'is_ut' => false]);
                    $created['states']++;
                }
                if ($state->lgd_code != $sCode) {
                    $state->forceFill(['lgd_code' => $sCode])->save();
                }

                $existing = District::where('state_id', $state->id)->get();
                foreach ($districts as [$dCode, $dName, $blocks]) {
                    $target = self::norm($dName);
                    $district = $existing->firstWhere('lgd_code', $dCode)
                        ?? $existing->first(fn ($d) => ! $d->lgd_code && self::norm($d->name) === $target)
                        ?? $existing->first(fn ($d) => ! $d->lgd_code && (self::DISTRICT_ALIASES[self::norm($d->name)] ?? null) === $target);
                    if (! $district) {
                        $district = District::create(['state_id' => $state->id, 'name' => $dName]);
                        $existing->push($district);
                        $created['districts']++;
                    }
                    if ($district->lgd_code != $dCode) {
                        // Matched through an old alias → take the official name (same id, links unchanged)
                        $rename = self::norm($district->name) !== $target && ! $existing->contains(fn ($d) => $d->id !== $district->id && self::norm($d->name) === $target);
                        $district->forceFill(['lgd_code' => $dCode] + ($rename ? ['name' => $dName] : []))->save();
                    }

                    $have = Block::where('district_id', $district->id)->get(['id', 'name', 'lgd_code']);
                    $codes = $have->pluck('lgd_code')->filter()->flip();
                    $names = $have->mapWithKeys(fn ($b) => [self::norm($b->name) => $b]);
                    $insert = [];
                    foreach ($blocks as [$bCode, $bName]) {
                        if (isset($codes[$bCode])) {
                            continue;
                        }
                        if ($b = $names[self::norm($bName)] ?? null) {
                            if (! $b->lgd_code) {
                                $b->forceFill(['lgd_code' => $bCode])->save();
                            }

                            continue;
                        }
                        $insert[self::norm($bName)] = ['district_id' => $district->id, 'name' => $bName, 'lgd_code' => $bCode];
                    }
                    foreach (array_chunk(array_values($insert), 200) as $chunk) {
                        Block::insert($chunk);
                    }
                    $created['blocks'] += count($insert);
                }
            }
        });

        $linked = self::linkFreeText();
        $this->command?->info(sprintf('LGD: %d states, %d districts, %d blocks added; %d old mandal entries linked to blocks.',
            $created['states'], $created['districts'], $created['blocks'], $linked));
    }

    /** Link old free-text mandal values to the block of the same name in the record's district. */
    public static function linkFreeText(): int
    {
        $linked = 0;
        foreach (['members', 'biodata'] as $table) {
            $pairs = DB::table($table)->whereNull('block_id')->whereNotNull('mandal')->where('mandal', '!=', '')->whereNotNull('district_id')
                ->select('district_id', 'mandal')->distinct()->get();
            foreach ($pairs->groupBy('district_id') as $districtId => $rows) {
                $blocks = Block::where('district_id', $districtId)->get(['id', 'name'])->mapWithKeys(fn ($b) => [self::norm($b->name) => $b->id]);
                foreach ($rows as $r) {
                    $n = self::norm(preg_replace('/\b(block|mandal|ब्लॉक|मंडल)\b/iu', '', $r->mandal));
                    if ($id = $blocks[$n] ?? null) {
                        $linked += DB::table($table)->where('district_id', $districtId)->where('mandal', $r->mandal)->whereNull('block_id')->update(['block_id' => $id]);
                    }
                }
            }
        }

        return $linked;
    }
}
