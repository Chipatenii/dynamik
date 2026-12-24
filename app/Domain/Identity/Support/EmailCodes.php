<?php

declare(strict_types=1);

namespace App\Domain\Identity\Support;

use App\Support\Text;
use Illuminate\Support\Facades\Config;
use RuntimeException;

/**
 * The switch for borrower email and email codes (PHASES.md P1-R5). It stays off until
 * Infratel confirms Zambian hosting and SMTP access (SYSTEM_DESIGN.md section 10, question 2).
 * While it is off, borrowers sign up and log in with their mobile number only.
 */
final class EmailCodes
{
    public static function enabled(): bool
    {
        return Config::boolean('identity.email_codes');
    }

    /**
     * A borrower message, in the wording that fits codes sent by SMS and email when the
     * switch is on.
     *
     * @param  array<string, string|int>  $replace
     */
    public static function text(string $key, array $replace = []): string
    {
        return Text::get('borrower.'.$key.(self::enabled() ? '_any' : ''), $replace);
    }

    /**
     * Codes must never be written to a log or silently thrown away, which would lock every
     * borrower out, so only real sending is allowed outside local development and tests.
     */
    public static function guardMailer(string $environment, bool $enabled, string $mailer): void
    {
        $allowed = in_array($environment, ['local', 'testing'], true) ? ['smtp', 'array'] : ['smtp'];

        if ($enabled && ! in_array($mailer, $allowed, true)) {
            throw new RuntimeException('EMAIL_CODES_ENABLED=true needs MAIL_MAILER=smtp.');
        }
    }
}
