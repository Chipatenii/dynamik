<?php

declare(strict_types=1);

use App\Domain\Affordability\Enums\EmploymentType;
use App\Domain\Affordability\Models\AffordabilityAssessment;
use App\Domain\Applications\Actions\UploadAdvanceDocument;
use App\Domain\Applications\Enums\AdvanceStatus;
use App\Domain\Applications\Models\Advance;
use App\Domain\Applications\Support\AdvanceTransitions;
use App\Domain\Applications\Support\ApplicationDocuments;
use App\Domain\Collections\Actions\BuildDeductionSchedule;
use App\Domain\Collections\Models\DeductionConfirmation;
use App\Domain\Collections\Models\DeductionSchedule;
use App\Domain\Collections\Models\DeductionScheduleLine;
use App\Domain\Decisioning\Actions\RunAdvanceRules;
use App\Domain\EmployerPayments\Actions\ConfirmDeduction;
use App\Domain\EmployerPayments\Support\EmployerBalance;
use App\Domain\Employers\Enums\RepaymentMethod;
use App\Domain\Employers\Models\Employer;
use App\Domain\Identity\Enums\AccountStatus;
use App\Domain\Identity\Enums\OtpPurpose;
use App\Domain\Identity\Enums\StaffRole;
use App\Domain\Identity\Models\Borrower;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Otp\OtpChallengeStore;
use App\Domain\Kyc\Enums\KycStatus;
use App\Domain\Offers\Actions\AcceptOffer;
use App\Domain\Payouts\Actions\DisburseAdvance;
use App\Domain\Payouts\Actions\RequestPayout;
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

// Every file ticked for the borrower's employer, waiting as it would be after the borrower
// uploads it on the application form (PHASES.md P2-19).
function uploadApplicationFiles(Borrower $borrower): void
{
    foreach (ApplicationDocuments::requiredBy(Employer::query()->findOrFail($borrower->employer_id)) as $type) {
        foreach (range(1, ApplicationDocuments::min($type)) as $number) {
            app(UploadAdvanceDocument::class)->handle($borrower, $type, employerPdf("{$type->value} {$number}"));
        }
    }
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

// Deduction lists and employer payments (PHASES.md P2-11 and P2-E1 to P2-E5).
function deductionDay(string $date): void
{
    test()->travelTo(CarbonImmutable::parse("{$date} 09:00", 'Africa/Lusaka'));
}

function askedToBePaid(Borrower $borrower, ?string $repayOn): Advance
{
    $advance = app(RunAdvanceRules::class)->handle(advanceInAutoCheck($borrower, months: $repayOn === null ? 2 : null, repayOn: $repayOn));
    $code = app(OtpChallengeStore::class)->create(OtpPurpose::OfferAcceptance, (string) $borrower->user->phone, $borrower->user->id, false);
    app(AcceptOffer::class)->handle($advance, $borrower->user, $code, '192.0.2.10', null);
    app(RequestPayout::class)->handle($advance, $borrower->user);

    return $advance;
}

function deductedAdvance(Employer $employer, string $name = 'Test Borrower'): Advance
{
    $borrower = readyBorrower($employer, $name);
    $advance = app(RunAdvanceRules::class)->handle(advanceInAutoCheck($borrower));
    $code = app(OtpChallengeStore::class)->create(OtpPurpose::OfferAcceptance, (string) $borrower->user->phone, $borrower->user->id, false);
    app(AcceptOffer::class)->handle($advance, $borrower->user, $code, '192.0.2.10', null);
    app(RequestPayout::class)->handle($advance, $borrower->user);

    return app(DisburseAdvance::class)->handle($advance, staffMember(StaffRole::Accounts), 'MP-'.$advance->id, LusakaTime::today());
}

function listFor(Employer $employer, string $payday = '2026-12-25'): DeductionSchedule
{
    return app(BuildDeductionSchedule::class)->handle($employer, CarbonImmutable::parse($payday));
}

function lineOf(Advance $advance, int $number = 1): DeductionScheduleLine
{
    return DeductionScheduleLine::query()->where('advance_id', $advance->id)->whereRelation('instalment', 'number', $number)->sole();
}

function answerLine(Advance $advance, User $user, bool $deducted, int $number = 1): DeductionConfirmation
{
    return app(ConfirmDeduction::class)->handle(lineOf($advance, $number), $user, $deducted, $deducted ? null : 'On unpaid leave.');
}

function employerOwes(Employer $employer): int
{
    return EmployerBalance::owed($employer->id)->getMinorAmount()->toInt();
}
