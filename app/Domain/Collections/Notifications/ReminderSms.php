<?php

declare(strict_types=1);

namespace App\Domain\Collections\Notifications;

use App\Domain\Applications\Enums\AdvanceStatus;
use App\Domain\Applications\Models\Advance;
use App\Domain\Collections\Enums\InstalmentStatus;
use App\Domain\Collections\Models\Instalment;
use App\Domain\Collections\Support\NextRepayments;
use App\Domain\Identity\Enums\AccountStatus;
use App\Domain\Notifications\Contracts\SmsMessage;
use App\Domain\Notifications\Data\PreparedSms;
use App\Support\LusakaTime;
use App\Support\MoneyFormatter;
use App\Support\Text;

/**
 * Reminds a borrower of one repayment (PHASES.md P2-13). The queued job holds only its ID,
 * and nothing is sent if it was paid or its date passed in the meantime.
 */
final class ReminderSms implements SmsMessage
{
    public function __construct(public readonly int $instalmentId) {}

    public function prepare(): ?PreparedSms
    {
        $instalment = Instalment::query()->with('deductionLine.confirmation')->find($this->instalmentId);
        $advance = $instalment === null ? null : Advance::query()->withoutGlobalScopes()->with('borrower.user')->find($instalment->advance_id);
        $today = LusakaTime::today()->toDateString();

        if ($instalment === null || $advance === null || $instalment->status !== InstalmentStatus::Due
            || $instalment->due_date->toDateString() < $today
            || ! in_array($advance->status, [AdvanceStatus::Active, AdvanceStatus::Overdue], true)) {
            return null;
        }

        $user = $advance->borrower->user;

        if ($user->phone === null || ! $user->is_active) {
            return null;
        }

        // Nothing comes off the pay of someone who left, or once the employer said it was missed.
        $deducted = $advance->isPayroll() && $advance->borrower->account_status !== AccountStatus::Left && $instalment->deductionLine?->confirmation === null;
        $template = ($deducted ? 'payroll' : 'direct').($instalment->due_date->toDateString() === $today ? '_today' : '');

        return new PreparedSms(
            recipient: $user->phone,
            body: Text::get("borrower.sms_reminder_{$template}", [
                'amount' => MoneyFormatter::format(app(NextRepayments::class)->left($advance, $instalment)),
                'date' => LusakaTime::formatForText($instalment->due_date),
            ]),
            template: "borrower_sms_reminder_{$template}",
        );
    }

    public function markSent(): void
    {
        // Nothing to update. The notifications table records the send.
    }
}
