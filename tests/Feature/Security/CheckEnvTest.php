<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;

// SECURITY.md item 10. Fake values only.

const CHECK_ENV_APP_KEY = 'base64:ZmFrZS1hcHAta2V5LWZvci10ZXN0cy1vbmx5LTAwMDA=';

function useProductionSettings(): void
{
    $root = useBackupFolders();
    // The settings are only read, so the folders can go when the test ends.
    test()->backupRoot = $root;

    app()['env'] = 'production';

    config([
        'app.debug' => false,
        'app.url' => 'https://dynamik.co.zm',
        'app.key' => CHECK_ENV_APP_KEY,
        'session.secure' => true,
        'session.encrypt' => true,
        'session.lifetime' => 60,
        'logging.default' => 'stack',
        'logging.channels.stack.channels' => ['daily'],
        'logging.channels.daily.level' => 'warning',
        'database.default' => 'pgsql',
        'database.connections.pgsql.host' => '127.0.0.1',
        'database.connections.pgsql.username' => 'dynamik_app',
        'hashing.driver' => 'argon2id',
        'identity.nrc_hash_key' => 'base64:ZmFrZS1ucmMta2V5LWZvci10ZXN0cy1vbmx5LTAwMDA=',
        'sms.driver' => 'a-real-provider',
        'mail.default' => 'microsoft-graph',
        'mail.mailers.microsoft-graph.tenant_id' => 'fake-tenant',
        'mail.mailers.microsoft-graph.client_id' => 'fake-client',
        'mail.mailers.microsoft-graph.client_secret' => 'fake-secret',
        'mail.from.address' => 'noreply@dynamik.co.zm',
        'monitoring.alert_email' => 'alerts@example.com',
        'database.connections.pgsql.database' => 'dynamik',
        'backup.restore.database' => 'dynamik_restore',
        'backup.restore.username' => 'dynamik_restore',
        'backup.restore.password' => 'tests-only-password-not-real',
    ]);
}

afterEach(function (): void {
    File::deleteDirectory($this->backupRoot);
});

it('passes with the production settings', function (): void {
    useProductionSettings();

    $this->artisan('app:check-env')
        ->expectsOutputToContain('Every setting matches SECURITY.md item 10.')
        ->doesntExpectOutputToContain('FAIL')
        ->assertSuccessful();
});

it('fails and names each wrong or missing setting', function (string $key, mixed $value, string $requirement): void {
    useProductionSettings();
    config([$key => $value]);

    $this->artisan('app:check-env')
        ->expectsOutputToContain("FAIL  {$requirement}")
        ->assertFailed();
})->with([
    ['app.debug', true, 'APP_DEBUG must be false'],
    ['app.url', 'http://dynamik.co.zm', 'APP_URL must be https://dynamik.co.zm'],
    ['app.key', '', 'APP_KEY must be set'],
    ['session.secure', null, 'SESSION_SECURE_COOKIE must be true'],
    ['session.encrypt', false, 'SESSION_ENCRYPT must be true'],
    ['session.lifetime', 120, 'SESSION_LIFETIME must be 60'],
    ['logging.channels.daily.level', 'debug', 'LOG_LEVEL must be warning'],
    ['logging.channels.stack.channels', ['daily', 'single'], 'LOG_LEVEL must be warning'],
    ['logging.channels.stack.channels', ['single'], 'LOG_STACK must be daily'],
    ['monitoring.alert_email', null, 'ALERT_EMAIL must be set'],
    ['backup.enabled', false, 'BACKUP_ENABLED must be true'],
    ['backup.path', null, 'BACKUP_PATH must be a folder the app can write to'],
    ['backup.public_keys.developer', null, 'BACKUP_DEVELOPER_LOCK_FILE and BACKUP_COMPANY_LOCK_FILE must be two different public keys'],
    ['backup.public_keys.company', null, 'BACKUP_DEVELOPER_LOCK_FILE and BACKUP_COMPANY_LOCK_FILE must be two different public keys'],
    ['backup.restore.database', 'dynamik', 'BACKUP_RESTORE_DATABASE must be a separate database ending in _restore'],
    ['backup.restore.username', null, 'BACKUP_RESTORE_DATABASE must be a separate database ending in _restore'],
    ['database.connections.pgsql.host', '10.0.0.5', 'DB_HOST must be 127.0.0.1'],
    ['database.connections.pgsql.username', 'postgres', 'DB_USERNAME must be dynamik_app'],
    ['hashing.driver', 'bcrypt', 'HASH_DRIVER must be argon2id'],
    ['identity.nrc_hash_key', null, 'NRC_HASH_KEY must be set'],
    ['mail.default', 'log', 'MAIL_MAILER must be microsoft-graph'],
    ['mail.default', 'smtp', 'MAIL_MAILER must be microsoft-graph'],
    ['mail.mailers.microsoft-graph.tenant_id', null, 'MICROSOFT_GRAPH settings must be set'],
    ['mail.mailers.microsoft-graph.client_id', '', 'MICROSOFT_GRAPH settings must be set'],
    ['mail.mailers.microsoft-graph.client_secret', ' ', 'MICROSOFT_GRAPH settings must be set'],
    ['mail.from.address', 'info@dynamik.co.zm', 'MAIL_FROM_ADDRESS must be noreply@dynamik.co.zm'],
    ['sms.driver', 'unconfigured', 'SMS_DRIVER must be a real SMS provider'],
    ['sms.driver', 'local-screen', 'SMS_DRIVER must be a real SMS provider'],
]);

it('fails outside production', function (): void {
    useProductionSettings();
    app()['env'] = 'staging';

    $this->artisan('app:check-env')
        ->expectsOutputToContain('FAIL  APP_ENV must be production')
        ->assertFailed();
});

it('never prints the values it checks', function (): void {
    useProductionSettings();
    config(['database.connections.pgsql.username' => 'secret-db-user-000']);

    $this->artisan('app:check-env')
        ->doesntExpectOutputToContain('secret-db-user-000')
        ->doesntExpectOutputToContain(CHECK_ENV_APP_KEY)
        ->doesntExpectOutputToContain('ZmFrZS1ucmMta2V5')
        ->assertFailed();
});

// PHASES.md P1-11: with ExciteSMS chosen, the live site needs its API token.
it('needs the ExciteSMS API token when ExciteSMS sends the SMS', function (): void {
    useProductionSettings();
    config(['sms.driver' => 'excitesms', 'sms.excitesms.api_key' => null]);

    $this->artisan('app:check-env')
        ->expectsOutputToContain('FAIL  EXCITESMS_API_KEY must be set')
        ->assertFailed();

    config(['sms.excitesms.api_key' => 'tests-only-key-not-real']);

    $this->artisan('app:check-env')
        ->doesntExpectOutputToContain('FAIL')
        ->assertSuccessful();
});
