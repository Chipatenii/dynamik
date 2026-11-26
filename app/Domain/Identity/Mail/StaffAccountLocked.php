<?php

declare(strict_types=1);

namespace App\Domain\Identity\Mail;

use App\Support\Text;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Tells a staff member their login is paused after 5 failed attempts (SECURITY.md item 2).
 */
final class StaffAccountLocked extends Mailable
{
    use Queueable;

    public function __construct(
        public readonly string $name,
        public readonly int $attempts,
        public readonly int $minutes,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: Text::get('admin.mail_locked_subject'));
    }

    public function content(): Content
    {
        return new Content(view: 'mail.staff-account-locked');
    }
}
