<?php

declare(strict_types=1);

namespace App\Domain\Identity\Actions;

use App\Domain\Identity\Enums\OtpPurpose;
use App\Domain\Identity\Exceptions\InvalidOtp;
use App\Domain\Identity\Otp\OtpChallenge;
use App\Domain\Identity\Otp\OtpChallengeStore;
use App\Domain\Identity\Otp\OtpCode;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Checks an SMS code. A code works once, and the fifth wrong try cancels it.
 */
final class VerifyOtp
{
    public function __construct(private readonly OtpChallengeStore $challenges) {}

    /**
     * @throws InvalidOtp
     */
    public function handle(string $challengeId, OtpPurpose $purpose, #[\SensitiveParameter] string $code): OtpChallenge
    {
        $challenge = $this->challenges->find($challengeId);

        if ($challenge === null || $challenge->purpose !== $purpose) {
            throw InvalidOtp::expired();
        }

        $triesKey = 'otp-tries:'.$challenge->id;

        if ($challenge->codeHash !== null && hash_equals($challenge->codeHash, OtpCode::hash($challenge->id, $code))) {
            $this->challenges->forget($challenge->id);
            RateLimiter::clear($triesKey);

            return $challenge;
        }

        RateLimiter::hit($triesKey, Config::integer('identity.otp.expires_after_minutes') * 60);

        if (RateLimiter::attempts($triesKey) >= Config::integer('identity.otp.max_wrong_tries')) {
            $this->challenges->forget($challenge->id);
            RateLimiter::clear($triesKey);

            throw InvalidOtp::cancelled();
        }

        throw InvalidOtp::wrong();
    }
}
