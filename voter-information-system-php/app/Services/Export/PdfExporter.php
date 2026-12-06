<?php

namespace App\Services\Export;

use App\Services\Reports\Report;
use App\Support\Lang;
use Mpdf\Mpdf;

/**
 * PDF export with mPDF. autoScriptToLang + autoLangToFont pick a font per script (FreeSans/FreeSerif for Devanagari,
 * Bengali, Gurmukhi, Gujarati, Tamil; Pothana for Telugu; XB Riyaz / Lateef for Urdu) and shape conjuncts and joined letters.
 */
class PdfExporter
{
    private function mpdf(bool $landscape): Mpdf
    {
        // big lists: ask for more memory / time where the host allows it (ignored otherwise)
        if ((int) ini_get('memory_limit') > 0 && (int) ini_get('memory_limit') < 512) @ini_set('memory_limit', '512M');
        @set_time_limit(300);
        $tmp = storage_path('app/mpdf');
        if (!is_dir($tmp)) @mkdir($tmp, 0775, true);
        $m = new Mpdf([
            'mode' => 'utf-8', 'format' => $landscape ? 'A4-L' : 'A4', 'margin_left' => 8, 'margin_right' => 8, 'margin_top' => 10, 'margin_bottom' => 12,
            'autoScriptToLang' => true, 'autoLangToFont' => true, 'baseScript' => 1, 'autoArabic' => true,
            'default_font' => 'freesans', 'tempDir' => $tmp, 'packTableData' => true, 'directionality' => Lang::rtl() ? 'rtl' : 'ltr',
        ]);
        $m->setFooter('{PAGENO}');
        return $m;
    }

    private static function e($s): string { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); }

    private function table(array $headers, array $rows, ?array $totals, array $widths = [], bool $continued = false): string
    {
        $h = '<table class="t' . ($continued ? ' c' : '') . '" repeat_header="1"><thead><tr>';
        $num = array_flip(Report::numberColumns($rows));
        foreach ($headers as $i => $x) $h .= '<th' . (isset($widths[$i]) ? ' width="' . $widths[$i] . '%"' : '') . (isset($num[$i]) ? ' style="text-align:right"' : '') . '>' . self::e($x) . '</th>';
        $h .= '</tr></thead><tbody>';
        foreach ($rows as $n => $row) {
            $h .= '<tr' . ($n % 2 ? ' class="z"' : '') . '>';
            foreach ($row as $v) $h .= '<td' . (Report::isNumber($v) ? ' class="n"' : '') . '>' . self::e(Report::fmt($v)) . '</td>';
            $h .= '</tr>';
        }
        if ($totals) {
            $h .= '<tr class="tot">';
            foreach ($totals as $v) $h .= '<td' . (Report::isNumber($v) ? ' class="n"' : '') . '>' . self::e(Report::fmt($v)) . '</td>';
            $h .= '</tr>';
        }
        return $h . '</tbody></table>';
    }

    private const CSS = '
        body { font-family: freesans; font-size: 7.5pt; }
        h1 { font-size: 13pt; text-align: center; margin: 0 0 1mm; }
        .meta { text-align: center; color: #555; font-size: 7.5pt; margin-bottom: 3mm; }
        table.t { border-collapse: collapse; width: 100%; }
        .t th { background: #214073; color: #fff; font-weight: bold; padding: 1.5mm; border: 0.2mm solid #214073; text-align: left; }
        .t td { padding: 1.2mm; border: 0.2mm solid #c8cdd7; }
        .t tr.z td { background: #f2f5fa; }
        .t td.n { text-align: right; }
        .t tr.tot td { font-weight: bold; background: #e1e6f0; }
        table.c { margin-top: 0; }';

    public function voters(iterable $voters, string $title, string $filterSummary): string
    {
        $cols = Columns::pdf();
        $headers = array_merge(['#'], array_map(fn ($c) => t($c[0]), $cols));
        $sum = array_sum(array_column($cols, 2)) + 3;
        $widths = array_merge([round(300 / $sum, 1)], array_map(fn ($c) => round(100 * $c[2] / $sum, 1), $cols));
        $rows = [];
        $n = 1;
        foreach ($voters as $v) {
            $row = [$n++];
            foreach ($cols as $c) { $val = $c[1]($v); $row[] = $val === null ? '' : (is_int($val) ? $val : (string) $val); }
            $rows[] = $row;
        }
        $meta = t('pdf.generated') . ' ' . now()->format('d-m-Y H:i') . '   |   ' . t('pdf.records') . ': ' . count($rows)
            . ($filterSummary !== '' ? '   |   ' . t('pdf.filters') . ': ' . $filterSummary : '');
        $m = $this->mpdf(true);
        $this->write($m, '<h1>' . self::e($title) . '</h1><div class="meta">' . self::e($meta) . '</div>', $headers, $rows, null, $widths);
        return $m->Output('', 'S');
    }

    public function report(Report $r): string
    {
        $meta = ($r->subtitle !== '' ? $r->subtitle . '   |   ' : '') . t('pdf.generated') . ' ' . now()->format('d-m-Y H:i');
        $m = $this->mpdf(count($r->headers) > 7);
        $this->write($m, '<h1>' . self::e($r->title) . '</h1><div class="meta">' . self::e($meta) . '</div>', $r->headers, $r->rows, $r->totals);
        return $m->Output('', 'S');
    }

    /** mPDF lays out a whole table in memory: write big lists as consecutive 150-row tables (same columns, header repeated on each page). */
    private function write(Mpdf $m, string $top, array $headers, array $rows, ?array $totals, array $widths = []): void
    {
        $m->WriteHTML(self::CSS, \Mpdf\HTMLParserMode::HEADER_CSS);
        $m->WriteHTML($top);
        $chunks = array_chunk($rows, 150, true) ?: [[]];
        foreach ($chunks as $i => $chunk) {
            $m->WriteHTML($this->table($headers, $chunk, $i === count($chunks) - 1 ? $totals : null, $widths, $i > 0));
        }
    }

    /**
     * Voter slips: 8 per A4 page (2 x 4), cut along the dashed lines. Plain slips with no party name or symbol,
     * as the Election Commission allows for unofficial identity slips. Labels in the current language, with Hindi alongside.
     */
    public function slips(iterable $voters, ?\App\Models\Election $e): string
    {
        $m = $this->mpdf(false);
        $m->SetMargins(6, 6, 6); $m->setFooter('');
        $m->WriteHTML('.slip { border: 1px dashed #777; padding: 2.2mm 3mm; height: 62mm; vertical-align: top; width: 50%; font-size: 8.6pt; }
            .slip h3 { font-size: 10pt; margin: 0 0 1mm 0; border-bottom: 1px solid #999; padding-bottom: .8mm; }
            .slip .big { font-size: 11pt; font-weight: bold; } .slip .lbl { color: #555; } .slip .sn { font-size: 15pt; font-weight: bold; }
            .slip .ps { font-size: 8pt; } .slip .note { font-size: 7.4pt; color: #444; margin-top: 1mm; }
            table.slips { border-collapse: separate; border-spacing: 2mm; width: 100%; }', \Mpdf\HTMLParserMode::HEADER_CSS);
        $hi = \App\Support\Lang::current() !== 'hi';
        $L = fn ($k) => self::e(t($k)) . ($hi && ($h = \App\Support\Lang::get($k, [], 'hi')) !== t($k) ? ' / ' . self::e($h) : '');
        $booths = [];
        foreach (\App\Models\Booth::all() as $b) $booths[$b->assembly_no . '/' . $b->booth_no] = $b;
        $date = $e?->poll_date ? \Illuminate\Support\Carbon::parse($e->poll_date)->format('d-m-Y') : '';
        $note = (string) config('voters.slip_note');
        $scan = (bool) config('voters.tools.scan');
        $cells = [];
        foreach ($voters as $v) {
            $b = $booths[$v->assembly_no . '/' . $v->booth_no] ?? null;
            $ps = trim(($b?->name ?: $v->booth_name) . ($b?->location ? ', ' . $b->location : ''));
            $cells[] = '<td class="slip"><h3>' . $L('slip.heading') . '</h3>' . ($e ? '<div class="lbl ps">' . self::e($e->name) . ($date ? ' · ' . $date : '') . '</div>' : '')
                . '<table width="100%"><tr><td style="vertical-align:top">'
                . '<div class="big">' . self::e($v->name) . ($v->name_local ? ' <span style="font-weight:normal">(' . self::e($v->name_local) . ')</span>' : '') . '</div>'
                . '<div>' . self::e($v->relationDisplay()) . '</div>'
                . '<div><span class="lbl">' . $L('col.epicNo') . ':</span> <b>' . self::e($v->epic_no) . '</b> &nbsp; ' . self::e($v->genderLabel()) . ($v->age ? ', ' . (int) $v->age : '') . '</div>'
                . '<div><span class="lbl">' . $L('col.houseNo') . ':</span> ' . self::e($v->house_no) . '</div>'
                // Admin > Settings > Smart tools > scan: the EPIC as a barcode, so poll-day agents can scan the slip
                . ($scan && $v->epic_no && preg_match('/^[A-Za-z0-9\/]{6,20}$/', $v->epic_no) ? '<div style="margin-top:.6mm"><barcode code="' . self::e(strtoupper($v->epic_no)) . '" type="C128B" size="0.9" height="0.8" /></div>' : '')
                . '</td><td style="vertical-align:top;text-align:center;width:24mm;border-left:1px solid #ccc">'
                . '<div class="lbl">' . $L('slip.part') . '</div><div class="sn">' . (int) $v->booth_no . '</div>'
                . '<div class="lbl">' . $L('slip.serial') . '</div><div class="sn">' . (int) $v->serial_no . '</div></td></tr></table>'
                . '<div class="ps"><span class="lbl">' . $L('slip.station') . ':</span> <b>' . self::e($ps) . '</b></div>'
                . '<div class="ps"><span class="lbl">' . $L('col.assemblyNo') . ':</span> ' . (int) $v->assembly_no . ' ' . self::e($v->assembly_name) . '</div>'
                . ($note !== '' ? '<div class="note">' . self::e($note) . '</div>' : '') . '</td>';
        }
        if (!$cells) $cells[] = '<td class="slip">' . self::e(t('list.empty')) . '</td>';
        foreach (array_chunk($cells, 8) as $i => $page) {
            if ($i > 0) $m->AddPage();
            $rows = array_map(fn ($pair) => '<tr>' . implode('', $pair) . (count($pair) < 2 ? '<td></td>' : '') . '</tr>', array_chunk($page, 2));
            $m->WriteHTML('<table class="slips">' . implode('', $rows) . '</table>');
        }
        return $m->Output('', 'S');
    }

    /**
     * Birthday wish letters, one A4 page per voter: greeting in Hindi, the letter text from Admin > Settings with the
     * voter's details filled in, the sender line and photo, and the voter's name and postal address (from the voter list)
     * at the foot of the page for delivery.
     * With a letterhead (PDF or image from Admin > Settings: ['path', 'mime', 'top', 'bottom'] in mm) each letter is printed
     * on it, between its header and footer, without the frame and photo.
     */
    public function birthdayLetters(array $rows, string $text, string $from, ?string $photo, ?array $letterhead = null, ?string $heading = null): string
    {
        $m = $this->mpdf(false);
        $m->SetMargins(16, 16, 16); $m->setFooter('');
        $lh = $letterhead && is_file((string) $letterhead['path']);
        if ($lh) {
            $top = max(0, (int) $letterhead['top']); $bottom = max(0, (int) $letterhead['bottom']);
            $page = '@page { margin: ' . $top . 'mm 20mm ' . $bottom . 'mm 20mm; }';
            if ($letterhead['mime'] === 'application/pdf') $m->SetDocTemplate($letterhead['path'], true);   // every page on the letterhead
            else $page = '@page { margin: ' . $top . 'mm 20mm ' . $bottom . 'mm 20mm; background-image: url("' . $letterhead['path'] . '"); background-image-resize: 6; }';
            $m->WriteHTML($page, \Mpdf\HTMLParserMode::HEADER_CSS);
            $photo = null;
        }
        $m->WriteHTML('body { font-family: freesans; font-size: 12.5pt; color: #222; }
            ' . ($lh ? '.frame { padding: 0; }' : '.frame { border: 1.2mm double #b8860b; padding: 9mm 11mm; height: 255mm; }') . '
            .from { font-size: 11pt; color: #555; } .photo { width: 26mm; height: 26mm; border-radius: 13mm; }
            h1 { text-align: center; color: #b22222; font-size: ' . ($lh ? '22' : '25') . 'pt; margin: ' . ($lh ? '2mm 0 6mm' : '6mm 0 1mm') . '; }
            .sub { text-align: center; color: #b8860b; font-size: 13pt; margin-bottom: 9mm; letter-spacing: 1mm; }
            .dear { font-size: 14pt; font-weight: bold; margin: 2mm 0 4mm; } p { line-height: 1.6; margin: 0 0 4mm; text-align: justify; }
            .sign { text-align: right; margin-top: 12mm; } .sign b { font-size: 13pt; }
            .addr { border-top: 0.3mm dashed #999; margin-top: ' . ($lh ? '10' : '16') . 'mm; padding-top: 4mm; font-size: 11pt; }
            .addr .lbl { color: #777; font-size: 10pt; }', \Mpdf\HTMLParserMode::HEADER_CSS);
        $first = true;
        foreach ($rows as $row) {
            $v = $row['voter'];
            $body = \App\Services\Outreach\BirthdayService::fill($text, $v, (int) $row['age'], $row['day'] . '-' . date('Y'));
            $paras = implode('', array_map(fn ($p) => '<p>' . nl2br(self::e(trim($p))) . '</p>', array_filter(preg_split("/\n\s*\n/", $body), fn ($p) => trim($p) !== '')));
            $name = self::e($v->name_local ?: $v->name);
            $rel = $v->relative_name_local ?: $v->relative_name;
            // usual address style: S/o or D/o (father or mother, by the voter's gender), W/o (husband), else C/o
            $relLabel = match ($v->relation_type) {
                'HUSBAND' => 'W/o',
                'FATHER', 'MOTHER' => match (strtoupper((string) $v->gender)) { 'MALE' => 'S/o', 'FEMALE' => 'D/o', default => 'C/o' },
                default => 'C/o',
            };
            $addr = trim(implode(', ', array_filter([$v->house_no ? 'मकान नं. ' . $v->house_no : null, $v->address_local ?: $v->address, $v->village_ward,
                $v->district, $v->pincode ? 'पिन ' . $v->pincode : null], fn ($x) => $x !== null && trim((string) $x) !== '')));
            $head = '<table width="100%"><tr><td></td>'
                . ($photo ? '<td style="text-align:right;width:30mm"><img class="photo" src="' . self::e($photo) . '"></td>' : '') . '</tr></table>';
            $html = '<div class="frame">' . $head
                . '<h1>' . self::e($heading ?? 'जन्मदिन की हार्दिक शुभकामनाएँ') . '</h1>'
                . '<div class="dear">प्रिय ' . $name . ' जी,</div>' . $paras
                . '<div class="sign">शुभकामनाओं सहित,<br><b>' . nl2br(self::e($from)) . '</b></div>'
                . '<div class="addr"><span class="lbl">सेवा में</span><br><b>' . $name . '</b>' . ($rel ? '<br>' . $relLabel . ' ' . self::e($rel) : '')
                . '<br>' . self::e($addr) . ($v->mobile ? '<br><span class="lbl">मो. ' . self::e($v->mobile) . '</span>' : '') . '</div>'
                . '</div>';
            if (!$first) $m->AddPage();
            $m->WriteHTML($html, \Mpdf\HTMLParserMode::HTML_BODY);
            $first = false;
        }
        return $m->Output('', 'S');
    }

    /**
     * Festival greeting cards, one A4 page per house: festival heading in the festival colour, "आदरणीय श्री ... एवं परिवार",
     * the greeting, the sender line and photo, and the head of the house's postal address at the foot for delivery.
     */
    public function festivalCards(\App\Models\Festival $f, array $houses, string $from, ?string $photo): string
    {
        $c = preg_match('/^#[0-9A-Fa-f]{6}$/', (string) $f->color) ? $f->color : '#c2410c';
        $m = $this->mpdf(false);
        $m->SetMargins(16, 16, 16); $m->setFooter('');
        $m->WriteHTML('body { font-family: freesans; font-size: 12.5pt; color: #222; }
            .frame { border: 1.6mm double ' . $c . '; padding: 9mm 11mm; height: 255mm; }
            .photo { width: 26mm; height: 26mm; border-radius: 13mm; }
            .band { background: ' . $c . '; color: #fff; text-align: center; padding: 5mm 4mm; margin: 4mm 0 9mm; }
            .band h1 { font-size: 26pt; margin: 0; color: #fff; } .band div { font-size: 12pt; margin-top: 1mm; }
            .dear { font-size: 14pt; font-weight: bold; margin: 2mm 0 5mm; } p { line-height: 1.7; margin: 0 0 4mm; text-align: justify; }
            .sign { text-align: right; margin-top: 14mm; } .sign b { font-size: 13pt; }
            .addr { border-top: 0.3mm dashed #999; margin-top: 18mm; padding-top: 4mm; font-size: 11pt; }
            .addr .lbl { color: #777; font-size: 10pt; }', \Mpdf\HTMLParserMode::HEADER_CSS);
        $title = self::e(($f->name_local ?: $f->name) . ' की हार्दिक शुभकामनाएँ');
        $paras = implode('', array_map(fn ($p) => '<p>' . nl2br(self::e(trim($p))) . '</p>', array_filter(preg_split("/\n\s*\n/", (string) $f->greeting), fn ($p) => trim($p) !== '')));
        $first = true;
        foreach ($houses as $h) {
            $v = $h['head'];
            $to = self::e(\App\Services\Outreach\FestivalService::addressee($v));
            $addr = trim(implode(', ', array_filter([$v->house_no ? 'मकान नं. ' . $v->house_no : null, $v->address_local ?: $v->address, $v->village_ward,
                $v->district, $v->pincode ? 'पिन ' . $v->pincode : null], fn ($x) => $x !== null && trim((string) $x) !== '')));
            $head = $photo ? '<table width="100%"><tr><td></td><td style="text-align:right;width:30mm"><img class="photo" src="' . self::e($photo) . '"></td></tr></table>' : '';
            $html = '<div class="frame">' . $head
                . '<div class="band"><h1>' . $title . '</h1>' . ($f->fest_date ? '<div>' . self::e($f->fest_date->format('d-m-Y')) . '</div>' : '') . '</div>'
                . '<div class="dear">आदरणीय ' . $to . ',</div>' . $paras
                . '<div class="sign">शुभकामनाओं सहित,<br><b>' . nl2br(self::e($from)) . '</b></div>'
                . '<div class="addr"><span class="lbl">सेवा में</span><br><b>' . $to . '</b><br>' . self::e($addr) . '</div>'
                . '</div>';
            if (!$first) $m->AddPage();
            $m->WriteHTML($html, \Mpdf\HTMLParserMode::HTML_BODY);
            $first = false;
        }
        return $m->Output('', 'S');
    }

    /**
     * Address labels on an A4 sticker sheet (LabelService::SHEETS), 4 lines each, starting after $skip used labels.
     * @param array $labels list of [name, relation line, address, state + pincode]
     */
    public function addressLabels(array $labels, int $sheet, int $skip = 0): string
    {
        [$cols, $rows, $w, $h, $left, $top, $pitch] = \App\Services\Outreach\LabelService::SHEETS[$sheet] ?? \App\Services\Outreach\LabelService::SHEETS[14];
        $per = $cols * $rows;
        $m = $this->mpdf(false);
        $m->SetMargins(0, 0, 0); $m->SetAutoPageBreak(false); $m->setFooter('');
        $m->AddPage();
        $size = $w < 70 ? 10 : 11.5;
        $pos = max(0, min($skip, $per - 1));
        foreach ($labels as $l) {
            if ($pos >= $per) { $m->AddPage(); $pos = 0; }
            $x = $left + ($pos % $cols) * $pitch; $y = $top + intdiv($pos, $cols) * $h;
            $html = '<div style="font-family: freesans; font-size: ' . $size . 'pt; line-height: 1.3; color: #000;">'
                . '<b>' . self::e($l[0]) . '</b>'
                . implode('', array_map(fn ($line) => $line !== '' ? '<br>' . self::e($line) : '', array_slice($l, 1))) . '</div>';
            $m->WriteFixedPosHTML($html, $x + 4, $y + 3.5, $w - 8, $h - 7, 'auto');   // text shrinks to fit a long address
            $pos++;
        }
        return $m->Output('', 'S');
    }
}
