<?php

declare(strict_types=1);

namespace App\Domain\Notifications\Data;

use Illuminate\Mail\Mailable;

final readonly class PreparedEmail
{
    public function __construct(
        public string $recipient,
        public Mailable $mail,
        // The template name recorded in the notifications table, never the text itself.
        public string $template,
    ) {}
}
