<?php

declare(strict_types=1);

use Inertia\Testing\AssertableInertia;

// SECURITY.md item 7. The login and password reset limits are tested with those pages.

beforeEach(function (): void {
    $this->withoutVite();
});

it('allows 120 requests a minute from one visitor, then answers with a 429', function (): void {
    foreach (range(1, 120) as $request) {
        $this->get('/about')->assertOk();
    }

    $this->get('/about')
        ->assertStatus(429)
        ->assertInertia(fn (AssertableInertia $page) => $page->component('error')->where('status', 429)->where('retryAfterMinutes', 1));

    $this->travel(61)->seconds();

    $this->get('/about')->assertOk();
});
