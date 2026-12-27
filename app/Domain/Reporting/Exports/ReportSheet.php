<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Exports;

use App\Domain\Reporting\Enums\ColumnFormat;
use Brick\Money\Money;
use Carbon\CarbonImmutable;
use LogicException;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;

/**
 * One sheet of a report. Names and references are typed in by people, so every string is
 * written as text and can never run as a formula.
 */
final class ReportSheet implements FromArray, WithColumnFormatting, WithColumnWidths, WithCustomValueBinder, WithTitle
{
    private const MONEY = '"ZMW "#,##0.00';

    private const DATE = 'dd mmm yyyy';

    /**
     * @param  list<list<Money|CarbonImmutable|int|string|null>>  $rows
     * @param  list<ColumnFormat>  $columns  Formatted as whole columns, as one cell at a time is
     *                                       slow. Without them, each cell is formatted by what it holds.
     */
    public function __construct(private readonly string $title, private readonly array $rows, private readonly array $columns = []) {}

    public function title(): string
    {
        return $this->title;
    }

    /**
     * @return list<list<Money|CarbonImmutable|int|string|null>>
     */
    public function array(): array
    {
        return $this->rows;
    }

    /**
     * @return array<string, string>
     */
    public function columnFormats(): array
    {
        $formats = [];

        foreach ($this->columns as $index => $format) {
            $code = match ($format) {
                ColumnFormat::Money => self::MONEY,
                ColumnFormat::Date => self::DATE,
                default => null,
            };

            if ($code !== null) {
                $formats[Coordinate::stringFromColumnIndex($index + 1)] = $code;
            }
        }

        return $formats;
    }

    /**
     * Wide enough for the longest value in each column, within reason.
     *
     * @return array<string, int>
     */
    public function columnWidths(): array
    {
        $widths = [];

        foreach ($this->rows as $row) {
            foreach ($row as $index => $value) {
                // Money and dates show in at most 20 characters.
                $length = $value === null ? 0 : (is_string($value) || is_int($value) ? mb_strlen((string) $value) : 18);
                $widths[$index] = max($widths[$index] ?? 8, min($length, 60));
            }
        }

        $columns = [];

        foreach ($widths as $index => $width) {
            $columns[Coordinate::stringFromColumnIndex($index + 1)] = $width + 2;
        }

        return $columns;
    }

    public function bindValue(Cell $cell, mixed $value): bool
    {
        match (true) {
            is_string($value) => $cell->setValueExplicit($value, DataType::TYPE_STRING),
            is_int($value) => $cell->setValueExplicit($value, DataType::TYPE_NUMERIC),
            // The exact decimal text. Only the spreadsheet library turns it into Excel's own number.
            $value instanceof Money => $this->format($cell->setValueExplicit((string) $value->getAmount(), DataType::TYPE_NUMERIC), self::MONEY),
            // Excel counts days from 30 December 1899.
            $value instanceof CarbonImmutable => $this->format($cell->setValueExplicit(
                (int) CarbonImmutable::parse('1899-12-30', 'UTC')->diffInDays(CarbonImmutable::parse($value->toDateString(), 'UTC')),
                DataType::TYPE_NUMERIC,
            ), self::DATE),
            default => throw new LogicException('A report cell holds text, a number, a date or money.'),
        };

        return true;
    }

    private function format(Cell $cell, string $code): void
    {
        if ($this->columns === []) {
            $cell->getStyle()->getNumberFormat()->setFormatCode($code);
        }
    }
}
