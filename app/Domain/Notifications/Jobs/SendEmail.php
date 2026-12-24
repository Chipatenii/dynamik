<?php

declare(strict_types=1);

namespace App\Domain\Notifications\Jobs;

use App\Domain\Notifications\Contracts\EmailMessage;
use App\Domain\Notifications\Data\PreparedEmail;
use App\Domain\Notifications\Enums\NotificationChannel;
use App\Domain\Notifications\Enums\NotificationStatus;
use App\Domain\Notifications\Models\NotificationLog;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Sends one email, retries with back-off and records the outcome in the notifications
 * table (SYSTEM_DESIGN.md section 7).
 */
final class SendEmail implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /**
     * @var list<int>
     */
    public array $backoff = [10, 30];

    public function __construct(public readonly EmailMessage $message) {}

    public function handle(): void
    {
        $email = $this->message->prepare();

        if ($email === null) {
            return;
        }

        try {
            Mail::to($email->recipient)->send($email->mail);
        } catch (Throwable $exception) {
            $this->record($email, NotificationStatus::Failed);

            throw $exception;
        }

        $this->message->markSent();
        $this->record($email, NotificationStatus::Sent);
    }

    private function record(PreparedEmail $email, NotificationStatus $status): void
    {
        NotificationLog::create([
            'channel' => NotificationChannel::Email,
            'template' => $email->template,
            'recipient' => $email->recipient,
            'status' => $status,
        ]);
    }
}
