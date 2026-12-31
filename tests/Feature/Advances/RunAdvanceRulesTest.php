<?php

declare(strict_types=1);

use App\Domain\Applications\Enums\AdvanceStatus;
use App\Domain\Applications\Exceptions\AdvanceTransitionRefused;
use App\Domain\Applications\Models\Advance;
use App\Domain\Applications\Models\AdvanceEvent;
use App\Domain\Applications\Notifications\AdvanceUpdateMail;
use App\Domain\Decisioning\Actions\RunAdvanceRules;
use App\Domain\Decisioning\Models\AdvanceRuleResult;
use App\Domain\Employers\Models\Employer;
use App\Domain\Identity\Enums\AccountStatus;
use App\Domain\Identity\Enums\StaffRole;
use App\Domain\Kyc\Enums\KycStatus;
use App\Domain\Notifications\Gateways\FakeSmsGateway;
use App\Domain\Offers\Models\Offer;
use App\Domain\Payouts\Models\PayoutAccount;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

uses(RefreshDatabase::class);

// PHASES.md P1-C6, SYSTEM_DESIGN.md section 6.3: every rule must pass for the offer to go
// out without a loan officer, and every result is kept.

beforeEach(function (): void {
    Mail::fake();
    // The client's example: payout on the 10th, payday the 25th (CLAUDE.md section 10), in December
    // because the default pricing starts on 27 November 2026.
    $this->travelTo(CarbonImmutable::parse('2026-12-10 09:00', 'Africa/Lusaka'));
});

function failedRules(Advance $advance): array
{
    return AdvanceRuleResult::query()->where('advance_id', $advance->id)->where('passed', false)->pluck('rule')->map(fn ($rule) => $rule->value)->all();
}

it('sends the offer when every rule passes, with the client example figures', function (): void {
    $officer = staffMember(StaffRole::LoanOfficer);
    $borrower = readyBorrower();
    $advance = advanceInAutoCheck($borrower, principalNgwee: 100000, months: 2);

    $moved = app(RunAdvanceRules::class)->handle($advance);

    expect($moved->status)->toBe(AdvanceStatus::Offered)
        ->and(AdvanceRuleResult::query()->where('advance_id', $advance->id)->count())->toBe(8)
        ->and(failedRules($advance))->toBe([]);

    // K1,000 over 2 months: K50 fee, K950 paid out, K75 + K150 charges, 2 × K612.50.
    $offer = Offer::query()->where('advance_id', $advance->id)->firstOrFail();
    expect($offer->application_fee_ngwee)->toBe(5000)
        ->and($offer->payout_amount_ngwee)->toBe(95000)
        ->and($offer->service_fee_ngwee)->toBe(16500)
        ->and($offer->interest_ngwee)->toBe(6000)
        ->and($offer->total_repayment_ngwee)->toBe(122500)
        ->and($offer->monthly_repayment_ngwee)->toBe(61250)
        ->and($offer->instalment_count)->toBe(2)
        ->and($offer->first_repayment_date->toDateString())->toBe('2026-12-25')
        ->and($offer->final_repayment_date->toDateString())->toBe('2027-01-25')
        ->and($offer->expires_at->equalTo(now()->addHours(24)))->toBeTrue();

    // The pricing and employer terms are copied onto the advance (CLAUDE.md section 5, rule 7).
    expect($moved->application_fee_bps)->toBe(500)
        ->and($moved->service_fee_monthly_bps)->toBe(1100)
        ->and($moved->interest_monthly_bps)->toBe(400)
        ->and($moved->payday_day)->toBe(25)
        ->and($moved->payroll_cutoff_days)->toBe(7)
        ->and($moved->total_repayment_ngwee)->toBe(122500);

    expect(AdvanceEvent::query()->where('advance_id', $advance->id)->latest('id')->first()?->to_status)->toBe(AdvanceStatus::Offered)
        ->and(app(FakeSmsGateway::class)->lastMessageTo((string) $borrower->user->phone))
        ->toBe('Your offer is ready. You will receive ZMW 950.00 and repay ZMW 612.50 per month for 2 months. Accept by 09:00 tomorrow.');

    Mail::assertQueued(AdvanceUpdateMail::class, fn (AdvanceUpdateMail $mail): bool => $mail->hasTo((string) $officer->email) && $mail->event === 'offered');
});

it('words the offer for a non-payroll advance repaid on one date', function (): void {
    $borrower = readyBorrower(Employer::factory()->directSettlement()->create());
    $advance = advanceInAutoCheck($borrower, principalNgwee: 100000, repayOn: '2026-12-30');

    app(RunAdvanceRules::class)->handle($advance);

    // SYSTEM_DESIGN.md section 5.3: K1,000 repaid after 20 days is K100 in charges.
    $offer = Offer::query()->where('advance_id', $advance->id)->firstOrFail();
    expect($offer->total_repayment_ngwee)->toBe(110000)
        ->and($offer->service_fee_ngwee + $offer->interest_ngwee)->toBe(10000)
        ->and($offer->service_fee_ngwee)->toBe(7333)
        ->and($offer->interest_ngwee)->toBe(2667)
        ->and(app(FakeSmsGateway::class)->lastMessageTo((string) $borrower->user->phone))
        ->toBe('Your offer is ready. You will receive ZMW 950.00 and repay ZMW 1,100.00 on 30 December 2026. Accept by 09:00 tomorrow.');
});

it('sends the advance to a loan officer when a rule fails, naming the rule', function (Closure $break, string $rule): void {
    $officer = staffMember(StaffRole::LoanOfficer);
    $borrower = readyBorrower();
    $advance = $break($borrower) ?? advanceInAutoCheck($borrower);

    $moved = app(RunAdvanceRules::class)->handle($advance);

    expect($moved->status)->toBe(AdvanceStatus::OfficerReview)
        ->and(failedRules($advance))->toBe([$rule])
        ->and(Offer::query()->where('advance_id', $advance->id)->exists())->toBeFalse()
        ->and(AdvanceEvent::query()->where('advance_id', $advance->id)->latest('id')->first()?->reason)->not->toBeEmpty();

    Mail::assertQueued(AdvanceUpdateMail::class, fn (AdvanceUpdateMail $mail): bool => $mail->hasTo((string) $officer->email) && $mail->event === 'officer_review' && $mail->rules !== '');
})->with([
    'account not active' => [function ($borrower) {
        $borrower->account_status = AccountStatus::Suspended;
        $borrower->account_status_reason = 'Test reason.';
        $borrower->save();
    }, 'account'],
    'documents not approved' => [function ($borrower) {
        $borrower->kyc_status = KycStatus::Submitted;
        $borrower->save();
    }, 'account'],
    'employer inactive' => [function ($borrower) {
        Employer::query()->whereKey($borrower->employer_id)->update(['status' => 'inactive']);
    }, 'employer'],
    'employer MOU ended' => [function ($borrower) {
        Employer::query()->whereKey($borrower->employer_id)->update(['mou_end_date' => '2026-12-09']);
    }, 'employer'],
    'net pay not confirmed' => [fn ($borrower) => advanceInAutoCheck($borrower, netPayNgwee: null), 'limit'],
    'over the 40% limit' => [fn ($borrower) => advanceInAutoCheck($borrower, principalNgwee: 100000, months: 1, netPayNgwee: 200000), 'limit'],
    'other loans use the limit' => [fn ($borrower) => advanceInAutoCheck($borrower, netPayNgwee: 1000000, otherLoansNgwee: 900000), 'limit'],
    'an overdue advance' => [function ($borrower) {
        $old = advanceInAutoCheck($borrower);
        Advance::query()->withoutGlobalScopes()->whereKey($old->id)->update(['status' => AdvanceStatus::Overdue->value]);
    }, 'arrears'],
    // The employer's answers (client, 10 December 2026). Not answered yet, as until P2-X1, fails.
    'contract not answered' => [fn ($borrower) => advanceInAutoCheck($borrower, contractEnd: null), 'contract'],
    'contract ends before the final repayment' => [fn ($borrower) => advanceInAutoCheck($borrower, contractEnd: '2027-01-20'), 'contract'],
    'probation not answered' => [fn ($borrower) => advanceInAutoCheck($borrower, pastProbation: null), 'probation'],
    'still on probation' => [fn ($borrower) => advanceInAutoCheck($borrower, pastProbation: false), 'probation'],
    'payout number in another name' => [function ($borrower) {
        PayoutAccount::query()->where('borrower_id', $borrower->id)->update(['registered_name' => 'Another Person', 'name_matches' => false]);
    }, 'payout_account'],
]);

// Innocent, 31 December 2026: Accounts check the number before they send the money.
it('sends the offer when the payout number is missing or not checked yet', function (Closure $change): void {
    $borrower = readyBorrower();
    $change(PayoutAccount::query()->where('borrower_id', $borrower->id));
    $advance = advanceInAutoCheck($borrower);

    expect(app(RunAdvanceRules::class)->handle($advance)->status)->toBe(AdvanceStatus::Offered)
        ->and(failedRules($advance))->toBe([]);
})->with([
    'missing' => [fn ($accounts) => $accounts->delete()],
    'not checked' => [fn ($accounts) => $accounts->update(['verified_at' => null, 'name_matches' => null, 'registered_name' => null])],
]);

it('fails the tenure rule when the months are over the employer\'s maximum', function (): void {
    $borrower = readyBorrower(Employer::factory()->create(['max_tenure_months' => 3]));
    $advance = advanceInAutoCheck($borrower, months: 4);

    app(RunAdvanceRules::class)->handle($advance);

    // The limit cannot be worked out either, as the tenure is not allowed.
    expect(failedRules($advance))->toEqualCanonicalizing(['limit', 'contract', 'tenure']);
});

// The final repayment in the client example is 25 January 2027. "Before" is read as strictly
// before until the client confirms (SYSTEM_DESIGN.md section 10).
it('passes a fixed-term contract only when it ends after the final repayment', function (string $end, bool $passes): void {
    $advance = advanceInAutoCheck(readyBorrower(), contractEnd: $end);

    app(RunAdvanceRules::class)->handle($advance);

    $result = AdvanceRuleResult::query()->where('advance_id', $advance->id)->where('rule', 'contract')->sole();
    expect($result->passed)->toBe($passes)
        ->and($result->checked)->toBe(['employment_type' => 'fixed_term', 'contract_end_date' => $end, 'final_repayment_date' => '2027-01-25']);
})->with([
    'a day after' => ['2027-01-26', true],
    'on the day' => ['2027-01-25', false],
    'a day before' => ['2027-01-24', false],
]);

it('lets the final repayment fall on the contract end date only if the open rule is answered that way', function (): void {
    config(['advances.final_repayment_may_fall_on_contract_end' => true]);
    $advance = advanceInAutoCheck(readyBorrower(), contractEnd: '2027-01-25');

    app(RunAdvanceRules::class)->handle($advance);

    expect(failedRules($advance))->toBe([]);
});

it('refuses a fixed-term answer without its end date, or a permanent one with a date', function (): void {
    $advance = advanceInAutoCheck(readyBorrower());

    expect(fn () => DB::table('affordability_assessments')->where('advance_id', $advance->id)->update(['employment_type' => 'fixed_term', 'contract_end_date' => null]))->toThrow(QueryException::class)
        ->and(fn () => DB::table('affordability_assessments')->where('advance_id', $advance->id)->update(['employment_type' => 'permanent', 'contract_end_date' => '2027-06-30']))->toThrow(QueryException::class);
});

it('counts the borrower\'s other advances against the limit', function (): void {
    $borrower = readyBorrower();
    // Net pay K1,000: 40% is K400 a month. One K612.50 advance alone would not fit, so use
    // K500 advances of K306.25 a month: the first fits, the second would take it to K612.50.
    $first = advanceInAutoCheck($borrower, principalNgwee: 50000, netPayNgwee: 100000);
    app(RunAdvanceRules::class)->handle($first);
    $second = advanceInAutoCheck($borrower, principalNgwee: 50000, netPayNgwee: 100000);

    app(RunAdvanceRules::class)->handle($second);

    expect($first->refresh()->status)->toBe(AdvanceStatus::Offered)
        ->and(failedRules($second))->toBe(['limit']);
});

it('refuses to run the rules outside Auto check, so a second run changes nothing', function (): void {
    $advance = advanceInAutoCheck(readyBorrower());
    app(RunAdvanceRules::class)->handle($advance);

    expect(fn () => app(RunAdvanceRules::class)->handle($advance))->toThrow(AdvanceTransitionRefused::class)
        ->and(AdvanceRuleResult::query()->where('advance_id', $advance->id)->count())->toBe(8)
        ->and(Offer::query()->where('advance_id', $advance->id)->count())->toBe(1);
});

it('allows only the moves in the approved state machine', function (): void {
    foreach (AdvanceStatus::cases() as $from) {
        foreach (AdvanceStatus::cases() as $to) {
            $allowed = in_array($to, $from->allowedMoves(), true);
            expect($from->canMoveTo($to))->toBe($allowed);
        }
    }

    // No extensions (client, 10 and 11 December 2026): the state is gone, and the database
    // refuses it too.
    $advance = advanceInAutoCheck(readyBorrower());

    expect(AdvanceStatus::tryFrom('extended'))->toBeNull()
        ->and(AdvanceStatus::Active->allowedMoves())->toBe([AdvanceStatus::Overdue, AdvanceStatus::Repaid])
        // Accepted and failed payouts can be closed when the borrower was suspended or left.
        ->and(AdvanceStatus::Accepted->allowedMoves())->toBe([AdvanceStatus::PayingOut, AdvanceStatus::Declined])
        ->and(AdvanceStatus::PayoutFailed->allowedMoves())->toBe([AdvanceStatus::PayingOut, AdvanceStatus::Declined])
        // Innocent, 24 December 2026: back to paid out once nothing is late, or when the
        // repayment that settled it is reversed.
        ->and(AdvanceStatus::Overdue->allowedMoves())->toBe([AdvanceStatus::Repaid, AdvanceStatus::Active])
        ->and(AdvanceStatus::Repaid->allowedMoves())->toBe([AdvanceStatus::Active])
        ->and(fn () => DB::table('advances')->where('id', $advance->id)->update(['status' => 'extended']))->toThrow(QueryException::class);

    expect(AdvanceStatus::Offered->allowedMoves())->toBe([AdvanceStatus::Accepted, AdvanceStatus::Withdrawn, AdvanceStatus::Expired])
        ->and(AdvanceStatus::PayingOut->allowedMoves())->toBe([AdvanceStatus::Active, AdvanceStatus::PayoutFailed])
        ->and(AdvanceStatus::Declined->allowedMoves())->toBe([]);
});

// Found on 24 December 2026: the last day of the window was refused, as a saved date is
// midnight UTC and the window ends at midnight in Lusaka.
it('allows the first and last days of the repayment window', function (string $repayOn, bool $passes): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-10 09:00', 'Africa/Lusaka'));
    $borrower = readyBorrower(Employer::factory()->directSettlement()->create());

    $advance = app(RunAdvanceRules::class)->handle(advanceInAutoCheck($borrower, months: null, repayOn: $repayOn));

    expect($advance->status)->toBe($passes ? AdvanceStatus::Offered : AdvanceStatus::OfficerReview);
})->with([
    'first day' => ['2026-12-11', true],
    'last day' => ['2027-01-10', true],
    'the day after' => ['2027-01-11', false],
]);
