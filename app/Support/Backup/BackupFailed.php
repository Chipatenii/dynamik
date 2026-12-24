<?php

declare(strict_types=1);

namespace App\Support\Backup;

use RuntimeException;

/**
 * Holds the step and a short reason written by us. Never the output of pg_dump, pg_restore,
 * tar or gpg, which can quote borrower data.
 */
final class BackupFailed extends RuntimeException
{
    public function __construct(public readonly BackupStep $step, public readonly string $reason)
    {
        parent::__construct("Backup failed at {$step->value}: {$reason}");
    }
}
