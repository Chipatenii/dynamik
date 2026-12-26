<?php

declare(strict_types=1);

namespace App\Domain\Identity\Support;

use App\Domain\Notifications\Gateways\MicrosoftGraphMail;
use App\Support\Text;
use Illuminate\Support\Facades\Config;
use RuntimeException;

/**
 * The switch for borrower email and email codes (PHASES.md P1-R5). It stays off until the
 * app is limited to the no-reply mailbox and sending is tested (SYSTEM_DESIGN.md section 8).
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
    public static function guardMailer(string $environment, bool $enabled, string $mailer, bool $graphConfigured): void
    {
        if (! $enabled) {
            return;
        }

        $sends = $mailer === MicrosoftGraphMail::MAILER && $graphConfigured;
        $local = in_array($environment, ['local', 'testing'], true) && in_array($mailer, ['smtp', 'array'], true);

        if (! $sends && ! $local) {
            throw new RuntimeException('EMAIL_CODES_ENABLED=true needs MAIL_MAILER=microsoft-graph and its MICROSOFT_GRAPH settings.');
        }
    }
}
