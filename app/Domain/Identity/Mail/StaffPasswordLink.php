<?php

declare(strict_types=1);

namespace App\Domain\Identity\Mail;

use App\Support\Text;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * The link a staff member uses to set or reset their password. Sent straight away and
 * never queued, so the link's token is never written to a queue payload
 * (CLAUDE.md section 6, rule 13).
 */
final class StaffPasswordLink extends Mailable
{
    use Queueable;

    public function __construct(
        public readonly string $name,
        #[\SensitiveParameter]
        public readonly string $url,
        public readonly bool $invitation,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: Text::get($this->invitation ? 'admin.mail_invite_subject' : 'admin.mail_reset_subject'));
    }

    public function content(): Content
    {
        return new Content(view: 'mail.staff-password-link');
    }
}
