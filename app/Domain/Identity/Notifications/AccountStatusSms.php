<?php

declare(strict_types=1);

namespace App\Domain\Identity\Notifications;

use App\Domain\Identity\Models\User;
use App\Domain\Notifications\Contracts\SmsMessage;
use App\Domain\Notifications\Data\PreparedSms;
use App\Support\Text;

/**
 * An account update by SMS (SYSTEM_DESIGN.md section 6.1). The queued job holds only the
 * user id and a template name, and the text carries no personal or financial details
 * (CLAUDE.md section 6, rule 16).
 */
final class AccountStatusSms implements SmsMessage
{
    public function __construct(
        public readonly int $userId,
        // A key in a lang file, such as borrower.sms_account_active.
        public readonly string $template,
    ) {}

    public function prepare(): ?PreparedSms
    {
        $user = User::query()->find($this->userId);
        $phone = $user?->phoneForSms();

        if (! $user instanceof User || $phone === null || ! $user->is_active) {
            return null;
        }

        return new PreparedSms(recipient: $phone, body: Text::get($this->template), template: str_replace('.', '_', $this->template));
    }

    public function markSent(): void
    {
        // Nothing to update. The notifications table records the send.
    }
}
