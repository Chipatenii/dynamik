<?php

declare(strict_types=1);

namespace App\Domain\Notifications\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;

/**
 * Whether the SMS provider is answering (PHASES.md P1-R5). After several failed sends in a
 * row, codes go by email only for a few minutes, then SMS is tried again. The count is kept
 * until a send works, so one more failure after the pause starts the next pause.
 */
final class SmsHealth
{
    private const FAILURES = 'sms-failures-in-a-row';

    private const PAUSED = 'sms-codes-paused';

    public static function paused(): bool
    {
        return Cache::get(self::PAUSED) === true;
    }

    public static function sent(): void
    {
        Cache::forget(self::FAILURES);
        Cache::forget(self::PAUSED);
    }

    public static function failed(): void
    {
        Cache::add(self::FAILURES, 0, now()->addDay());

        if (Cache::increment(self::FAILURES) >= Config::integer('sms.pause_codes.after_failures')) {
            Cache::put(self::PAUSED, true, now()->addMinutes(Config::integer('sms.pause_codes.minutes')));
        }
    }
}
