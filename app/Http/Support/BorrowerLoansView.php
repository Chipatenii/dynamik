<?php

declare(strict_types=1);

namespace App\Http\Support;

use App\Domain\Applications\Enums\AdvanceStatus;
use App\Domain\Applications\Models\Advance;
use App\Domain\Collections\Models\Repayment;
use App\Domain\Collections\Support\NextRepayments;
use App\Domain\Identity\Models\Borrower;
use App\Domain\Ledger\Support\Ledger;
use App\Domain\LoanEngine\LoanCalculator;
use App\Support\LusakaTime;
use App\Support\MoneyFormatter;
use Illuminate\Support\Facades\Config;

/**
 * What a borrower owes and has repaid, for their dashboard (PHASES.md P2-12).
 */
final readonly class BorrowerLoansView
{
    private const HISTORY_PER_PAGE = 10;

    public function __construct(private NextRepayments $next, private LoanCalculator $calculator) {}

    /**
     * The advances still being repaid, the one due first on top.
     *
     * @return array{total: string, reminder: array{amount: string, date: string}|null, advances: list<array<string, mixed>>}|null
     */
    public function owed(Borrower $borrower): ?array
    {
        $today = LusakaTime::today();
        $advances = Advance::query()
            ->with('instalments.deductionLine.confirmation')
            ->where('borrower_id', $borrower->id)
            ->whereIn('status', [AdvanceStatus::Active->value, AdvanceStatus::Overdue->value])
            ->orderBy('id')
            ->get();

        if ($advances->isEmpty()) {
            return null;
        }

        $balances = [];
        $rows = [];

        foreach ($advances as $advance) {
            $balance = Ledger::balance($advance->id);
            $balances[] = $balance;
            $rows[] = ['advance' => $advance, 'balance' => $balance, 'next' => $this->next->for($advance, $today)];
        }

        usort($rows, static fn (array $a, array $b): int => ($a['next']?->dueOn->toDateString() ?? '9999') <=> ($b['next']?->dueOn->toDateString() ?? '9999'));

        // The banner shows over the same days as the reminders.
        $first = $rows[0]['next'];
        $soon = $first !== null && ! $first->late && $this->calculator->days($today, $first->dueOn) <= Config::integer('advances.reminder_days_before.0');

        return [
            'total' => MoneyFormatter::format($this->calculator->sum(...$balances)),
            'reminder' => $soon ? ['amount' => MoneyFormatter::format($first->amount), 'date' => LusakaTime::formatForText($first->dueOn)] : null,
            'advances' => array_map(static fn (array $row): array => [
                'id' => $row['advance']->id,
                'payroll' => $row['advance']->isPayroll(),
                'balance' => MoneyFormatter::format($row['balance']),
                'next' => $row['next'] === null ? null : [
                    'amount' => MoneyFormatter::format($row['next']->amount),
                    'date' => LusakaTime::formatForText($row['next']->dueOn),
                    'late' => $row['next']->late,
                ],
            ], $rows),
        ];
    }

    /**
     * Every repayment that counts, newest first.
     *
     * @return array<string, mixed>
     */
    public function history(Borrower $borrower): array
    {
        return Repayment::query()
            ->where('borrower_id', $borrower->id)
            ->whereNull('reversed_at')
            ->orderByDesc('received_on')
            ->orderByDesc('id')
            ->paginate(self::HISTORY_PER_PAGE, ['*'], 'history')
            ->through(static fn (Repayment $repayment): array => [
                'id' => $repayment->id,
                'date' => LusakaTime::formatForTable($repayment->received_on),
                'amount' => AdvanceView::money($repayment->amount_ngwee),
                'channel' => $repayment->channel->value,
                'advanceId' => $repayment->advance_id,
            ])
            ->toArray();
    }
}
