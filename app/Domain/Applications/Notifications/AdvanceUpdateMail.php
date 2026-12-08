<?php

declare(strict_types=1);

namespace App\Domain\Applications\Notifications;

use App\Domain\Applications\Models\Advance;
use App\Support\Text;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * An advance update for Dynamik staff or an employer's portal users (SYSTEM_DESIGN.md
 * section 6.2). The queued payload holds only the advance's ID; the name is read when the
 * email is built. No NRC, salary, account number or amount is ever included.
 */
final class AdvanceUpdateMail extends Mailable implements ShouldQueue
{
    use Queueable;
    use SerializesModels;

    public function __construct(
        public readonly Advance $advance,
        // admin or employer, which lang file the wording comes from.
        public readonly string $audience,
        public readonly string $event,
        public readonly string $link,
        // The failed rules, named, for Officer review.
        public readonly string $rules = '',
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: Text::get("{$this->audience}.mail_advance_{$this->event}_subject"));
    }

    public function content(): Content
    {
        $advance = Advance::query()->withoutGlobalScopes()->with(['borrower.user', 'employer'])->findOrFail($this->advance->id);

        return new Content(view: 'mail.account-update', with: [
            'lang' => $this->audience,
            'text' => Text::get("{$this->audience}.mail_advance_{$this->event}_text", [
                'name' => $advance->borrower->user->name,
                'number' => (string) $advance->borrower->employee_number,
                'employer' => $advance->employer->name,
                'rules' => $this->rules,
            ]),
            'button' => Text::get("{$this->audience}.mail_account_button"),
        ]);
    }
}
