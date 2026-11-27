<?php

declare(strict_types=1);

namespace App\Mail;

use App\Support\Text;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Alert at 80% disk usage (SYSTEM_DESIGN.md section 9). Holds no borrower data.
 */
final class DiskSpaceLow extends Mailable
{
    use Queueable;

    public function __construct(public readonly int $percentUsed) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: Text::get('monitoring.disk_subject'));
    }

    public function content(): Content
    {
        return new Content(view: 'mail.disk-space-low');
    }
}
