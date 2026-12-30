<?php

declare(strict_types=1);

namespace App\Domain\Identity\Notifications;

use App\Domain\Identity\Models\Borrower;
use App\Domain\Notifications\Contracts\SmsMessage;
use App\Domain\Notifications\Jobs\SendEmail;
use App\Domain\Notifications\Jobs\SendSms;

/**
 * Sends a borrower one message by SMS and by email, so they still hear from Dynamik when one
 * of the two services is down (Innocent, 30 Dec 2026). The SMS goes only to a confirmed
 * number and the email only to a confirmed address; each message checks this when it is sent.
 */
final class BorrowerMessage
{
    /**
     * @param  string  $subject  The start of the email subject's key in lang/en/borrower_mail.php.
     */
    public static function send(int $borrowerId, SmsMessage $message, string $subject = 'update'): void
    {
        $userId = (int) Borrower::query()->withoutGlobalScopes()->whereKey($borrowerId)->value('user_id');

        SendSms::dispatch($message)->afterCommit();
        SendEmail::dispatch(new EmailCopy($message, $userId, $subject))->afterCommit();
    }
}
