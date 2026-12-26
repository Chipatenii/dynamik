<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Notifications\Gateways\MicrosoftGraphMail;
use App\Support\Backup\BackupRunner;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Config;

/**
 * SECURITY.md item 10. The deploy script runs this and stops when it fails.
 *
 * It reads the loaded configuration rather than env(), so it also works when the
 * configuration is cached. It prints only the name of each setting and what it must
 * be, never the value it found, so secrets never reach the deploy log.
 */
final class CheckEnv extends Command
{
    protected $signature = 'app:check-env';

    protected $description = 'Check the production environment settings in SECURITY.md item 10';

    public function handle(): int
    {
        $failures = 0;

        foreach ($this->checks() as $requirement => $passes) {
            if ($passes) {
                $this->line("<info>PASS</info>  {$requirement}");

                continue;
            }

            $failures++;
            $this->line("<error>FAIL</error>  {$requirement}");
        }

        if ($failures > 0) {
            $this->newLine();
            $this->error("{$failures} setting(s) are wrong or missing. Fix the .env file before deploying.");

            return self::FAILURE;
        }

        $this->newLine();
        $this->info('Every setting matches SECURITY.md item 10.');

        return self::SUCCESS;
    }

    /**
     * @return array<string, bool>
     */
    private function checks(): array
    {
        $connection = Config::get('database.default');
        $database = is_string($connection) ? Config::get("database.connections.{$connection}") : null;
        $database = is_array($database) ? $database : [];

        return [
            // The table in SECURITY.md item 10.
            'APP_ENV must be production' => $this->laravel->environment() === 'production',
            'APP_DEBUG must be false' => Config::get('app.debug') === false,
            'APP_URL must be https://dynamik.co.zm' => Config::get('app.url') === 'https://dynamik.co.zm',
            'APP_KEY must be set' => $this->isSet(Config::get('app.key')),
            'SESSION_SECURE_COOKIE must be true' => Config::get('session.secure') === true,
            'SESSION_ENCRYPT must be true' => Config::get('session.encrypt') === true,
            'SESSION_LIFETIME must be 60' => Config::get('session.lifetime') === 60,
            'LOG_LEVEL must be warning' => $this->logLevelIsWarning(),
            // SYSTEM_DESIGN.md section 9: logs rotate daily.
            'LOG_STACK must be daily' => Config::get('logging.default') === 'stack' && Config::get('logging.channels.stack.channels') === ['daily'],
            'DB_HOST must be 127.0.0.1' => ($database['host'] ?? null) === '127.0.0.1',
            'DB_USERNAME must be dynamik_app' => ($database['username'] ?? null) === 'dynamik_app',

            // SECURITY.md item 11.
            'HASH_DRIVER must be argon2id' => Config::get('hashing.driver') === 'argon2id',

            // Without these the app cannot register borrowers or send their codes.
            'NRC_HASH_KEY must be set' => $this->isSet(Config::get('identity.nrc_hash_key')),
            // Staff password links and alerts go by email (P1-08, P1-12).
            'MAIL_MAILER must be microsoft-graph' => Config::get('mail.default') === MicrosoftGraphMail::MAILER,
            'MICROSOFT_GRAPH settings must be set' => MicrosoftGraphMail::isConfigured(Config::get('mail.mailers.microsoft-graph')),
            // Microsoft refuses any other sender once the app is limited to this mailbox.
            'MAIL_FROM_ADDRESS must be noreply@dynamik.co.zm' => Config::get('mail.from.address') === 'noreply@dynamik.co.zm',
            'ALERT_EMAIL must be set' => $this->isSet(Config::get('monitoring.alert_email')),
            // SYSTEM_DESIGN.md section 9: no live site without backups.
            'BACKUP_ENABLED must be true' => Config::get('backup.enabled') === true,
            'BACKUP_PATH must be a folder the app can write to' => BackupRunner::hasFolder(),
            'BACKUP_DEVELOPER_LOCK_FILE and BACKUP_COMPANY_LOCK_FILE must be two different public keys' => BackupRunner::hasPublicKeys(),
            'BACKUP_RESTORE_DATABASE must be a separate database ending in _restore' => $this->restoreDatabaseIsSeparate($database['database'] ?? null),
            'SMS_DRIVER must be a real SMS provider' => ! in_array(Config::get('sms.driver'), [null, '', 'unconfigured', 'local-screen', 'fake'], true),
            'EXCITESMS_API_KEY must be set' => Config::get('sms.driver') !== 'excitesms' || $this->isSet(Config::get('sms.excitesms.api_key')),
        ];
    }

    /**
     * LOG_LEVEL feeds every log channel, so check each channel the app writes to.
     */
    private function logLevelIsWarning(): bool
    {
        $default = Config::get('logging.default');

        if (! is_string($default)) {
            return false;
        }

        $channels = [$default];

        if (Config::get("logging.channels.{$default}.driver") === 'stack') {
            $stacked = Config::get("logging.channels.{$default}.channels");
            $channels = is_array($stacked) ? $stacked : [];
        }

        if ($channels === []) {
            return false;
        }

        foreach ($channels as $channel) {
            if (! is_string($channel) || Config::get("logging.channels.{$channel}.level") !== 'warning') {
                return false;
            }
        }

        return true;
    }

    private function restoreDatabaseIsSeparate(mixed $main): bool
    {
        $restore = Config::get('backup.restore.database');

        return is_string($restore) && str_ends_with($restore, '_restore') && $restore !== $main
            && $this->isSet(Config::get('backup.restore.username'))
            && $this->isSet(Config::get('backup.restore.password'));
    }

    private function isSet(mixed $value): bool
    {
        return is_string($value) && trim($value) !== '';
    }
}
