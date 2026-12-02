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
 * Tells a staff or employer user their login is paused after 5 failed attempts
 * (SECURITY.md item 2).
 */
final class PortalAccountLocked extends Mailable
{
    use Queueable;

    public function __construct(
        public readonly string $name,
        public readonly int $attempts,
        public readonly int $minutes,
        public readonly Portal $portal = Portal::Staff,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: Text::get($this->portal->lang('mail_locked_subject')));
    }

    public function content(): Content
    {
        return new Content(view: 'mail.portal-account-locked', with: ['lang' => $this->portal->prefix()]);
    }
}
