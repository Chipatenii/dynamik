<?php

declare(strict_types=1);

namespace App\Http\Support;

use App\Domain\Employers\Models\Employer;
use App\Domain\Reporting\Data\Report;
use App\Domain\Reporting\Enums\ColumnFormat;
use App\Support\LusakaTime;
use App\Support\MoneyFormatter;
use App\Support\Text;
use Brick\Money\Money;
use Carbon\CarbonImmutable;
use stdClass;

/**
 * A report as words, for the screen and the PDF. Names and employee numbers only: never an
 * NRC, phone number, salary or payout account (Innocent, 25 December 2026).
 */
final class ReportView
{
    /**
     * @return list<array{key: string, heading: string, format: string}>
     */
    public static function columns(Report $report): array
    {
        return array_map(static fn (string $key, ColumnFormat $format, string $heading): array => ['key' => $key, 'heading' => $heading, 'format' => $format->value],
            array_keys($report->columns), array_values($report->columns), $report->headings());
    }

    /**
     * @return array<string, string>
     */
    public static function row(Report $report, stdClass $row): array
    {
        return array_map(self::text(...), $report->cells($row));
    }

    /**
     * @return list<array{label: string, value: string}>
     */
    public static function totals(Report $report): array
    {
        return array_map(static fn (string $key, Money|int $total): array => ['label' => Text::get("reports.total_{$key}"), 'value' => self::text($total)],
            array_keys($report->totals), array_values($report->totals));
    }

    /**
     * The filters in words.
     *
     * @return array<string, string>
     */
    public static function facts(Report $report): array
    {
        $from = $report->filters->from;
        $to = $report->filters->to;
        $employerId = $report->filters->employerId;
        $date = static fn (CarbonImmutable $day): string => LusakaTime::formatForText($day);

        return [
            Text::get('reports.period_label') => match (true) {
                $from !== null && $to !== null => Text::get('reports.period_between', ['from' => $date($from), 'to' => $date($to)]),
                $from !== null => Text::get('reports.period_from', ['from' => $date($from)]),
                $to !== null => Text::get('reports.period_to', ['to' => $date($to)]),
                default => Text::get('reports.period_all'),
            },
            Text::get('reports.employer_label') => $employerId === null
                ? Text::get('reports.employer_all')
                : Employer::query()->findOrFail($employerId)->name,
        ];
    }

    private static function text(Money|CarbonImmutable|int|string|null $value): string
    {
        return match (true) {
            $value instanceof Money => MoneyFormatter::format($value),
            $value instanceof CarbonImmutable => LusakaTime::formatForTable($value),
            default => (string) $value,
        };
    }
}
