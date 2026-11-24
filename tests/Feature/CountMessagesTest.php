<?php

declare(strict_types=1);

use App\Support\Text;

// Messages with a count read correctly for one as well as for many.
it('uses the singular form for a count of one', function (string $key, string $placeholder, string $one, string $many): void {
    expect(Text::choice($key, 1, [$placeholder => 1]))->toBe($one)
        ->and(Text::choice($key, 15, [$placeholder => 15]))->toBe($many);
})->with([
    ['borrower.login_locked', 'minutes', 'Too many failed logins. Try again in 1 minute.', 'Too many failed logins. Try again in 15 minutes.'],
    ['borrower.code_too_many', 'minutes', 'Too many codes were sent. Try again in 1 minute.', 'Too many codes were sent. Try again in 15 minutes.'],
    ['borrower.code_too_soon', 'seconds', 'You can ask for a new code in 1 second.', 'You can ask for a new code in 15 seconds.'],
]);
