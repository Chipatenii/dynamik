<?php

declare(strict_types=1);

namespace App\Domain\Decisioning\Actions;

use App\Domain\Affordability\Enums\EmploymentType;
use App\Domain\Affordability\Models\AffordabilityAssessment;
use App\Domain\Applications\Data\AdvanceFigures;
use App\Domain\Applications\Enums\AdvanceStatus;
use App\Domain\Applications\Exceptions\AdvanceTransitionRefused;
use App\Domain\Applications\Models\Advance;
use App\Domain\Applications\Notifications\AdvanceNotifier;
use App\Domain\Applications\Support\AdvanceQuoter;
use App\Domain\Applications\Support\AdvanceTransitions;
use App\Domain\Decisioning\Enums\AdvanceRule;
use App\Domain\Decisioning\Models\AdvanceRuleResult;
use App\Domain\Employers\Enums\EmployerStatus;
use App\Domain\Employers\Models\Employer;
use App\Domain\Identity\Enums\AccountStatus;
use App\Domain\Identity\Models\Borrower;
use App\Domain\Kyc\Enums\KycStatus;
use App\Domain\LoanEngine\Data\PricingTerms;
use App\Domain\LoanEngine\LoanCalculator;
use App\Domain\Offers\Actions\MakeOffer;
use App\Domain\Payouts\Models\PayoutAccount;
use App\Domain\Pricing\Support\PricingPlans;
use App\Support\LusakaTime;
use App\Support\Text;
use Brick\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * The automatic checks after the employer approves (SYSTEM_DESIGN.md section 6.3, PHASES.md
 * P1-C6). If every rule passes, the offer goes to the borrower without a loan officer; if
 * any fails, a loan officer decides. Every result is stored with the values it compared.
 */
final readonly class RunAdvanceRules
{
    public function __construct(
        private LoanCalculator $calculator,
        private AdvanceQuoter $quoter,
        private MakeOffer $makeOffer,
        private AdvanceNotifier $notifier,
    ) {}

    /**
     * @throws AdvanceTransitionRefused
     */
    public function handle(Advance $advance): Advance
    {
        [$moved, $failed] = DB::transaction(function () use ($advance): array {
            $locked = Advance::query()->withoutGlobalScopes()->lockForUpdate()->findOrFail($advance->id);

            if ($locked->status !== AdvanceStatus::AutoCheck) {
                throw new AdvanceTransitionRefused("Rules run only in auto_check, not {$locked->status->value}.");
            }

            // Locks the borrower, so two advances checked at once can't both use the same limit.
            Borrower::query()->withoutGlobalScopes()->lockForUpdate()->findOrFail($locked->borrower_id);

            $runAt = now();
            $failed = [];

            foreach ($this->results($locked) as $rule => [$passed, $checked]) {
                AdvanceRuleResult::query()->create([
                    'advance_id' => $locked->id,
                    'rule' => $rule,
                    'passed' => $passed,
                    'checked' => $checked,
                    'run_at' => $runAt,
                ]);

                if (! $passed) {
                    $failed[] = AdvanceRule::from($rule);
                }
            }

            if ($failed === []) {
                return [AdvanceTransitions::move($locked, AdvanceStatus::Offered, null, null, function (Advance $row): void {
                    $this->makeOffer->onLocked($row);
                }), []];
            }

            $names = self::names($failed);

            return [AdvanceTransitions::move($locked, AdvanceStatus::OfficerReview, null, $names, static function (): void {}), $failed];
        });

        $this->notifier->moved($moved, $moved->status, self::names($failed));

        return $moved;
    }

    /**
     * @param  list<AdvanceRule>  $rules
     */
    public static function names(array $rules): string
    {
        return implode(', ', array_map(static fn (AdvanceRule $rule): string => Text::get("admin.rule_{$rule->value}"), $rules));
    }

    /**
     * @return array<string, array{0: bool, 1: array<string, string|int|bool|null>}>
     */
    private function results(Advance $advance): array
    {
        $borrower = Borrower::query()->withoutGlobalScopes()->findOrFail($advance->borrower_id);
        $employer = Employer::query()->findOrFail($advance->employer_id);
        $assessment = AffordabilityAssessment::query()->where('advance_id', $advance->id)->first();
        $today = LusakaTime::today();
        $pricing = PricingPlans::inForce($advance->employer_id, $today)->terms();

        // The figures for payout today with today's pricing, shared by the limit and
        // contract rules. A tenure or date the calculator refuses fails both.
        try {
            $figures = $this->quoter->quote($advance, $pricing, $employer->payrollTerms(), $today);
        } catch (InvalidArgumentException $exception) {
            $figures = $exception->getMessage();
        }

        return [
            AdvanceRule::Account->value => [
                $borrower->account_status === AccountStatus::Active && $borrower->kyc_status === KycStatus::Approved,
                ['account_status' => $borrower->account_status->value, 'kyc_status' => $borrower->kyc_status->value],
            ],
            AdvanceRule::Employer->value => $this->employer($employer, $today),
            AdvanceRule::Limit->value => $this->limit($advance, $assessment, $figures, $pricing),
            AdvanceRule::Arrears->value => $this->arrears($advance),
            AdvanceRule::Contract->value => $this->contract($assessment, $figures),
            AdvanceRule::Probation->value => $this->probation($assessment),
            AdvanceRule::Tenure->value => $this->tenure($advance, $employer),
            AdvanceRule::PayoutAccount->value => $this->payoutAccount($advance),
        ];
    }

    /**
     * @return array{0: bool, 1: array<string, string|int|bool|null>}
     */
    private function employer(Employer $employer, CarbonImmutable $today): array
    {
        $mouActive = $employer->mou_start_date->lessThanOrEqualTo($today)
            && ($employer->mou_end_date === null || $employer->mou_end_date->greaterThanOrEqualTo($today));

        return [
            $employer->status === EmployerStatus::Active && $mouActive,
            ['status' => $employer->status->value, 'mou_start_date' => $employer->mou_start_date->toDateString(), 'mou_end_date' => $employer->mou_end_date?->toDateString()],
        ];
    }

    /**
     * Section 5.7: the new monthly repayment plus those of the borrower's other advances
     * within the limit share of the employer-confirmed net pay after other loans, and the
     * amount at least the minimum. Worked out with today's pricing for payout today.
     *
     * @return array{0: bool, 1: array<string, string|int|bool|null>}
     */
    private function limit(Advance $advance, ?AffordabilityAssessment $assessment, AdvanceFigures|string $figures, PricingTerms $pricing): array
    {
        if (is_string($figures)) {
            return [false, ['error' => $figures]];
        }

        $netPay = $assessment?->confirmedNetPay();

        $others = array_values(Advance::query()->withoutGlobalScopes()
            ->where('borrower_id', $advance->borrower_id)
            ->whereKeyNot($advance->id)
            ->whereIn('status', array_map(static fn (AdvanceStatus $status): string => $status->value, AdvanceStatus::holdingLimit()))
            ->pluck('monthly_repayment_ngwee')
            ->map(static fn (mixed $ngwee): Money => Money::ofMinor(is_int($ngwee) ? $ngwee : 0, 'ZMW'))
            ->all());

        $meetsMinimum = $this->calculator->meetsMinimum($advance->principal(), $pricing);
        $fits = $assessment !== null && $netPay !== null
            && $this->calculator->fitsLimit($figures->monthlyRepayment, $others, $netPay, $assessment->otherLoanRepayments(), $pricing);

        return [
            $meetsMinimum && $fits,
            [
                'monthly_repayment_ngwee' => AdvanceQuoter::ngwee($figures->monthlyRepayment),
                'other_advances' => count($others),
                'confirmed_net_pay_ngwee' => $assessment?->confirmed_net_pay_ngwee,
                'other_loan_repayments_ngwee' => $assessment?->other_loan_repayments_ngwee,
                'limit_share_bps' => $pricing->limitShareBps,
                'meets_minimum' => $meetsMinimum,
            ],
        ];
    }

    /**
     * @return array{0: bool, 1: array<string, string|int|bool|null>}
     */
    private function arrears(Advance $advance): array
    {
        $overdue = Advance::query()->withoutGlobalScopes()
            ->where('borrower_id', $advance->borrower_id)
            ->where('status', AdvanceStatus::Overdue->value)
            ->count();

        return [$overdue === 0, ['overdue_advances' => $overdue]];
    }

    /**
     * The final repayment falls before the contract end date the employer gives when
     * reviewing the advance (client, 10 December 2026). Permanent staff pass. Strictly before,
     * unless advances.final_repayment_may_fall_on_contract_end says otherwise, an open rule
     * (CLAUDE.md section 8). With no answer yet, as until the employer review (P2-X1) is built,
     * the rule fails, so a loan officer decides.
     *
     * @return array{0: bool, 1: array<string, string|int|bool|null>}
     */
    private function contract(?AffordabilityAssessment $assessment, AdvanceFigures|string $figures): array
    {
        $type = $assessment?->employment_type;
        $end = $assessment?->contract_end_date;
        $final = is_string($figures) ? null : $figures->finalRepaymentDate;

        $checked = [
            'employment_type' => $type?->value,
            'contract_end_date' => $end?->toDateString(),
            'final_repayment_date' => $final?->toDateString(),
        ];

        if (is_string($figures)) {
            return [false, $checked + ['error' => $figures]];
        }

        $passes = match ($type) {
            EmploymentType::Permanent => true,
            EmploymentType::FixedTerm => $end !== null && $final !== null && (Config::boolean('advances.final_repayment_may_fall_on_contract_end')
                ? $final->toDateString() <= $end->toDateString()
                : $final->toDateString() < $end->toDateString()),
            null => false,
        };

        return [$passes, $checked];
    }

    /**
     * The employer has confirmed the borrower is past probation (client, 10 December 2026).
     * No answer yet fails, so a loan officer decides.
     *
     * @return array{0: bool, 1: array<string, string|int|bool|null>}
     */
    private function probation(?AffordabilityAssessment $assessment): array
    {
        return [$assessment?->past_probation === true, ['past_probation' => $assessment?->past_probation]];
    }

    /**
     * Payroll: the tenure within the employer's maximum. Non-payroll: the repayment date
     * within the window for the day it was applied for (section 5.3).
     *
     * @return array{0: bool, 1: array<string, string|int|bool|null>}
     */
    private function tenure(Advance $advance, Employer $employer): array
    {
        if ($advance->isPayroll()) {
            $months = (int) $advance->tenure_months;

            return [$months >= 1 && $months <= $employer->max_tenure_months, ['tenure_months' => $months, 'max_tenure_months' => $employer->max_tenure_months]];
        }

        $window = $this->calculator->repaymentWindow($advance->applied_on);
        $date = $advance->repayment_date;

        return [
            $date !== null && $window->contains($date),
            ['repayment_date' => $date?->toDateString(), 'earliest' => $window->earliest->toDateString(), 'latest' => $window->latest->toDateString()],
        ];
    }

    /**
     * The mobile money number checked by Accounts and registered in the borrower's own
     * name (Innocent, 8 December 2026).
     *
     * @return array{0: bool, 1: array<string, string|int|bool|null>}
     */
    private function payoutAccount(Advance $advance): array
    {
        $account = PayoutAccount::query()->where('borrower_id', $advance->borrower_id)->whereNull('replaced_at')->first();

        return [
            $account !== null && $account->isUsable(),
            ['provider' => $account?->provider->value, 'checked' => $account?->verified_at !== null, 'name_matches' => $account?->name_matches],
        ];
    }
}
