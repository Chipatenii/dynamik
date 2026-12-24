<?php

declare(strict_types=1);

namespace App\Domain\EmployerPayments\Actions;

use App\Domain\Collections\Models\DeductionSchedule;
use App\Domain\EmployerPayments\Exceptions\RemittanceRefused;
use App\Domain\EmployerPayments\Models\EmployerRemittance;
use App\Domain\EmployerPayments\Support\EmployerBalance;
use App\Domain\Identity\Enums\StaffPermission;
use App\Domain\Identity\Models\User;
use App\Support\LusakaTime;
use App\Support\MoneyFormatter;
use Brick\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/**
 * Accounts record what an employer paid for a payday's deductions (PHASES.md P2-E3). A
 * shortfall stays owing. The proof waiting for that payday, if any, is attached to it.
 */
final readonly class RecordRemittance
{
    /**
     * @throws AuthorizationException
     * @throws RemittanceRefused
     */
    public function handle(DeductionSchedule $schedule, User $accountsUser, Money $amount, string $reference, CarbonImmutable $receivedOn): EmployerRemittance
    {
        if (! $accountsUser->can(StaffPermission::RecordRepayments->value)) {
            throw new AuthorizationException('Only Accounts can record an employer payment.');
        }

        // The same reference typed with other spacing or capitals is the same payment.
        $reference = mb_strtoupper((string) preg_replace('/\s+/', '', $reference));
        $receivedOn = $receivedOn->setTimezone(LusakaTime::TIMEZONE)->startOfDay();

        if (! $amount->isPositive()) {
            throw new RemittanceRefused('repayment_amount_positive');
        }

        if ($receivedOn->greaterThan(LusakaTime::today())) {
            throw new RemittanceRefused('repayment_date_future');
        }

        return DB::transaction(function () use ($schedule, $accountsUser, $amount, $reference, $receivedOn): EmployerRemittance {
            // Everything about one payday's payment waits for this row.
            $locked = DeductionSchedule::query()->lockForUpdate()->findOrFail($schedule->id);
            $payments = static fn () => EmployerRemittance::forPayday($locked->employer_id, $locked->payday);

            // Before the balance, so sending the form twice says what happened.
            if ($payments()->whereNotNull('recorded_at')->whereNull('reversed_at')->where('reference', $reference)->exists()) {
                throw new RemittanceRefused('remittance_reference_used');
            }

            $owed = EmployerBalance::owedFor($locked->employer_id, $locked->payday);

            if (! $owed->isPositive()) {
                throw new RemittanceRefused('remittance_nothing_owed');
            }

            if ($amount->isGreaterThan($owed)) {
                throw new RemittanceRefused('remittance_too_much', ['amount' => MoneyFormatter::format($owed)]);
            }

            $remittance = $payments()->whereNull('recorded_at')->first()
                ?? new EmployerRemittance(['employer_id' => $locked->employer_id, 'payday' => $locked->payday->toDateString()]);
            $remittance->amount_ngwee = $amount->getMinorAmount()->toInt();
            $remittance->reference = $reference;
            $remittance->received_on = $receivedOn;
            $remittance->recorded_by = $accountsUser->id;
            $remittance->recorded_at = now()->toImmutable();
            $remittance->save();

            EmployerBalance::received($remittance, $amount, $accountsUser->id);

            return $remittance;
        });
    }
}
