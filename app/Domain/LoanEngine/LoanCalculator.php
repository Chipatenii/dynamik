<?php

declare(strict_types=1);

namespace App\Domain\LoanEngine;

use App\Domain\LoanEngine\Data\ChargeBreakdown;
use App\Domain\LoanEngine\Data\PricingTerms;
use App\Domain\LoanEngine\Data\RepaymentWindow;
use App\Support\LusakaTime;
use Brick\Math\BigInteger;
use Brick\Math\BigRational;
use Brick\Math\RoundingMode;
use Brick\Money\Money;
use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * Every loan rule in one place, with no database access, so the estimator, the
 * application form, staff review and payoff quotes all get the same answer
 * (SYSTEM_DESIGN.md section 5).
 *
 * Money maths runs on brick/money as exact fractions and is rounded once, half
 * up, to the ngwee (CLAUDE.md section 4). In brick/math 0.14 that rounding mode
 * is the enum case RoundingMode::HalfUp.
 */
final class LoanCalculator
{
    private const BASIS_POINTS = 10_000;

    // CLAUDE.md section 7: applying on the 1st to 20th, repay up to the 10th of the
    // next month. Applying on the 21st to month end, up to the last day of the next month.
    private const LAST_APPLICATION_DAY_FOR_THE_10TH = 20;

    private const REPAYMENT_DAY_OF_NEXT_MONTH = 10;

    public function meetsMinimum(Money $amount, PricingTerms $terms): bool
    {
        $this->assertKwacha($amount);

        return $amount->getMinorAmount()->isGreaterThanOrEqualTo($terms->minAmountNgwee);
    }

    /**
     * SYSTEM_DESIGN.md section 5.2: Fee = f × A, Disbursed = A − Fee,
     * Interest = r_d × A × d, Repayable = A + Interest.
     */
    public function charges(Money $amount, int $days, PricingTerms $terms): ChargeBreakdown
    {
        $this->assertKwacha($amount);

        if ($amount->isNegative()) {
            throw new InvalidArgumentException('The amount cannot be negative.');
        }

        if ($days < 1) {
            throw new InvalidArgumentException('Interest needs at least one day.');
        }

        $fee = $amount->multipliedBy(
            BigRational::ofFraction($terms->feeBps, self::BASIS_POINTS),
            RoundingMode::HalfUp,
        );

        // Rate × days is one exact fraction, so interest is rounded once for the whole
        // term and never day by day.
        $interest = $amount->multipliedBy(
            BigRational::ofFraction(BigInteger::of($terms->dailyRateBps)->multipliedBy($days), self::BASIS_POINTS),
            RoundingMode::HalfUp,
        );

        return new ChargeBreakdown(
            amount: $amount,
            fee: $fee,
            disbursed: $amount->minus($fee),
            interest: $interest,
            repayable: $amount->plus($interest),
            days: $days,
        );
    }

    /**
     * SYSTEM_DESIGN.md section 5.3, before the employer and contract caps, which
     * need an employer and so do not apply to the public estimator.
     */
    public function repaymentWindow(CarbonImmutable $appliedOn): RepaymentWindow
    {
        $appliedOn = $this->calendarDay($appliedOn);
        $nextMonth = $appliedOn->startOfMonth()->addMonthNoOverflow();

        $latest = $appliedOn->day <= self::LAST_APPLICATION_DAY_FOR_THE_10TH
            ? $nextMonth->setDay(self::REPAYMENT_DAY_OF_NEXT_MONTH)
            : $nextMonth->endOfMonth()->startOfDay();

        return new RepaymentWindow(earliest: $appliedOn->addDay(), latest: $latest);
    }

    /**
     * Whole calendar days between two dates in Lusaka.
     */
    public function interestDays(CarbonImmutable $from, CarbonImmutable $to): int
    {
        // diff()->days is an integer, unlike diffInDays(), which returns a float in Carbon 3.
        $interval = $this->calendarDay($from)->diff($this->calendarDay($to));

        if ($interval->invert === 1 || $interval->days === false) {
            throw new InvalidArgumentException('The end date cannot be before the start date.');
        }

        return $interval->days;
    }

    private function calendarDay(CarbonImmutable $date): CarbonImmutable
    {
        return $date->setTimezone(LusakaTime::TIMEZONE)->startOfDay();
    }

    private function assertKwacha(Money $amount): void
    {
        if ($amount->getCurrency()->getCurrencyCode() !== 'ZMW') {
            throw new InvalidArgumentException('Only ZMW amounts are supported.');
        }
    }
}
