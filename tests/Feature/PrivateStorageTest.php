<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;

// SYSTEM_DESIGN.md section 8: private files are served only through an authorised
// controller, so Laravel's built-in storage/{path} routes must stay switched off.
it('does not register the built-in private disk routes', function (): void {
    expect(Route::has('storage.local'))->toBeFalse()
        ->and(Route::has('storage.local.upload'))->toBeFalse();
});

it('does not serve the private disk by path', function (): void {
    $this->withoutVite();

    $this->get('/storage/anything.pdf')->assertNotFound();
    $this->put('/storage/anything.pdf')->assertNotFound();
});
