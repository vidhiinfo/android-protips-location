<?php

namespace App\Http\Controllers;

use App\Models\Festival;
use App\Services\Export\PdfExporter;
use App\Services\Outreach\BirthdayService;
use App\Services\Outreach\FestivalService;
use App\Services\Voters\VoterService;
use Illuminate\Http\Request;

/** Reports > Festival greetings: one card per house for a festival, the cards as PDF, and a WhatsApp button per house. */
class FestivalController extends Controller
{
    public function __construct(private FestivalService $f, private VoterService $voters) {}

    private function params(Request $r): array
    {
        $list = $this->f->festivals();
        $fest = $list->firstWhere('id', (int) $r->query('festival')) ?? $list->first();
        $who = in_array($r->query('who'), FestivalService::WHO, true) ? $r->query('who') : 'all';
        $a = $this->user()->restrict($r->query('assemblyNo'));
        return [$list, $fest, $a, $r->query('wardNo') ? (int) $r->query('wardNo') : null, $r->query('boothNo') ? (int) $r->query('boothNo') : null, $who];
    }

    public function index(Request $r)
    {
        abort_unless(Festival::available(), 404);
        [$list, $fest, $a, $w, $bo, $who] = $this->params($r);
        $summary = $fest ? $this->f->summary($a, $w, $bo, $who) : [];
        $more = false;
        $houses = ($fest && ($bo || $w)) ? $this->f->houses($a, $w, $bo, $who, $more) : [];
        return view('festivals.index', ['festivals' => $list, 'fest' => $fest, 'summary' => $summary, 'houses' => $houses, 'more' => $more,
            'assemblies' => $this->voters->assemblies(), 'assemblyNo' => $a, 'wardNo' => $w, 'boothNo' => $bo, 'who' => $who,
            'wards' => \App\Models\Voter::showWard() ? $this->voters->wards($a) : [], 'wardMap' => $this->voters->boothsByWard($a), 'booths' => $a ? $this->voters->booths($a) : []]);
    }

    public function cards(Request $r, PdfExporter $pdf)
    {
        abort_unless(Festival::available(), 404);
        [, $fest, $a, $w, $bo, $who] = $this->params($r);
        if (!$fest || !($bo || $w)) return back()->with('error', t('fest.pickArea'));
        $houses = $this->f->houses($a, $w, $bo, $who);
        if (!$houses) return back()->with('error', t('fest.none'));
        $this->audit()->log('EXPORT', 'VOTER', null, 'festival cards ' . $fest->name . ': ' . count($houses) . ' houses');
        return $this->download($this->pdf($pdf, $fest, $houses), 'festival-cards-' . \Illuminate\Support\Str::slug($fest->name) . '-' . ($bo ? 'booth-' . $bo : 'ward-' . $w) . '.pdf', 'application/pdf');
    }

    private function pdf(PdfExporter $pdf, Festival $f, array $houses): string
    {
        $photo = (string) config('voters.branding.rep_photo');
        return $pdf->festivalCards($f, $houses, BirthdayService::sender(), $photo !== '' && is_file(public_path($photo)) ? public_path($photo) : null);
    }

    /** One house's card (PDF button on the list), for a voter of the login's own area; opens in the browser. */
    public function card(Request $r, PdfExporter $pdf)
    {
        abort_unless(Festival::available(), 404);
        $fest = Festival::find((int) $r->query('festival'));
        $v = \App\Models\Voter::where('id', (int) $r->query('voter'))->where(fn ($w) => $w->where('deleted', false)->orWhereNull('deleted'))->first();   // area-limited
        abort_unless($fest && $v, 404);
        $house = FestivalService::houseOf($v);
        $this->audit()->log('EXPORT', 'VOTER', $house['head']->id, 'festival card ' . $fest->name);
        return response($this->pdf($pdf, $fest, [$house]), 200, ['Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="greeting-' . \Illuminate\Support\Str::slug($fest->name) . '-' . $house['head']->booth_no . '-' . preg_replace('/[^\w-]/', '', (string) $house['head']->house_no) . '.pdf"']);
    }

    /** One house's card from the WhatsApp short link: no login, only with a valid, unexpired token; opens in the phone. */
    public function shared(string $token, PdfExporter $pdf)
    {
        $x = Festival::available() ? $this->f->fromToken($token) : null;
        abort_unless($x, 403);
        [$fest, $house] = $x;
        return response($this->pdf($pdf, $fest, [$house]), 200, ['Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="greeting.pdf"', 'Cache-Control' => 'private, no-store', 'X-Robots-Tag' => 'noindex']);
    }
}
