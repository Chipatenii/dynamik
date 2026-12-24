<?php

declare(strict_types=1);

namespace App\Mail;

use App\Support\Backup\BackupStep;
use App\Support\LusakaTime;
use App\Support\Text;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Sent when a backup fails (SYSTEM_DESIGN.md section 9). Holds no borrower data.
 */
final class BackupFailedAlert extends Mailable
{
    use Queueable;

    public function __construct(public readonly BackupStep $step, public readonly ?CarbonImmutable $lastFinished) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: Text::get('monitoring.backup_subject'));
    }

    public function content(): Content
    {
        return new Content(view: 'mail.backup-failed', with: [
            'failure' => $this->step->alert(),
            'lastDate' => $this->lastFinished === null ? null : LusakaTime::formatForText($this->lastFinished),
        ]);
    }
}
