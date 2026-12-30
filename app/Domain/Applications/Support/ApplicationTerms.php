<?php

declare(strict_types=1);

namespace App\Domain\Applications\Support;

use App\Domain\Affordability\Support\RepaymentsHeld;
use App\Domain\Applications\Data\AdvanceFigures;
use App\Domain\Applications\Data\AdvanceRequest;
use App\Domain\Applications\Exceptions\ApplicationRefused;
use App\Domain\Applications\Models\Advance;
use App\Domain\Employers\Models\Employer;
use App\Domain\Identity\Enums\AccountStatus;
use App\Domain\Identity\Models\Borrower;
use App\Domain\Kyc\Enums\KycStatus;
use App\Domain\LoanEngine\LoanCalculator;
use App\Domain\Pricing\Support\PricingPlans;
use App\Support\LusakaTime;
use App\Support\MoneyFormatter;
use Brick\Money\Money;
use Carbon\CarbonImmutable;

/**
 * Whether a borrower may apply, and for what (SYSTEM_DESIGN.md sections 5.3, 5.4, 5.7 and
 * 6.1). Used for the charges shown on the form and again when the application is submitted,
 * so both always agree. The limit uses the declared net pay here; the automatic rules check
 * it again with the net pay the employer confirms (section 6.3).
 */
final readonly class ApplicationTerms
{
    public function __construct(
        private LoanCalculator $calculator,
        private AdvanceQuoter $quoter,
    ) {}

    /**
     * The employer the borrower applies through, chosen at sign-up.
     *
     * @throws ApplicationRefused
     */
    public function employer(Borrower $borrower, CarbonImmutable $today): Employer
    {
        if ($borrower->account_status !== AccountStatus::Active || $borrower->kyc_status !== KycStatus::Approved) {
            throw new ApplicationRefused(ApplicationRefused::FIELD, 'borrower.apply_account_not_active');
        }

        // Messages about the advance need one confirmed contact, the mobile number or the email
        // address (Innocent, 30 Dec 2026).
        if ($borrower->user->phone_verified_at === null && $borrower->user->emailForCodes() === null) {
            throw new ApplicationRefused(ApplicationRefused::FIELD, 'borrower.apply_phone_unconfirmed');
        }

        $employer = $borrower->employer_id === null ? null : Employer::query()->find($borrower->employer_id);

        // The borrower is never told why (SYSTEM_DESIGN.md section 6.7).
        if ($employer === null || ! $employer->acceptsAdvances($today)) {
            throw new ApplicationRefused(ApplicationRefused::FIELD, 'borrower.apply_employer_unavailable');
        }

        return $employer;
    }

    /**
     * An advance with these terms, not saved.
     */
    public function draft(Borrower $borrower, Employer $employer, AdvanceRequest $request, CarbonImmutable $today): Advance
    {
        return new Advance([
            'borrower_id' => $borrower->id,
            'employer_id' => $employer->id,
            'repayment_method' => $employer->repayment_method,
            'applied_on' => $today->toDateString(),
            'principal_ngwee' => AdvanceQuoter::ngwee($request->amount),
            'tenure_months' => $request->tenureMonths,
            'repayment_date' => $request->repaymentDate?->toDateString(),
        ]);
    }

    /**
     * The charges if the money were paid out today, with the pricing in force today.
     *
     * @throws ApplicationRefused
     */
    public function figures(Advance $draft, Employer $employer, AdvanceRequest $request, CarbonImmutable $today): AdvanceFigures
    {
        $pricing = PricingPlans::inForce($employer->id, $today)->terms();

        if (! $this->calculator->meetsMinimum($request->amount, $pricing)) {
            throw new ApplicationRefused('amount', 'estimator.amount_minimum', ['minimum' => MoneyFormatter::format(Money::ofMinor($pricing->minAmountNgwee, 'ZMW'))]);
        }

        if ($draft->isPayroll()) {
            if ($request->tenureMonths === null || $request->tenureMonths < 1 || $request->tenureMonths > $employer->max_tenure_months) {
                throw new ApplicationRefused('tenure_months', 'borrower.apply_tenure_range');
            }
        } else {
            $window = $this->calculator->repaymentWindow($today);

            if ($request->repaymentDate === null || ! $window->contains($request->repaymentDate)) {
                throw new ApplicationRefused('repayment_date', 'estimator.date_window', [
                    'from' => LusakaTime::formatForText($window->earliest),
                    'to' => LusakaTime::formatForText($window->latest),
                ]);
            }
        }

        $figures = $this->quoter->quote($draft, $pricing, $employer->payrollTerms(), $today);

        if (! $this->calculator->fitsLimit($figures->monthlyRepayment, RepaymentsHeld::forBorrower($draft->borrower_id), $request->netPay, $request->otherLoanRepayments, $pricing)) {
            throw new ApplicationRefused('amount', $draft->isPayroll() ? 'borrower.apply_over_limit_payroll' : 'borrower.apply_over_limit_direct');
        }

        return $figures;
    }
}
