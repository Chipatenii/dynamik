<?php

declare(strict_types=1);

namespace App\Domain\Identity\Support;

use Illuminate\Support\Facades\Config;
use RuntimeException;

/**
 * Keyed hash of a normalised NRC, so duplicate checks never decrypt anything
 * (CLAUDE.md section 6, rule 12). It uses its own key, not the app key.
 */
final class NrcHasher
{
    public function hash(#[\SensitiveParameter] string $normalisedNrc): string
    {
        return hash_hmac('sha256', $normalisedNrc, $this->key());
    }

    private function key(): string
    {
        $key = Config::get('identity.nrc_hash_key');

        if (! is_string($key) || $key === '') {
            throw new RuntimeException('NRC_HASH_KEY is not set. See .env.example.');
        }

        if (! str_starts_with($key, 'base64:')) {
            return $key;
        }

        $decoded = base64_decode(substr($key, strlen('base64:')), true);

        if ($decoded === false || $decoded === '') {
            throw new RuntimeException('NRC_HASH_KEY is not valid base64.');
        }

        return $decoded;
    }
}
