<?php

declare(strict_types=1);

namespace App\Domain\Notifications\Jobs;

use App\Domain\Notifications\Contracts\SmsDeliveryStatus;
use App\Domain\Notifications\Contracts\SmsGateway;
use App\Domain\Notifications\Enums\NotificationStatus;
use App\Domain\Notifications\Models\NotificationLog;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Config;

/**
 * Asks the provider what became of a sent SMS, as ExciteSMS has no delivery callbacks
 * (SYSTEM_DESIGN.md section 7). Runs at each time in sms.delivery_checks_after_minutes
 * until the message is delivered. Holds only the notification's ID. Only "Delivered" is
 * documented, so any other word is kept as the provider gave it and the row stays sent.
 */
final class CheckSmsDelivery implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public int $backoff = 60;

    /**
     * @param  int  $check  Which of the configured checks this is, from 0.
     */
    public function __construct(public readonly int $notificationId, public readonly int $check = 0) {}

    public static function schedule(NotificationLog $log, int $check): void
    {
        $delays = self::delays();

        if (! isset($delays[$check]) || $log->created_at === null) {
            return;
        }

        self::dispatch($log->id, $check)->delay($log->created_at->addMinutes($delays[$check]));
    }

    public function handle(SmsGateway $gateway): void
    {
        $log = NotificationLog::query()->find($this->notificationId);

        if (! $gateway instanceof SmsDeliveryStatus || $log === null || $log->status !== NotificationStatus::Sent || $log->provider_reference === null) {
            return;
        }

        $status = $gateway->status($log->provider_reference);

        $log->provider_status = mb_substr($status, 0, 32);
        $log->status_checked_at = now()->toImmutable();

        if (strcasecmp($status, 'Delivered') === 0) {
            $log->status = NotificationStatus::Delivered;
        }

        $log->save();

        if ($log->status !== NotificationStatus::Delivered) {
            self::schedule($log, $this->check + 1);
        }
    }

    /**
     * @return list<int>
     */
    private static function delays(): array
    {
        $delays = Config::array('sms.delivery_checks_after_minutes');

        return array_values(array_filter($delays, 'is_int'));
    }
}
