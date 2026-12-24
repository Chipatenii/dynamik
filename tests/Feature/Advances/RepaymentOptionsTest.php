<?php

declare(strict_types=1);

use App\Domain\Affordability\Models\AffordabilityAssessment;
use App\Domain\Applications\Enums\AdvanceStatus;
use App\Domain\Applications\Exceptions\AdvanceTransitionRefused;
use App\Domain\Applications\Models\Advance;
use App\Domain\Applications\Notifications\AdvanceUpdateMail;
use App\Domain\Collections\Actions\BuildDeductionSchedule;
use App\Domain\Collections\Actions\MarkAdvanceOverdue;
use App\Domain\Collections\Actions\RecordRepayment;
use App\Domain\Collections\Actions\RequestRepayment;
use App\Domain\Collections\Actions\ReverseRepayment;
use App\Domain\Collections\Enums\RepaymentChannel;
use App\Domain\Collections\Enums\RepaymentKind;
use App\Domain\Collections\Enums\RepaymentRequestStatus;
use App\Domain\Collections\Enums\RepaymentRequestType;
use App\Domain\Collections\Exceptions\RepaymentRefused;
use App\Domain\Collections\Models\Instalment;
use App\Domain\Collections\Models\Repayment;
use App\Domain\Collections\Models\RepaymentRequest;
use App\Domain\Decisioning\Actions\RunAdvanceRules;
use App\Domain\Employers\Models\Employer;
use App\Domain\Identity\Enums\OtpPurpose;
use App\Domain\Identity\Enums\StaffRole;
use App\Domain\Identity\Models\Borrower;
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
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;

uses(RefreshDatabase::class);

// PHASES.md P2-X2, SYSTEM_DESIGN.md sections 5.9 and 5.10: interest-only payments, early part
// repayments of payroll advances, and the borrower's "Repay loan" page.

beforeEach(function (): void {
    Mail::fake();
    $this->withoutVite();
    optionsDay('2026-12-10');
});

function optionsDay(string $date): void
{
    test()->travelTo(CarbonImmutable::parse("{$date} 09:00", 'Africa/Lusaka'));
}

function optionsAdvance(?string $repayOn = null, ?int $months = null): Advance
{
    $employer = $repayOn === null ? Employer::factory()->create() : Employer::factory()->directSettlement()->create();
    $borrower = readyBorrower($employer);
    $advance = app(RunAdvanceRules::class)->handle(advanceInAutoCheck($borrower, principalNgwee: 100000, months: $months, repayOn: $repayOn));
    $code = app(OtpChallengeStore::class)->create(OtpPurpose::OfferAcceptance, (string) $borrower->user->phone, $borrower->user->id, false);
    app(AcceptOffer::class)->handle($advance, $borrower->user, $code, '192.0.2.10', null);
    app(RequestPayout::class)->handle($advance, $borrower->user);

    return app(DisburseAdvance::class)->handle($advance, staffMember(StaffRole::Accounts), 'MP-'.$advance->id, LusakaTime::today());
}

function record(Advance $advance, string $amount, RepaymentKind $kind = RepaymentKind::Standard, ?string $receivedOn = null): Repayment
{
    static $number = 0;

    return app(RecordRepayment::class)->handle($advance, staffMember(StaffRole::Accounts), Money::of($amount, 'ZMW'), RepaymentChannel::MobileMoney, 'OPT'.++$number, $receivedOn === null ? LusakaTime::today() : CarbonImmutable::parse($receivedOn), $kind);
}

/**
 * @return list<array{int, string, int, int}>
 */
function scheduleOf(Advance $advance): array
{
    return array_values(Instalment::query()->where('advance_id', $advance->id)->orderBy('number')->get()
        ->map(fn (Instalment $row): array => [$row->number, $row->due_date->toDateString(), $row->amount_ngwee, $row->amount_paid_ngwee])->all());
}

/**
 * @return list<array{string, int}>
 */
function laterEntries(Advance $advance): array
{
    return array_values(LedgerEntry::query()->where('advance_id', $advance->id)->orderBy('id')->get()->skip(4)
        ->map(fn (LedgerEntry $entry): array => [$entry->entry_type->value, $entry->amount_ngwee])->all());
}

function owing(Advance $advance): int
{
    return Ledger::balance($advance->id)->getMinorAmount()->toInt();
}

function refusedFor(Closure $attempt): ?string
{
    try {
        $attempt();
    } catch (RepaymentRefused $exception) {
        return $exception->reason;
    }

    return null;
}

// Interest-only.

it('follows the client\'s example, K200 now and K1,150 a month later', function (): void {
    $advance = optionsAdvance('2027-01-09');
    optionsDay('2027-01-09');

    $repayment = record($advance, '200', RepaymentKind::InterestOnly);

    expect(laterEntries($advance))->toBe([['repayment_received', -20000], ['application_fee_charged', 5000], ['service_fee_charged', 11000], ['interest_charged', 4000]])
        ->and([$repayment->charges_ngwee, $repayment->fee_ngwee, $repayment->principal_ngwee])->toBe([15000, 5000, 0])
        ->and(owing($advance))->toBe(115000)
        ->and(scheduleOf($advance))->toBe([[1, '2027-02-09', 115000, 0]])
        ->and($advance->refresh()->status)->toBe(AdvanceStatus::Active)
        ->and($advance->final_repayment_date?->toDateString())->toBe('2027-02-09')
        ->and($advance->monthly_repayment_ngwee)->toBe(115000)
        ->and(app(FakeSmsGateway::class)->lastMessageTo((string) $advance->borrower->user->phone))->toBe('We received your interest-only payment of ZMW 200.00. You now owe ZMW 1,150.00, due on 9 February 2027.')
        ->and(LedgerCheck::mismatches())->toBe([]);

    // And again, then repaid in full on the last due date.
    optionsDay('2027-02-09');
    record($advance, '200', RepaymentKind::InterestOnly);
    optionsDay('2027-03-09');
    record($advance, '1150');

    expect(owing($advance))->toBe(0)
        ->and($advance->refresh()->status)->toBe(AdvanceStatus::Repaid)
        ->and(LedgerCheck::mismatches())->toBe([]);
});

it('charges the days used in the new month when settled early', function (): void {
    $advance = optionsAdvance('2027-01-09');
    optionsDay('2027-01-09');
    record($advance, '200', RepaymentKind::InterestOnly);
    optionsDay('2027-01-19');

    expect(refusedFor(fn () => record($advance, '1050.01')))->toBe('repayment_too_much');
    record($advance, '1050');

    expect(owing($advance))->toBe(0)->and(LedgerCheck::mismatches())->toBe([]);
});

it('carries forward only what is still borrowed after a part payment', function (): void {
    $advance = optionsAdvance('2026-12-30');
    optionsDay('2026-12-20');
    record($advance, '300');
    optionsDay('2026-12-30');

    // ZMW 37.50 of charges left on ZMW 750, and 5% of it.
    record($advance, '75', RepaymentKind::InterestOnly);

    expect(owing($advance))->toBe(86250)
        ->and(scheduleOf($advance))->toBe([[1, '2027-01-30', 86250, 0]])
        ->and(LedgerCheck::mismatches())->toBe([]);

    optionsDay('2027-01-30');
    record($advance, '862.50');
    expect($advance->refresh()->status)->toBe(AdvanceStatus::Repaid)->and(owing($advance))->toBe(0);
});

it('moves a due date on the 31st to the last day of February, with a full month charged', function (): void {
    // 38 days, so ZMW 190 of charges, and a ZMW 50 fee.
    optionsDay('2026-12-24');
    $advance = optionsAdvance('2027-01-31');
    optionsDay('2027-01-31');
    record($advance, '240', RepaymentKind::InterestOnly);

    expect($advance->refresh()->final_repayment_date?->toDateString())->toBe('2027-02-28');

    optionsDay('2027-02-28');
    expect(refusedFor(fn () => record($advance, '1150.01')))->toBe('repayment_too_much');
    record($advance, '1150');
    expect($advance->refresh()->status)->toBe(AdvanceStatus::Repaid);
});

it('accepts interest-only received by the due date but recorded late', function (): void {
    $advance = optionsAdvance('2026-12-30');
    optionsDay('2027-01-05');
    app(MarkAdvanceOverdue::class)->handle($advance);

    record($advance, '150', RepaymentKind::InterestOnly, '2026-12-30');

    expect($advance->refresh()->status)->toBe(AdvanceStatus::Active)
        ->and(owing($advance))->toBe(115000)
        ->and(LedgerCheck::mismatches())->toBe([]);
});

it('refuses interest-only when it is late, not exact, on payroll or past the contract', function (): void {
    $advance = optionsAdvance('2026-12-30');
    optionsDay('2026-12-30');
    expect(refusedFor(fn () => record($advance, '149.99', RepaymentKind::InterestOnly)))->toBe('repayment_interest_only_amount')
        ->and(refusedFor(fn () => record($advance, '150.01', RepaymentKind::InterestOnly)))->toBe('repayment_interest_only_amount');

    $assessment = AffordabilityAssessment::query()->where('advance_id', $advance->id)->firstOrFail();
    $assessment->forceFill(['employment_type' => 'fixed_term', 'contract_end_date' => '2027-01-30'])->save();
    expect(refusedFor(fn () => record($advance, '150', RepaymentKind::InterestOnly)))->toBe('repayment_interest_only_contract');
    $assessment->forceFill(['contract_end_date' => '2027-01-31'])->save();

    optionsDay('2026-12-31');
    expect(refusedFor(fn () => record($advance, '150', RepaymentKind::InterestOnly)))->toBe('repayment_interest_only_late')
        ->and(laterEntries($advance))->toBe([]);

    expect(refusedFor(fn () => record(optionsAdvance(months: 2), '150', RepaymentKind::InterestOnly)))->toBe('repayment_interest_only_direct');
});

it('alerts staff from the third interest-only payment in a row', function (): void {
    $advance = optionsAdvance('2027-01-09');
    $alerts = fn (): int => Mail::queued(AdvanceUpdateMail::class, fn (AdvanceUpdateMail $mail): bool => $mail->event === 'interest_only_repeated')->count();

    foreach (['2027-01-09', '2027-02-09'] as $day) {
        optionsDay($day);
        record($advance, '200', RepaymentKind::InterestOnly);
    }
    expect($alerts())->toBe(0);

    optionsDay('2027-03-09');
    record($advance, '200', RepaymentKind::InterestOnly);
    expect($alerts())->toBeGreaterThan(0)->and($advance->refresh()->status)->toBe(AdvanceStatus::Active);
});

it('puts the old terms back when an interest-only payment is reversed', function (): void {
    $advance = optionsAdvance('2027-01-09');
    $before = $advance->refresh()->only(['service_fee_ngwee', 'interest_ngwee', 'total_repayment_ngwee', 'monthly_repayment_ngwee']);
    $schedule = scheduleOf($advance);
    optionsDay('2027-01-09');
    $repayment = record($advance, '200', RepaymentKind::InterestOnly);

    optionsDay('2027-01-13');
    app(ReverseRepayment::class)->handle($repayment, staffMember(StaffRole::Accounts), 'The payment bounced');

    // Late again from the first due date, with one penalty day.
    expect(scheduleOf($advance))->toBe($schedule)
        ->and($advance->refresh()->only(array_keys($before)))->toBe($before)
        ->and($advance->status)->toBe(AdvanceStatus::Overdue)
        ->and($advance->repayment_date?->toDateString())->toBe('2027-01-09')
        ->and(owing($advance))->toBe(115500)
        ->and(LedgerCheck::mismatches())->toBe([]);
});

// Part of a direct advance (client, 24 December 2026). K1,000 over 30 days costs K5 a day.

it('lowers the charges for the days left when part of a direct advance is repaid', function (): void {
    $advance = optionsAdvance('2027-01-09');
    $before = [$advance->refresh()->only(['service_fee_ngwee', 'interest_ngwee', 'total_repayment_ngwee', 'monthly_repayment_ngwee']), scheduleOf($advance)];
    optionsDay('2026-12-20');

    $repayment = record($advance, '500');

    // K50 used, K450 off the amount borrowed, then K550 for 20 days is K55.
    expect([$repayment->kind, $repayment->charges_ngwee, $repayment->principal_ngwee])->toBe([RepaymentKind::PartDirect, 5000, 45000])
        ->and(laterEntries($advance))->toBe([['repayment_received', -50000], ['settlement_adjustment', -4500]])
        ->and(owing($advance))->toBe(60500)
        ->and(scheduleOf($advance))->toBe([[1, '2027-01-09', 60500, 0]])
        ->and($advance->refresh()->only(['service_fee_ngwee', 'interest_ngwee', 'status']))->toBe(['service_fee_ngwee' => 7700, 'interest_ngwee' => 2800, 'status' => AdvanceStatus::Active])
        ->and(LedgerCheck::mismatches())->toBe([]);

    app(ReverseRepayment::class)->handle($repayment, staffMember(StaffRole::Accounts), 'The payment bounced');
    expect(owing($advance))->toBe(115000)
        ->and([$advance->refresh()->only(array_keys($before[0])), scheduleOf($advance)])->toBe($before)
        ->and(LedgerCheck::mismatches())->toBe([]);

    record($advance, '500');
    optionsDay('2026-12-30');
    expect(refusedFor(fn () => record($advance, '577.51')))->toBe('repayment_too_much');
    // A second part: K27.50 used, K450 left for 10 days is K22.50.
    record($advance, '127.50');
    expect(owing($advance))->toBe(47250)->and(LedgerCheck::mismatches())->toBe([]);

    optionsDay('2027-01-09');
    record($advance, '472.50');
    expect($advance->refresh()->status)->toBe(AdvanceStatus::Repaid)
        ->and(owing($advance))->toBe(0)
        ->and(LedgerCheck::mismatches())->toBe([]);
});

it('keeps the charges when a payment does not reach the amount borrowed or comes on the due date', function (): void {
    $advance = optionsAdvance('2027-01-09');
    optionsDay('2026-12-20');

    expect(record($advance, '50')->kind)->toBe(RepaymentKind::Standard)
        ->and(owing($advance))->toBe(110000);

    // One ngwee more than the charges used starts to lower the rest, never raising it.
    expect(record($advance, '0.01')->kind)->toBe(RepaymentKind::PartDirect)
        ->and(owing($advance))->toBe(109999)
        ->and(scheduleOf($advance))->toBe([[1, '2027-01-09', 114999, 5000]])
        ->and(LedgerCheck::mismatches())->toBe([]);

    optionsDay('2027-01-09');
    expect(record($advance, '500')->kind)->toBe(RepaymentKind::Standard)
        ->and(owing($advance))->toBe(59999)
        ->and(LedgerCheck::mismatches())->toBe([]);
});

it('lowers the charges from the day the money came when it is recorded late, and keeps the penalties', function (): void {
    $advance = optionsAdvance('2027-01-09');
    optionsDay('2027-01-14');

    record($advance, '500', receivedOn: '2026-12-20');

    // K605 and two penalty days on the K1,000 borrowed.
    expect(owing($advance))->toBe(61500)
        ->and($advance->refresh()->status)->toBe(AdvanceStatus::Overdue)
        ->and(LedgerCheck::mismatches())->toBe([]);

    record($advance, '615');
    expect($advance->refresh()->status)->toBe(AdvanceStatus::Repaid)->and(owing($advance))->toBe(0)
        ->and(LedgerCheck::mismatches())->toBe([]);
});

it('lowers the charges of an interest-only month, before and after it starts', function (): void {
    $advance = optionsAdvance('2027-01-09');
    optionsDay('2027-01-05');
    record($advance, '200', RepaymentKind::InterestOnly);

    // The new month has not started, so all of the payment comes off the amount borrowed.
    optionsDay('2027-01-07');
    $first = record($advance, '200');
    expect([$first->charges_ngwee, $first->principal_ngwee])->toBe([0, 20000])
        ->and(owing($advance))->toBe(92000)
        ->and(LedgerCheck::mismatches())->toBe([]);

    // Ten days of the new month at K4 a day, then K600 for the other 20 of its 30 days.
    optionsDay('2027-01-19');
    $second = record($advance, '240');
    expect([$second->charges_ngwee, $second->principal_ngwee])->toBe([4000, 20000])
        ->and(owing($advance))->toBe(66000)
        ->and(LedgerCheck::mismatches())->toBe([]);

    optionsDay('2027-02-09');
    expect(refusedFor(fn () => record($advance, '660.01')))->toBe('repayment_too_much');
    record($advance, '660');
    expect($advance->refresh()->status)->toBe(AdvanceStatus::Repaid)->and(owing($advance))->toBe(0);
});

// Early part repayment. K1,000 over 4 months paid out on 10 December is 4 x K381.25.

it('keeps or shortens the tenure on what is still borrowed', function (RepaymentKind $kind, array $schedule, int $adjustment, int $balance): void {
    $advance = optionsAdvance(months: 4);
    expect(scheduleOf($advance)[0])->toBe([1, '2026-12-25', 38125, 0]);
    optionsDay('2026-12-15');

    // ZMW 25 of charges for 5 days, and ZMW 375 of the amount borrowed.
    $repayment = record($advance, '400', $kind);

    expect([$repayment->charges_ngwee, $repayment->principal_ngwee])->toBe([2500, 37500])
        ->and(scheduleOf($advance))->toBe($schedule)
        ->and(laterEntries($advance))->toBe([['repayment_received', -40000], ['settlement_adjustment', $adjustment]])
        ->and(owing($advance))->toBe($balance)
        ->and($advance->refresh()->tenure_months)->toBe(count($schedule))
        ->and($advance->monthly_repayment_ngwee)->toBe($schedule[0][2])
        ->and(LedgerCheck::mismatches())->toBe([]);
})->with([
    'keep' => [RepaymentKind::KeepTenure, [[1, '2026-12-25', 23438, 0], [2, '2027-01-25', 23438, 0], [3, '2027-02-25', 23438, 0], [4, '2027-03-25', 23436, 0]], -18750, 93750],
    'shorten' => [RepaymentKind::ShortenTenure, [[1, '2026-12-25', 37500, 0], [2, '2027-01-25', 37500, 0]], -37500, 75000],
]);

it('carries on with instalments and early settlement on the new schedule', function (): void {
    $advance = optionsAdvance(months: 4);
    optionsDay('2026-12-15');
    record($advance, '400', RepaymentKind::ShortenTenure);

    $list = app(BuildDeductionSchedule::class)->handle($advance->employer, CarbonImmutable::parse('2026-12-25'));
    expect($list->total_ngwee)->toBe(37500);

    optionsDay('2026-12-28');
    record($advance, '375', receivedOn: '2026-12-25');
    expect(scheduleOf($advance)[0][3])->toBe(37500)->and(LedgerCheck::mismatches())->toBe([]);

    // 13 days on ZMW 625 is ZMW 40.63.
    record($advance, '290.63');
    expect($advance->refresh()->status)->toBe(AdvanceStatus::Repaid)
        ->and(owing($advance))->toBe(0)
        ->and(LedgerCheck::mismatches())->toBe([]);
});

it('takes a second early repayment after an instalment was paid', function (): void {
    $advance = optionsAdvance(months: 4);
    optionsDay('2026-12-15');
    record($advance, '400', RepaymentKind::KeepTenure);
    optionsDay('2026-12-28');

    expect(refusedFor(fn () => record($advance, '300', RepaymentKind::KeepTenure)))->toBe('repayment_due_first');
    record($advance, '234.38', receivedOn: '2026-12-25');
    record($advance, '300', RepaymentKind::KeepTenure);

    expect(scheduleOf($advance))->toHaveCount(4)
        ->and(scheduleOf($advance)[0])->toBe([1, '2026-12-25', 23438, 23438])
        ->and(LedgerCheck::mismatches())->toBe([]);
});

it('refuses an early part repayment below one instalment, near payday or without a choice', function (): void {
    $advance = optionsAdvance(months: 4);
    optionsDay('2026-12-15');
    expect(refusedFor(fn () => record($advance, '381.24', RepaymentKind::KeepTenure)))->toBe('repayment_part_minimum')
        ->and(refusedFor(fn () => record($advance, '1025.01', RepaymentKind::KeepTenure)))->toBe('repayment_part_is_full')
        ->and(refusedFor(fn () => record($advance, '400')))->toBe('repayment_part_early')
        ->and(refusedFor(fn () => record(optionsAdvance('2026-12-30'), '400', RepaymentKind::KeepTenure)))->toBe('repayment_tenure_payroll_only');

    optionsDay('2026-12-18');
    expect(refusedFor(fn () => record($advance, '400', RepaymentKind::KeepTenure)))->toBe('repayment_after_payday')
        ->and(laterEntries($advance))->toBe([]);
});

it('settles when an early repayment turns out to be the full amount', function (): void {
    $advance = optionsAdvance(months: 4);
    optionsDay('2026-12-15');

    $repayment = record($advance, '1025', RepaymentKind::KeepTenure);

    expect($repayment->kind)->toBe(RepaymentKind::Standard)->and($advance->refresh()->status)->toBe(AdvanceStatus::Repaid)->and(owing($advance))->toBe(0);
});

it('puts the old schedule back when an early repayment is reversed, unless a list was sent', function (): void {
    $advance = optionsAdvance(months: 4);
    $schedule = scheduleOf($advance);
    optionsDay('2026-12-15');
    $repayment = record($advance, '400', RepaymentKind::ShortenTenure);

    app(ReverseRepayment::class)->handle($repayment, staffMember(StaffRole::Accounts), 'Wrong borrower');
    expect(scheduleOf($advance))->toBe($schedule)
        ->and(owing($advance))->toBe(152500)
        ->and($advance->refresh()->tenure_months)->toBe(4)
        ->and(LedgerCheck::mismatches())->toBe([]);

    $again = record($advance, '400', RepaymentKind::ShortenTenure);
    app(BuildDeductionSchedule::class)->handle($advance->employer, CarbonImmutable::parse('2026-12-25'));
    expect(refusedFor(fn () => app(ReverseRepayment::class)->handle($again, staffMember(StaffRole::Accounts), 'Test')))->toBe('repayment_on_deduction_list')
        ->and($again->refresh()->reversed_at)->toBeNull();
});

// The borrower's page.

it('shows exact amounts and saves a choice without changing the advance', function (): void {
    $advance = optionsAdvance('2026-12-30');
    optionsDay('2026-12-20');
    $page = route('borrower.advances.repay', $advance);
    $before = [laterEntries($advance), scheduleOf($advance)];

    $this->actingAs($advance->borrower->user, 'borrower')->get($page)->assertOk()->assertInertia(fn ($inertia) => $inertia
        ->component('borrower/repay')
        ->where('full.amount', 'ZMW 1,050.00')
        ->where('interestOnly.amount', 'ZMW 150.00')
        ->where('interestOnly.fee', 'ZMW 50.00')
        ->where('interestOnly.nextAmount', 'ZMW 1,150.00')
        ->where('interestOnly.nextDate', '30 January 2027')
        ->where('request', null));

    $this->from($page)->post(route('borrower.advances.repay.preview', $advance), ['type' => 'part', 'amount' => '300'])
        ->assertRedirect($page)->assertSessionHas('repayment_preview.0.left', 'ZMW 787.50');
    $this->from($page)->post(route('borrower.advances.repay.preview', $advance), ['type' => 'part', 'amount' => '1050'])->assertSessionHasErrors('amount');
    $this->from($page)->post(route('borrower.advances.repay.store', $advance), ['type' => 'gift'])->assertSessionHasErrors('type');

    $this->from($page)->post(route('borrower.advances.repay.store', $advance), ['type' => 'interest_only'])->assertRedirect($page)->assertSessionHasNoErrors();
    $this->from($page)->post(route('borrower.advances.repay.store', $advance), ['type' => 'interest_only'])->assertSessionHasNoErrors();
    $this->from($page)->post(route('borrower.advances.repay.store', $advance), ['type' => 'full'])->assertSessionHasNoErrors();

    // The double tap made one, and the last choice replaced it.
    expect(RepaymentRequest::query()->orderBy('id')->get()->map(fn (RepaymentRequest $row): array => [$row->type->value, $row->status->value])->all())->toBe([['interest_only', 'replaced'], ['full', 'open']])
        ->and([laterEntries($advance), scheduleOf($advance)])->toBe($before);
    Mail::assertQueued(AdvanceUpdateMail::class, fn (AdvanceUpdateMail $mail): bool => $mail->event === 'repayment_requested');

    $repayment = record($advance, '1050');
    expect(RepaymentRequest::query()->latest('id')->firstOrFail())
        ->status->toBe(RepaymentRequestStatus::Recorded)->repayment_id->toBe($repayment->id);
    $this->get($page)->assertRedirect(route('borrower.advances.show', $advance));
});

it('shows both ways to repay part of a payroll advance, and closes near payday', function (): void {
    $advance = optionsAdvance(months: 4);
    optionsDay('2026-12-15');
    $page = route('borrower.advances.repay', $advance);

    $this->actingAs($advance->borrower->user, 'borrower')->from($page)->post(route('borrower.advances.repay.preview', $advance), ['type' => 'part', 'amount' => '400'])
        ->assertSessionHas('repayment_preview.0.instalments', fn (array $rows): bool => count($rows) === 4)
        ->assertSessionHas('repayment_preview.1.instalments', fn (array $rows): bool => count($rows) === 2);
    $this->from($page)->post(route('borrower.advances.repay.store', $advance), ['type' => 'part', 'amount' => '400'])->assertSessionHasErrors('repayment');
    $this->from($page)->post(route('borrower.advances.repay.store', $advance), ['type' => 'part', 'amount' => '400', 'tenure' => 'shorten_tenure'])->assertSessionHasNoErrors();
    expect(RepaymentRequest::openFor($advance->id)?->kind())->toBe(RepaymentKind::ShortenTenure);

    // A new login, as the old one timed out days ago.
    optionsDay('2026-12-18');
    $this->flushSession();
    $this->actingAs($advance->borrower->user, 'borrower')->get($page)->assertOk()->assertInertia(fn ($inertia) => $inertia->where('full', null)->where('interestOnly', null));
});

it('keeps a borrower out of another borrower\'s repayments', function (): void {
    $advance = optionsAdvance('2026-12-30');
    $other = readyBorrower(name: 'Test Other');

    $this->actingAs($other->user, 'borrower')->get(route('borrower.advances.repay', $advance))->assertForbidden();
    $this->post(route('borrower.advances.repay.preview', $advance), ['type' => 'part', 'amount' => '100'])->assertForbidden();
    $this->post(route('borrower.advances.repay.store', $advance), ['type' => 'full'])->assertForbidden();
    expect(fn () => app(RequestRepayment::class)->handle($advance, $other->user, RepaymentRequestType::Full, null, null))->toThrow(AuthorizationException::class)
        ->and(RepaymentRequest::query()->count())->toBe(0);
});

it('takes no choice on an advance that is not being repaid', function (): void {
    $borrower = readyBorrower();
    $advance = advanceInAutoCheck($borrower);

    expect(fn () => app(RequestRepayment::class)->handle($advance, $borrower->user, RepaymentRequestType::Full, null, null))->toThrow(AdvanceTransitionRefused::class);
});

it('records an interest-only payment from the staff page', function (): void {
    $advance = optionsAdvance('2027-01-09');
    app(RequestRepayment::class)->handle($advance, $advance->borrower->user, RepaymentRequestType::InterestOnly, null, null);
    optionsDay('2027-01-09');
    $page = route('admin.advances.show', $advance);

    $this->actingAs(staffMember(StaffRole::Accounts), 'staff')->get($page)->assertInertia(fn ($inertia) => $inertia
        ->where('repayments.request.kind', 'interest_only')->where('repayments.request.amount', 'ZMW 200.00'));
    $this->from($page)->post(route('admin.advances.repayments.store', $advance), ['kind' => 'interest_only', 'amount' => '200', 'channel' => 'mobile_money', 'reference' => 'MM9', 'received_on' => '2027-01-09'])->assertSessionHasNoErrors();
    $this->get($page)->assertInertia(fn ($inertia) => $inertia->where('repayments.rows.0.fee', 'ZMW 50.00')->where('repayments.request', null));
});
