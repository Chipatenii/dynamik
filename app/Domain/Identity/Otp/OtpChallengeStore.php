<?php

declare(strict_types=1);

namespace App\Domain\Identity\Otp;

use App\Domain\Identity\Enums\OtpPurpose;
use App\Domain\Notifications\Enums\NotificationChannel;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Support\Facades\Config;

/**
 * Keeps code challenges in the cache, which expires them on its own. A challenge is written
 * once and never changed, so a send job that finishes late cannot bring back a used code.
 */
final class OtpChallengeStore
{
    public function __construct(private readonly Cache $cache) {}

    public function create(OtpPurpose $purpose, ?string $phone, ?int $userId, bool $deliver, ?string $email = null): OtpChallenge
    {
        $expiresAt = CarbonImmutable::now()->addMinutes(Config::integer('identity.otp.expires_after_minutes'));
        $id = bin2hex(random_bytes(16));

        $challenge = new OtpChallenge(
            id: $id,
            purpose: $purpose,
            phone: $phone,
            email: $email,
            userId: $userId,
            deliver: $deliver,
            // With nothing sent there is no right answer.
            codeHash: $deliver ? OtpCode::hash($id, OtpCode::for($id)) : null,
            expiresAt: $expiresAt->getTimestamp(),
        );

        $this->cache->put($this->key($id), $challenge->toArray(), $expiresAt);

        return $challenge;
    }

    public function find(string $id): ?OtpChallenge
    {
        /** @var array{id: string, purpose: string, phone: string|null, email?: string|null, user_id: int|null, deliver: bool, code_hash: string|null, expires_at: int}|null $data */
        $data = $this->cache->get($this->key($id));

        if (! is_array($data) || $data['expires_at'] <= CarbonImmutable::now()->getTimestamp()) {
            return null;
        }

        return OtpChallenge::fromArray($data);
    }

    /**
     * Each channel is marked on its own, so a job that runs twice never sends twice and one
     * channel never hides the other.
     */
    public function markSent(string $id, NotificationChannel $channel): void
    {
        $this->cache->put($this->sentKey($id, $channel), true, CarbonImmutable::now()->addMinutes(Config::integer('identity.otp.expires_after_minutes')));
    }

    public function wasSent(string $id, NotificationChannel $channel): bool
    {
        return $this->cache->get($this->sentKey($id, $channel)) === true;
    }

    public function forget(string $id): void
    {
        $this->cache->forget($this->key($id));
    }

    private function key(string $id): string
    {
        return 'otp-challenge:'.$id;
    }

    private function sentKey(string $id, NotificationChannel $channel): string
    {
        return 'otp-sent:'.$channel->value.':'.$id;
    }
}
