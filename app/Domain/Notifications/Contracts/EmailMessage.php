<?php

declare(strict_types=1);

namespace App\Domain\Notifications\Contracts;

use App\Domain\Notifications\Data\PreparedEmail;

/**
 * An email the SendEmail job builds when it runs, so the queued payload holds only a
 * reference and never personal data or codes (CLAUDE.md section 6, rule 13).
 */
interface EmailMessage
{
    /**
     * The recipient and email, or null when there is nothing to send any more.
     */
    public function prepare(): ?PreparedEmail;

    /**
     * Called once the mail server has accepted the email.
     */
    public function markSent(): void;
}
