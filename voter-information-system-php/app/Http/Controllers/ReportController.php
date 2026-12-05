<?php

namespace App\Http\Controllers;

use App\Models\Election;
use App\Models\Party;
use App\Services\Export\ExcelExporter;
use App\Services\Export\PdfExporter;
use App\Services\Reports\ReportService;
use App\Services\Voters\VoterService;
use Illuminate\Http\Request;

class ReportController extends Controller
{
    public function __construct(private ReportService $reports) {}

    private function check(string $id): void
    {
        abort_unless(in_array($id, ReportService::all(), true), 404);
        abort_if(in_array($id, ReportService::ADMIN_ONLY, true) && !$this->user()->can('REPORT_SENSITIVE'), 403);
    }

    private function build(Request $r, string $id)
    {
        $e = $r->query('electionId') ? Election::find($r->query('electionId')) : Election::where('current', true)->first();
        $this->reports->ward = is_numeric($r->query('wardNo')) ? (int) $r->query('wardNo') : null;
        $this->reports->ageMin = is_numeric($r->query('ageMin')) ? (int) $r->query('ageMin') : null;
        $this->reports->ageMax = is_numeric($r->query('ageMax')) ? (int) $r->query('ageMax') : null;
        return $this->reports->build($id, $this->user()->restrict($r->query('assemblyNo')), $this->booth($r),
            $e, $r->query('scope'), $r->query('party'));
    }

    /** Booth filter, dropped when it is not in the chosen ward. */
    private function booth(Request $r): ?int
    {
        $b = $r->query('boothNo') ? (int) $r->query('boothNo') : null;
        $w = is_numeric($r->query('wardNo')) ? (int) $r->query('wardNo') : null;
        if ($b && $w !== null && !in_array($b, app(VoterService::class)->boothsByWard($this->user()->restrict($r->query('assemblyNo')))[$w] ?? [])) return null;
        return $b;
    }

    public function index() { return view('reports.index', ['sections' => ReportService::SECTIONS, 'adminOnly' => ReportService::ADMIN_ONLY]); }

    public function view(Request $r, string $id, VoterService $voters)
    {
        $this->check($id);
        $a = $this->user()->restrict($r->query('assemblyNo'));
        $data = ['reportId' => $id, 'report' => $this->build($r, $id), 'assemblyNo' => $a, 'boothNo' => $this->booth($r),
            'wardNo' => $r->query('wardNo'), 'wards' => $voters->wards($a), 'wardMap' => $voters->boothsByWard($a),
            'electionId' => $r->query('electionId'), 'scope' => $r->query('scope'), 'party' => $r->query('party'),
            'assemblies' => $voters->assemblies(), 'booths' => $voters->booths($a), 'parties' => Party::orderBy('name')->get(),
            'elections' => Election::orderByDesc('election_year')->get(), 'autoprint' => $r->has('print')];
        return view($r->has('print') ? 'reports.print' : 'reports.view', $data);
    }

    /**
     * Greeting letters for first-time voters (text and heading in Admin > Settings), printed on the MLA letterhead when one
     * is uploaded: all voters of the filtered list in one PDF, at most the PDF row limit.
     */
    public function firstVoterGreetings(Request $r, PdfExporter $p)
    {
        $this->check('first-time-voters');
        $this->build($r, 'first-time-voters');   // sets ward and age range
        [$min, $max] = $this->reports->ageRange('first-time-voters');
        $a = $this->user()->restrict($r->query('assemblyNo')); $b = $this->booth($r); $w = $this->reports->ward;
        $limit = \App\Services\Voters\VoterService::maxPdfRows();
        $voters = \App\Models\Voter::query()->where(fn ($q) => $q->where('deleted', false)->orWhereNull('deleted'))
            ->when($a, fn ($q) => $q->where('assembly_no', $a))->when($w !== null, fn ($q) => $q->where('ward_no', $w))->when($b, fn ($q) => $q->where('booth_no', $b))
            ->whereBetween('age', [$min, $max])->orderBy('assembly_no')->orderBy('booth_no')->orderBy('serial_no')->limit($limit + 1)->get();
        if ($voters->isEmpty()) return back()->with('error', t('common.noRecords'));
        if ($voters->count() > $limit) return back()->with('error', 'export.pdf.tooMany');
        $this->audit()->log('EXPORT', 'VOTER', null, 'first-time voter greetings: ' . $voters->count());
        return $this->download($this->greetingPdf($p, $voters->all()), 'first-time-voter-greetings-' . date('Y-m-d') . '.pdf', 'application/pdf');
    }

    /** One first-time voter's greeting letter (PDF button on the list), for a voter of the login's own area. */
    public function firstVoterGreeting(int $voter, PdfExporter $p)
    {
        $this->check('first-time-voters');
        $v = \App\Models\Voter::where('id', $voter)->where(fn ($q) => $q->where('deleted', false)->orWhereNull('deleted'))->first();   // area-limited
        abort_unless($v, 404);
        $this->audit()->log('EXPORT', 'VOTER', $v->id, 'first-time voter greeting');
        return response($this->greetingPdf($p, [$v]), 200, ['Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="greeting-' . $v->booth_no . '-' . $v->serial_no . '.pdf"']);
    }

    /** A first-time voter's greeting letter from the WhatsApp short link: no login, valid unexpired token only; opens in the phone. */
    public function firstVoterShared(string $token, PdfExporter $p)
    {
        $id = \App\Services\Outreach\FirstVoterService::fromToken($token);
        $v = $id ? \App\Models\Voter::where('id', $id)->where(fn ($q) => $q->where('deleted', false)->orWhereNull('deleted'))->first() : null;
        abort_unless($v, 403);
        return response($this->greetingPdf($p, [$v]), 200, ['Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="greeting.pdf"', 'Cache-Control' => 'private, no-store', 'X-Robots-Tag' => 'noindex']);
    }

    private function greetingPdf(PdfExporter $p, array $voters): string
    {
        $photo = (string) config('voters.branding.rep_photo');
        $rows = array_map(fn ($v) => ['voter' => $v, 'day' => '', 'age' => (int) $v->age], $voters);
        return $p->birthdayLetters($rows, (string) config('voters.outreach.first_voter_letter'), \App\Services\Outreach\BirthdayService::sender(),
            $photo !== '' && is_file(public_path($photo)) ? public_path($photo) : null, BirthdayController::letterhead(), (string) config('voters.outreach.first_voter_heading'));
    }

    public function export(Request $r, string $id, string $format, ExcelExporter $x, PdfExporter $p)
    {
        $this->check($id);
        $rep = $this->build($r, $id);
        $file = $id . '-' . date('Y-m-d');
        if ($format === 'pdf' && count($rep->rows) > \App\Services\Voters\VoterService::maxPdfRows()) {
            return redirect('/reports/' . $id . '?' . http_build_query($r->except('lang')))->with('error', 'export.pdf.tooMany');
        }
        return $format === 'pdf' ? $this->download($p->report($rep), "$file.pdf", 'application/pdf')
            : $this->download($x->report($rep), "$file.xlsx", self::XLSX);
    }
}
