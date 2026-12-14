<?php

declare(strict_types=1);

namespace App\Domain\Employers\Mail;

use App\Support\Text;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * The link an employer applicant uses to choose their password after confirming their mobile
 * number (DYN-CR-002, P1-D1). Using it also confirms the email address. Sent straight away
 * and never queued, so the token is never written to a queue payload (CLAUDE.md section 6,
 * rule 13).
 */
final class ApplicantPasswordLink extends Mailable
{
    use Queueable;

    public function __construct(
        public readonly string $name,
        #[\SensitiveParameter]
        public readonly string $url,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: Text::get('employer.mail_applicant_subject'));
    }

    public function content(): Content
    {
        return new Content(view: 'mail.employer-applicant-link');
    }
}
