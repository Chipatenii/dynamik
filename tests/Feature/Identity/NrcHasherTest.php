<?php

declare(strict_types=1);

use App\Domain\Identity\Otp\OtpCode;
use App\Domain\Identity\Support\NrcHasher;

it('gives the same NRC the same hash, so duplicates can be found', function (): void {
    $hasher = app(NrcHasher::class);

    expect($hasher->hash('000123/45/6'))->toBe($hasher->hash('000123/45/6'))
        ->and($hasher->hash('000123/45/6'))->not->toBe($hasher->hash('000123/45/7'))
        ->and($hasher->hash('000123/45/6'))->toHaveLength(64);
});

it('depends on its own key, not just the NRC', function (): void {
    $first = app(NrcHasher::class)->hash('000123/45/6');

    config(['identity.nrc_hash_key' => 'base64:'.base64_encode('a-different-key-for-this-test')]);

    expect(app(NrcHasher::class)->hash('000123/45/6'))->not->toBe($first)
        ->and($first)->not->toBe(hash('sha256', '000123/45/6'));
});

it('refuses to hash without a key', function (): void {
    config(['identity.nrc_hash_key' => null]);

    app(NrcHasher::class)->hash('000123/45/6');
})->throws(RuntimeException::class, 'NRC_HASH_KEY is not set.');

it('makes 6-digit codes', function (): void {
    foreach (range(1, 50) as $attempt) {
        expect(OtpCode::for(bin2hex(random_bytes(16))))->toMatch('/^\d{6}$/');
    }
});

it('ties a code hash to its challenge', function (): void {
    expect(OtpCode::hash('challenge-a', '123456'))->not->toBe(OtpCode::hash('challenge-b', '123456'))
        ->and(OtpCode::hash('challenge-a', '123456'))->toBe(OtpCode::hash('challenge-a', '123456'));
});
