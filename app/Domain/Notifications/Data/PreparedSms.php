<?php

declare(strict_types=1);

namespace App\Domain\Notifications\Data;

final readonly class PreparedSms
{
    public function __construct(
        public string $recipient,
        public string $body,
        // The template name recorded in the notifications table, never the text itself.
        public string $template,
    ) {}
}
