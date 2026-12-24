<?php

declare(strict_types=1);

namespace App\Support\Backup;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Throwable;

/**
 * Makes one encrypted backup of the database, the private documents and the settings that
 * hold the encryption keys (SYSTEM_DESIGN.md section 9).
 *
 * The backup is built in a hidden folder that only the deploy user can open and gets its
 * final name once every file is complete, so a folder with a normal name is always whole.
 */
final class BackupRunner
{
    private const string PARTIAL = '.partial-';

    private const string NAME_FORMAT = 'Y-m-d-His';

    private BackupStep $step = BackupStep::Settings;

    public function __construct(private readonly RestoreCheck $restoreCheck) {}

    /**
     * @return string the folder of the finished backup
     *
     * @throws BackupFailed
     */
    public function run(bool $checkRestore): string
    {
        [$path, $keys] = $this->settings();

        // The step reported for an error nobody expected. The lock itself is in the database.
        $this->step = BackupStep::Database;
        $umask = umask(0077);

        try {
            $lock = Cache::lock('backup:running', 3 * Config::integer('backup.step_timeout'));

            if ($lock->get() !== true) {
                throw new BackupFailed(BackupStep::Lock, BackupReason::StillRunning, 'the backup lock is taken');
            }

            try {
                return $this->build($path, $keys, $checkRestore);
            } finally {
                // Also clears what a backup killed half way left behind, plain copies included.
                $this->removePartials($path);
                $lock->release();
            }
        } catch (Throwable $e) {
            throw BackupFailed::because($this->step, $e);
        } finally {
            umask($umask);
        }
    }

    /**
     * @param  array{string, string}  $keys
     */
    private function build(string $path, array $keys, bool $checkRestore): string
    {
        $this->removePartials($path);

        $name = CarbonImmutable::now('UTC')->format(self::NAME_FORMAT);
        $partial = "{$path}/".self::PARTIAL.$name;
        File::makeDirectory($partial, 0700);
        File::makeDirectory("{$partial}/gpg", 0700);

        // The database first, then the documents, so every document the database mentions is
        // in the copy.
        $restoreFailure = $this->database($partial, $keys, $checkRestore);
        $this->step = BackupStep::Documents;
        $this->documents($partial, $keys);
        $this->step = BackupStep::Keys;
        $this->keys($partial, $keys);
        $this->step = BackupStep::Finish;

        File::deleteDirectory("{$partial}/gpg");
        $this->checksums($partial);

        if (! rename($partial, "{$path}/{$name}")) {
            throw new BackupFailed(BackupStep::Finish, BackupReason::Incomplete, 'the finished folder could not be named');
        }

        if ($checkRestore) {
            LastBackup::recordRestoreCheck($restoreFailure === null);
        }

        if ($restoreFailure !== null) {
            throw $restoreFailure;
        }

        LastBackup::recordFinished();
        $this->removeOld($path);

        return "{$path}/{$name}";
    }

    /**
     * A failed restore test does not stop the backup: a doubtful copy is better than none.
     * It is reported once the files are safe.
     *
     * @param  array{string, string}  $keys
     */
    private function database(string $partial, array $keys, bool $checkRestore): ?BackupFailed
    {
        $dump = "{$partial}/database.dump";
        $arguments = ['--format=custom', '--no-owner', '--no-privileges', "--file={$dump}"];
        $connection = Config::string('database.default');
        $failure = null;

        if ($checkRestore) {
            $contents = $this->dumpWithContents($connection, $arguments);

            try {
                $this->restoreCheck->run($dump, $connection, $contents);
            } catch (Throwable $e) {
                // Reported by build().
                $failure = BackupFailed::because(BackupStep::RestoreCheck, $e);
            }
        } else {
            PostgresTool::run(BackupStep::Database, $connection, 'pg_dump', $arguments);
        }

        $this->encrypt(BackupStep::Database, $keys, $partial, $dump, "{$dump}.gpg");
        File::delete($dump);

        return $failure;
    }

    /**
     * Counts and dumps the same moment, so borrowers using the site meanwhile cannot make a
     * good backup look wrong.
     *
     * @param  list<string>  $arguments
     * @return array<string, string>
     */
    private function dumpWithContents(string $connection, array $arguments): array
    {
        return DB::connection($connection)->transaction(function () use ($connection, $arguments): array {
            $database = DB::connection($connection);
            $database->statement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
            $snapshot = $database->scalar('select pg_export_snapshot()');

            if (! is_string($snapshot)) {
                throw new BackupFailed(BackupStep::Database, BackupReason::Unknown, 'no snapshot of the database');
            }

            $contents = DatabaseContents::of($database);
            PostgresTool::run(BackupStep::Database, $connection, 'pg_dump', [...$arguments, "--snapshot={$snapshot}"]);

            return $contents;
        });
    }

    /**
     * @param  array{string, string}  $keys
     */
    private function documents(string $partial, array $keys): void
    {
        $documents = Config::string('filesystems.disks.local.root');
        File::ensureDirectoryExists($documents);

        $this->archive(BackupStep::Documents, $keys, $partial, $documents, ['.'], 'documents.tar.gpg');
    }

    /**
     * Without APP_KEY and NRC_HASH_KEY a restored database cannot be read, so the settings
     * files are part of every backup. .env.migrate sits beside .env on the server.
     *
     * @param  array{string, string}  $keys
     */
    private function keys(string $partial, array $keys): void
    {
        $env = realpath(app()->environmentFilePath());

        if ($env === false) {
            throw new BackupFailed(BackupStep::Keys, BackupReason::SettingsFileMissing, 'the settings file was not found');
        }

        $files = [basename($env)];

        if (is_file(dirname($env).'/.env.migrate')) {
            $files[] = '.env.migrate';
        }

        $this->archive(BackupStep::Keys, $keys, $partial, dirname($env), $files, 'settings.tar.gpg');
    }

    /**
     * Straight from tar into gpg, so no plain copy is written.
     *
     * @param  array{string, string}  $keys
     * @param  list<string>  $files
     */
    private function archive(BackupStep $step, array $keys, string $partial, string $folder, array $files, string $name): void
    {
        // tar's exit code 1 only means a file was added while it read the folder, for example
        // an upload during a deploy. Anything higher is a real failure.
        $script = 'set -o pipefail; out="$1"; key1="$2"; key2="$3"; home="$4"; dir="$5"; shift 5;'
            .' { tar --create --file=- --directory="$dir" -- "$@" || [ $? -eq 1 ]; }'
            .' | gpg --homedir "$home" --batch --no-tty --quiet --trust-model always --recipient-file "$key1" --recipient-file "$key2" --output "$out" --encrypt';

        BackupTool::run($step, 'tar or gpg', ['bash', '-c', $script, 'backup', "{$partial}/{$name}", ...$keys, "{$partial}/gpg", $folder, ...$files]);
    }

    /**
     * @param  array{string, string}  $keys
     */
    private function encrypt(BackupStep $step, array $keys, string $partial, string $from, string $to): void
    {
        BackupTool::run($step, 'gpg', [
            'gpg', '--homedir', "{$partial}/gpg", '--batch', '--no-tty', '--quiet', '--trust-model', 'always',
            '--compress-algo', 'none', '--recipient-file', $keys[0], '--recipient-file', $keys[1], '--output', $to, '--encrypt', $from,
        ]);
    }

    /**
     * In the format of sha256sum, so a copy can be checked with sha256sum --check.
     */
    private function checksums(string $partial): void
    {
        $lines = '';

        foreach (['database.dump.gpg', 'documents.tar.gpg', 'settings.tar.gpg'] as $file) {
            $hash = is_file("{$partial}/{$file}") && filesize("{$partial}/{$file}") > 0 ? hash_file('sha256', "{$partial}/{$file}") : false;

            if ($hash === false) {
                throw new BackupFailed(BackupStep::Finish, BackupReason::Incomplete, "{$file} is missing or empty");
            }

            $lines .= "{$hash}  {$file}\n";
        }

        if (File::put("{$partial}/SHA256SUMS", $lines) !== strlen($lines)) {
            throw new BackupFailed(BackupStep::Finish, BackupReason::Incomplete, 'the checksums could not be written');
        }
    }

    /**
     * Only folders named by this class are touched. Nothing is removed while the last restore
     * test failed, because the older backups may then be the only good ones.
     */
    private function removeOld(string $path): void
    {
        if (LastBackup::restoreCheckFailed()) {
            return;
        }

        $oldest = CarbonImmutable::now('UTC')->subDays(Config::integer('backup.keep_days'))->format(self::NAME_FORMAT);

        foreach (File::directories($path) as $folder) {
            $name = basename($folder);

            if (preg_match('/^\d{4}-\d{2}-\d{2}-\d{6}$/', $name) === 1 && $name < $oldest) {
                File::deleteDirectory($folder);
            }
        }
    }

    private function removePartials(string $path): void
    {
        foreach (File::glob("{$path}/".self::PARTIAL.'*') as $partial) {
            File::deleteDirectory($partial);
        }
    }

    /**
     * @return array{string, array{string, string}}
     */
    private function settings(): array
    {
        if (! self::hasFolder()) {
            throw new BackupFailed(BackupStep::Settings, BackupReason::BackupFolder, 'BACKUP_PATH is not a folder the app can write to');
        }

        if (! self::hasPublicKeys()) {
            throw new BackupFailed(BackupStep::Settings, BackupReason::PublicKeys, 'the developer and company public keys must be two different, readable public keys');
        }

        return [
            rtrim(Config::string('backup.path'), '/'),
            [Config::string('backup.public_keys.developer'), Config::string('backup.public_keys.company')],
        ];
    }

    public static function hasFolder(): bool
    {
        $path = Config::get('backup.path');

        return is_string($path) && $path !== '' && is_dir($path) && is_writable($path);
    }

    /**
     * Both keys are needed, and they must differ, so losing one person or one key never means
     * losing the backups.
     */
    public static function hasPublicKeys(): bool
    {
        $developer = self::publicKey('developer');
        $company = self::publicKey('company');

        return $developer !== null && $company !== null && $developer !== $company;
    }

    /**
     * Refuses a file with a private key in it: that key must never be on the server.
     */
    private static function publicKey(string $holder): ?string
    {
        $file = Config::get("backup.public_keys.{$holder}");

        if (! is_string($file) || ! is_file($file) || ! is_readable($file)) {
            return null;
        }

        $contents = trim(File::get($file));

        return str_contains($contents, '-----BEGIN PGP PUBLIC KEY BLOCK-----') && ! str_contains($contents, 'PRIVATE KEY') ? $contents : null;
    }
}
