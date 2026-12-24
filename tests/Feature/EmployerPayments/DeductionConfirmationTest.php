<?php

declare(strict_types=1);

use App\Domain\Applications\Enums\AdvanceStatus;
use App\Domain\Applications\Models\Advance;
use App\Domain\Applications\Models\AdvanceEvent;
use App\Domain\Applications\Notifications\AdvanceUpdateMail;
use App\Domain\Collections\Actions\BuildDeductionSchedule;
use App\Domain\Collections\Actions\RecordRepayment;
use App\Domain\Collections\Actions\ReverseRepayment;
use App\Domain\Collections\Enums\RepaymentChannel;
use App\Domain\Collections\Enums\RepaymentKind;
use App\Domain\Collections\Exceptions\RepaymentRefused;
use App\Domain\Collections\Models\DeductionConfirmation;
use App\Domain\Collections\Models\DeductionSchedule;
use App\Domain\Collections\Models\DeductionScheduleLine;
use App\Domain\Collections\Models\Instalment;
use App\Domain\Collections\Models\Repayment;
use App\Domain\Collections\Notifications\DeductionListMail;
use App\Domain\Decisioning\Actions\RunAdvanceRules;
use App\Domain\EmployerPayments\Actions\ConfirmDeduction;
use App\Domain\EmployerPayments\Actions\CorrectDeduction;
use App\Domain\EmployerPayments\Models\EmployerBalanceEntry;
use App\Domain\EmployerPayments\Support\EmployerBalance;
use App\Domain\Employers\Models\Employer;
use App\Domain\Identity\Enums\OtpPurpose;
use App\Domain\Identity\Enums\StaffRole;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Otp\OtpChallengeStore;
use App\Domain\Ledger\Models\LedgerEntry;
use App\Domain\Ledger\Support\Ledger;
use App\Domain\Ledger\Support\LedgerCheck;
use App\Domain\Notifications\Gateways\FakeSmsGateway;
use App\Domain\Offers\Actions\AcceptOffer;
use App\Domain\Payouts\Actions\DisburseAdvance;
use App\Domain\Payouts\Actions\RequestPayout;
use App\Support\LusakaTime;
use Brick\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

uses(RefreshDatabase::class);

// PHASES.md P2-11, P2-E1 and P2-E2, SYSTEM_DESIGN.md section 6.7. K1,000 over 2 months paid out
// on 10 December is 2 x K612.50, on 25 December and 25 January.

beforeEach(function (): void {
    Mail::fake();
    $this->withoutVite();
    deductionDay('2026-12-10');
    $this->employer = Employer::factory()->create();
    $this->hr = employerPortalUser($this->employer);
});

function deductionDay(string $date): void
{
    test()->travelTo(CarbonImmutable::parse("{$date} 09:00", 'Africa/Lusaka'));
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

function payDirectly(Advance $advance, string $amount, string $reference, RepaymentKind $kind = RepaymentKind::Standard): Repayment
{
    return app(RecordRepayment::class)->handle($advance, staffMember(StaffRole::Accounts), Money::of($amount, 'ZMW'), RepaymentChannel::MobileMoney, $reference, LusakaTime::today(), $kind);
}

/**
 * @return list<array{string, int}>
 */
function moneySince(Advance $advance): array
{
    return array_values(LedgerEntry::query()->where('advance_id', $advance->id)->orderBy('id')->get()->skip(4)
        ->map(fn (LedgerEntry $entry): array => [$entry->entry_type->value, $entry->amount_ngwee])->all());
}

/**
 * @return list<string>
 */
function instalmentStates(Advance $advance): array
{
    return array_values(Instalment::query()->where('advance_id', $advance->id)->orderBy('number')->get()->map(fn (Instalment $row): string => $row->status->value)->all());
}

function employerOwes(Employer $employer): int
{
    return EmployerBalance::owed($employer->id)->getMinorAmount()->toInt();
}

function deductionRefusal(Closure $attempt): ?string
{
    try {
        $attempt();
    } catch (RepaymentRefused $exception) {
        return $exception->reason;
    }

    return null;
}

it('marks the instalment paid and adds the same amount to what the employer owes', function (): void {
    $advance = deductedAdvance($this->employer);
    listFor($this->employer);
    // Answered three days after payday, but it counts from payday.
    deductionDay('2026-12-28');

    $answer = answerLine($advance, $this->hr, true);
    $repayment = Repayment::query()->findOrFail($answer->repayment_id);

    expect(moneySince($advance))->toBe([['repayment_received', -61250]])
        ->and([$repayment->charges_ngwee, $repayment->principal_ngwee, $repayment->channel, $repayment->received_on->toDateString()])->toBe([7500, 53750, RepaymentChannel::EmployerDeduction, '2026-12-25'])
        ->and(Ledger::balance($advance->id)->getMinorAmount()->toInt())->toBe(61250)
        ->and(employerOwes($this->employer))->toBe(61250)
        ->and(EmployerBalanceEntry::query()->sole()->payday->toDateString())->toBe('2026-12-25')
        ->and(instalmentStates($advance))->toBe(['paid', 'due'])
        ->and($advance->refresh()->status)->toBe(AdvanceStatus::Active)
        ->and(app(FakeSmsGateway::class)->lastMessageTo((string) $advance->borrower->user->phone))->toBe('We received your repayment of ZMW 612.50. You still owe ZMW 612.50.')
        ->and(LedgerCheck::mismatches())->toBe([]);

    // The last one settles the advance.
    listFor($this->employer, '2027-01-25');
    deductionDay('2027-01-25');
    answerLine($advance, $this->hr, true, 2);

    expect($advance->refresh()->status)->toBe(AdvanceStatus::Repaid)
        ->and(Ledger::balance($advance->id)->isZero())->toBeTrue()
        ->and(employerOwes($this->employer))->toBe(122500)
        ->and(LedgerCheck::mismatches())->toBe([]);
});

it('makes the borrower late when it was not deducted, with no penalty and nothing owed by the employer', function (): void {
    $advance = deductedAdvance($this->employer);
    staffMember(StaffRole::LoanOfficer);
    listFor($this->employer);
    deductionDay('2026-12-25');

    answerLine($advance, $this->hr, false);

    expect($advance->refresh()->status)->toBe(AdvanceStatus::Overdue)
        ->and(moneySince($advance))->toBe([])
        ->and(employerOwes($this->employer))->toBe(0)
        ->and(AdvanceEvent::query()->where('advance_id', $advance->id)->latest('id')->firstOrFail()->reason)->toBe('The employer did not deduct ZMW 612.50 on 25 December 2026. On unpaid leave.')
        ->and(app(FakeSmsGateway::class)->lastMessageTo((string) $advance->borrower->user->phone))->toBe('Your employer told us that your repayment of ZMW 612.50 was not deducted on 25 December 2026. You still owe it. Call us on +260 962 663 638 to pay.')
        ->and(LedgerCheck::mismatches())->toBe([]);
    Mail::assertQueued(AdvanceUpdateMail::class, fn (AdvanceUpdateMail $mail): bool => $mail->event === 'deduction_missed' && $mail->audience === 'admin');

    // Paid directly, so no longer late.
    deductionDay('2026-12-29');
    payDirectly($advance, '612.50', 'MM1');
    expect($advance->refresh()->status)->toBe(AdvanceStatus::Active)
        ->and(instalmentStates($advance))->toBe(['paid', 'due'])
        ->and(LedgerCheck::mismatches())->toBe([]);
});

it('pays the deducted month even when an earlier one was missed', function (): void {
    $advance = deductedAdvance($this->employer);
    listFor($this->employer);
    deductionDay('2026-12-25');
    answerLine($advance, $this->hr, false);
    listFor($this->employer, '2027-01-25');

    deductionDay('2027-01-25');
    answerLine($advance, $this->hr, true, 2);

    expect(instalmentStates($advance))->toBe(['due', 'paid'])
        ->and($advance->refresh()->status)->toBe(AdvanceStatus::Overdue)
        ->and(LedgerCheck::mismatches())->toBe([]);

    payDirectly($advance, '612.50', 'MM2');
    expect($advance->refresh()->status)->toBe(AdvanceStatus::Repaid)->and(LedgerCheck::mismatches())->toBe([]);
});

it('takes a missed month while the next deduction is waiting', function (): void {
    $advance = deductedAdvance($this->employer);
    listFor($this->employer);
    deductionDay('2026-12-25');
    answerLine($advance, $this->hr, false);
    listFor($this->employer, '2027-01-25');
    deductionDay('2027-01-20');

    payDirectly($advance, '612.50', 'MM1');

    expect($advance->refresh()->status)->toBe(AdvanceStatus::Active)->and(instalmentStates($advance))->toBe(['paid', 'due']);
});

it('refuses early settlement while a deduction is waiting', function (): void {
    $advance = deductedAdvance($this->employer);
    listFor($this->employer);
    deductionDay('2026-12-27');

    // The full amount that day: K1,000 + K75 + 2 days at K5.
    expect(deductionRefusal(fn () => payDirectly($advance, '1085', 'MM1')))->toBe('repayment_deduction_waiting')
        ->and(moneySince($advance))->toBe([]);

    $this->actingAs($advance->borrower->user, 'borrower')->get(route('borrower.advances.repay', $advance))
        ->assertInertia(fn ($page) => $page->where('full', null)->where('waitingForEmployer', true));

    answerLine($advance, $this->hr, true);
    expect(payDirectly($advance, '472.50', 'MM1')->amount_ngwee)->toBe(47250)
        ->and($advance->refresh()->status)->toBe(AdvanceStatus::Repaid)
        ->and(LedgerCheck::mismatches())->toBe([]);
});

it('never counts a deduction for a repayment already paid directly', function (): void {
    $advance = deductedAdvance($this->employer);
    listFor($this->employer);
    deductionDay('2026-12-27');
    payDirectly($advance, '612.50', 'MM1');

    expect(deductionRefusal(fn () => answerLine($advance, $this->hr, true)))->toBe('deduction_already_paid')
        ->and(employerOwes($this->employer))->toBe(0);

    // Not deducted is right, and nobody is late.
    answerLine($advance, $this->hr, false);
    expect($advance->refresh()->status)->toBe(AdvanceStatus::Active)
        ->and(instalmentStates($advance))->toBe(['paid', 'due'])
        ->and(app(FakeSmsGateway::class)->lastMessageTo((string) $advance->borrower->user->phone))->toStartWith('We received your repayment')
        ->and(LedgerCheck::mismatches())->toBe([]);
});

it('counts an answer once, and refuses a different one afterwards', function (): void {
    $advance = deductedAdvance($this->employer);
    listFor($this->employer);
    deductionDay('2026-12-25');

    $first = answerLine($advance, $this->hr, true);
    $again = answerLine($advance, employerPortalUser($this->employer), true);

    expect($again->id)->toBe($first->id)
        ->and(deductionRefusal(fn () => answerLine($advance, $this->hr, false)))->toBe('deduction_answered')
        ->and(Repayment::query()->count())->toBe(1)
        ->and(employerOwes($this->employer))->toBe(61250);

    // The database refuses a second answer as well.
    expect(fn () => DB::transaction(fn () => DB::table('deduction_confirmations')->insert([
        'deduction_schedule_id' => $first->deduction_schedule_id, 'instalment_id' => $first->instalment_id, 'deducted' => false,
        'reason' => 'Test', 'confirmed_by' => $this->hr->id, 'confirmed_at' => now(),
    ])))->toThrow(QueryException::class);
});

it('takes answers from payday, not before', function (): void {
    $advance = deductedAdvance($this->employer);
    listFor($this->employer);
    deductionDay('2026-12-24');

    expect(deductionRefusal(fn () => answerLine($advance, $this->hr, true)))->toBe('deduction_before_payday')
        ->and(DeductionConfirmation::query()->count())->toBe(0);
});

it('lets only the employer whose list it is answer', function (): void {
    $advance = deductedAdvance($this->employer);
    $schedule = listFor($this->employer);
    deductionDay('2026-12-25');
    $other = employerPortalUser();

    expect(fn () => answerLine($advance, $other, true))->toThrow(AuthorizationException::class)
        ->and(fn () => answerLine($advance, staffMember(StaffRole::Accounts), true))->toThrow(AuthorizationException::class);

    $line = lineOf($advance);
    $this->actingAs($other, 'employer')->post(route('employer.deductions.confirm', $line))->assertNotFound();
    $this->post(route('employer.deductions.missed', $line), ['reason' => 'Test'])->assertNotFound();
    $this->post(route('employer.deductions.confirm-remaining', $schedule))->assertNotFound();
    $this->get(route('employer.deductions.index'))->assertInertia(fn ($page) => $page->where('owed', 'ZMW 0.00')->has('schedules', 0));

    expect(DeductionConfirmation::query()->count())->toBe(0);
});

it('answers one person or everyone still waiting from the portal', function (): void {
    $first = deductedAdvance($this->employer, 'Test One');
    $second = deductedAdvance($this->employer, 'Test Two');
    $third = deductedAdvance($this->employer, 'Test Three');
    $schedule = listFor($this->employer);
    deductionDay('2026-12-25');
    $page = route('employer.deductions.index');

    $this->actingAs($this->hr, 'employer')->get(route('employer.home'))->assertInertia(fn ($inertia) => $inertia->where('deductionsWaiting', 3));
    $this->from($page)->post(route('employer.deductions.missed', lineOf($first)), ['reason' => ''])->assertSessionHasErrors(['reason' => 'Enter why it was not deducted.']);
    $this->from($page)->post(route('employer.deductions.missed', lineOf($first)), ['reason' => 'Left in November.'])->assertSessionHasNoErrors();
    $this->from($page)->post(route('employer.deductions.confirm', lineOf($second)))->assertSessionHas('status', 'You marked this repayment as deducted.');
    $this->from($page)->post(route('employer.deductions.confirm-remaining', $schedule))->assertSessionHas('status', 'You marked everyone still waiting as deducted.');

    // Pressing it again changes nothing.
    $this->from($page)->post(route('employer.deductions.confirm-remaining', $schedule))->assertSessionHasNoErrors();

    $this->get($page)->assertInertia(fn ($inertia) => $inertia
        ->where('owed', 'ZMW 1,225.00')
        ->where('schedules.0.waiting', 0)
        ->where('schedules.0.lines.0.answer', 'missed')
        ->where('schedules.0.lines.0.reason', 'Left in November.')
        ->where('schedules.0.lines.2.answer', 'deducted'));
    expect([$first->refresh()->status, $third->refresh()->status])->toBe([AdvanceStatus::Overdue, AdvanceStatus::Active])
        ->and(LedgerCheck::mismatches())->toBe([]);
});

it('changes deducted to not deducted with reversals, and keeps the first answer', function (): void {
    $advance = deductedAdvance($this->employer);
    listFor($this->employer);
    deductionDay('2026-12-26');
    $first = answerLine($advance, $this->hr, true);
    $accounts = staffMember(StaffRole::Accounts);

    // Not through the ordinary reversal, which would leave the employer owing.
    expect(deductionRefusal(fn () => app(ReverseRepayment::class)->handle(Repayment::query()->sole(), $accounts, 'Wrong')))->toBe('repayment_is_deduction');

    $line = lineOf($advance);
    $correct = fn (): DeductionConfirmation => app(CorrectDeduction::class)->handle($line, $accounts, false, 'Payroll sent the wrong file.');
    $fixed = $correct();

    expect($correct()->id)->toBe($fixed->id)
        ->and([$first->refresh()->deducted, $first->corrected_by])->toBe([true, $accounts->id])
        ->and([$fixed->deducted, $fixed->reason])->toBe([false, 'Payroll sent the wrong file.'])
        ->and(moneySince($advance))->toBe([['repayment_received', -61250], ['reversal', 61250]])
        ->and(EmployerBalanceEntry::query()->orderBy('id')->pluck('amount_ngwee')->all())->toBe([61250, -61250])
        ->and(employerOwes($this->employer))->toBe(0)
        ->and($advance->refresh()->status)->toBe(AdvanceStatus::Overdue)
        ->and(instalmentStates($advance))->toBe(['due', 'due'])
        ->and(LedgerCheck::mismatches())->toBe([]);

    // And back again.
    app(CorrectDeduction::class)->handle($line, $accounts, true, 'It was right the first time.');
    expect(employerOwes($this->employer))->toBe(61250)
        ->and($advance->refresh()->status)->toBe(AdvanceStatus::Active)
        ->and(instalmentStates($advance))->toBe(['paid', 'due'])
        ->and(LedgerCheck::mismatches())->toBe([]);
});

it('opens a repaid advance again when its last deduction was wrong', function (): void {
    $advance = deductedAdvance($this->employer);
    foreach (['2026-12-25' => 1, '2027-01-25' => 2] as $payday => $number) {
        listFor($this->employer, $payday);
        deductionDay($payday);
        answerLine($advance, $this->hr, true, $number);
    }

    $accounts = staffMember(StaffRole::Accounts);
    expect(deductionRefusal(fn () => app(CorrectDeduction::class)->handle(lineOf($advance), $accounts, false, 'Test')))->toBe('repayment_not_latest')
        ->and(employerOwes($this->employer))->toBe(122500);

    app(CorrectDeduction::class)->handle(lineOf($advance, 2), $accounts, false, 'Test');
    expect($advance->refresh()->status)->toBe(AdvanceStatus::Overdue)
        ->and(Ledger::balance($advance->id)->getMinorAmount()->toInt())->toBe(61250)
        ->and(employerOwes($this->employer))->toBe(61250)
        ->and(LedgerCheck::mismatches())->toBe([]);
});

it('refuses to change a missed deduction the borrower has since paid', function (): void {
    $advance = deductedAdvance($this->employer);
    listFor($this->employer);
    deductionDay('2026-12-27');
    $accounts = staffMember(StaffRole::Accounts);
    expect(deductionRefusal(fn () => app(CorrectDeduction::class)->handle(lineOf($advance), $accounts, true, 'Test')))->toBe('deduction_not_answered');

    answerLine($advance, $this->hr, false);
    payDirectly($advance, '612.50', 'MM1');

    expect(deductionRefusal(fn () => app(CorrectDeduction::class)->handle(lineOf($advance), $accounts, true, 'Test')))->toBe('deduction_already_paid')
        ->and(DeductionConfirmation::query()->sole()->corrected_at)->toBeNull()
        ->and(employerOwes($this->employer))->toBe(0);
});

it('lets only Accounts correct an answer', function (): void {
    $advance = deductedAdvance($this->employer);
    $schedule = listFor($this->employer);
    deductionDay('2026-12-25');
    answerLine($advance, $this->hr, true);
    $correct = route('admin.deductions.correct', [lineOf($advance), 'missed']);
    $page = route('admin.deductions.show', $schedule);

    $this->actingAs(staffMember(StaffRole::LoanOfficer), 'staff')->post($correct, ['reason' => 'Test'])->assertForbidden();
    $this->get($page)->assertInertia(fn ($inertia) => $inertia->where('canCorrect', false)->where('owed', 'ZMW 612.50'));
    expect(fn () => app(CorrectDeduction::class)->handle(lineOf($advance), staffMember(StaffRole::Admin), false, 'Test'))->toThrow(AuthorizationException::class);

    $this->actingAs(staffMember(StaffRole::Accounts), 'staff')->from($page)->post($correct, ['reason' => ''])->assertSessionHasErrors('reason');
    $this->from($page)->post($correct, ['reason' => 'Wrong file.'])->assertRedirect($page)->assertSessionHas('status', 'The answer was corrected.');
    // Accounts cannot type a deduction in as a repayment.
    $this->post(route('admin.advances.repayments.store', $advance), ['amount' => '10', 'channel' => 'employer_deduction', 'reference' => 'X1', 'received_on' => '2026-12-25'])->assertSessionHasErrors('channel');
});

it('emails the employer once when the list is ready', function (): void {
    listFor($this->employer, '2026-11-25');
    Mail::assertNotQueued(DeductionListMail::class);

    deductedAdvance($this->employer);
    employerPortalUser();
    listFor($this->employer);
    listFor($this->employer);

    Mail::assertQueued(DeductionListMail::class, 1);
    Mail::assertQueued(DeductionListMail::class, function (DeductionListMail $mail): bool {
        $mail->assertHasSubject('Your deduction list is ready');
        $mail->assertSeeInHtml('payday 25 December 2026');
        $mail->assertDontSeeInHtml('612.50');

        return $mail->hasTo((string) $this->hr->email);
    });
});

it('keeps the employer balance append-only in the database', function (string $sql): void {
    $advance = deductedAdvance($this->employer);
    listFor($this->employer);
    deductionDay('2026-12-25');
    answerLine($advance, $this->hr, true);

    expect(fn () => DB::transaction(fn () => DB::statement($sql)))->toThrow(QueryException::class, 'employer_balance_entries is append-only');
})->with([
    'UPDATE employer_balance_entries SET amount_ngwee = 1',
    'DELETE FROM employer_balance_entries',
    'TRUNCATE employer_balance_entries',
]);

it('finds a deduction the employer balance does not match', function (): void {
    $advance = deductedAdvance($this->employer);
    listFor($this->employer);
    deductionDay('2026-12-25');
    $answer = answerLine($advance, $this->hr, true);

    DB::transaction(fn () => EmployerBalance::reverseDeduction($answer, $this->hr->id));

    expect(LedgerCheck::mismatches())->toBe([$advance->id]);
});
