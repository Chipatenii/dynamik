<?php

declare(strict_types=1);

namespace App\Support\Backup;

use RuntimeException;
use Throwable;

/**
 * The step, the reason and a short technical detail written by us. Never the output of a
 * tool or the message of a database error, which can quote borrower data.
 */
final class BackupFailed extends RuntimeException
{
    public function __construct(
        public readonly BackupStep $step,
        public readonly BackupReason $reason,
        public readonly string $detail,
    ) {
        parent::__construct("Backup failed at {$step->value}, {$reason->value}: {$detail}");
    }

    public static function because(BackupStep $step, Throwable $e): self
    {
        return $e instanceof self ? $e : new self($step, BackupReason::fromException($e), class_basename($e));
    }
}
