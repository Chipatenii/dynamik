<?php

declare(strict_types=1);

namespace App\Support\Backup;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;

/**
 * When the last good backup finished and whether the last restore test passed, kept in the
 * shared cache so the web server can report it on /health.
 */
final class LastBackup
{
    private const string FINISHED = 'backup:finished';

    private const string RESTORE_FAILED = 'backup:restore_failed';

    public static function recordFinished(): void
    {
        Cache::forever(self::FINISHED, now()->getTimestamp());
    }

    public static function recordRestoreCheck(bool $passed): void
    {
        $passed ? Cache::forget(self::RESTORE_FAILED) : Cache::forever(self::RESTORE_FAILED, true);
    }

    public static function finishedAt(): ?CarbonImmutable
    {
        $finished = Cache::get(self::FINISHED);

        return is_int($finished) ? CarbonImmutable::createFromTimestampUTC($finished) : null;
    }

    public static function restoreCheckFailed(): bool
    {
        return Cache::has(self::RESTORE_FAILED);
    }

    public static function isGood(): bool
    {
        $finished = self::finishedAt();

        return $finished !== null
            && ! self::restoreCheckFailed()
            && $finished->greaterThanOrEqualTo(now()->subHours(Config::integer('backup.stale_after_hours')));
    }
}
