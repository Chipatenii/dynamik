<?php

declare(strict_types=1);

namespace App\Domain\EmployerPayments\Support;

use App\Domain\Applications\Enums\AdvanceStatus;
use App\Domain\Applications\Models\Advance;
use App\Domain\Applications\Models\AdvanceEvent;
use App\Domain\Applications\Notifications\AdvanceNotifier;
use App\Domain\Applications\Support\AdvanceTransitions;
use App\Domain\Collections\Enums\InstalmentStatus;
use App\Domain\Collections\Enums\RepaymentChannel;
use App\Domain\Collections\Exceptions\RepaymentRefused;
use App\Domain\Collections\Models\DeductionConfirmation;
use App\Domain\Collections\Models\DeductionScheduleLine;
use App\Domain\Collections\Models\Instalment;
use App\Domain\Collections\Notifications\DeductionMissedSms;
use App\Domain\Collections\Notifications\RepaymentSms;
use App\Domain\Collections\Support\RepaymentPosting;
use App\Domain\Identity\Notifications\BorrowerMessage;
use App\Support\LusakaTime;
use App\Support\MoneyFormatter;
use App\Support\Text;
use Brick\Money\Money;

/**
 * Writes one answer to a deduction list and what follows from it (SYSTEM_DESIGN.md section
 * 6.7). Deducted: the instalment is paid and the employer owes Dynamik the same amount. Not
 * deducted: the borrower still owes it and is late. The caller holds the advance's lock and
 * the transaction.
 */
final readonly class DeductionAnswers
{
    public function __construct(private RepaymentPosting $posting, private AdvanceNotifier $notifier) {}

    public static function live(DeductionScheduleLine $line): ?DeductionConfirmation
    {
        return DeductionConfirmation::query()->where('instalment_id', $line->instalment_id)->whereNull('corrected_at')->first();
    }

    /**
     * @param  bool  $tellBorrower  Off when a correction already sent them a message.
     *
     * @throws RepaymentRefused
     */
    public function record(Advance $locked, DeductionScheduleLine $line, int $userId, bool $deducted, ?string $reason, bool $tellBorrower = true): DeductionConfirmation
    {
        $instalment = Instalment::query()->findOrFail($line->instalment_id);

        // Paid another way already, so counting a deduction as well would pay it twice.
        if ($deducted && ($instalment->status !== InstalmentStatus::Due || $instalment->amount_paid_ngwee !== 0 || $instalment->amount_ngwee !== $line->amount_ngwee)) {
            throw new RepaymentRefused('deduction_already_paid');
        }

        $confirmation = DeductionConfirmation::query()->create([
            'deduction_schedule_id' => $line->deduction_schedule_id,
            'instalment_id' => $line->instalment_id,
            'deducted' => $deducted,
            'reason' => $reason,
            'confirmed_by' => $userId,
            'confirmed_at' => now(),
        ]);

        if ($deducted) {
            $this->paid($locked, $line, $confirmation, $userId);
        } elseif ($instalment->status === InstalmentStatus::Due) {
            // Nobody is late for one the borrower already paid directly.
            $this->missed($locked, $line, $confirmation, $userId, $tellBorrower);
        }

        return $confirmation;
    }

    private function paid(Advance $locked, DeductionScheduleLine $line, DeductionConfirmation $confirmation, int $userId): void
    {
        $amount = Money::ofMinor($line->amount_ngwee, 'ZMW');
        $payday = $line->schedule->payday;

        // The confirmation's own number, so one answer is never recorded as two repayments.
        [$repayment, $moved] = $this->posting->post($locked, $userId, $amount, RepaymentChannel::EmployerDeduction, "DEDUCTION-{$confirmation->id}", $payday, RepaymentPosting::positionDate($locked, $payday));
        $confirmation->repayment_id = $repayment->id;
        $confirmation->save();
        EmployerBalance::deducted($confirmation, $amount, $userId);

        $repaid = $moved->status === AdvanceStatus::Repaid;
        BorrowerMessage::send($locked->borrower_id, new RepaymentSms($repayment->id, $repaid ? 'settled' : 'received'));

        if ($repaid) {
            $this->notifier->moved($moved, AdvanceStatus::Repaid);
        }
    }

    private function missed(Advance $locked, DeductionScheduleLine $line, DeductionConfirmation $confirmation, int $userId, bool $tellBorrower): void
    {
        $note = Text::get('admin.event_deduction_missed', [
            'amount' => MoneyFormatter::format(Money::ofMinor($line->amount_ngwee, 'ZMW')),
            'date' => LusakaTime::formatForText($line->schedule->payday),
        ]).' '.$confirmation->reason;

        if ($locked->status === AdvanceStatus::Active) {
            AdvanceTransitions::move($locked, AdvanceStatus::Overdue, $userId, $note, static function (): void {});
        } else {
            AdvanceEvent::query()->create([
                'advance_id' => $locked->id,
                'from_status' => $locked->status,
                'to_status' => $locked->status,
                'actor_id' => $userId,
                'reason' => $note,
            ]);
        }

        if ($tellBorrower) {
            BorrowerMessage::send($locked->borrower_id, new DeductionMissedSms($confirmation->id));
        }

        $this->notifier->deductionMissed($locked);
    }
}
