<?php

declare(strict_types=1);

namespace App\Domain\Identity\Notifications;

use App\Domain\Identity\Enums\AccountStatus;
use App\Domain\Identity\Mail\BorrowerUpdateMail;
use App\Domain\Identity\Models\Borrower;
use App\Domain\Identity\Models\User;
use App\Domain\Notifications\Contracts\EmailMessage;
use App\Domain\Notifications\Data\PreparedEmail;
use App\Support\LusakaTime;
use App\Support\Text;

/**
 * An account update by email, besides the SMS (SYSTEM_DESIGN.md section 6.1, PHASES.md
 * P1-R5). EmailCopy cannot send it, as that needs an SMS to copy and a borrower whose mobile
 * number is not confirmed gets none. The queued job holds only the user id and the status.
 */
final class AccountStatusEmail implements EmailMessage
{
    public function __construct(
        public readonly int $userId,
        public readonly AccountStatus $status,
    ) {}

    public function prepare(): ?PreparedEmail
    {
        $user = User::query()->find($this->userId);
        $address = $user?->emailForCodes();
        $borrower = Borrower::query()->withoutGlobalScopes()->where('user_id', $this->userId)->first();

        // The account may have moved again while this waited, and that sends its own email.
        if (! $user instanceof User || $address === null || ! $user->is_active || $borrower?->account_status !== $this->status) {
            return null;
        }

        return new PreparedEmail(
            recipient: $address,
            mail: new BorrowerUpdateMail("account_{$this->status->value}", $this->body($user, $borrower), route('borrower.dashboard')),
            template: "borrower_email_account_{$this->status->value}",
        );
    }

    public function markSent(): void
    {
        // Nothing to update. The notifications table records the send.
    }

    private function body(User $user, Borrower $borrower): string
    {
        $text = Text::get("borrower.sms_account_{$this->status->value}");

        if ($this->status !== AccountStatus::Active) {
            return $text;
        }

        if ($user->phone_verified_at === null) {
            return $text.' '.Text::get('borrower.apply_phone_unconfirmed');
        }

        // An employer on hold cannot take new advances, and the borrower is never told why
        // (SYSTEM_DESIGN.md section 6.7), so the email does not invite them to apply.
        return $borrower->employer?->acceptsAdvances(LusakaTime::today()) === true
            ? $text.' '.Text::get('borrower_mail.account_active_apply')
            : $text;
    }
}
