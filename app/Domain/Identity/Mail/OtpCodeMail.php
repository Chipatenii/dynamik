<?php

declare(strict_types=1);

namespace App\Domain\Identity\Mail;

use App\Support\Text;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * An OTP email contains the code only (CLAUDE.md section 6, rule 16). It is built and sent
 * inside the SendEmail job and never queued itself, as its payload would hold the code.
 */
final class OtpCodeMail extends Mailable
{
    public function __construct(#[\SensitiveParameter] public readonly string $code) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: Text::get('codes.email_subject'));
    }

    public function content(): Content
    {
        return new Content(view: 'mail.otp-code');
    }
}
