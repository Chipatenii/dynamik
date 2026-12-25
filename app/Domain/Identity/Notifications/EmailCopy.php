<?php

declare(strict_types=1);

namespace App\Domain\Identity\Notifications;

use App\Domain\Identity\Mail\BorrowerUpdateMail;
use App\Domain\Identity\Models\User;
use App\Domain\Notifications\Contracts\EmailMessage;
use App\Domain\Notifications\Contracts\SmsMessage;
use App\Domain\Notifications\Data\PreparedEmail;

/**
 * The email copy of a borrower's SMS (PHASES.md P2-13), with the same text. It is sent only
 * once borrower email is switched on and to a confirmed address (P1-R5). The queued job
 * holds only IDs.
 */
final class EmailCopy implements EmailMessage
{
    public function __construct(
        public readonly SmsMessage $message,
        public readonly int $userId,
        // The end of the subject's key in lang/en/borrower_mail.php.
        public readonly string $subject,
    ) {}

    public function prepare(): ?PreparedEmail
    {
        $address = User::query()->find($this->userId)?->emailForCodes();
        $sms = $address === null ? null : $this->message->prepare();

        return $address === null || $sms === null ? null : new PreparedEmail(
            recipient: $address,
            mail: new BorrowerUpdateMail($this->subject, $sms->body, route('borrower.dashboard')),
            template: "borrower_email_{$this->subject}",
        );
    }

    public function markSent(): void
    {
        // Nothing to update. The notifications table records the send.
    }
}
