<?php

declare(strict_types=1);

namespace App\Domain\Employers\Notifications;

use App\Domain\Employers\Models\EmployerApplication;
use App\Support\Text;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * An employer application update (SYSTEM_DESIGN.md section 6.6) for the approvers or the
 * applicant. The queued payload holds only the application's ID; the company name is read
 * when the email is built. Reasons and documents stay in the portals.
 */
final class EmployerApplicationMail extends Mailable implements ShouldQueue
{
    use Queueable;
    use SerializesModels;

    public function __construct(
        public readonly EmployerApplication $application,
        // admin or employer, which lang file the wording comes from.
        public readonly string $audience,
        // submitted, changes_requested, rejected or approved.
        public readonly string $event,
        public readonly string $link,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: Text::get("{$this->audience}.mail_application_{$this->event}_subject"));
    }

    public function content(): Content
    {
        return new Content(view: 'mail.account-update', with: [
            'text' => Text::get("{$this->audience}.mail_application_{$this->event}_text", [
                'company' => (string) $this->application->legal_name,
            ]),
            'button' => Text::get("{$this->audience}.mail_application_button"),
        ]);
    }
}
