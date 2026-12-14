<?php

declare(strict_types=1);

namespace App\Domain\Employers\Notifications;

use App\Domain\Employers\Models\Employer;
use App\Support\Text;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Tells the applicant that Dynamik set up their employer and they can use the employer
 * portal (PHASES.md P1-D5). It names the company only.
 */
final class EmployerReadyMail extends Mailable implements ShouldQueue
{
    use Queueable;
    use SerializesModels;

    public function __construct(
        public readonly Employer $employer,
        public readonly string $link,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: Text::get('employer.mail_employer_ready_subject'));
    }

    public function content(): Content
    {
        return new Content(view: 'mail.account-update', with: [
            'text' => Text::get('employer.mail_employer_ready_text', ['company' => $this->employer->name]),
            'button' => Text::get('employer.mail_account_button'),
        ]);
    }
}
