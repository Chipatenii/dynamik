<?php

declare(strict_types=1);

namespace App\Domain\Identity\Otp;

use Illuminate\Support\Facades\Config;

final class OtpCode
{
    /**
     * The code for one challenge. It is worked out from the app key and the challenge's
     * random 128-bit ID, so the SMS and email jobs send the same code without it ever being
     * stored or queued. The ID stays on the server and is never shown to the visitor.
     */
    public static function for(string $challengeId): string
    {
        $digits = Config::integer('identity.otp.digits');
        // 60 bits, so every code is as likely as any other.
        $number = (int) hexdec(substr(hash_hmac('sha256', 'otp-code|'.$challengeId, Config::string('app.key')), 0, 15));

        return str_pad((string) ($number % (10 ** $digits)), $digits, '0', STR_PAD_LEFT);
    }

    /**
     * Keyed with the app key and tied to one challenge, so a stored hash is useless on its own.
     */
    public static function hash(string $challengeId, #[\SensitiveParameter] string $code): string
    {
        return hash_hmac('sha256', $challengeId.'|'.$code, Config::string('app.key'));
    }
}
