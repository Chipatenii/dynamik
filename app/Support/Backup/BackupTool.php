<?php

declare(strict_types=1);

namespace App\Support\Backup;

use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Process;
use Throwable;

/**
 * Runs one of the backup programs and turns a failure into a reason that is safe to report.
 */
final class BackupTool
{
    /**
     * @param  list<string>  $command
     * @param  array<string, string>  $environment
     */
    public static function run(BackupStep $step, string $name, array $command, array $environment = []): void
    {
        try {
            $result = Process::timeout(Config::integer('backup.step_timeout'))
                // English errors, so BackupReason recognises them.
                ->env(['LC_ALL' => 'C'] + $environment)
                ->run($command);
        } catch (Throwable $e) {
            throw new BackupFailed($step, BackupReason::fromException($e), "{$name} did not finish, ".class_basename($e));
        }

        if ($result->failed()) {
            throw new BackupFailed($step, BackupReason::fromTool($result->errorOutput(), $result->exitCode()), "{$name} stopped with exit code {$result->exitCode()}");
        }
    }
}
