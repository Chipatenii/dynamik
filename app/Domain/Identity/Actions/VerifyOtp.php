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
 * Checks a code sent by SMS or email. A code works once, and the fifth wrong try cancels it.
 */
final class VerifyOtp
{
    public function __construct(private readonly OtpChallengeStore $challenges) {}

    /**
     * @throws InvalidOtp
     */
    public function handle(string $challengeId, OtpPurpose $purpose, #[\SensitiveParameter] string $code): OtpChallenge
    {
        return $this->either([$challengeId], $purpose, $code);
    }

    /**
     * Checks one typed code against several sent together, each to its own contact. The right
     * one is returned, so the caller knows which contact is proven, and all of them stop
     * working. A wrong try counts against every one, so sending two never gives extra tries.
     *
     * @param  list<string>  $challengeIds
     *
     * @throws InvalidOtp
     */
    public function either(array $challengeIds, OtpPurpose $purpose, #[\SensitiveParameter] string $code): OtpChallenge
    {
        $open = array_values(array_filter(
            array_map($this->challenges->find(...), $challengeIds),
            static fn (?OtpChallenge $challenge): bool => $challenge !== null && $challenge->purpose === $purpose,
        ));

        if ($open === []) {
            throw InvalidOtp::expired();
        }

        foreach ($open as $challenge) {
            if ($challenge->codeHash !== null && hash_equals($challenge->codeHash, OtpCode::hash($challenge->id, $code))) {
                $this->close($open);

                return $challenge;
            }
        }

        $tries = 0;

        foreach ($open as $challenge) {
            $key = self::triesKey($challenge);
            RateLimiter::hit($key, Config::integer('identity.otp.expires_after_minutes') * 60);
            $tries = max($tries, RateLimiter::attempts($key));
        }

        if ($tries >= Config::integer('identity.otp.max_wrong_tries')) {
            $this->close($open);

            throw InvalidOtp::cancelled();
        }

        throw InvalidOtp::wrong();
    }

    /**
     * @param  list<OtpChallenge>  $challenges
     */
    private function close(array $challenges): void
    {
        foreach ($challenges as $challenge) {
            $this->challenges->forget($challenge->id);
            RateLimiter::clear(self::triesKey($challenge));
        }
    }

    private static function triesKey(OtpChallenge $challenge): string
    {
        return 'otp-tries:'.$challenge->id;
    }
}
