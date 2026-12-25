<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Documents;

use App\Domain\Applications\Enums\AdvanceStatus;
use App\Domain\Applications\Models\Advance;
use App\Domain\Collections\Models\Repayment;
use App\Domain\Employers\Models\Employer;
use App\Domain\Ledger\Enums\LedgerEntryType;
use App\Domain\Ledger\Models\LedgerEntry;
use App\Domain\LoanEngine\LoanCalculator;
use App\Domain\Reporting\Data\StatementLine;
use App\Support\LusakaTime;
use App\Support\MoneyFormatter;
use App\Support\Text;
use Brick\Money\Money;

/**
 * A borrower's statement for one advance, built from the ledger (PHASES.md P2-12). It leaves
 * out entries that were reversed, with their reversals, so only what counts is shown. They
 * cancel out, so the closing balance is still the sum of the whole ledger.
 */
final readonly class AdvanceStatement
{
    public function __construct(private LoanCalculator $calculator) {}

    public static function isAvailable(Advance $advance): bool
    {
        return in_array($advance->status, [AdvanceStatus::Active, AdvanceStatus::Overdue, AdvanceStatus::Repaid], true);
    }

    /**
     * In the order they were written, so the balance never drops below zero on the way.
     *
     * @return list<StatementLine>
     */
    public function lines(Advance $advance): array
    {
        $entries = LedgerEntry::query()->where('advance_id', $advance->id)->orderBy('id')->get();
        $reversed = $entries->pluck('reverses_entry_id')->filter()->all();
        $channels = Repayment::live($advance->id)->get(['ledger_entry_id', 'channel'])
            ->mapWithKeys(static fn (Repayment $repayment): array => [$repayment->ledger_entry_id => $repayment->channel->value])->all();
        $balance = Money::zero('ZMW');
        $lines = [];

        foreach ($entries as $entry) {
            if ($entry->entry_type === LedgerEntryType::Reversal || in_array($entry->id, $reversed, true)) {
                continue;
            }

            $amount = Money::ofMinor($entry->amount_ngwee, 'ZMW');
            $balance = $this->calculator->sum($balance, $amount);
            $key = $entry->entry_type->value.(isset($channels[$entry->id]) ? "_{$channels[$entry->id]}" : '');
            $lines[] = new StatementLine($entry->effective_date, Text::get("documents.line_{$key}"), $amount, $balance);
        }

        return $lines;
    }

    /**
     * What the PDF shows. No NRC, phone, payout account or salary.
     *
     * @return array<string, mixed>
     */
    public function data(Advance $advance): array
    {
        $lines = $this->lines($advance);
        $balance = $lines === [] ? Money::zero('ZMW') : $lines[array_key_last($lines)]->balance;

        return [
            'title' => Text::get('documents.statement_heading'),
            'date' => LusakaTime::formatForText(LusakaTime::today()),
            'facts' => [
                Text::get('documents.name_label') => $advance->borrower->user->name,
                Text::get('documents.employer_label') => Employer::query()->whereKey($advance->employer_id)->value('name'),
                Text::get('documents.advance_label') => (string) $advance->id,
                Text::get('documents.applied_label') => MoneyFormatter::format(Money::ofMinor($advance->principal_ngwee, 'ZMW')),
                Text::get('documents.balance_label') => MoneyFormatter::format($balance),
            ],
            'lines' => array_map(static fn (StatementLine $line): array => [
                'date' => LusakaTime::formatForTable($line->date),
                'details' => $line->details,
                'added' => $line->amount->isPositive() ? MoneyFormatter::format($line->amount) : '',
                'taken' => $line->amount->isNegative() ? MoneyFormatter::format($line->amount->abs()) : '',
                'balance' => MoneyFormatter::format($line->balance),
            ], $lines),
        ];
    }
}
