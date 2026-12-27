<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Exports;

use App\Domain\Reporting\Data\Report;
use App\Support\Text;
use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

/**
 * A report as an Excel file: every row on the first sheet, the filters and totals on the second.
 */
final readonly class ReportWorkbook implements Export, WithMultipleSheets
{
    /**
     * @param  array<string, string>  $facts
     */
    public function __construct(private Report $report, private array $facts) {}

    /**
     * @return list<ReportSheet>
     */
    public function sheets(): array
    {
        $rows = [$this->report->headings()];

        foreach ($this->report->rows->get() as $row) {
            $rows[] = array_values($this->report->cells($row));
        }

        $summary = [];

        foreach ($this->facts as $label => $value) {
            $summary[] = [$label, $value];
        }

        foreach ($this->report->totals as $key => $total) {
            $summary[] = [Text::get("reports.total_{$key}"), $total];
        }

        return [
            new ReportSheet(Text::get("reports.{$this->report->filters->type->value}_heading"), $rows, array_values($this->report->columns)),
            new ReportSheet(Text::get('reports.summary_heading'), $summary),
        ];
    }
}
