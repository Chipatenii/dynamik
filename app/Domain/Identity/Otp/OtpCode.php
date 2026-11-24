<?php

declare(strict_types=1);

namespace App\Domain\Identity\Otp;

use Illuminate\Support\Facades\Config;

final class OtpCode
{
    public static function generate(): string
    {
        $digits = Config::integer('identity.otp.digits');

        return str_pad((string) random_int(0, (10 ** $digits) - 1), $digits, '0', STR_PAD_LEFT);
    }

    /**
     * Keyed with the app key and tied to one challenge, so a stored hash is useless on its own.
     */
    public static function hash(string $challengeId, #[\SensitiveParameter] string $code): string
    {
        return hash_hmac('sha256', $challengeId.'|'.$code, Config::string('app.key'));
    }
}
