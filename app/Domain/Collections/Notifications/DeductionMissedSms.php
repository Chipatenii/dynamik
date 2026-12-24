<?php

declare(strict_types=1);

namespace App\Domain\Collections\Notifications;

use App\Domain\Applications\Models\Advance;
use App\Domain\Collections\Models\DeductionConfirmation;
use App\Domain\Notifications\Contracts\SmsMessage;
use App\Domain\Notifications\Data\PreparedSms;
use App\Support\LusakaTime;
use App\Support\MoneyFormatter;
use App\Support\Text;
use Brick\Money\Money;

/**
 * Tells a payroll borrower their employer did not deduct a repayment (SYSTEM_DESIGN.md section
 * 6.7). The queued job holds only an ID, and the employer's reason is not sent.
 */
final class DeductionMissedSms implements SmsMessage
{
    public function __construct(public readonly int $confirmationId) {}

    public function prepare(): ?PreparedSms
    {
        $confirmation = DeductionConfirmation::query()->with('instalment')->find($this->confirmationId);
        $advance = $confirmation === null ? null : Advance::query()->withoutGlobalScopes()->with('borrower.user')->find($confirmation->instalment->advance_id);
        $user = $advance?->borrower->user;

        if ($confirmation === null || $user === null || $user->phone === null || ! $user->is_active || $confirmation->corrected_at !== null) {
            return null;
        }

        return new PreparedSms(
            recipient: $user->phone,
            body: Text::get('borrower.sms_deduction_missed', [
                'amount' => MoneyFormatter::format(Money::ofMinor($confirmation->instalment->amount_ngwee, 'ZMW')),
                'date' => LusakaTime::formatForText($confirmation->instalment->due_date),
            ]),
            template: 'borrower_sms_deduction_missed',
        );
    }

    public function markSent(): void
    {
        // Nothing to update. The notifications table records the send.
    }
}
