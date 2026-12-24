<?php

declare(strict_types=1);

namespace App\Domain\Identity\Otp;

use App\Domain\Identity\Mail\OtpCodeMail;
use App\Domain\Notifications\Contracts\EmailMessage;
use App\Domain\Notifications\Data\PreparedEmail;
use App\Domain\Notifications\Enums\NotificationChannel;

/**
 * The email copy of a code (PHASES.md P1-R5). Like OtpSms, the queued job holds only the
 * challenge id, and both copies carry the same code.
 */
final class OtpEmail implements EmailMessage
{
    public function __construct(public readonly string $challengeId) {}

    public function prepare(): ?PreparedEmail
    {
        $store = app(OtpChallengeStore::class);
        $challenge = $store->find($this->challengeId);

        if ($challenge === null || ! $challenge->deliver || $challenge->email === null || $store->wasSent($challenge->id, NotificationChannel::Email)) {
            return null;
        }

        return new PreparedEmail(
            recipient: $challenge->email,
            mail: new OtpCodeMail(OtpCode::for($challenge->id)),
            template: 'otp_'.$challenge->purpose->value,
        );
    }

    public function markSent(): void
    {
        app(OtpChallengeStore::class)->markSent($this->challengeId, NotificationChannel::Email);
    }
}
