<?php

declare(strict_types=1);

namespace App\Domain\Identity\Otp;

use App\Domain\Identity\Support\BorrowerAccounts;
use App\Domain\Notifications\Contracts\SmsMessage;
use App\Domain\Notifications\Data\PreparedSms;
use App\Support\Text;
use Illuminate\Support\Facades\Config;

/**
 * Tells the account holder their logins are paused (SECURITY.md item 2). The queued job
 * holds only the user id, and the text holds no personal data (CLAUDE.md section 6, rule 16).
 */
final class AccountLockedSms implements SmsMessage
{
    public function __construct(public readonly int $userId) {}

    public function prepare(): ?PreparedSms
    {
        $user = BorrowerAccounts::find($this->userId);
        $phone = $user?->phoneForSms();

        if ($user === null || $phone === null) {
            return null;
        }

        return new PreparedSms(
            recipient: $phone,
            body: Text::get('borrower.sms_login_locked', [
                'attempts' => Config::integer('identity.lockout.max_failures'),
                'minutes' => Config::integer('identity.lockout.minutes'),
            ]),
            template: 'login_locked',
        );
    }

    public function markSent(): void
    {
        // Nothing to update. The notifications table records the send.
    }
}
