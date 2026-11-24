<?php

declare(strict_types=1);

namespace App\Domain\Identity\Otp;

use App\Domain\Identity\Enums\OtpPurpose;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Support\Facades\Config;

/**
 * Keeps SMS code challenges in the cache, which expires them on its own.
 */
final class OtpChallengeStore
{
    public function __construct(private readonly Cache $cache) {}

    public function create(OtpPurpose $purpose, string $phone, ?int $userId, bool $deliver): OtpChallenge
    {
        $expiresAt = CarbonImmutable::now()->addMinutes(Config::integer('identity.otp.expires_after_minutes'));

        $challenge = new OtpChallenge(
            id: bin2hex(random_bytes(16)),
            purpose: $purpose,
            phone: $phone,
            userId: $userId,
            deliver: $deliver,
            codeHash: null,
            sent: false,
            expiresAt: $expiresAt->getTimestamp(),
        );

        $this->save($challenge);

        return $challenge;
    }

    public function find(string $id): ?OtpChallenge
    {
        /** @var array{id: string, purpose: string, phone: string, user_id: int|null, deliver: bool, code_hash: string|null, sent: bool, expires_at: int}|null $data */
        $data = $this->cache->get($this->key($id));

        if (! is_array($data) || $data['expires_at'] <= CarbonImmutable::now()->getTimestamp()) {
            return null;
        }

        return OtpChallenge::fromArray($data);
    }

    public function save(OtpChallenge $challenge): void
    {
        $this->cache->put(
            $this->key($challenge->id),
            $challenge->toArray(),
            CarbonImmutable::createFromTimestamp($challenge->expiresAt),
        );
    }

    public function forget(string $id): void
    {
        $this->cache->forget($this->key($id));
    }

    private function key(string $id): string
    {
        return 'otp-challenge:'.$id;
    }
}
