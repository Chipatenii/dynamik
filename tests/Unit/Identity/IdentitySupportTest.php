<?php

declare(strict_types=1);

use App\Domain\Identity\Support\Nrc;
use App\Domain\Identity\Support\ZambianMobile;

// Fake numbers only (CLAUDE.md section 3, rule 8).

it('reads Zambian mobile numbers written in common ways', function (string $input): void {
    expect(ZambianMobile::normalise($input))->toBe('+260970000123');
})->with(['0970000123', '970000123', '260970000123', '+260970000123', '+260 970 000 123', '097-000-0123', '(097) 000 0123']);

it('accepts numbers starting with 7 or 9 after the country code', function (string $input, string $expected): void {
    expect(ZambianMobile::normalise($input))->toBe($expected);
})->with([
    ['0770000123', '+260770000123'],
    ['0950000123', '+260950000123'],
]);

it('rejects anything that is not a Zambian mobile number', function (string $input): void {
    expect(ZambianMobile::normalise($input))->toBeNull();
})->with(['', 'abc', '0212000000', '09700001', '097000012345', '+27970000123', '0870000123']);

it('shows a mobile number grouped like the brand guide', function (): void {
    expect(ZambianMobile::format('+260970000123'))->toBe('+260 970 000 123');
});

it('stores an NRC as six digits, two digits and one digit', function (string $input): void {
    expect(Nrc::normalise($input))->toBe('000123/45/6');
})->with(['000123/45/6', '000123456', ' 000123 / 45 / 6 ']);

it('rejects an NRC without exactly nine digits', function (string $input): void {
    expect(Nrc::normalise($input))->toBeNull();
})->with(['', '00012345', '0001234567', '000123/45/X', 'ABC123/45/6']);
