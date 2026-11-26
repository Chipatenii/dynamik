<?php

declare(strict_types=1);

namespace App\Domain\Identity\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\RateLimiter;

/**
 * SECURITY.md item 2: after 5 failed logins an account is locked for 15 minutes
 * (config/identity.php). Identifiers are hashed, so no phone number or email address is
 * written to the cache in readable form. Unknown identifiers lock the same way, so the
 * answer never shows whether an account exists.
 */
final readonly class LoginLockout
{
    private function __construct(private string $key) {}

    public static function for(string $portal, #[\SensitiveParameter] string $identifier): self
    {
        return new self($portal.':'.hash('sha256', $identifier));
    }

    /**
     * The Unix time the lock ends, or null when the account is not locked.
     */
    public function lockedUntil(): ?int
    {
        $until = Cache::get('login-lock:'.$this->key);

        return is_int($until) && $until > now()->getTimestamp() ? $until : null;
    }

    /**
     * Counts a failed login. Returns when the new lock ends if this failure locks the
     * account, or null otherwise.
     */
    public function recordFailure(): ?int
    {
        $minutes = Config::integer('identity.lockout.minutes');
        $failures = 'login-failures:'.$this->key;

        RateLimiter::hit($failures, $minutes * 60);

        if (RateLimiter::attempts($failures) < Config::integer('identity.lockout.max_failures')) {
            return null;
        }

        $until = now()->addMinutes($minutes)->getTimestamp();
        Cache::put('login-lock:'.$this->key, $until, now()->addMinutes($minutes));
        RateLimiter::clear($failures);

        return $until;
    }

    public function clear(): void
    {
        RateLimiter::clear('login-failures:'.$this->key);
    }

    public static function minutesLeft(int $until): int
    {
        return max(1, (int) ceil(($until - now()->getTimestamp()) / 60));
    }
}
