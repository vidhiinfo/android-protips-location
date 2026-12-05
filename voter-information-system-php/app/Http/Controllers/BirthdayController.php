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
        $period = in_array($r->query('period'), BirthdayService::PERIODS, true) ? $r->query('period') : 'week';   // default: today and the next 6 days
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

    /** The birthdays window was closed (×): not shown again until the next login. */
    public function closePopup()
    {
        session(['bday_popup' => 'closed']);
        return response()->json(['ok' => true]);
    }

    public function letters(Request $r, PdfExporter $pdf)
    {
        $rows = $this->b->voters(...$this->params($r));
        if (!$rows) return back()->with('error', t('bday.none'));
        $this->audit()->log('EXPORT', 'VOTER', null, 'birthday letters: ' . count($rows));
        return $this->download($this->pdf($pdf, $rows), 'birthday-letters-' . date('Y-m-d') . '.pdf', 'application/pdf');
    }

    private function pdf(PdfExporter $pdf, array $rows): string
    {
        $photo = (string) config('voters.branding.rep_photo');
        return $pdf->birthdayLetters($rows, (string) config('voters.outreach.birthday_letter'), BirthdayService::sender(),
            $photo !== '' && is_file(public_path($photo)) ? public_path($photo) : null, self::letterhead());
    }

    /** The letterhead uploaded in Admin > Settings (kept in the database), or null. */
    public static function letterhead(): ?array
    {
        $i = \App\Support\AppFiles::info('birthday_letterhead');
        $p = $i ? \App\Support\AppFiles::path('birthday_letterhead') : null;
        return $p ? ['path' => $p, 'mime' => $i->mime, 'top' => (int) config('voters.outreach.letterhead_top_mm', 45), 'bottom' => (int) config('voters.outreach.letterhead_bottom_mm', 28)] : null;
    }

    /** One voter's wish letter (PDF button on the list), for a voter of the login's own area; opens in the browser. */
    public function one(int $voter, PdfExporter $pdf)
    {
        $v = \App\Models\Voter::where('id', $voter)->where(fn ($q) => $q->where('deleted', false)->orWhereNull('deleted'))->whereNotNull('dob')->first();   // area-limited
        abort_unless($v, 404);
        $this->audit()->log('EXPORT', 'VOTER', $v->id, 'birthday letter');
        return response($this->pdf($pdf, [BirthdayService::row($v)]), 200, ['Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="birthday-letter-' . $v->booth_no . '-' . $v->serial_no . '.pdf"']);
    }

    /** One voter's letter from the WhatsApp short link: no login, only with a valid, unexpired token; opens in the phone. */
    public function shared(string $token, PdfExporter $pdf)
    {
        $voter = BirthdayService::fromToken($token);
        abort_unless($voter, 403);
        $v = \App\Models\Voter::where('id', $voter)->where(fn ($q) => $q->where('deleted', false)->orWhereNull('deleted'))->whereNotNull('dob')->first();
        abort_unless($v, 404);
        return response($this->pdf($pdf, [BirthdayService::row($v)]), 200, ['Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="birthday-letter.pdf"', 'Cache-Control' => 'private, no-store', 'X-Robots-Tag' => 'noindex']);
    }
}
