<?php

declare(strict_types=1);

use App\Support\MoneyFormatter;
use Brick\Money\Money;

it('shows money as ZMW with comma thousands and two decimals', function (int $ngwee, string $expected): void {
    expect(MoneyFormatter::format(Money::ofMinor($ngwee, 'ZMW')))->toBe($expected);
})->with([
    [0, 'ZMW 0.00'],
    [5, 'ZMW 0.05'],
    [50, 'ZMW 0.50'],
    [99999, 'ZMW 999.99'],
    [100000, 'ZMW 1,000.00'],
    [125050, 'ZMW 1,250.50'],
    [233200, 'ZMW 2,332.00'],
    [100000000, 'ZMW 1,000,000.00'],
    [123456789012, 'ZMW 1,234,567,890.12'],
]);

it('refuses negative amounts, which have no approved format yet', function (): void {
    MoneyFormatter::format(Money::ofMinor(-100, 'ZMW'));
})->throws(InvalidArgumentException::class);

it('refuses other currencies', function (): void {
    MoneyFormatter::format(Money::ofMinor(100, 'USD'));
})->throws(InvalidArgumentException::class);
