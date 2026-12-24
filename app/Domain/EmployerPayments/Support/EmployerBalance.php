<?php

declare(strict_types=1);

namespace App\Domain\EmployerPayments\Support;

use App\Domain\Collections\Models\DeductionConfirmation;
use App\Domain\EmployerPayments\Enums\EmployerBalanceEntryType;
use App\Domain\EmployerPayments\Models\EmployerBalanceEntry;
use App\Domain\EmployerPayments\Models\EmployerRemittance;
use Brick\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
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

        return self::reverse(EmployerBalanceEntry::query()
            ->where('deduction_confirmation_id', $confirmation->id)
            ->where('entry_type', EmployerBalanceEntryType::DeductionConfirmed->value)
            ->sole(), $createdBy);
    }

    /**
     * Money the employer paid Dynamik, which lowers what they owe.
     */
    public static function received(EmployerRemittance $remittance, Money $amount, int $createdBy): EmployerBalanceEntry
    {
        self::assertTransaction();

        return EmployerBalanceEntry::query()->create([
            'employer_id' => $remittance->employer_id,
            'entry_type' => EmployerBalanceEntryType::RemittanceReceived,
            'amount_ngwee' => $amount->negated()->getMinorAmount()->toInt(),
            'payday' => $remittance->payday->toDateString(),
            'employer_remittance_id' => $remittance->id,
            'created_by' => $createdBy,
        ]);
    }

    public static function reverseReceived(EmployerRemittance $remittance, int $createdBy): EmployerBalanceEntry
    {
        self::assertTransaction();

        return self::reverse(EmployerBalanceEntry::query()
            ->where('employer_remittance_id', $remittance->id)
            ->where('entry_type', EmployerBalanceEntryType::RemittanceReceived->value)
            ->sole(), $createdBy);
    }

    private static function reverse(EmployerBalanceEntry $entry, int $createdBy): EmployerBalanceEntry
    {
        return EmployerBalanceEntry::query()->create([
            'employer_id' => $entry->employer_id,
            'entry_type' => EmployerBalanceEntryType::Reversal,
            'amount_ngwee' => Money::ofMinor($entry->amount_ngwee, 'ZMW')->negated()->getMinorAmount()->toInt(),
            'payday' => $entry->payday->toDateString(),
            'deduction_confirmation_id' => $entry->deduction_confirmation_id,
            'employer_remittance_id' => $entry->employer_remittance_id,
            'created_by' => $createdBy,
            'reverses_entry_id' => $entry->id,
        ]);
    }

    /**
     * What the employer owes: the sum of its entries, never a stored number. Below zero when
     * Accounts changed an answer after the employer paid for it.
     */
    public static function owed(int $employerId): Money
    {
        return self::sum(EmployerBalanceEntry::query()->where('employer_id', $employerId));
    }

    /**
     * The same for one payday's deductions.
     */
    public static function owedFor(int $employerId, CarbonImmutable $payday): Money
    {
        return self::sum(EmployerBalanceEntry::query()->where('employer_id', $employerId)->whereDate('payday', $payday->toDateString()));
    }

    /**
     * @param  Builder<EmployerBalanceEntry>  $entries
     */
    private static function sum(Builder $entries): Money
    {
        // Summed as text by PostgreSQL, so the total never passes through a PHP float.
        // Fixed SQL with no input, so no bindings are needed.
        $sum = $entries->selectRaw('COALESCE(SUM(amount_ngwee), 0)::text AS total')->value('total');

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
