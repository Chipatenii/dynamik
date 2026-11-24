<?php

declare(strict_types=1);

namespace App\Domain\Notifications\Contracts;

use App\Domain\Notifications\Data\PreparedSms;

/**
 * A message the SendSms job builds when it runs, so the queued payload holds only a
 * reference and never personal data or codes (CLAUDE.md section 6, rule 13).
 */
interface SmsMessage
{
    /**
     * The recipient and text, or null when there is nothing to send any more.
     */
    public function prepare(): ?PreparedSms;

    /**
     * Called once the gateway has accepted the message.
     */
    public function markSent(): void;
}
