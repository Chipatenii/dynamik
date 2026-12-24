<?php

declare(strict_types=1);

namespace App\Domain\Identity\Notifications;

use App\Domain\Identity\Models\Borrower;
use App\Support\Text;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * An account update for Dynamik staff or an employer's portal users (SYSTEM_DESIGN.md
 * section 6.1). The queued payload holds only the borrower's ID; the name is read when
 * the email is built. No NRC, document or financial detail is ever included.
 */
final class AccountUpdateMail extends Mailable implements ShouldQueue
{
    use Queueable;
    use SerializesModels;

    public function __construct(
        public readonly Borrower $borrower,
        // admin or employer, which lang file the wording comes from.
        public readonly string $audience,
        // registered, employer_confirmed, employer_rejected, activated, lender_rejected or left.
        public readonly string $event,
        public readonly string $link,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: Text::get("{$this->audience}.mail_account_{$this->event}_subject"));
    }

    public function content(): Content
    {
        return new Content(view: 'mail.account-update', with: [
            'lang' => $this->audience,
            'text' => Text::get("{$this->audience}.mail_account_{$this->event}_text", [
                'name' => $this->borrower->user->name,
                'number' => (string) $this->borrower->employee_number,
                'employer' => (string) $this->borrower->employer?->name,
            ]),
            'button' => Text::get("{$this->audience}.mail_account_button"),
        ]);
    }
}
