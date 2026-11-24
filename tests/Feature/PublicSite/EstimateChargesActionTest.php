<?php

declare(strict_types=1);

use App\Domain\LoanEngine\DefaultPricing;
use App\Domain\PublicSite\Actions\EstimateCharges;
use App\Support\LusakaTime;
use Brick\Money\Money;
use Carbon\CarbonImmutable;

function estimateToday(): CarbonImmutable
{
    return LusakaTime::parseDate('2026-11-24') ?? throw new LogicException('Bad test date.');
}

function estimateDate(string $date): CarbonImmutable
{
    return LusakaTime::parseDate($date) ?? throw new LogicException('Bad test date.');
}

it('counts interest from today to the repayment date', function (): void {
    $charges = app(EstimateCharges::class)->handle(
        Money::of('2000', 'ZMW'),
        estimateDate('2026-12-14'),
        estimateToday(),
    );

    expect($charges->days)->toBe(20)
        ->and((string) $charges->interest->getMinorAmount())->toBe('33200');
});

it('refuses an amount under the minimum', function (): void {
    app(EstimateCharges::class)->handle(Money::of('499.99', 'ZMW'), estimateDate('2026-12-14'), estimateToday());
})->throws(InvalidArgumentException::class);

it('refuses a repayment date outside the window', function (string $date): void {
    app(EstimateCharges::class)->handle(Money::of('2000', 'ZMW'), estimateDate($date), estimateToday());
})->with(['2026-11-24', '2027-01-01'])->throws(InvalidArgumentException::class);

it('reads the default pricing from config/pricing.php', function (): void {
    expect(app(DefaultPricing::class)->terms())
        ->feeBps->toBe(1000)
        ->dailyRateBps->toBe(83)
        ->minAmountNgwee->toBe(50000);
});

it('follows a change to the config instead of numbers in code', function (): void {
    config(['pricing.default.fee_bps' => 1500]);

    $charges = app(EstimateCharges::class)->handle(Money::of('2000', 'ZMW'), estimateDate('2026-12-14'), estimateToday());

    expect((string) $charges->fee->getMinorAmount())->toBe('30000');
});
