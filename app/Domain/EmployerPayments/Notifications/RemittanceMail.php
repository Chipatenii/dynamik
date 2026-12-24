<?php

declare(strict_types=1);

namespace App\Domain\EmployerPayments\Notifications;

use App\Support\Text;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * One email about an employer's payment or hold (PHASES.md P2-E3 to P2-E5). The queued
 * payload holds the company name and dates only.
 */
final class RemittanceMail extends Mailable implements ShouldQueue
{
    use Queueable;
    use SerializesModels;

    public function __construct(
        // admin or employer, which lang file the wording comes from.
        public readonly string $audience,
        // proof, late, final, unanswered, hold or lifted.
        public readonly string $event,
        public readonly string $company,
        public readonly string $payday,
        public readonly string $holdOn,
        public readonly string $link,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: Text::get("{$this->audience}.mail_remittance_{$this->event}_subject"));
    }

    public function content(): Content
    {
        return new Content(view: 'mail.account-update', with: [
            'text' => Text::get("{$this->audience}.mail_remittance_{$this->event}_text", ['company' => $this->company, 'date' => $this->payday, 'hold_date' => $this->holdOn]),
            'button' => Text::get("{$this->audience}.mail_account_button"),
        ]);
    }
}
