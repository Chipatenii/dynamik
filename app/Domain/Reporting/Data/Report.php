<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Data;

use App\Domain\Reporting\Enums\ColumnFormat;
use App\Support\LusakaTime;
use App\Support\Text;
use Brick\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use LogicException;
use stdClass;

/**
 * One report: its columns, its totals over every row, and the query for the rows.
 */
final readonly class Report
{
    /**
     * @param  array<string, ColumnFormat>  $columns  By the name each has in the query.
     * @param  array<string, Money|int>  $totals  By name in lang/en/reports.php.
     */
    public function __construct(
        public ReportFilters $filters,
        public array $columns,
        public array $totals,
        public int $count,
        public Builder $rows,
    ) {}

    /**
     * @return array<string, Money|CarbonImmutable|int|string|null>
     */
    public function cells(stdClass $row): array
    {
        $cells = [];

        foreach ($this->columns as $key => $format) {
            $value = $row->{$key};

            $cells[$key] = match (true) {
                $value === null => null,
                ! is_int($value) && ! is_string($value) => throw new LogicException("Unexpected value in the {$key} column."),
                $format === ColumnFormat::Money => Money::ofMinor($value, 'ZMW'),
                $format === ColumnFormat::Date => LusakaTime::parseDate((string) $value),
                $format === ColumnFormat::Number => (int) $value,
                $format === ColumnFormat::Label => Text::get("reports.value_{$value}"),
                default => (string) $value,
            };
        }

        return $cells;
    }

    /**
     * @return list<string>
     */
    public function headings(): array
    {
        return array_map(static fn (string $key): string => Text::get("reports.column_{$key}"), array_keys($this->columns));
    }
}
