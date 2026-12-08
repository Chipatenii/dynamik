<?php

declare(strict_types=1);

namespace App\Domain\Offers\Actions;

use App\Domain\Applications\Models\Advance;
use App\Domain\Applications\Support\AdvanceQuoter;
use App\Domain\Employers\Models\Employer;
use App\Domain\Offers\Models\Offer;
use App\Domain\Pricing\Support\PricingPlans;
use App\Support\LusakaTime;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Copies the pricing and employer terms onto the advance and makes the offer, with the
 * exact figures from LoanCalculator for payout today (SYSTEM_DESIGN.md sections 4 and 6.4,
 * CLAUDE.md section 5, rule 7). Runs inside the move to Offered, on the locked advance.
 */
final readonly class MakeOffer
{
    public function __construct(private AdvanceQuoter $quoter) {}

    public function onLocked(Advance $advance): Offer
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('An offer is made inside the move to Offered.');
        }

        $today = LusakaTime::today();
        $employer = Employer::query()->findOrFail($advance->employer_id);
        $plan = PricingPlans::inForce($advance->employer_id, $today);

        $advance->pricing_plan_id = $plan->id;
        $advance->application_fee_bps = $plan->application_fee_bps;
        $advance->service_fee_monthly_bps = $plan->service_fee_monthly_bps;
        $advance->interest_monthly_bps = $plan->interest_monthly_bps;
        $advance->limit_share_bps = $plan->limit_share_bps;
        $advance->min_amount_ngwee = $plan->min_amount_ngwee;
        $advance->payday_day = $employer->payday_day;
        $advance->payroll_cutoff_days = $employer->payroll_cutoff_days;
        $advance->max_tenure_months = $employer->max_tenure_months;

        $figures = $this->quoter->quote($advance, $advance->pricingTerms(), $advance->payrollTerms(), $today);
        AdvanceQuoter::fill($advance, $figures);

        return Offer::query()->create([
            'advance_id' => $advance->id,
            'principal_ngwee' => $advance->principal_ngwee,
            'application_fee_ngwee' => AdvanceQuoter::ngwee($figures->applicationFee),
            'payout_amount_ngwee' => AdvanceQuoter::ngwee($figures->youReceive),
            'service_fee_ngwee' => AdvanceQuoter::ngwee($figures->serviceFee),
            'interest_ngwee' => AdvanceQuoter::ngwee($figures->interest),
            'total_repayment_ngwee' => AdvanceQuoter::ngwee($figures->totalRepayment),
            'monthly_repayment_ngwee' => AdvanceQuoter::ngwee($figures->monthlyRepayment),
            'instalment_count' => count($figures->instalments),
            'payout_date' => $figures->payoutDate,
            'first_repayment_date' => $figures->firstRepaymentDate,
            'final_repayment_date' => $figures->finalRepaymentDate,
            'expires_at' => now()->addHours(Config::integer('advances.offer_expiry_hours')),
        ]);
    }
}
