<?php

declare(strict_types=1);

namespace App\Support\Backup;

use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Process;

/**
 * Runs pg_dump and pg_restore against one of the app's connections. The password goes in
 * the environment, never on the command line where other users could see it.
 */
final class PostgresTool
{
    /**
     * @param  list<string>  $arguments
     */
    public static function run(BackupStep $step, string $connection, string $tool, array $arguments): void
    {
        $result = Process::timeout(Config::integer('backup.step_timeout'))
            ->env(['PGPASSWORD' => self::setting($connection, 'password'), 'PGCONNECT_TIMEOUT' => '10'])
            ->run([
                $tool,
                '--host='.self::setting($connection, 'host'),
                '--port='.self::setting($connection, 'port'),
                '--username='.self::setting($connection, 'username'),
                '--dbname='.self::setting($connection, 'database'),
                '--no-password',
                ...$arguments,
            ]);

        if ($result->failed()) {
            throw new BackupFailed($step, "{$tool} stopped with exit code {$result->exitCode()}");
        }
    }

    public static function setting(string $connection, string $key): string
    {
        $value = Config::get("database.connections.{$connection}.{$key}");

        return is_scalar($value) ? (string) $value : '';
    }
}
