<?php

namespace App\Http\Controllers;

use App\Models\Election;
use App\Services\Reports\DashboardService;
use App\Services\Voters\VoterService;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    private function assembly(Request $r, VoterService $v): ?int
    {
        return $this->user()->restrict($r->query('assemblyNo')) ?? array_key_first($v->assemblies());
    }

    private function election(Request $r): ?Election
    {
        return $r->query('electionId') ? Election::find($r->query('electionId')) : Election::where('current', true)->first();
    }

    private function ward(Request $r): ?int { return is_numeric($r->query('wardNo')) ? (int) $r->query('wardNo') : null; }

    public function page(Request $r, VoterService $v, DashboardService $d)
    {
        $a = $this->assembly($r, $v);
        $e = $this->election($r);
        return view('dashboard', ['showCaste' => $this->user()->can('REPORT_SENSITIVE'), 'assemblyNo' => $a, 'assemblies' => $v->assemblies(), 'elections' => Election::orderByDesc('election_year')->orderBy('name')->get(),
            'election' => $e, 'wards' => $v->wards($a), 'wardNo' => $this->ward($r),
            'data' => $a ? $this->stripSensitive($this->build($r, $a, $d)) : null]);
    }

    private function stripSensitive(array $d): array
    {
        if (!$this->user()->can('REPORT_SENSITIVE')) unset($d['caste'], $d['subCaste'], $d['casteBooth']);
        return $d;
    }

    public function data(Request $r, VoterService $v, DashboardService $d)
    {
        $a = $this->assembly($r, $v);
        $out = $a ? $this->build($r, $a, $d) : [];
        if (!$this->user()->can('REPORT_SENSITIVE')) unset($out['caste'], $out['subCaste'], $out['casteBooth']);   // caste is a sensitive report
        return response()->json($out);
    }

    /** The dashboard counts the whole assembly: kept for up to 2 minutes per assembly / election / party / ward / access area / language. */
    private function build(Request $r, int $a, DashboardService $d): array
    {
        $ttl = min(120, (int) config('voters.lookup_cache_seconds', 300));
        $e = $this->election($r); $party = $r->query('party'); $ward = $this->ward($r);
        $subOf = $this->user()->can('REPORT_SENSITIVE') ? mb_substr((string) $r->query('subCasteOf'), 0, 100) : null;
        $make = fn () => $d->build($a, $e, $party, $ward, $subOf);
        if ($ttl <= 0) return $make();
        $key = 'vis.dash.' . md5(json_encode([$a, $e?->id, $party, $ward, $subOf, \App\Support\Area::current(), $this->user()->workerId(), \App\Support\Lang::current()]));
        return \App\Support\SharedCache::remember($key, $ttl, $make);
    }
}
