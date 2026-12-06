<?php

namespace App\Services\Reports;

/** A tabular report, already translated; rendered by reports/view and exported to Excel / PDF. */
class Report
{
    public const DISPLAY_LIMIT = 1000;
    /** Voter-list reports stop here (memory on shared hosting); narrow by booth for more. */
    public const MAX_ROWS = 50000;
    public bool $capped = false;
    /** Optional voter-list filters per cell: [row index => [column index => query params]]; 'totals' for the totals row. */
    public array $links = [];
    /** Optional chart above the table: ['type' => bar|doughnut|line, 'labels' => [...], 'series' => [['name', [values]], ...], 'stacked' => bool, 'horizontal' => bool]. */
    public ?array $chart = null;
    /** Optional explanation shown under the title (how the figures are calculated). */
    public string $note = '';
    public string $subtitle = '';
    /** Optional PDF button per shown row (e.g. a greeting letter): [row index => url]; and one button for all rows: [label, url]. */
    public array $rowPdf = [];
    /** Optional WhatsApp click-to-chat link per shown row: [row index => wa.me url]. */
    public array $rowWa = [];
    public ?array $allPdf = null;
    public array $rows = [];
    public ?array $totals = null;

    public function __construct(public string $title, public array $headers) {}

    public function subtitle(?string $s): self { $this->subtitle = (string) $s; return $this; }
    public function add(array $row, array $links = []): void
    {
        $this->rows[] = $row;
        // links are only drawn for the rows shown on screen: none kept beyond that (memory on 50,000-row reports)
        if ($links && count($this->rows) <= self::DISPLAY_LIMIT) $this->links[count($this->rows) - 1] = $links;
    }

    /** Voter list URL for a cell, or null. */
    public function link($row, int $col): ?string
    {
        $q = $this->links[$row][$col] ?? null;
        return $q === null ? null : url('/voters') . '?' . http_build_query(array_filter($q, fn ($v) => $v !== null && $v !== ''));
    }
    public function displayRows(): array { return array_slice($this->rows, 0, self::DISPLAY_LIMIT); }
    public function truncated(): bool { return count($this->rows) > self::DISPLAY_LIMIT; }

    public static function fmt($v): string
    {
        if ($v === null) return '';
        if (is_float($v)) return number_format($v, 2, '.', '');
        return (string) $v;
    }

    public static function isNumber($v): bool { return is_int($v) || is_float($v); }

    /** Columns whose values are numbers (right-aligned), judged on the first rows: their headings are right-aligned too, so a number sits under its own heading. */
    public static function numberColumns(array $rows): array
    {
        $cols = [];
        foreach (array_slice($rows, 0, 20) as $row) foreach ((array) $row as $ci => $v) if ($v !== null && $v !== '') $cols[$ci] ??= self::isNumber($v);
        return array_keys(array_filter($cols));
    }
}
