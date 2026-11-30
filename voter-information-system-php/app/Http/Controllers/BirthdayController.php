<?php

namespace App\Http\Controllers;

use App\Services\Export\PdfExporter;
use App\Services\Outreach\BirthdayService;
use App\Services\Voters\VoterService;
use Illuminate\Http\Request;

/** Reports > Birthdays: voters with a birthday in a period, and a Hindi wish letter for each one (PDF). */
class BirthdayController extends Controller
{
    public function __construct(private BirthdayService $b, private VoterService $voters) {}

    private function params(Request $r): array
    {
        $period = in_array($r->query('period'), BirthdayService::PERIODS, true) ? $r->query('period') : 'ahead';
        $date = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $r->query('date')) ? $r->query('date') : null;
        $month = (int) $r->query('month') ?: null;
        if ($month !== null && ($month < 1 || $month > 12)) $month = null;
        $a = $this->user()->restrict($r->query('assemblyNo'));
        return [$a, $r->query('wardNo') ? (int) $r->query('wardNo') : null, $r->query('boothNo') ? (int) $r->query('boothNo') : null, $period, $date, $month];
    }

    public function index(Request $r)
    {
        [$a, $w, $bo, $period, $date, $month] = $p = $this->params($r);
        [, $label] = $this->b->days($period, $date, $month);
        return view('birthdays.index', ['rows' => $this->b->voters(...$p), 'label' => $label, 'assemblies' => $this->voters->assemblies(),
            'assemblyNo' => $a, 'wardNo' => $w, 'boothNo' => $bo, 'period' => $period, 'date' => $date, 'month' => $month,
            'wards' => \App\Models\Voter::showWard() ? $this->voters->wards($a) : [], 'wardMap' => $this->voters->boothsByWard($a), 'booths' => $a ? $this->voters->booths($a) : []]);
    }

    public function letters(Request $r, PdfExporter $pdf)
    {
        $rows = $this->b->voters(...$this->params($r));
        if (!$rows) return back()->with('error', t('bday.none'));
        $this->audit()->log('EXPORT', 'VOTER', null, 'birthday letters: ' . count($rows));
        $photo = (string) config('voters.branding.rep_photo');
        $data = $pdf->birthdayLetters($rows, (string) config('voters.outreach.birthday_letter'), (string) (config('voters.outreach.birthday_from') ?: (config('voters.branding.organisation') ?: t('app.name'))),
            $photo !== '' && is_file(public_path($photo)) ? public_path($photo) : null);
        return $this->download($data, 'birthday-letters-' . date('Y-m-d') . '.pdf', 'application/pdf');
    }
}
