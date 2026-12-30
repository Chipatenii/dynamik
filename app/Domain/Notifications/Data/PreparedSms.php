<?php

declare(strict_types=1);

namespace App\Domain\Notifications\Data;

final readonly class PreparedSms
{
    public function __construct(
        // Null when no SMS may be sent, such as to an unconfirmed number. An email copy still
        // uses the text (PHASES.md P1-R5).
        public ?string $recipient,
        public string $body,
        // The template name recorded in the notifications table, never the text itself.
        public string $template,
    ) {}
}
