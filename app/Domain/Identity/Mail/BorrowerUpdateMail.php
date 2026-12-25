<?php

declare(strict_types=1);

namespace App\Domain\Identity\Mail;

use App\Support\Text;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * An update for a borrower (PHASES.md P2-13). It is built and sent inside the SendEmail job
 * and never queued itself, as its payload would hold the amounts.
 */
final class BorrowerUpdateMail extends Mailable
{
    public function __construct(private readonly string $about, private readonly string $body, private readonly string $url) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: Text::get("borrower_mail.{$this->about}_subject"));
    }

    public function content(): Content
    {
        return new Content(view: 'mail.account-update', with: [
            'text' => $this->body,
            'link' => $this->url,
            'button' => Text::get('borrower_mail.account_button'),
        ]);
    }
}
