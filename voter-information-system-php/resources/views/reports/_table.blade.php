@if($report->capped)<div class="alert alert-warning py-2 small">{{ t('report.capped', number_format(\App\Services\Reports\Report::MAX_ROWS)) }}</div>@endif
@if($report->truncated() && empty($autoprint))<div class="alert alert-warning py-2 small">{{ t('report.truncated', \App\Services\Reports\Report::DISPLAY_LIMIT, count($report->rows)) }}</div>@endif
<div class="table-responsive bg-white border rounded"><table class="table table-sm table-striped table-hover mb-0">
    @php($pdfCol = $report->rowPdf && empty($autoprint))
    @php($numCols = array_flip(\App\Services\Reports\Report::numberColumns($report->rows)))
    <thead class="table-light"><tr>@foreach($report->headers as $hi => $h)<th class="{{ isset($numCols[$hi]) ? 'text-end' : '' }}">{{ $h }}</th>@endforeach @if($pdfCol)<th></th>@endif</tr></thead>
    <tbody>
    @forelse(!empty($autoprint) ? $report->rows : $report->displayRows() as $ri => $row)
        <tr>@foreach($row as $ci => $cell)@php($href = empty($autoprint) ? $report->link($ri, $ci) : null)<td class="{{ \App\Services\Reports\Report::isNumber($cell) ? 'text-end' : '' }}" dir="auto">@if($href && (!is_numeric($cell) || $cell > 0))<a href="{{ $href }}" title="{{ t('nav.voterList') }}">{{ \App\Services\Reports\Report::fmt($cell) }}</a>@else{{ \App\Services\Reports\Report::fmt($cell) }}@endif</td>@endforeach
            @if($pdfCol)<td class="text-nowrap">@if(isset($report->rowPdf[$ri]))<a class="btn btn-sm btn-outline-danger py-0" href="{{ $report->rowPdf[$ri] }}" target="_blank" rel="noopener" title="{{ t('fv.one') }}"><i class="bi bi-file-earmark-pdf"></i> PDF</a>@endif
                @if(isset($report->rowWa[$ri]))<a class="btn btn-sm btn-success py-0" href="{{ $report->rowWa[$ri] }}" target="_blank" rel="noopener" data-wa title="{{ t('bday.waTitle') }}"><i class="bi bi-whatsapp"></i> {{ t('bday.wa') }}</a>@endif</td>@endif</tr>
    @empty
        <tr><td colspan="{{ count($report->headers) }}" class="text-center text-muted py-4">{{ t('common.noRecords') }}</td></tr>
    @endforelse
    </tbody>
    @if($report->totals)<tfoot class="table-secondary fw-semibold"><tr>@foreach($report->totals as $ci => $cell)@php($href = empty($autoprint) ? $report->link('totals', $ci) : null)<td class="{{ \App\Services\Reports\Report::isNumber($cell) ? 'text-end' : '' }}">@if($href && $cell > 0)<a href="{{ $href }}">{{ \App\Services\Reports\Report::fmt($cell) }}</a>@else{{ \App\Services\Reports\Report::fmt($cell) }}@endif</td>@endforeach</tr></tfoot>@endif
</table></div>
