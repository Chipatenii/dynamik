<?php

declare(strict_types=1);

use App\Domain\Affordability\Enums\EmploymentType;
use App\Domain\Affordability\Models\AffordabilityAssessment;
use App\Domain\Applications\Enums\AdvanceStatus;
use App\Domain\Applications\Models\Advance;
use App\Domain\Applications\Support\AdvanceTransitions;
use App\Domain\Employers\Enums\RepaymentMethod;
use App\Domain\Employers\Models\Employer;
use App\Domain\Identity\Enums\AccountStatus;
use App\Domain\Identity\Models\Borrower;
use App\Domain\Kyc\Enums\KycStatus;
use App\Domain\Payouts\Enums\MobileMoneyProvider;
use App\Domain\Payouts\Models\PayoutAccount;
use App\Support\LusakaTime;
use Carbon\CarbonImmutable;

// PHASES.md P1-C5 and P1-C6. Fake data only (CLAUDE.md section 3, rule 8).

// A borrower who can borrow: active account, documents approved, and a mobile money number
// checked by Accounts in their own name.
function readyBorrower(?Employer $employer = null, string $name = 'Test Borrower'): Borrower
{
    $borrower = employeeOf($employer ?? Employer::factory()->create(), AccountStatus::Active, $name);
    $borrower->kyc_status = KycStatus::Approved;
    $borrower->save();
    checkedPayoutAccount($borrower, $name);

    return $borrower->refresh();
}

function checkedPayoutAccount(Borrower $borrower, ?string $registeredName): PayoutAccount
{
    $account = PayoutAccount::query()->create(['borrower_id' => $borrower->id, 'provider' => MobileMoneyProvider::Mtn, 'number' => '+260960000'.str_pad((string) ($borrower->id % 1000), 3, '0', STR_PAD_LEFT)]);

    if ($registeredName !== null) {
        $account->registered_name = $registeredName;
        $account->name_matches = strtoupper($registeredName) === strtoupper($borrower->user->name);
        $account->verified_at = now()->toImmutable();
        $account->save();
    }

    return $account;
}

// An advance waiting for its automatic rules. Applying and the employer's approval come
// with Phase 2, so tests start here.
function advanceInAutoCheck(
    Borrower $borrower,
    int $principalNgwee = 100000,
    ?int $months = 2,
    ?string $repayOn = null,
    ?int $netPayNgwee = 1000000,
    int $otherLoansNgwee = 0,
    // The employer's answers from their review (P2-X1). Null means not answered yet.
    ?bool $pastProbation = true,
    ?string $contractEnd = 'permanent',
): Advance {
    $advance = Advance::query()->create([
        'borrower_id' => $borrower->id,
        'employer_id' => $borrower->employer_id,
        'repayment_method' => $repayOn === null ? RepaymentMethod::PayrollDeduction : RepaymentMethod::DirectSettlement,
        'applied_on' => LusakaTime::today()->toDateString(),
        'principal_ngwee' => $principalNgwee,
        'tenure_months' => $repayOn === null ? $months : null,
        'repayment_date' => $repayOn,
    ]);

    $assessment = AffordabilityAssessment::query()->create([
        'advance_id' => $advance->id,
        'declared_net_pay_ngwee' => $netPayNgwee ?? 1000000,
        'other_loan_repayments_ngwee' => $otherLoansNgwee,
    ]);

    if ($netPayNgwee !== null) {
        $assessment->confirmed_net_pay_ngwee = $netPayNgwee;
        $assessment->confirmed_at = now()->toImmutable();
    }

    $assessment->past_probation = $pastProbation;
    $assessment->employment_type = match ($contractEnd) {
        null => null,
        'permanent' => EmploymentType::Permanent,
        default => EmploymentType::FixedTerm,
    };
    $assessment->contract_end_date = $contractEnd === null || $contractEnd === 'permanent' ? null : CarbonImmutable::parse($contractEnd);
    $assessment->save();

    return AdvanceTransitions::move($advance, AdvanceStatus::AutoCheck, null, 'Test setup', static function (): void {});
}
