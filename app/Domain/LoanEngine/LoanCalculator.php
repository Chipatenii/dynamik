<?php

declare(strict_types=1);

namespace App\Domain\LoanEngine;

use App\Domain\LoanEngine\Data\Allocation;
use App\Domain\LoanEngine\Data\ChargeSplit;
use App\Domain\LoanEngine\Data\Instalment;
use App\Domain\LoanEngine\Data\NonPayrollQuote;
use App\Domain\LoanEngine\Data\PayrollQuote;
use App\Domain\LoanEngine\Data\PayrollTerms;
use App\Domain\LoanEngine\Data\PricingTerms;
use App\Domain\LoanEngine\Data\RepaymentWindow;
use App\Support\LusakaTime;
use Brick\Math\BigRational;
use Brick\Math\RoundingMode;
use Brick\Money\Money;
use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * Every loan rule in one place, with no database access, so the estimator, the
 * application form, staff review, offers, schedules and payoff quotes all get the same
 * answer (SYSTEM_DESIGN.md section 5, confirmed by the client on 26 and 27 November 2026).
 *
 * Every figure is worked out as one exact fraction and rounded once, half up, to the
 * ngwee (section 5.5, CLAUDE.md section 4). Dates are calendar days in Lusaka.
 */
final class LoanCalculator
{
    private const BASIS_POINTS = 10_000;

    // Section 5.1: daily charges are the monthly rate divided by 30.
    public const DAYS_PER_MONTH = 30;

    // Section 5.3: applying on the 1st to 20th, repay up to the 10th of the next month.
    // Applying on the 21st to month end, up to the last day of the next month.
    private const LAST_APPLICATION_DAY_FOR_THE_10TH = 20;

    private const REPAYMENT_DAY_OF_NEXT_MONTH = 10;

    public function meetsMinimum(Money $amount, PricingTerms $terms): bool
    {
        $this->assertKwacha($amount);

        return $amount->getMinorAmount()->isGreaterThanOrEqualTo($terms->minAmountNgwee);
    }

    /**
     * Section 5.2: charged once and deducted at payout.
     */
    public function applicationFee(Money $amount, PricingTerms $terms): Money
    {
        $this->assertAmount($amount);

        return $amount->multipliedBy(BigRational::ofFraction($terms->applicationFeeBps, self::BASIS_POINTS), RoundingMode::HalfUp);
    }

    /**
     * Section 5.3: Charges = A × r × d ÷ 30, repaid in one amount on the repayment date.
     */
    public function nonPayroll(Money $amount, CarbonImmutable $payoutDate, CarbonImmutable $repaymentDate, PricingTerms $terms): NonPayrollQuote
    {
        $this->assertAmount($amount);
        $payoutDate = $this->calendarDay($payoutDate);
        $repaymentDate = $this->calendarDay($repaymentDate);
        $days = $this->days($payoutDate, $repaymentDate);

        if ($days < 1) {
            throw new InvalidArgumentException('The repayment date must be after the payout date.');
        }

        $fee = $this->applicationFee($amount, $terms);
        $charges = $this->chargesFor($amount, $terms, $days);

        return new NonPayrollQuote(
            amount: $amount,
            applicationFee: $fee,
            youReceive: $amount->minus($fee),
            charges: $charges,
            totalRepayment: $amount->plus($charges),
            payoutDate: $payoutDate,
            repaymentDate: $repaymentDate,
            days: $days,
        );
    }

    /**
     * Section 5.3: the repayment dates a non-payroll advance may choose. The cap at the
     * end of the employment contract is applied by the caller, which knows the
     * contract.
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
     * Section 5.4: Charges = A × r × (d1 ÷ 30 + (n − 1)), Total = A + Charges, split into
     * n instalments, one per payday. Section 5.5: the first n − 1 instalments are
     * Total ÷ n rounded half up, and the last is what remains, so the total is exact.
     */
    public function payroll(Money $amount, CarbonImmutable $payoutDate, int $tenureMonths, PayrollTerms $payroll, PricingTerms $terms): PayrollQuote
    {
        $this->assertAmount($amount);

        if ($tenureMonths < 1 || $tenureMonths > $payroll->maxTenureMonths) {
            throw new InvalidArgumentException('The tenure must be from 1 month to the employer\'s maximum.');
        }

        $payoutDate = $this->calendarDay($payoutDate);
        $dueDates = $this->deductionDates($payoutDate, $payroll, $tenureMonths);
        $firstPeriodDays = $this->days($payoutDate, $dueDates[0]);

        $fee = $this->applicationFee($amount, $terms);
        $charges = $this->chargesFor($amount, $terms, $firstPeriodDays + self::DAYS_PER_MONTH * ($tenureMonths - 1));
        $total = $amount->plus($charges);

        $regular = $total->dividedBy($tenureMonths, RoundingMode::HalfUp);
        $instalments = [];

        foreach ($dueDates as $index => $dueDate) {
            $isLast = $index === $tenureMonths - 1;
            $instalments[] = new Instalment(
                number: $index + 1,
                dueDate: $dueDate,
                amount: $isLast ? $total->minus($regular->multipliedBy($tenureMonths - 1)) : $regular,
            );
        }

        return new PayrollQuote(
            amount: $amount,
            applicationFee: $fee,
            youReceive: $amount->minus($fee),
            charges: $charges,
            totalRepayment: $total,
            payoutDate: $payoutDate,
            tenureMonths: $tenureMonths,
            firstDeductionDate: $dueDates[0],
            firstPeriodDays: $firstPeriodDays,
            instalments: $instalments,
        );
    }

    /**
     * Adds amounts up exactly, such as the service fee and interest shown as one line, or a
     * deduction list's total, so every sum of money happens in this class (CLAUDE.md
     * section 4, rule 4).
     */
    public function sum(Money ...$amounts): Money
    {
        $total = Money::zero('ZMW');

        foreach ($amounts as $amount) {
            $this->assertKwacha($amount);
            $total = $total->plus($amount);
        }

        return $total;
    }

    /**
     * The charges split into the service fee and interest, posted as separate ledger
     * entries at payout (Innocent, 8 December 2026). The service fee is its own share of
     * the same days, rounded once half up, and interest is what remains, so the two
     * always add up to the quote's charges exactly, as the final instalment does in 5.5.
     */
    public function chargeSplit(NonPayrollQuote|PayrollQuote $quote, PricingTerms $terms): ChargeSplit
    {
        $days = $quote instanceof NonPayrollQuote
            ? $quote->days
            : $quote->firstPeriodDays + self::DAYS_PER_MONTH * ($quote->tenureMonths - 1);

        $serviceFee = $quote->amount->multipliedBy(
            BigRational::ofFraction($terms->serviceFeeMonthlyBps * $days, self::BASIS_POINTS * self::DAYS_PER_MONTH),
            RoundingMode::HalfUp,
        );

        return new ChargeSplit(serviceFee: $serviceFee, interest: $quote->charges->minus($serviceFee));
    }

    /**
     * Section 5.4, rule 1: the first payday at least the cut-off after payout. If the
     * payday is closer than that, the first deduction moves to the following payday.
     */
    public function firstDeductionDate(CarbonImmutable $payoutDate, PayrollTerms $payroll): CarbonImmutable
    {
        $payoutDate = $this->calendarDay($payoutDate);
        $month = $payoutDate->startOfMonth();

        // The payday this month or next is always within two months, plus the cut-off.
        for ($i = 0; $i < 24; $i++) {
            $payday = $this->paydayIn($month->addMonthsNoOverflow($i), $payroll->paydayOfMonth);

            if ($this->days($payoutDate, $payday) >= $payroll->cutoffDays && $payday->greaterThanOrEqualTo($payoutDate)) {
                return $payday;
            }
        }

        throw new InvalidArgumentException('No payday falls within the cut-off. Check the cut-off days.');
    }

    /**
     * Section 5.6: what clears a non-payroll advance on date t. Charges for the days used
     * only, never more than the original charges. The application fee is not refunded.
     */
    public function nonPayrollSettlement(NonPayrollQuote $quote, CarbonImmutable $on, Money $paymentsReceived, PricingTerms $terms): Money
    {
        $this->assertKwacha($paymentsReceived);
        $accrued = $this->chargesFor($quote->amount, $terms, $this->daysUsed($quote->payoutDate, $on));

        return $quote->amount->plus($this->atMost($accrued, $quote->charges))->minus($paymentsReceived);
    }

    /**
     * Section 5.6 for payroll: by the day inside the first period. After k completed
     * periods, d1 ÷ 30 + (k − 1) months plus the days since the last payday, with that
     * part period capped at one month, and never more than the original charges.
     */
    public function payrollSettlement(PayrollQuote $quote, CarbonImmutable $on, Money $paymentsReceived, PricingTerms $terms): Money
    {
        $this->assertKwacha($paymentsReceived);
        $on = $this->calendarDay($on);

        $completed = 0;
        $lastPayday = null;

        foreach ($quote->instalments as $instalment) {
            if ($instalment->dueDate->lessThanOrEqualTo($on)) {
                $completed++;
                $lastPayday = $instalment->dueDate;
            }
        }

        if ($lastPayday === null) {
            $chargeDays = $this->daysUsed($quote->payoutDate, $on);
        } else {
            $partDays = min($this->days($lastPayday, $on), self::DAYS_PER_MONTH);
            $chargeDays = $quote->firstPeriodDays + self::DAYS_PER_MONTH * ($completed - 1) + $partDays;
        }

        $accrued = $this->chargesFor($quote->amount, $terms, $chargeDays);

        return $quote->amount->plus($this->atMost($accrued, $quote->charges))->minus($paymentsReceived);
    }

    /**
     * Section 5.9: the amount carried forward, due one month later on the same day of the
     * month, or its last day, with one full month of charges and a new application fee.
     */
    public function interestOnly(Money $carried, CarbonImmutable $due, PricingTerms $terms): NonPayrollQuote
    {
        $this->assertAmount($carried);
        $due = $this->calendarDay($due);
        $fee = $this->applicationFee($carried, $terms);
        $charges = $this->chargesFor($carried, $terms, self::DAYS_PER_MONTH);

        return new NonPayrollQuote(
            amount: $carried,
            applicationFee: $fee,
            // No new money is paid out.
            youReceive: Money::zero('ZMW'),
            charges: $charges,
            totalRepayment: $carried->plus($charges),
            payoutDate: $due,
            repaymentDate: $due->addMonthNoOverflow(),
            days: self::DAYS_PER_MONTH,
        );
    }

    /**
     * Sections 5.6 and 5.9: charges used by date t in the month after an interest-only
     * payment. By the day, with the whole month due on its last day, however long it is, and
     * nothing before it starts.
     */
    public function interestOnlyAccrued(Money $carried, CarbonImmutable $start, CarbonImmutable $on, PricingTerms $terms): Money
    {
        $this->assertAmount($carried);
        $start = $this->calendarDay($start);
        $on = $this->calendarDay($on);
        $days = $on->greaterThanOrEqualTo($start->addMonthNoOverflow())
            ? self::DAYS_PER_MONTH
            : max(0, min($this->days($start, $on), self::DAYS_PER_MONTH));

        return $this->chargesFor($carried, $terms, $days);
    }

    /**
     * Section 5.11: charges for some days on what is still borrowed after part of a direct
     * advance was repaid. The cap is what the schedule has left, so rounding twice never
     * raises the total.
     */
    public function chargesOnRest(Money $carried, int $days, Money $cap, PricingTerms $terms): Money
    {
        $this->assertAmount($carried);
        $this->assertAmount($cap);

        return $this->atMost($this->chargesFor($carried, $terms, $days), $cap);
    }

    /**
     * Section 5.10: what is still borrowed after an early part repayment, over the paydays
     * left. With an instalment to stay within, over the fewest paydays that do.
     */
    public function rescheduled(Money $carried, CarbonImmutable $on, int $paydaysLeft, ?Money $within, PayrollTerms $payroll, PricingTerms $terms): PayrollQuote
    {
        if ($within !== null) {
            for ($paydays = 1; $paydays < $paydaysLeft; $paydays++) {
                $quote = $this->payroll($carried, $on, $paydays, $payroll, $terms);

                if (! $quote->monthlyRepayment()->isGreaterThan($within)) {
                    return $quote;
                }
            }
        }

        return $this->payroll($carried, $on, $paydaysLeft, $payroll, $terms);
    }

    /**
     * Charges split into the service fee and interest by their rates, with interest as what
     * remains, as in chargeSplit().
     */
    public function splitCharges(Money $charges, PricingTerms $terms): ChargeSplit
    {
        $this->assertAmount($charges);
        $rate = $terms->monthlyChargeBps();

        if ($rate === 0) {
            return new ChargeSplit(serviceFee: $charges, interest: Money::zero('ZMW'));
        }

        $serviceFee = $charges->multipliedBy(BigRational::ofFraction($terms->serviceFeeMonthlyBps, $rate), RoundingMode::HalfUp);

        return new ChargeSplit(serviceFee: $serviceFee, interest: $charges->minus($serviceFee));
    }

    /**
     * Section 5.8: all penalties after this many penalty days, A × r × days ÷ 30, never more
     * than the amount borrowed.
     */
    public function penalties(Money $borrowed, int $penaltyDays, PricingTerms $terms): Money
    {
        $this->assertAmount($borrowed);

        return $this->atMost($this->chargesFor($borrowed, $terms, $penaltyDays), $borrowed);
    }

    /**
     * Section 5.11: a payment clears charges first, then penalties, then the amount borrowed.
     */
    public function allocate(Money $payment, Allocation $owed): Allocation
    {
        $this->assertAmount($payment);

        if ($payment->isGreaterThan($owed->total())) {
            throw new InvalidArgumentException('The payment is more than is owed.');
        }

        $charges = $this->atMost($payment, $owed->charges);
        $penalties = $this->atMost($payment->minus($charges), $owed->penalties);

        return new Allocation($charges, $penalties, $payment->minus($charges)->minus($penalties));
    }

    /**
     * Section 5.7: the new monthly repayment plus those of active Dynamik advances may not
     * exceed the limit share of net pay after other loan repayments. Compared exactly,
     * with no rounding.
     *
     * @param  list<Money>  $activeMonthlyRepayments
     */
    public function fitsLimit(Money $newMonthlyRepayment, array $activeMonthlyRepayments, Money $netPay, Money $otherLoanRepayments, PricingTerms $terms): bool
    {
        $total = $newMonthlyRepayment;

        foreach ([$newMonthlyRepayment, $netPay, $otherLoanRepayments, ...$activeMonthlyRepayments] as $money) {
            $this->assertKwacha($money);
        }

        foreach ($activeMonthlyRepayments as $repayment) {
            $total = $total->plus($repayment);
        }

        // total × 10 000 ≤ (net pay − other loans) × limit share, all in ngwee.
        $left = $total->getMinorAmount()->toBigInteger()->multipliedBy(self::BASIS_POINTS);
        $right = $netPay->minus($otherLoanRepayments)->getMinorAmount()->toBigInteger()->multipliedBy($terms->limitShareBps);

        return $left->isLessThanOrEqualTo($right);
    }

    /**
     * Whole calendar days between two dates in Lusaka.
     */
    public function days(CarbonImmutable $from, CarbonImmutable $to): int
    {
        // diff()->days is an integer, unlike diffInDays(), which returns a float in Carbon 3.
        $interval = $this->calendarDay($from)->diff($this->calendarDay($to));

        if ($interval->days === false) {
            throw new InvalidArgumentException('The days between the dates could not be counted.');
        }

        return $interval->invert === 1 ? -$interval->days : $interval->days;
    }

    /**
     * Section 5.4, rule 4: in a month without the payday, payday is the month's last day.
     */
    public function paydayIn(CarbonImmutable $month, int $paydayOfMonth): CarbonImmutable
    {
        $start = $this->calendarDay($month)->startOfMonth();

        return $start->setDay(min($paydayOfMonth, $start->daysInMonth));
    }

    /**
     * @return list<CarbonImmutable>
     */
    private function deductionDates(CarbonImmutable $payoutDate, PayrollTerms $payroll, int $tenureMonths): array
    {
        $first = $this->firstDeductionDate($payoutDate, $payroll);
        $dates = [];

        for ($i = 0; $i < $tenureMonths; $i++) {
            $dates[] = $this->paydayIn($first->startOfMonth()->addMonthsNoOverflow($i), $payroll->paydayOfMonth);
        }

        return $dates;
    }

    /**
     * A × r × days ÷ 30, as one exact fraction rounded once.
     */
    private function chargesFor(Money $amount, PricingTerms $terms, int $days): Money
    {
        if ($days < 0) {
            throw new InvalidArgumentException('Charges need a whole number of days, not fewer than none.');
        }

        return $amount->multipliedBy(
            BigRational::ofFraction($terms->monthlyChargeBps() * $days, self::BASIS_POINTS * self::DAYS_PER_MONTH),
            RoundingMode::HalfUp,
        );
    }

    private function daysUsed(CarbonImmutable $payoutDate, CarbonImmutable $on): int
    {
        $days = $this->days($payoutDate, $on);

        if ($days < 0) {
            throw new InvalidArgumentException('Settlement cannot be before the payout date.');
        }

        return $days;
    }

    private function atMost(Money $value, Money $cap): Money
    {
        return $value->isGreaterThan($cap) ? $cap : $value;
    }

    private function calendarDay(CarbonImmutable $date): CarbonImmutable
    {
        return $date->setTimezone(LusakaTime::TIMEZONE)->startOfDay();
    }

    private function assertAmount(Money $amount): void
    {
        $this->assertKwacha($amount);

        if ($amount->isNegative()) {
            throw new InvalidArgumentException('The amount cannot be negative.');
        }
    }

    private function assertKwacha(Money $amount): void
    {
        if ($amount->getCurrency()->getCurrencyCode() !== 'ZMW') {
            throw new InvalidArgumentException('Only ZMW amounts are supported.');
        }
    }
}
