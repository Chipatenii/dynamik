<?php

declare(strict_types=1);

namespace App\Domain\Notifications\Gateways;

use RuntimeException;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Component\Mailer\Bridge\MicrosoftGraph\TokenManager;
use Symfony\Component\Mailer\Bridge\MicrosoftGraph\Transport\MicrosoftGraphApiTransport;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Sends every app email through Dynamik's Microsoft 365 account (SYSTEM_DESIGN.md
 * section 8, Email sending). The app signs in with its own client secret, because the
 * account asks for 2FA, which stops sending with a mailbox password.
 */
final class MicrosoftGraphMail
{
    /** The MAIL_MAILER value and the transport name in config/mail.php. */
    public const string MAILER = 'microsoft-graph';

    private const string GRAPH_HOST = 'graph.microsoft.com';

    private const string LOGIN_HOST = 'login.microsoftonline.com';

    /** @var list<string> */
    private const array SETTINGS = ['tenant_id', 'client_id', 'client_secret'];

    public static function isConfigured(mixed $config): bool
    {
        if (! is_array($config)) {
            return false;
        }

        foreach (self::SETTINGS as $setting) {
            if (self::setting($config, $setting) === '') {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  array<array-key, mixed>  $config
     */
    public static function transport(array $config, ?HttpClientInterface $client = null): MicrosoftGraphApiTransport
    {
        if (! self::isConfigured($config)) {
            throw new RuntimeException('MAIL_MAILER=microsoft-graph needs MICROSOFT_GRAPH_TENANT_ID, MICROSOFT_GRAPH_CLIENT_ID and MICROSOFT_GRAPH_CLIENT_SECRET.');
        }

        // A mail server that does not answer must not hold up the SMS codes on the same queue.
        $client ??= HttpClient::create(['timeout' => 15, 'max_duration' => 30]);

        $tokens = new TokenManager(
            self::GRAPH_HOST,
            self::LOGIN_HOST,
            self::setting($config, 'tenant_id'),
            self::setting($config, 'client_id'),
            self::setting($config, 'client_secret'),
            $client,
        );

        // noSave: codes and password links must not pile up in the mailbox's Sent Items.
        return new MicrosoftGraphApiTransport(self::GRAPH_HOST, $tokens, noSave: true, client: $client);
    }

    /**
     * @param  array<array-key, mixed>  $config
     */
    private static function setting(array $config, string $key): string
    {
        $value = $config[$key] ?? null;

        return is_string($value) ? trim($value) : '';
    }
}
