<?php

declare(strict_types=1);

namespace App\Domain\Applications\Support;

use App\Domain\Applications\Data\AdvanceFigures;
use App\Domain\Applications\Models\Advance;
use App\Domain\LoanEngine\Data\Instalment;
use App\Domain\LoanEngine\Data\PayrollTerms;
use App\Domain\LoanEngine\Data\PricingTerms;
use App\Domain\LoanEngine\LoanCalculator;
use Brick\Money\Money;
use Carbon\CarbonImmutable;
use LogicException;

/**
 * Asks LoanCalculator for an advance's figures on a payout date, and copies them onto the
 * advance. No sums are worked out here (CLAUDE.md section 4, rule 4).
 */
final readonly class AdvanceQuoter
{
    public function __construct(private LoanCalculator $calculator) {}

    public function quote(Advance $advance, PricingTerms $pricing, PayrollTerms $payroll, CarbonImmutable $payoutDate): AdvanceFigures
    {
        $amount = $advance->principal();

        if ($advance->isPayroll()) {
            if ($advance->tenure_months === null) {
                throw new LogicException('A payroll advance needs its tenure.');
            }

            $quote = $this->calculator->payroll($amount, $payoutDate, $advance->tenure_months, $payroll, $pricing);
            $split = $this->calculator->chargeSplit($quote, $pricing);
            $instalments = $quote->instalments;

            return new AdvanceFigures(
                payoutDate: $quote->payoutDate,
                applicationFee: $quote->applicationFee,
                youReceive: $quote->youReceive,
                serviceFee: $split->serviceFee,
                interest: $split->interest,
                totalRepayment: $quote->totalRepayment,
                monthlyRepayment: $quote->monthlyRepayment(),
                firstRepaymentDate: $quote->firstDeductionDate,
                finalRepaymentDate: $instalments[count($instalments) - 1]->dueDate,
                firstPeriodDays: $quote->firstPeriodDays,
                instalments: $instalments,
            );
        }

        if ($advance->repayment_date === null) {
            throw new LogicException('A non-payroll advance needs its repayment date.');
        }

        $quote = $this->calculator->nonPayroll($amount, $payoutDate, $advance->repayment_date, $pricing);
        $split = $this->calculator->chargeSplit($quote, $pricing);

        return new AdvanceFigures(
            payoutDate: $quote->payoutDate,
            applicationFee: $quote->applicationFee,
            youReceive: $quote->youReceive,
            serviceFee: $split->serviceFee,
            interest: $split->interest,
            totalRepayment: $quote->totalRepayment,
            monthlyRepayment: $quote->monthlyRepayment(),
            firstRepaymentDate: $quote->repaymentDate,
            finalRepaymentDate: $quote->repaymentDate,
            firstPeriodDays: null,
            instalments: [new Instalment(number: 1, dueDate: $quote->repaymentDate, amount: $quote->totalRepayment)],
        );
    }

    /**
     * The figures as stored on the advance and the offer.
     */
    public static function fill(Advance $advance, AdvanceFigures $figures): void
    {
        $advance->payout_date = $figures->payoutDate;
        $advance->application_fee_ngwee = self::ngwee($figures->applicationFee);
        $advance->payout_amount_ngwee = self::ngwee($figures->youReceive);
        $advance->service_fee_ngwee = self::ngwee($figures->serviceFee);
        $advance->interest_ngwee = self::ngwee($figures->interest);
        $advance->total_repayment_ngwee = self::ngwee($figures->totalRepayment);
        $advance->monthly_repayment_ngwee = self::ngwee($figures->monthlyRepayment);
        $advance->first_repayment_date = $figures->firstRepaymentDate;
        $advance->final_repayment_date = $figures->finalRepaymentDate;
        $advance->first_period_days = $figures->firstPeriodDays;
    }

    public static function ngwee(Money $money): int
    {
        return $money->getMinorAmount()->toInt();
    }
}
