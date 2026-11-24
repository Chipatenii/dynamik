<?php

declare(strict_types=1);

use Illuminate\Testing\TestResponse;

// SECURITY.md item 1.

beforeEach(function (): void {
    $this->withoutVite();
});

function cspNonce(TestResponse $response): string
{
    preg_match("/script-src 'self' 'nonce-([A-Za-z0-9]+)'/", (string) $response->headers->get('Content-Security-Policy'), $match);

    return $match[1] ?? throw new LogicException('The policy has no script nonce.');
}

it('sends the security headers on every page, including missing ones', function (string $url): void {
    $this->get($url)
        ->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains')
        ->assertHeader('X-Frame-Options', 'DENY')
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
        ->assertHeader('Permissions-Policy', 'camera=(self), microphone=(), geolocation=(), payment=()')
        ->assertHeader('Cross-Origin-Opener-Policy', 'same-origin')
        ->assertHeader('Content-Security-Policy')
        ->assertHeaderMissing('X-Powered-By');
})->with(['/', '/app/login', '/this-page-does-not-exist']);

it('puts the policy nonce on the page scripts and changes it on every request', function (string $url): void {
    $first = $this->get($url);
    $nonce = cspNonce($first);

    expect($first->getContent())->toContain("nonce=\"{$nonce}\"")
        ->and(cspNonce($this->get($url)))->not->toBe($nonce);
})->with(['/', '/app/login']);

it('allows scripts and styles only from the site itself or with the nonce', function (): void {
    $policy = (string) $this->get('/')->headers->get('Content-Security-Policy');

    expect($policy)->toContain("default-src 'self'")
        ->toContain("frame-ancestors 'none'")
        ->toContain("object-src 'none'")
        ->toContain("base-uri 'self'")
        ->toContain("form-action 'self'")
        ->toMatch("/style-src 'self' 'nonce-[A-Za-z0-9]+'(;|$)/")
        ->not->toContain('unsafe-inline')
        ->not->toContain('unsafe-eval')
        ->not->toContain('*');
});
