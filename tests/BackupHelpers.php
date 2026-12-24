<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;

/**
 * Folders, fake settings files, a fake document and stand-in keys for backup tests.
 * Returns the temporary folder. Clean up with removeBackupFolders().
 */
function useBackupFolders(): string
{
    // Short, because gpg cannot open its socket in a long path.
    $root = sys_get_temp_dir().'/dyn-'.bin2hex(random_bytes(4));

    foreach (['', '/backups', '/private/kyc', '/settings', '/gpg', '/gpg-company'] as $folder) {
        File::makeDirectory($root.$folder, 0700, true);
    }

    File::put("{$root}/private/kyc/fake.pdf", 'a fake document');
    File::put("{$root}/settings/".app()->environmentFile(), "APP_KEY=fake-app-key\nNRC_HASH_KEY=fake-nrc-key\n");
    File::put("{$root}/settings/.env.migrate", "MIGRATE_DB_USERNAME=fake\n");
    File::put("{$root}/developer.asc", "-----BEGIN PGP PUBLIC KEY BLOCK-----\nfake developer\n");
    File::put("{$root}/company.asc", "-----BEGIN PGP PUBLIC KEY BLOCK-----\nfake company\n");

    app()->useEnvironmentPath("{$root}/settings");
    config([
        'backup.enabled' => true,
        'backup.path' => "{$root}/backups",
        'backup.public_keys.developer' => "{$root}/developer.asc",
        'backup.public_keys.company' => "{$root}/company.asc",
        'filesystems.disks.local.root' => "{$root}/private",
        'monitoring.alert_email' => 'alerts@example.com',
    ]);

    return $root;
}

/**
 * A throwaway key each for the developer and the company, in separate keyrings.
 */
function makeBackupKeys(string $root): void
{
    foreach (['gpg' => 'developer', 'gpg-company' => 'company'] as $keyring => $holder) {
        $gpg = ['gpg', '--homedir', "{$root}/{$keyring}", '--batch', '--quiet'];
        Process::run([...$gpg, '--passphrase', '', '--quick-generate-key', "Test <{$holder}@example.com>", 'default', 'default', 'never'])->throw();
        Process::run([...$gpg, '--yes', '--armor', '--output', "{$root}/{$holder}.asc", '--export'])->throw();
    }
}

function openBackupFile(string $root, string $file, string $to, string $keyring = 'gpg'): void
{
    Process::run(['gpg', '--homedir', "{$root}/{$keyring}", '--batch', '--quiet', '--output', $to, '--decrypt', $file])->throw();
}

function removeBackupFolders(string $root): void
{
    foreach (['gpg', 'gpg-company'] as $keyring) {
        Process::run(['gpgconf', '--homedir', "{$root}/{$keyring}", '--kill', 'all']);
    }

    File::deleteDirectory($root);
}

/**
 * @return list<string>
 */
function finishedBackups(): array
{
    return array_values(File::directories(Config::string('backup.path')));
}
