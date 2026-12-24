<?php

declare(strict_types=1);

namespace App\Domain\Identity\Otp;

use App\Domain\Notifications\Contracts\SmsMessage;
use App\Domain\Notifications\Data\PreparedSms;
use App\Domain\Notifications\Enums\NotificationChannel;

/**
 * The SMS code message. The queued job holds only the challenge id. The code is worked out
 * here, when the job runs, so it never appears in a queue payload or a log
 * (CLAUDE.md section 6, rule 13).
 */
final class OtpSms implements SmsMessage
{
    public function __construct(public readonly string $challengeId) {}

    public function prepare(): ?PreparedSms
    {
        $store = app(OtpChallengeStore::class);
        $challenge = $store->find($this->challengeId);

        if ($challenge === null || ! $challenge->deliver || $challenge->phone === null || $store->wasSent($challenge->id, NotificationChannel::Sms)) {
            return null;
        }

        // CLAUDE.md section 6, rule 16: an OTP SMS contains the code only.
        return new PreparedSms(
            recipient: $challenge->phone,
            body: OtpCode::for($challenge->id),
            template: 'otp_'.$challenge->purpose->value,
        );
    }

    public function markSent(): void
    {
        app(OtpChallengeStore::class)->markSent($this->challengeId, NotificationChannel::Sms);
    }
}
