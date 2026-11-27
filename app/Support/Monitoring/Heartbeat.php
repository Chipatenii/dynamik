<?php

declare(strict_types=1);

namespace App\Support\Monitoring;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;

/**
 * The last time the scheduler and each queue showed signs of life, kept in the shared
 * cache so the web server can report it on /health.
 */
final class Heartbeat
{
    public static function record(string $name): void
    {
        Cache::forever('heartbeat:'.$name, now()->getTimestamp());
    }

    public static function isFresh(string $name): bool
    {
        $seen = Cache::get('heartbeat:'.$name);

        return is_int($seen) && $seen >= now()->subMinutes(Config::integer('monitoring.heartbeat_stale_minutes'))->getTimestamp();
    }
}
