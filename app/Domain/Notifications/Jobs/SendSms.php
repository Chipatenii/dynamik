<?php

declare(strict_types=1);

namespace App\Domain\Notifications\Jobs;

use App\Domain\Notifications\Contracts\SmsDeliveryStatus;
use App\Domain\Notifications\Contracts\SmsGateway;
use App\Domain\Notifications\Contracts\SmsMessage;
use App\Domain\Notifications\Data\PreparedSms;
use App\Domain\Notifications\Enums\NotificationChannel;
use App\Domain\Notifications\Enums\NotificationStatus;
use App\Domain\Notifications\Models\NotificationLog;
use App\Domain\Notifications\Support\SmsHealth;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Sends one SMS through the gateway, retries with back-off and records the outcome in
 * the notifications table (SYSTEM_DESIGN.md section 7).
 */
final class SendSms implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /**
     * @var list<int>
     */
    public array $backoff = [10, 30];

    public function __construct(public readonly SmsMessage $message) {}

    public function handle(SmsGateway $gateway): void
    {
        $sms = $this->message->prepare();

        if ($sms === null || $sms->recipient === null) {
            return;
        }

        try {
            $reference = $gateway->send($sms->recipient, $sms->body);
        } catch (Throwable $exception) {
            SmsHealth::failed();
            $this->record($sms, NotificationStatus::Failed, null);

            throw $exception;
        }

        SmsHealth::sent();
        $this->message->markSent();
        $log = $this->record($sms, NotificationStatus::Sent, $reference);

        // ExciteSMS has no delivery callbacks, so its answer is fetched later (SYSTEM_DESIGN.md section 7).
        if ($reference !== null && $gateway instanceof SmsDeliveryStatus) {
            CheckSmsDelivery::schedule($log, 0);
        }
    }

    private function record(PreparedSms $sms, NotificationStatus $status, ?string $reference): NotificationLog
    {
        return NotificationLog::create([
            'channel' => NotificationChannel::Sms,
            'template' => $sms->template,
            'recipient' => $sms->recipient,
            'status' => $status,
            'provider_reference' => $reference,
        ]);
    }
}
