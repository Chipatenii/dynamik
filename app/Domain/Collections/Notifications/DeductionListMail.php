<?php

declare(strict_types=1);

namespace App\Domain\Collections\Notifications;

use App\Domain\Collections\Models\DeductionSchedule;
use App\Support\LusakaTime;
use App\Support\Text;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Tells an employer's portal users that a payday's deduction list is ready (PHASES.md P2-11).
 * No names or amounts, which are only in the portal.
 */
final class DeductionListMail extends Mailable implements ShouldQueue
{
    use Queueable;
    use SerializesModels;

    public function __construct(public readonly DeductionSchedule $schedule, public readonly string $link) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: Text::get('employer.mail_deduction_list_subject'));
    }

    public function content(): Content
    {
        return new Content(view: 'mail.account-update', with: [
            'lang' => 'employer',
            'text' => Text::get('employer.mail_deduction_list_text', ['date' => LusakaTime::formatForText($this->schedule->payday)]),
            'button' => Text::get('employer.mail_account_button'),
        ]);
    }
}
