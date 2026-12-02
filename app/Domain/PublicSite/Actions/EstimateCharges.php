<?php

declare(strict_types=1);

namespace App\Domain\PublicSite\Actions;

use App\Domain\LoanEngine\Data\NonPayrollQuote;
use App\Domain\LoanEngine\Data\PayrollQuote;
use App\Domain\LoanEngine\Data\PayrollTerms;
use App\Domain\LoanEngine\Data\PricingTerms;
use App\Domain\LoanEngine\LoanCalculator;
use App\Domain\Pricing\Support\PricingPlans;
use Brick\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Config;
use InvalidArgumentException;

/**
 * The public loan estimator (PHASES.md P1-04, rebuilt under P1-C3). Display only: it
 * stores nothing. It uses the same LoanCalculator as real advances and the default
 * pricing in force today, and assumes the money is paid out today.
 */
final readonly class EstimateCharges
{
    public function __construct(private LoanCalculator $calculator) {}

    public function terms(CarbonImmutable $today): PricingTerms
    {
        return PricingPlans::inForce(null, $today)->terms();
    }

    public function payroll(Money $amount, int $tenureMonths, int $paydayOfMonth, CarbonImmutable $today): PayrollQuote
    {
        $terms = $this->terms($today);
        $this->assertMinimum($amount, $terms);

        $payroll = new PayrollTerms(
            paydayOfMonth: $paydayOfMonth,
            cutoffDays: Config::integer('pricing.estimator.payroll_cutoff_days'),
            maxTenureMonths: Config::integer('pricing.estimator.max_tenure_months'),
        );

        return $this->calculator->payroll($amount, $today, $tenureMonths, $payroll, $terms);
    }

    public function direct(Money $amount, CarbonImmutable $repaymentDate, CarbonImmutable $today): NonPayrollQuote
    {
        $terms = $this->terms($today);
        $this->assertMinimum($amount, $terms);

        if (! $this->calculator->repaymentWindow($today)->contains($repaymentDate)) {
            throw new InvalidArgumentException('The repayment date is outside the repayment window.');
        }

        return $this->calculator->nonPayroll($amount, $today, $repaymentDate, $terms);
    }

    private function assertMinimum(Money $amount, PricingTerms $terms): void
    {
        if (! $this->calculator->meetsMinimum($amount, $terms)) {
            throw new InvalidArgumentException('The amount is below the minimum advance.');
        }
    }
}
