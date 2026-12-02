<?php

declare(strict_types=1);

use App\Domain\PublicSite\Actions\EstimateCharges;
use Brick\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

// The estimator action refuses what the request would have refused, so it is safe to call
// from anywhere (PHASES.md P1-C3).

function estimatorDay(): CarbonImmutable
{
    return CarbonImmutable::parse('2027-03-24', 'Africa/Lusaka')->startOfDay();
}

it('refuses an amount under the minimum', function (): void {
    expect(fn () => app(EstimateCharges::class)->direct(Money::of('499.99', 'ZMW'), estimatorDay()->addDays(5), estimatorDay()))
        ->toThrow(InvalidArgumentException::class);
});

it('refuses a direct repayment date outside the window', function (): void {
    expect(fn () => app(EstimateCharges::class)->direct(Money::of('1000', 'ZMW'), CarbonImmutable::parse('2027-05-01', 'Africa/Lusaka'), estimatorDay()))
        ->toThrow(InvalidArgumentException::class);
});

it('uses the configured cut-off and maximum tenure for payroll estimates', function (): void {
    config(['pricing.estimator.payroll_cutoff_days' => 1]);

    // With a 1-day cut-off, payday tomorrow is the first deduction.
    expect(app(EstimateCharges::class)->payroll(Money::of('1000', 'ZMW'), 1, 25, estimatorDay())->firstDeductionDate->toDateString())->toBe('2027-03-25');

    config(['pricing.estimator.max_tenure_months' => 6]);

    expect(fn () => app(EstimateCharges::class)->payroll(Money::of('1000', 'ZMW'), 7, 25, estimatorDay()))->toThrow(InvalidArgumentException::class);
});
