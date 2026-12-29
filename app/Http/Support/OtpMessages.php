<?php

declare(strict_types=1);

namespace App\Http\Support;

use App\Domain\Identity\Exceptions\InvalidOtp;
use App\Domain\Identity\Exceptions\OtpThrottled;
use App\Domain\Identity\Otp\OtpCode;
use App\Domain\Identity\Support\EmailCodes;
use App\Domain\Notifications\Gateways\LocalScreenSmsGateway;
use App\Support\Text;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Session;

final class OtpMessages
{
    /**
     * The wait also goes to the page on its own, so it can count down (HandleInertiaRequests).
     */
    public static function throttled(OtpThrottled $exception): string
    {
        Session::flash('code_wait', ['seconds' => max(1, $exception->retryAfterSeconds), 'tooMany' => ! $exception->tooSoon]);

        if ($exception->tooSoon) {
            $seconds = max(1, $exception->retryAfterSeconds);

            return Text::choice('borrower.code_too_soon', $seconds, ['seconds' => $seconds]);
        }

        $minutes = max(1, (int) ceil($exception->retryAfterSeconds / 60));

        return Text::choice('borrower.code_too_many', $minutes, ['minutes' => $minutes]);
    }

    public static function invalid(InvalidOtp $exception): string
    {
        return match ($exception->reason) {
            InvalidOtp::EXPIRED => Text::get('borrower.code_expired'),
            InvalidOtp::CANCELLED => Text::get('borrower.code_cancelled', ['tries' => Config::integer('identity.otp.max_wrong_tries')]),
            default => EmailCodes::text('code_wrong'),
        };
    }

    /**
     * The same, for a code that went to an email address only.
     */
    public static function localEmailCode(string $challengeId): ?string
    {
        return Config::string('sms.driver') === 'local-screen' && App::environment('local') ? OtpCode::for($challengeId) : null;
    }

    /**
     * The code to show on screen in local development, or null everywhere else.
     */
    public static function localCode(string $phone): ?string
    {
        if (Config::string('sms.driver') !== 'local-screen' || ! App::environment('local')) {
            return null;
        }

        return App::make(LocalScreenSmsGateway::class)->latestFor($phone);
    }
}
