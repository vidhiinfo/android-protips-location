<?php

namespace App\Http\Controllers;

use App\Services\Export\PdfExporter;
use App\Services\Outreach\LabelService;
use App\Services\Voters\VoterService;
use Illuminate\Http\Request;

/** Reports > Address labels: envelope labels (local language) on A4 sticker sheets, for voters, houses or birthdays. */
class LabelController extends Controller
{
    public function __construct(private LabelService $l, private VoterService $voters) {}

    private function params(Request $r): array
    {
        $source = in_array($r->query('source'), LabelService::SOURCES, true) ? $r->query('source') : 'houses';
        $sheet = isset(LabelService::SHEETS[(int) $r->query('sheet')]) ? (int) $r->query('sheet') : (int) config('voters.outreach.label_sheet', 14);
        if (!isset(LabelService::SHEETS[$sheet])) $sheet = 14;
        return [$source, $this->user()->restrict($r->query('assemblyNo')), $r->query('wardNo') ? (int) $r->query('wardNo') : null,
            $r->query('boothNo') ? (int) $r->query('boothNo') : null, $sheet, max(0, (int) $r->query('skip'))];
    }

    public function index(Request $r)
    {
        [$source, $a, $w, $bo, $sheet, $skip] = $this->params($r);
        $ready = $bo || $w || $source === 'birthdays';
        [$labels, $more] = $ready ? $this->l->labels($source, $a, $w, $bo) : [[], false];
        return view('labels.index', ['source' => $source, 'assemblyNo' => $a, 'wardNo' => $w, 'boothNo' => $bo, 'sheet' => $sheet, 'skip' => $skip,
            'ready' => $ready, 'labels' => array_slice($labels, 0, 12), 'count' => count($labels), 'more' => $more,
            'assemblies' => $this->voters->assemblies(), 'wards' => \App\Models\Voter::showWard() ? $this->voters->wards($a) : [],
            'wardMap' => $this->voters->boothsByWard($a), 'booths' => $a ? $this->voters->booths($a) : []]);
    }

    public function pdf(Request $r, PdfExporter $pdf)
    {
        [$source, $a, $w, $bo, $sheet, $skip] = $this->params($r);
        if (!($bo || $w || $source === 'birthdays')) return back()->with('error', t('label.pickArea'));
        [$labels] = $this->l->labels($source, $a, $w, $bo);
        if (!$labels) return back()->with('error', t('label.none'));
        $this->audit()->log('EXPORT', 'VOTER', null, 'address labels (' . $source . '): ' . count($labels));
        return $this->download($pdf->addressLabels($labels, $sheet, $skip), 'address-labels-' . $source . ($bo ? '-booth-' . $bo : ($w ? '-ward-' . $w : '')) . '.pdf', 'application/pdf');
    }
}
