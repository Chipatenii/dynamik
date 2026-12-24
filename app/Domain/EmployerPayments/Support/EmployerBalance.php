<?php

declare(strict_types=1);

namespace App\Domain\EmployerPayments\Support;

use App\Domain\Collections\Models\DeductionConfirmation;
use App\Domain\EmployerPayments\Enums\EmployerBalanceEntryType;
use App\Domain\EmployerPayments\Models\EmployerBalanceEntry;
use Brick\Money\Money;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * The only way an employer's balance is written (SYSTEM_DESIGN.md section 6.7). Callers run it
 * inside their own transaction.
 */
final class EmployerBalance
{
    /**
     * Money the employer took from an employee's pay and now owes Dynamik.
     */
    public static function deducted(DeductionConfirmation $confirmation, Money $amount, int $createdBy): EmployerBalanceEntry
    {
        self::assertTransaction();
        $schedule = $confirmation->schedule;

        return EmployerBalanceEntry::query()->create([
            'employer_id' => $schedule->employer_id,
            'entry_type' => EmployerBalanceEntryType::DeductionConfirmed,
            'amount_ngwee' => $amount->getMinorAmount()->toInt(),
            'payday' => $schedule->payday->toDateString(),
            'deduction_confirmation_id' => $confirmation->id,
            'created_by' => $createdBy,
        ]);
    }

    public static function reverseDeduction(DeductionConfirmation $confirmation, int $createdBy): EmployerBalanceEntry
    {
        self::assertTransaction();
        $entry = EmployerBalanceEntry::query()
            ->where('deduction_confirmation_id', $confirmation->id)
            ->where('entry_type', EmployerBalanceEntryType::DeductionConfirmed->value)
            ->sole();

        return EmployerBalanceEntry::query()->create([
            'employer_id' => $entry->employer_id,
            'entry_type' => EmployerBalanceEntryType::Reversal,
            'amount_ngwee' => Money::ofMinor($entry->amount_ngwee, 'ZMW')->negated()->getMinorAmount()->toInt(),
            'payday' => $entry->payday->toDateString(),
            'deduction_confirmation_id' => $confirmation->id,
            'created_by' => $createdBy,
            'reverses_entry_id' => $entry->id,
        ]);
    }

    /**
     * What the employer owes: the sum of its entries, never a stored number.
     */
    public static function owed(int $employerId): Money
    {
        // Summed as text by PostgreSQL, so the total never passes through a PHP float.
        // Fixed SQL with no input, so no bindings are needed.
        $sum = EmployerBalanceEntry::query()->where('employer_id', $employerId)->selectRaw('COALESCE(SUM(amount_ngwee), 0)::text AS total')->value('total');

        if (! is_string($sum)) {
            throw new LogicException('The employer balance could not be read.');
        }

        return Money::ofMinor($sum, 'ZMW');
    }

    private static function assertTransaction(): void
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Employer balance entries are written inside the action\'s transaction.');
        }
    }
}
