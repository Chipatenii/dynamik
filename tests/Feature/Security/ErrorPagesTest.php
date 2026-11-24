<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia;

// SECURITY.md item 12: a plain message and a reference, never technical detail.

beforeEach(function (): void {
    $this->withoutVite();
});

it('shows the plain page with a reference when a page does not exist', function (): void {
    $this->get('/this-page-does-not-exist')
        ->assertNotFound()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('error')
            ->where('status', 404)
            ->where('reference', fn (string $reference): bool => preg_match('/^[0-9A-F]{8}$/', $reference) === 1)
            ->where('retryAfterMinutes', null));
});

it('gives every request its own reference', function (): void {
    $first = $this->get('/this-page-does-not-exist')->inertiaProps('reference');
    $second = $this->get('/this-page-does-not-exist')->inertiaProps('reference');

    expect($first)->not->toBe($second);
});

it('never shows technical detail when something breaks', function (): void {
    config(['app.debug' => false]);
    Route::middleware('web')->get('/broken-on-purpose', fn () => throw new RuntimeException('Broken on purpose in vendor/example.php'));

    $response = $this->get('/broken-on-purpose');

    $response->assertStatus(500)
        ->assertInertia(fn (AssertableInertia $page) => $page->component('error')->where('status', 500));

    expect($response->getContent())
        ->not->toContain('Broken on purpose')
        ->not->toContain('vendor/')
        ->not->toContain('RuntimeException')
        ->not->toContain('Stack trace');
});

it('keeps a JSON answer for JSON callers', function (): void {
    $this->getJson('/this-page-does-not-exist')
        ->assertNotFound()
        ->assertJsonStructure(['message'])
        ->assertJsonMissingPath('component');
});
