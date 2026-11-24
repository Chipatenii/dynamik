<?php

declare(strict_types=1);

use App\Support\LusakaTime;
use Carbon\CarbonImmutable;

afterEach(function (): void {
    CarbonImmutable::setTestNow();
});

it('reads a calendar date as midnight in Lusaka', function (): void {
    $date = LusakaTime::parseDate('2026-12-14');

    expect($date?->format('Y-m-d H:i:s e'))->toBe('2026-12-14 00:00:00 Africa/Lusaka');
});

it('rejects anything that is not a real Y-m-d date', function (string $input): void {
    expect(LusakaTime::parseDate($input))->toBeNull();
})->with(['2026-02-30', '2027-02-29', '2026-1-5', '14/12/2026', '2026-12-14T00:00', 'abc', '']);

it('takes today from the clock in Lusaka', function (): void {
    // 22:30 UTC on 20 November is 00:30 on 21 November in Lusaka.
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-20 22:30:00', 'UTC'));

    expect(LusakaTime::today()->format('Y-m-d H:i:s e'))->toBe('2026-11-21 00:00:00 Africa/Lusaka');
});

it('writes dates for text as day, month and year', function (string $date, string $expected): void {
    expect(LusakaTime::formatForText(CarbonImmutable::parse($date, 'Africa/Lusaka')))->toBe($expected);
})->with([
    ['2026-12-25', '25 December 2026'],
    ['2027-01-05', '5 January 2027'],
]);
