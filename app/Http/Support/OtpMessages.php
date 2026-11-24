<?php

declare(strict_types=1);

namespace App\Http\Support;

use App\Domain\Identity\Exceptions\InvalidOtp;
use App\Domain\Identity\Exceptions\OtpThrottled;
use App\Domain\Notifications\Gateways\LocalScreenSmsGateway;
use App\Support\Text;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Config;

final class OtpMessages
{
    public static function throttled(OtpThrottled $exception): string
    {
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
            default => Text::get('borrower.code_wrong'),
        };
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
