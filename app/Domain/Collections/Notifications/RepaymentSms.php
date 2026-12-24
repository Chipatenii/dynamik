<?php

declare(strict_types=1);

namespace App\Domain\Collections\Notifications;

use App\Domain\Applications\Models\Advance;
use App\Domain\Collections\Models\Repayment;
use App\Domain\Ledger\Support\Ledger;
use App\Domain\Notifications\Contracts\SmsMessage;
use App\Domain\Notifications\Data\PreparedSms;
use App\Support\LusakaTime;
use App\Support\MoneyFormatter;
use App\Support\Text;
use Brick\Money\Money;

/**
 * Tells the borrower about a repayment. The queued job holds only its ID (CLAUDE.md section
 * 6, rules 13 and 16).
 */
final class RepaymentSms implements SmsMessage
{
    public function __construct(
        public readonly int $repaymentId,
        // received, settled, reversed, interest_only or rescheduled.
        public readonly string $template,
    ) {}

    public function prepare(): ?PreparedSms
    {
        $repayment = Repayment::query()->find($this->repaymentId);
        $advance = $repayment === null ? null : Advance::query()->withoutGlobalScopes()->with('borrower.user')->find($repayment->advance_id);
        $user = $advance?->borrower->user;

        if ($repayment === null || $advance === null || $user === null || $user->phone === null || ! $user->is_active) {
            return null;
        }

        return new PreparedSms(
            recipient: $user->phone,
            body: Text::get("borrower.sms_repayment_{$this->template}", [
                'amount' => MoneyFormatter::format(Money::ofMinor($repayment->amount_ngwee, 'ZMW')),
                'balance' => MoneyFormatter::format(Ledger::balance($advance->id)),
                'monthly' => MoneyFormatter::format(Money::ofMinor((int) $advance->monthly_repayment_ngwee, 'ZMW')),
                'date' => $advance->final_repayment_date === null ? '' : LusakaTime::formatForText($advance->final_repayment_date),
            ]),
            template: "borrower_sms_repayment_{$this->template}",
        );
    }

    public function markSent(): void
    {
        // Nothing to update. The notifications table records the send.
    }
}
