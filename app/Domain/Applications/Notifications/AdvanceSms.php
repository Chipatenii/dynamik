<?php

declare(strict_types=1);

namespace App\Domain\Applications\Notifications;

use App\Domain\Applications\Models\Advance;
use App\Domain\Ledger\Support\Ledger;
use App\Domain\Notifications\Contracts\SmsMessage;
use App\Domain\Notifications\Data\PreparedSms;
use App\Support\LusakaTime;
use App\Support\MoneyFormatter;
use App\Support\Text;
use Brick\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Config;

/**
 * An advance update for the borrower by SMS (SYSTEM_DESIGN.md section 6.2). The queued job
 * holds only the advance id and a template; the text is built when it is sent, with only
 * the amounts and dates the borrower needs (CLAUDE.md section 6, rule 16).
 */
final class AdvanceSms implements SmsMessage
{
    public function __construct(
        public readonly int $advanceId,
        // offer, expired, declined, paid, paid_updated or payout_failed, or overdue.
        public readonly string $template,
    ) {}

    public function prepare(): ?PreparedSms
    {
        $advance = Advance::query()->withoutGlobalScopes()->with(['borrower.user', 'offer'])->find($this->advanceId);
        $user = $advance?->borrower->user;

        if ($advance === null || $user === null || $user->phone === null || ! $user->is_active) {
            return null;
        }

        $body = match ($this->template) {
            'offer' => $this->offer($advance),
            'paid', 'paid_updated' => $this->paid($advance, $this->template),
            'overdue' => $this->overdue($advance),
            default => Text::get("borrower.sms_advance_{$this->template}"),
        };

        return new PreparedSms(recipient: $user->phone, body: $body, template: "borrower_sms_advance_{$this->template}");
    }

    public function markSent(): void
    {
        // Nothing to update. The notifications table records the send.
    }

    private function overdue(Advance $advance): string
    {
        $due = $advance->final_repayment_date;

        return Text::get('borrower.sms_advance_overdue', [
            'amount' => MoneyFormatter::format(Ledger::balance($advance->id)),
            'date' => $this->date($due),
            'start' => $this->date($due?->addDays(Config::integer('advances.penalty_grace_days') + 1)),
        ]);
    }

    private function offer(Advance $advance): string
    {
        $offer = $advance->offer;
        $time = $offer === null ? '' : $offer->expires_at->setTimezone(LusakaTime::TIMEZONE)->format('H:i');

        if ($advance->isPayroll()) {
            return Text::choice('borrower.sms_advance_offer_payroll', (int) $advance->tenure_months, [
                'receive' => $this->money($advance->payout_amount_ngwee),
                'monthly' => $this->money($advance->monthly_repayment_ngwee),
                'months' => (int) $advance->tenure_months,
                'time' => $time,
            ]);
        }

        return Text::get('borrower.sms_advance_offer_direct', [
            'receive' => $this->money($advance->payout_amount_ngwee),
            'total' => $this->money($advance->total_repayment_ngwee),
            'date' => $this->date($advance->final_repayment_date),
            'time' => $time,
        ]);
    }

    private function paid(Advance $advance, string $template): string
    {
        if ($advance->isPayroll()) {
            return Text::choice("borrower.sms_advance_{$template}_payroll", (int) $advance->tenure_months, [
                'receive' => $this->money($advance->payout_amount_ngwee),
                'monthly' => $this->money($advance->monthly_repayment_ngwee),
                'months' => (int) $advance->tenure_months,
            ]);
        }

        return Text::get("borrower.sms_advance_{$template}_direct", [
            'receive' => $this->money($advance->payout_amount_ngwee),
            'total' => $this->money($advance->total_repayment_ngwee),
            'date' => $this->date($advance->final_repayment_date),
        ]);
    }

    private function money(?int $ngwee): string
    {
        return MoneyFormatter::format(Money::ofMinor($ngwee ?? 0, 'ZMW'));
    }

    private function date(?CarbonImmutable $date): string
    {
        return $date === null ? '' : LusakaTime::formatForText($date);
    }
}
