<?php

declare(strict_types=1);

namespace App\Domain\Identity\Actions;

use App\Domain\Identity\Enums\OtpPurpose;
use App\Domain\Identity\Exceptions\OtpThrottled;
use App\Domain\Identity\Otp\OtpChallenge;
use App\Domain\Identity\Otp\OtpChallengeStore;
use App\Domain\Identity\Otp\OtpEmail;
use App\Domain\Identity\Otp\OtpSms;
use App\Domain\Identity\Support\BorrowerAccounts;
use App\Domain\Notifications\Jobs\SendEmail;
use App\Domain\Notifications\Jobs\SendSms;
use App\Domain\Notifications\Support\SmsHealth;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Starts a code check and queues the messages on the high-priority queue
 * (SYSTEM_DESIGN.md section 7). Rate limited per number and per visitor
 * (CLAUDE.md section 6, rule 6).
 */
final class RequestOtp
{
    public function __construct(private readonly OtpChallengeStore $challenges) {}

    /**
     * A code to the mobile number and, once the account has a confirmed email address, the
     * same code to that address at the same time (PHASES.md P1-R5). Both count as one code.
     *
     * It goes by email only while SMS is failing, or when the account's number is not confirmed.
     *
     * @throws OtpThrottled
     */
    public function handle(OtpPurpose $purpose, string $phone, ?int $userId, string $visitor, bool $deliver = true): OtpChallenge
    {
        $this->limit([$phone], $phone, $visitor);

        $user = $deliver && $userId !== null ? BorrowerAccounts::find($userId) : null;
        $email = $user?->emailForCodes();
        $smsTo = $user === null ? $phone : $user->phoneForSms();

        if ($email !== null && SmsHealth::paused()) {
            $smsTo = null;
        }

        $challenge = $this->challenges->create($purpose, $smsTo, $userId, $deliver, $email);

        if ($deliver && $smsTo !== null) {
            SendSms::dispatch(new OtpSms($challenge->id))->onQueue(Config::string('sms.otp_queue'));
        }

        if ($email !== null) {
            SendEmail::dispatch(new OtpEmail($challenge->id))->onQueue(Config::string('sms.otp_queue'));
        }

        return $challenge;
    }

    /**
     * A code to an email address only, to prove the borrower owns it. It counts towards the
     * mobile number's limit too (SECURITY.md item 7), and has its own wait between codes, so
     * it can go out together with the SMS code.
     *
     * @throws OtpThrottled
     */
    public function confirmEmail(string $email, string $phone, ?int $userId, string $visitor): OtpChallenge
    {
        $this->limit([$phone, $email], $email, $visitor);

        $challenge = $this->challenges->create(OtpPurpose::EmailConfirmation, null, $userId, true, $email);
        SendEmail::dispatch(new OtpEmail($challenge->id))->onQueue(Config::string('sms.otp_queue'));

        return $challenge;
    }

    /**
     * A code to a mobile number only, to prove the borrower owns it (Innocent, 29 Dec 2026).
     *
     * @param  int|null  $userId  Null at sign-up, when the account does not exist yet.
     *
     * @throws OtpThrottled
     */
    public function confirmPhone(string $phone, ?int $userId, string $visitor): OtpChallenge
    {
        $this->limit([$phone], $phone, $visitor);
        $challenge = $this->challenges->create(OtpPurpose::PhoneConfirmation, $phone, $userId, true);
        SendSms::dispatch(new OtpSms($challenge->id))->onQueue(Config::string('sms.otp_queue'));

        return $challenge;
    }

    /**
     * Two codes at once for an employer sign-up, one by SMS and one by email, so it can finish
     * while either service is down (Innocent, 30 Dec 2026). They differ, so the one typed shows
     * which contact is proven. While SMS is failing only the email goes out.
     *
     * @return non-empty-list<OtpChallenge>
     *
     * @throws OtpThrottled
     */
    public function employerSignUp(string $phone, string $email, string $visitor): array
    {
        $this->limit([$phone, $email], $phone, $visitor);
        $queue = Config::string('sms.otp_queue');

        $byEmail = $this->challenges->create(OtpPurpose::EmployerRegistration, null, null, true, $email);
        SendEmail::dispatch(new OtpEmail($byEmail->id))->onQueue($queue);

        if (SmsHealth::paused()) {
            return [$byEmail];
        }

        $bySms = $this->challenges->create(OtpPurpose::EmployerRegistration, $phone, null, true);
        SendSms::dispatch(new OtpSms($bySms->id))->onQueue($queue);

        return [$byEmail, $bySms];
    }

    /**
     * @param  list<string>  $recipients  Each has its own limit on codes.
     *
     * @throws OtpThrottled
     */
    private function limit(array $recipients, string $waitsFor, string $visitor): void
    {
        $window = Config::integer('identity.otp.limit_window_minutes') * 60;
        $cooldownKey = 'otp-cooldown:'.hash('sha256', $waitsFor);

        if (RateLimiter::tooManyAttempts($cooldownKey, 1)) {
            throw OtpThrottled::tooSoon(RateLimiter::availableIn($cooldownKey));
        }

        $limits = ['otp-visitor:'.hash('sha256', $visitor) => Config::integer('identity.otp.max_codes_per_visitor')];

        foreach ($recipients as $recipient) {
            $limits['otp-number:'.hash('sha256', $recipient)] = Config::integer('identity.otp.max_codes_per_number');
        }

        foreach ($limits as $key => $limit) {
            if (RateLimiter::tooManyAttempts($key, $limit)) {
                throw OtpThrottled::tooMany(RateLimiter::availableIn($key));
            }
        }

        RateLimiter::hit($cooldownKey, Config::integer('identity.otp.resend_after_seconds'));

        foreach (array_keys($limits) as $key) {
            RateLimiter::hit($key, $window);
        }
    }
}
