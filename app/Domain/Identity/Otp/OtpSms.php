<?php

declare(strict_types=1);

namespace App\Domain\Identity\Otp;

use App\Domain\Notifications\Contracts\SmsMessage;
use App\Domain\Notifications\Data\PreparedSms;

/**
 * The SMS code message. The queued job holds only the challenge id. The code is made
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

        if ($challenge === null || ! $challenge->deliver || $challenge->sent) {
            return null;
        }

        // A retry after a failed send makes a fresh code, since the last one never arrived.
        $code = OtpCode::generate();
        $store->save($challenge->withCodeHash(OtpCode::hash($challenge->id, $code)));

        // CLAUDE.md section 6, rule 16: an OTP SMS contains the code only.
        return new PreparedSms(
            recipient: $challenge->phone,
            body: $code,
            template: 'otp_'.$challenge->purpose->value,
        );
    }

    public function markSent(): void
    {
        $store = app(OtpChallengeStore::class);
        $challenge = $store->find($this->challengeId);

        if ($challenge !== null) {
            $store->save($challenge->asSent());
        }
    }
}
