<?php

declare(strict_types=1);

namespace App\Domain\Identity\Mail;

use App\Domain\Identity\Enums\Portal;
use App\Support\Text;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * The link a staff or employer user uses to set or reset their password. Sent straight
 * away and never queued, so the link's token is never written to a queue payload
 * (CLAUDE.md section 6, rule 13).
 */
final class PortalPasswordLink extends Mailable
{
    use Queueable;

    public function __construct(
        public readonly string $name,
        #[\SensitiveParameter]
        public readonly string $url,
        public readonly bool $invitation,
        public readonly Portal $portal = Portal::Staff,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: Text::get($this->portal->lang($this->invitation ? 'mail_invite_subject' : 'mail_reset_subject')));
    }

    public function content(): Content
    {
        return new Content(view: 'mail.portal-password-link', with: ['lang' => $this->portal->prefix()]);
    }
}
