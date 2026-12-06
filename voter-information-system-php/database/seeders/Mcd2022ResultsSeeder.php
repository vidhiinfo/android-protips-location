<?php

namespace Database\Seeders;

use App\Models\BoothResult;
use App\Models\Candidate;
use App\Models\Election;
use App\Models\Party;
use App\Models\SeatBoothResult;
use App\Models\SeatPoll;
use App\Models\SeatTotal;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * MCD General Election 2022, ward-wise official result for all 250 wards:
 * candidates in ballot order (English + Hindi names, party, symbol) from SEC Delhi Form 7,
 * every candidate's total and NOTA from SEC Delhi Form 18 (return of election), and, for the wards read so far,
 * the booth-wise votes from SEC Delhi Form 17 (result sheets), checked against the ward totals and the counting rounds.
 *
 *   php artisan db:seed --class=Mcd2022ResultsSeeder
 *
 * Safe to run again: the election's candidates and results for these wards are replaced. Parties are matched by short name.
 */
class Mcd2022ResultsSeeder extends Seeder
{
    public const FILE = 'database/data/mcd-2022-results.json';

    public function run(?string $file = null): void
    {
        $d = json_decode(file_get_contents($file ?? base_path(self::FILE)), true, 512, JSON_THROW_ON_ERROR);
        DB::transaction(function () use ($d) {
            $party = [];
            foreach ($d['parties'] as $p) {
                $row = Party::where('short_name', $p['short_name'])->first()
                    ?? Party::create(['name' => $p['name'], 'name_local' => $p['name_local'], 'short_name' => $p['short_name'], 'symbol' => $p['symbol'], 'color' => $p['color']]);
                $party[$p['short_name']] = $row->id;
            }
            $ed = $d['election'];
            $e = Election::where('name', $ed['name'])->where('election_year', $ed['election_year'])->first()
                ?? Election::create(['name' => $ed['name'], 'type' => $ed['type'], 'election_year' => $ed['election_year'], 'poll_date' => $ed['poll_date'], 'current' => false]);
            $source = 'SEC Delhi Form 18';
            foreach ($d['wards'] as $w) {
                $no = (int) $w['ward_no'];
                $old = Candidate::where('election_id', $e->id)->where('assembly_no', $no)->pluck('id');
                BoothResult::whereIn('candidate_id', $old)->delete();
                SeatBoothResult::whereIn('candidate_id', $old)->delete();
                SeatTotal::whereIn('candidate_id', $old)->delete();
                Candidate::whereIn('id', $old)->delete();
                $ids = [];
                foreach ($w['candidates'] as $c) {
                    $cand = Candidate::create(['election_id' => $e->id, 'assembly_no' => $no, 'name' => $c['name'], 'name_local' => $c['name_local'],
                        'party_id' => $party[$c['party']] ?? null, 'ballot_no' => $c['ballot_no']]);
                    SeatTotal::create(['election_id' => $e->id, 'assembly_no' => $no, 'candidate_id' => $cand->id, 'votes' => $c['votes']]);
                    $ids[] = $cand->id;
                }
                foreach ($w['booths'] ?? [] as $seq => $b) {
                    foreach ($b['votes'] as $i => $v) {
                        SeatBoothResult::create(['election_id' => $e->id, 'assembly_no' => $no, 'seq' => $seq + 1, 'booth_label' => $b['booth'], 'kind' => $b['kind'],
                            'note' => $b['note'], 'candidate_id' => $ids[$i], 'votes' => $v]);
                    }
                }
                SeatPoll::updateOrCreate(['election_id' => $e->id, 'assembly_no' => $no],
                    ['valid_votes' => $w['valid'], 'rejected_votes' => $w['rejected'], 'tendered_votes' => $w['tendered'],
                        'source' => $source, 'note' => $w['note'] ? mb_substr($w['note'], 0, 255) : null]);
            }
        });
    }
}
