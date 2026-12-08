<?php

declare(strict_types=1);

namespace App\Domain\Applications\Notifications;

use App\Domain\Payouts\Models\PayoutAccount;
use App\Support\Text;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Tells Accounts a borrower added a mobile money number to check. The number itself is
 * never in the email (CLAUDE.md section 6, rule 13).
 */
final class PayoutAccountMail extends Mailable implements ShouldQueue
{
    use Queueable;
    use SerializesModels;

    public function __construct(public readonly PayoutAccount $account) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: Text::get('admin.mail_payout_account_subject'));
    }

    public function content(): Content
    {
        $account = PayoutAccount::query()->with('borrower.user')->findOrFail($this->account->id);

        return new Content(view: 'mail.account-update', with: [
            'lang' => 'admin',
            'text' => Text::get('admin.mail_payout_account_text', ['name' => $account->borrower->user->name]),
            'link' => route('admin.payouts.index'),
            'button' => Text::get('admin.mail_account_button'),
        ]);
    }
}
