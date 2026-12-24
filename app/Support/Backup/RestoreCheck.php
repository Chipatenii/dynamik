<?php

declare(strict_types=1);

namespace App\Support\Backup;

use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;

/**
 * Restores a fresh dump into the separate restore database, compares its contents with the
 * real database at the moment of the dump, then empties the restore database again.
 */
final class RestoreCheck
{
    private const string CONNECTION = 'backup_restore';

    /**
     * @param  array<string, string>  $expected
     */
    public function run(string $dump, string $mainConnection, array $expected): void
    {
        $this->connect($mainConnection);

        try {
            $this->emptyDatabase();
            PostgresTool::run(BackupStep::RestoreCheck, self::CONNECTION, 'pg_restore', [
                '--no-owner', '--no-privileges', '--exit-on-error', '--single-transaction', $dump,
            ]);

            $restored = DatabaseContents::of(DB::connection(self::CONNECTION));

            if ($expected === [] || $restored !== $expected) {
                throw new BackupFailed(BackupStep::RestoreCheck, BackupReason::RestoreDiffers, $this->differences($expected, $restored));
            }
        } finally {
            // The copy holds borrower data, so it never outlives the test.
            $this->emptyDatabase();
            DB::purge(self::CONNECTION);
        }
    }

    /**
     * Names the tables that differ, never what is in them.
     *
     * @param  array<string, string>  $expected
     * @param  array<string, string>  $restored
     */
    private function differences(array $expected, array $restored): string
    {
        $names = array_keys(array_diff_assoc($expected, $restored) + array_diff_assoc($restored, $expected));

        return $names === [] ? 'no tables were found' : 'the copy differs in '.implode(', ', array_slice($names, 0, 5));
    }

    private function connect(string $mainConnection): void
    {
        $main = PostgresTool::setting($mainConnection, 'database');
        $database = Config::get('backup.restore.database');

        // Everything in this database is deleted, so it can never be the real one.
        if (! is_string($database) || ! str_ends_with($database, '_restore') || $database === $main) {
            throw new BackupFailed(BackupStep::RestoreCheck, BackupReason::RestoreSettings, 'BACKUP_RESTORE_DATABASE must be a separate database whose name ends in _restore');
        }

        $settings = Config::array("database.connections.{$mainConnection}");
        $username = Config::get('backup.restore.username');

        if (is_string($username) && $username !== '') {
            $settings['username'] = $username;
            $settings['password'] = Config::get('backup.restore.password');
        }

        // A DB_URL would win over the name set here and could point back at the real database.
        Config::set('database.connections.'.self::CONNECTION, ['url' => null, 'database' => $database] + $settings);
        DB::purge(self::CONNECTION);

        // Ask the server itself, in case something redirected the connection.
        if (DB::connection(self::CONNECTION)->scalar('select current_database()') !== $database) {
            throw new BackupFailed(BackupStep::RestoreCheck, BackupReason::RestoreSettings, 'connected to the wrong database');
        }
    }

    private function emptyDatabase(): void
    {
        DB::connection(self::CONNECTION)->transaction(function (): void {
            DB::connection(self::CONNECTION)->statement('DROP SCHEMA IF EXISTS public CASCADE');
            DB::connection(self::CONNECTION)->statement('CREATE SCHEMA public');
        });
    }
}
