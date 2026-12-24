<?php

declare(strict_types=1);

namespace App\Mail;

use App\Support\Text;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Alert when advances do not match their ledger (PHASES.md P2-15). Advance and employer numbers only.
 */
final class LedgerMismatch extends Mailable
{
    use Queueable;

    public const SHOWN = 20;

    /**
     * @param  list<int>  $advanceIds
     * @param  list<int>  $employerIds
     */
    public function __construct(public readonly array $advanceIds, public readonly array $employerIds = []) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: Text::get('monitoring.ledger_subject'));
    }

    public function content(): Content
    {
        return new Content(view: 'mail.ledger-mismatch', with: [
            'count' => count($this->advanceIds),
            'numbers' => implode(', ', array_slice($this->advanceIds, 0, self::SHOWN)),
            'employerNumbers' => implode(', ', array_slice($this->employerIds, 0, self::SHOWN)),
        ]);
    }
}
