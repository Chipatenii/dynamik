<?php

declare(strict_types=1);

namespace App\Domain\Identity\Actions;

use App\Domain\Identity\Enums\OtpPurpose;
use App\Domain\Identity\Exceptions\OtpThrottled;
use App\Domain\Identity\Otp\OtpChallenge;
use App\Domain\Identity\Otp\OtpChallengeStore;
use App\Domain\Identity\Otp\OtpSms;
use App\Domain\Notifications\Jobs\SendSms;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Starts an SMS code check and queues the SMS on the high-priority queue
 * (SYSTEM_DESIGN.md section 7). Rate limited per number and per visitor
 * (CLAUDE.md section 6, rule 6).
 */
final class RequestOtp
{
    public function __construct(private readonly OtpChallengeStore $challenges) {}

    /**
     * @throws OtpThrottled
     */
    public function handle(OtpPurpose $purpose, string $phone, ?int $userId, string $visitor, bool $deliver = true): OtpChallenge
    {
        $window = Config::integer('identity.otp.limit_window_minutes') * 60;
        $numberKey = 'otp-number:'.hash('sha256', $phone);
        $cooldownKey = 'otp-cooldown:'.hash('sha256', $phone);
        $visitorKey = 'otp-visitor:'.hash('sha256', $visitor);

        if (RateLimiter::tooManyAttempts($cooldownKey, 1)) {
            throw OtpThrottled::tooSoon(RateLimiter::availableIn($cooldownKey));
        }

        foreach ([
            $numberKey => Config::integer('identity.otp.max_codes_per_number'),
            $visitorKey => Config::integer('identity.otp.max_codes_per_visitor'),
        ] as $key => $limit) {
            if (RateLimiter::tooManyAttempts($key, $limit)) {
                throw OtpThrottled::tooMany(RateLimiter::availableIn($key));
            }
        }

        RateLimiter::hit($cooldownKey, Config::integer('identity.otp.resend_after_seconds'));
        RateLimiter::hit($numberKey, $window);
        RateLimiter::hit($visitorKey, $window);

        $challenge = $this->challenges->create($purpose, $phone, $userId, $deliver);

        if ($deliver) {
            SendSms::dispatch(new OtpSms($challenge->id))->onQueue(Config::string('sms.otp_queue'));
        }

        return $challenge;
    }
}
