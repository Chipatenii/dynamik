<?php

declare(strict_types=1);

use App\Domain\Applications\Enums\AdvanceStatus;
use App\Domain\Applications\Exceptions\AdvanceTransitionRefused;
use App\Domain\Applications\Models\Advance;
use App\Domain\Applications\Models\AdvanceEvent;
use App\Domain\Collections\Actions\MarkAdvanceOverdue;
use App\Domain\Collections\Actions\RecordRepayment;
use App\Domain\Collections\Actions\ReverseRepayment;
use App\Domain\Collections\Enums\InstalmentStatus;
use App\Domain\Collections\Enums\RepaymentChannel;
use App\Domain\Collections\Exceptions\RepaymentRefused;
use App\Domain\Collections\Jobs\MarkOverdueAdvances;
use App\Domain\Collections\Models\Instalment;
use App\Domain\Collections\Models\Repayment;
use App\Domain\Decisioning\Actions\RunAdvanceRules;
use App\Domain\Employers\Models\Employer;
use App\Domain\Identity\Enums\OtpPurpose;
use App\Domain\Identity\Enums\StaffRole;
use App\Domain\Identity\Models\Borrower;
use App\Domain\Identity\Otp\OtpChallengeStore;
use App\Domain\Ledger\Enums\LedgerEntryType;
use App\Domain\Ledger\Models\LedgerEntry;
use App\Domain\Ledger\Support\Ledger;
use App\Domain\Ledger\Support\LedgerCheck;
use App\Domain\Notifications\Gateways\FakeSmsGateway;
use App\Domain\Offers\Actions\AcceptOffer;
use App\Domain\Payouts\Actions\DisburseAdvance;
use App\Domain\Payouts\Actions\RequestPayout;
use App\Mail\LedgerMismatch;
use App\Support\LusakaTime;
use Brick\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

uses(RefreshDatabase::class);

// PHASES.md P2-10 and P2-15, SYSTEM_DESIGN.md sections 5.6, 5.8 and 5.11. A direct advance of
// ZMW 1,000 paid out on 10 December and due on 30 December costs ZMW 100, so ZMW 5 a day.

beforeEach(function (): void {
    Mail::fake();
    $this->travelTo(CarbonImmutable::parse('2026-12-10 09:00', 'Africa/Lusaka'));
});

function onDay(string $date, string $time = '09:00'): void
{
    test()->travelTo(CarbonImmutable::parse("{$date} {$time}", 'Africa/Lusaka'));
}

function repayable(Borrower $borrower, ?string $repayOn = null, int $principalNgwee = 100000): Advance
{
    $advance = app(RunAdvanceRules::class)->handle(advanceInAutoCheck($borrower, principalNgwee: $principalNgwee, months: $repayOn === null ? 2 : null, repayOn: $repayOn));
    $code = app(OtpChallengeStore::class)->create(OtpPurpose::OfferAcceptance, (string) $borrower->user->phone, $borrower->user->id, false);
    app(AcceptOffer::class)->handle($advance, $borrower->user, $code, '192.0.2.10', null);
    app(RequestPayout::class)->handle($advance, $borrower->user);

    return app(DisburseAdvance::class)->handle($advance, staffMember(StaffRole::Accounts), 'MP-'.$advance->id, LusakaTime::today());
}

function directAdvance(string $repayOn = '2026-12-30', int $principalNgwee = 100000): Advance
{
    return repayable(readyBorrower(Employer::factory()->directSettlement()->create()), $repayOn, $principalNgwee);
}

function payrollAdvance(): Advance
{
    return repayable(readyBorrower(Employer::factory()->create()));
}

function pay(Advance $advance, string $amount, string $reference, ?string $receivedOn = null): Repayment
{
    return app(RecordRepayment::class)->handle(
        $advance,
        staffMember(StaffRole::Accounts),
        Money::of($amount, 'ZMW'),
        RepaymentChannel::MobileMoney,
        $reference,
        $receivedOn === null ? LusakaTime::today() : CarbonImmutable::parse($receivedOn),
    );
}

/**
 * Entries written since the payout's four.
 *
 * @return list<array{string, int}>
 */
function entriesAfterPayout(Advance $advance): array
{
    return array_values(LedgerEntry::query()->where('advance_id', $advance->id)->orderBy('id')->get()->skip(4)
        ->map(fn (LedgerEntry $entry): array => [$entry->entry_type->value, $entry->amount_ngwee])->all());
}

function balanceOf(Advance $advance): int
{
    return Ledger::balance($advance->id)->getMinorAmount()->toInt();
}

function refusal(Closure $attempt): ?string
{
    try {
        $attempt();
    } catch (RepaymentRefused $exception) {
        return $exception->reason;
    }

    return null;
}

// Recording.

it('settles a direct advance on its due date', function (): void {
    $advance = directAdvance();
    onDay('2026-12-30');

    $repayment = pay($advance, '1100', 'MM 001');

    expect(entriesAfterPayout($advance))->toBe([['repayment_received', -110000]])
        ->and(balanceOf($advance))->toBe(0)
        ->and($advance->refresh()->status)->toBe(AdvanceStatus::Repaid)
        ->and([$repayment->charges_ngwee, $repayment->penalties_ngwee, $repayment->principal_ngwee])->toBe([10000, 0, 100000])
        ->and($repayment->external_reference)->toBe('MM001')
        ->and(Instalment::query()->where('advance_id', $advance->id)->sole()->status)->toBe(InstalmentStatus::Paid)
        ->and(app(FakeSmsGateway::class)->lastMessageTo((string) $advance->borrower->user->phone))->toBe('We received your repayment of ZMW 1,100.00. Your advance is fully repaid.')
        ->and(LedgerCheck::mismatches())->toBe([]);
});

it('charges only the days used when a direct advance is settled early', function (): void {
    $advance = directAdvance();
    onDay('2026-12-20');

    pay($advance, '1050', 'MM1');

    expect(entriesAfterPayout($advance))->toBe([['repayment_received', -105000], ['settlement_adjustment', -5000]])
        ->and(balanceOf($advance))->toBe(0)
        ->and($advance->refresh()->status)->toBe(AdvanceStatus::Repaid)
        ->and(Instalment::query()->where('advance_id', $advance->id)->sole()->status)->toBe(InstalmentStatus::Settled)
        ->and(LedgerCheck::mismatches())->toBe([]);
});

it('takes part payments, clearing charges before the amount borrowed, and lowers the charges for the days left', function (): void {
    $advance = directAdvance();
    onDay('2026-12-20');

    $first = pay($advance, '300', 'MM1');

    expect([$first->charges_ngwee, $first->principal_ngwee])->toBe([5000, 25000])
        ->and(entriesAfterPayout($advance))->toBe([['repayment_received', -30000], ['settlement_adjustment', -1250]])
        ->and(balanceOf($advance))->toBe(78750)
        ->and($advance->refresh()->status)->toBe(AdvanceStatus::Active)
        ->and(Instalment::query()->where('advance_id', $advance->id)->sole()->amount_ngwee)->toBe(78750)
        ->and(AdvanceEvent::query()->where('advance_id', $advance->id)->latest('id')->firstOrFail()->reason)->toBe('Repayment of ZMW 300.00 received on 20 December 2026.')
        ->and(app(FakeSmsGateway::class)->lastMessageTo((string) $advance->borrower->user->phone))->toBe('We received your repayment of ZMW 300.00. You still owe ZMW 787.50.')
        ->and(LedgerCheck::mismatches())->toBe([]);

    onDay('2026-12-30');
    $second = pay($advance, '787.50', 'MM2');

    expect([$second->charges_ngwee, $second->principal_ngwee])->toBe([3750, 75000])
        ->and($advance->refresh()->status)->toBe(AdvanceStatus::Repaid)
        ->and(balanceOf($advance))->toBe(0);
});

it('clears charges, then penalties, then the amount borrowed', function (): void {
    $advance = directAdvance();
    onDay('2027-01-04');
    app(MarkAdvanceOverdue::class)->handle($advance);

    // Two penalty days, 3 and 4 January.
    $repayment = pay($advance, '105', 'MM1');
    $next = pay($advance, '10', 'MM2');

    expect([$repayment->charges_ngwee, $repayment->penalties_ngwee, $repayment->principal_ngwee])->toBe([10000, 500, 0])
        ->and([$next->charges_ngwee, $next->penalties_ngwee, $next->principal_ngwee])->toBe([0, 500, 500])
        ->and($advance->refresh()->status)->toBe(AdvanceStatus::Overdue)
        ->and(LedgerCheck::mismatches())->toBe([]);

    pay($advance, '995', 'MM3');
    expect($advance->refresh()->status)->toBe(AdvanceStatus::Repaid)->and(balanceOf($advance))->toBe(0);
});

it('counts a payment from the day it was received and takes off penalties added after it', function (): void {
    $advance = directAdvance();
    onDay('2027-01-06');
    app(MarkAdvanceOverdue::class)->handle($advance);
    expect(balanceOf($advance))->toBe(112000);

    pay($advance, '1100', 'MM1', '2026-12-30');

    expect(balanceOf($advance))->toBe(0)
        ->and($advance->refresh()->status)->toBe(AdvanceStatus::Repaid)
        ->and(LedgerEntry::query()->where('advance_id', $advance->id)->where('entry_type', LedgerEntryType::Reversal->value)->count())->toBe(4)
        ->and(LedgerCheck::mismatches())->toBe([]);
});

it('adds missing late days before settling when the nightly job did not run', function (): void {
    $advance = directAdvance();
    onDay('2027-01-04');

    expect(refusal(fn () => pay($advance, '1110.01', 'MM1')))->toBe('repayment_too_much');
    pay($advance, '1110', 'MM1');

    expect($advance->refresh()->status)->toBe(AdvanceStatus::Repaid)->and(balanceOf($advance))->toBe(0);
});

it('never records the same payment twice', function (): void {
    $advance = directAdvance();
    $other = directAdvance();
    onDay('2026-12-20');
    pay($advance, '1050', 'mm 001');

    expect(refusal(fn () => pay($advance, '1050', 'MM001')))->toBe('repayment_reference_used')
        ->and(refusal(fn () => pay($other, '100', 'MM001')))->toBe('repayment_reference_used')
        ->and(Repayment::query()->count())->toBe(1)
        ->and(balanceOf($other))->toBe(110000);
});

it('refuses impossible amounts and dates', function (): void {
    $advance = directAdvance();
    onDay('2026-12-20');

    expect(refusal(fn () => pay($advance, '0', 'MM1')))->toBe('repayment_amount_positive')
        ->and(refusal(fn () => pay($advance, '1050.01', 'MM1')))->toBe('repayment_too_much')
        ->and(refusal(fn () => pay($advance, '100', 'MM1', '2026-12-21')))->toBe('repayment_date_future')
        ->and(refusal(fn () => pay($advance, '100', 'MM1', '2026-12-09')))->toBe('repayment_date_before_payout')
        ->and(entriesAfterPayout($advance))->toBe([]);
});

it('refuses a repayment in every state except paid out and overdue', function (AdvanceStatus $status): void {
    $advance = directAdvance();
    // The state only, to test the check on its own.
    DB::table('advances')->where('id', $advance->id)->update(['status' => $status->value]);

    expect(fn () => pay($advance, '100', 'MM1'))->toThrow(AdvanceTransitionRefused::class)
        ->and(entriesAfterPayout($advance))->toBe([]);
})->with(fn (): array => array_filter(AdvanceStatus::cases(), fn (AdvanceStatus $status): bool => ! in_array($status, [AdvanceStatus::Active, AdvanceStatus::Overdue], true)));

it('lets only Accounts record and reverse repayments', function (StaffRole $role): void {
    $advance = directAdvance();
    $repayment = pay($advance, '100', 'MM1');
    $user = staffMember($role);

    expect(fn () => app(RecordRepayment::class)->handle($advance, $user, Money::of('10', 'ZMW'), RepaymentChannel::MobileMoney, 'MM2', LusakaTime::today()))->toThrow(AuthorizationException::class)
        ->and(fn () => app(ReverseRepayment::class)->handle($repayment, $user, 'Test'))->toThrow(AuthorizationException::class);

    $this->actingAs($user, 'staff')->post(route('admin.advances.repayments.store', $advance), [])->assertForbidden();
    $this->actingAs($user, 'staff')->post(route('admin.repayments.reverse', $repayment), ['reason' => 'Test'])->assertForbidden();
})->with([StaffRole::Admin, StaffRole::LoanOfficer, StaffRole::Viewer]);

// Payroll advances: K1,000 over 2 months, two instalments of K612.50 on 25 December and 25 January.

it('records a payroll instalment once its payday has come', function (): void {
    $advance = payrollAdvance();
    onDay('2026-12-26');

    pay($advance, '612.50', 'MM1');

    $instalments = Instalment::query()->where('advance_id', $advance->id)->orderBy('number')->get();
    expect($instalments->pluck('status')->all())->toBe([InstalmentStatus::Paid, InstalmentStatus::Due])
        ->and(balanceOf($advance))->toBe(61250)
        ->and($advance->refresh()->status)->toBe(AdvanceStatus::Active)
        ->and(LedgerCheck::mismatches())->toBe([]);
});

it('settles a payroll advance early for the days used', function (): void {
    $advance = payrollAdvance();
    onDay('2026-12-28');

    // ZMW 75 for the first period and three days at ZMW 5.
    pay($advance, '1090', 'MM1');

    expect(entriesAfterPayout($advance))->toBe([['repayment_received', -109000], ['settlement_adjustment', -13500]])
        ->and(balanceOf($advance))->toBe(0)
        ->and($advance->refresh()->status)->toBe(AdvanceStatus::Repaid)
        ->and(LedgerCheck::mismatches())->toBe([]);
});

it('closes early payroll repayment from the cut-off until payday', function (string $today, string $amount, ?string $refusal): void {
    $advance = payrollAdvance();
    onDay($today);

    expect(refusal(fn () => pay($advance, $amount, 'MM1')))->toBe($refusal);
})->with([
    'the day before the cut-off' => ['2026-12-17', '1035', null],
    'on the cut-off' => ['2026-12-18', '1040', 'repayment_after_payday'],
    'on payday' => ['2026-12-25', '1075', 'repayment_after_payday'],
    'the day after payday' => ['2026-12-26', '1080', null],
]);

it('records money received while payroll was closed afterwards, with its real date', function (): void {
    $advance = payrollAdvance();
    onDay('2026-12-26');

    pay($advance, '1050', 'MM1', '2026-12-20');

    expect($advance->refresh()->status)->toBe(AdvanceStatus::Repaid)->and(balanceOf($advance))->toBe(0);
});

it('refuses part of a payroll advance early until the new schedule is built', function (): void {
    $advance = payrollAdvance();

    expect(refusal(fn () => pay($advance, '700', 'MM1')))->toBe('repayment_part_early');
});

it('moves a payroll advance that has caught up back to paid out', function (): void {
    $advance = payrollAdvance();
    onDay('2026-12-28');
    // Marked late by the employer's answer, which comes with DYN-CR-003.
    DB::table('advances')->where('id', $advance->id)->update(['status' => 'overdue']);

    pay($advance, '600', 'MM1');
    expect($advance->refresh()->status)->toBe(AdvanceStatus::Overdue);

    pay($advance, '12.50', 'MM2');
    expect($advance->refresh()->status)->toBe(AdvanceStatus::Active);
});

// Reversing.

it('reverses a repayment with new entries and keeps the first ones', function (): void {
    $advance = directAdvance();
    onDay('2026-12-20');
    $repayment = pay($advance, '300', 'MM1');

    $reversed = app(ReverseRepayment::class)->handle($repayment, staffMember(StaffRole::Accounts), 'Wrong borrower');

    expect(entriesAfterPayout($advance))->toBe([['repayment_received', -30000], ['settlement_adjustment', -1250], ['reversal', 30000], ['reversal', 1250]])
        ->and(balanceOf($advance))->toBe(110000)
        ->and($reversed->reversal_reason)->toBe('Wrong borrower')
        ->and(Instalment::query()->where('advance_id', $advance->id)->sole()->amount_paid_ngwee)->toBe(0)
        ->and(refusal(fn () => app(ReverseRepayment::class)->handle($repayment, staffMember(StaffRole::Accounts), 'Again')))->toBe('repayment_already_reversed')
        ->and(app(FakeSmsGateway::class)->lastMessageTo((string) $advance->borrower->user->phone))->toBe('We corrected a repayment of ZMW 300.00 that was recorded by mistake. You owe ZMW 1,100.00. Call us on +260 962 663 638 if you need help.')
        ->and(LedgerCheck::mismatches())->toBe([]);

    // The reference is free again, so the right record can be made.
    pay($advance, '200', 'MM1');
    expect(balanceOf($advance))->toBe(89250);
});

it('opens a settled advance again and charges the late days since', function (): void {
    $advance = directAdvance();
    onDay('2027-01-04');
    $repayment = pay($advance, '1100', 'MM1', '2026-12-30');
    expect($advance->refresh()->status)->toBe(AdvanceStatus::Repaid)->and(balanceOf($advance))->toBe(0);

    onDay('2027-01-05');
    app(ReverseRepayment::class)->handle($repayment, staffMember(StaffRole::Accounts), 'The payment bounced');

    // Penalties for 3, 4 and 5 January, the first two charged again.
    expect($advance->refresh()->status)->toBe(AdvanceStatus::Overdue)
        ->and(balanceOf($advance))->toBe(111500)
        ->and(Instalment::query()->where('advance_id', $advance->id)->sole()->status)->toBe(InstalmentStatus::Due)
        ->and(LedgerCheck::mismatches())->toBe([]);
});

it('reverses the newest repayment first', function (): void {
    $advance = directAdvance();
    $first = pay($advance, '100', 'MM1');
    pay($advance, '100', 'MM2');

    expect(refusal(fn () => app(ReverseRepayment::class)->handle($first, staffMember(StaffRole::Accounts), 'Test')))->toBe('repayment_not_latest');
});

// Late advances.

it('marks an advance late the day after it is due and charges from day 4', function (string $today, AdvanceStatus $status, int $balance): void {
    $advance = directAdvance();
    onDay($today, '00:15');

    (new MarkOverdueAdvances)->handle();

    expect($advance->refresh()->status)->toBe($status)->and(balanceOf($advance))->toBe($balance);
})->with([
    'on the due date' => ['2026-12-30', AdvanceStatus::Active, 110000],
    'day 1' => ['2026-12-31', AdvanceStatus::Overdue, 110000],
    'day 3' => ['2027-01-02', AdvanceStatus::Overdue, 110000],
    'day 4' => ['2027-01-03', AdvanceStatus::Overdue, 110500],
    'day 7, after missed nights' => ['2027-01-06', AdvanceStatus::Overdue, 112000],
    'the day the cap is reached' => ['2027-07-21', AdvanceStatus::Overdue, 210000],
    'long after the cap' => ['2027-09-30', AdvanceStatus::Overdue, 210000],
]);

it('charges nothing twice when the job runs again', function (): void {
    $advance = directAdvance();
    onDay('2027-01-04', '00:15');

    (new MarkOverdueAdvances)->handle();
    (new MarkOverdueAdvances)->handle();

    expect(balanceOf($advance))->toBe(111000)
        ->and(AdvanceEvent::query()->where('advance_id', $advance->id)->where('to_status', 'overdue')->count())->toBe(1)
        ->and(app(FakeSmsGateway::class)->lastMessageTo((string) $advance->borrower->user->phone))->toContain('was due on 30 December 2026. A daily penalty applies from 3 January 2027.')
        ->and(LedgerCheck::mismatches())->toBe([]);
});

it('keeps rounded daily penalties exact in total', function (): void {
    // 15% of ZMW 777.77 a month is ZMW 3.88885 a day.
    $advance = directAdvance(principalNgwee: 77777);
    $before = balanceOf($advance);

    foreach (['2027-01-03', '2027-01-04', '2027-01-05', '2027-01-06', '2027-01-07'] as $night) {
        onDay($night, '00:15');
        (new MarkOverdueAdvances)->handle();
    }

    // Five days are ZMW 19.44425, not five times ZMW 3.89.
    expect(balanceOf($advance) - $before)->toBe(1944);
});

it('counts late days across the end of February', function (): void {
    onDay('2027-02-10');
    $advance = directAdvance('2027-02-28');
    $before = balanceOf($advance);

    onDay('2027-03-03', '00:15');
    (new MarkOverdueAdvances)->handle();
    expect(balanceOf($advance))->toBe($before);

    onDay('2027-03-04', '00:15');
    (new MarkOverdueAdvances)->handle();
    expect(balanceOf($advance))->toBe($before + 500);
});

it('leaves payroll advances out of the overdue job', function (): void {
    $advance = payrollAdvance();
    onDay('2027-03-01', '00:15');

    (new MarkOverdueAdvances)->handle();
    app(MarkAdvanceOverdue::class)->handle($advance);

    expect($advance->refresh()->status)->toBe(AdvanceStatus::Active)->and(balanceOf($advance))->toBe(122500);
});

it('lets only automatic penalties have no user', function (): void {
    $advance = directAdvance();

    expect(fn () => DB::transaction(fn () => Ledger::post($advance->id, LedgerEntryType::RepaymentReceived, Money::of('-1', 'ZMW'), LusakaTime::today(), null)))->toThrow(QueryException::class);
});

// The ledger check.

it('emails an alert naming only the advance when a balance does not add up', function (): void {
    config(['monitoring.alert_email' => 'alerts@example.com']);
    $sound = directAdvance();
    $advance = directAdvance();
    $this->artisan('app:reconcile-ledger')->assertSuccessful();
    Mail::assertNotSent(LedgerMismatch::class);

    DB::transaction(fn () => Ledger::post($advance->id, LedgerEntryType::RepaymentReceived, Money::of('-10', 'ZMW'), LusakaTime::today(), staffMember(StaffRole::Accounts)->id));

    $this->artisan('app:reconcile-ledger')->assertFailed();
    expect(LedgerCheck::mismatches())->toBe([$advance->id])->not->toContain($sound->id);
    Mail::assertSent(LedgerMismatch::class, function (LedgerMismatch $mail) use ($advance): bool {
        $html = $mail->render();

        return $mail->hasTo('alerts@example.com')
            && str_contains($html, "The advance numbers are {$advance->id}.")
            && ! str_contains($html, $advance->borrower->user->name);
    });
});

it('finds a repaid advance that still has a balance, and an open one with none', function (): void {
    $repaid = directAdvance();
    $open = directAdvance();
    pay($open, '1000', 'MM1');
    DB::table('advances')->where('id', $repaid->id)->update(['status' => 'repaid']);
    DB::table('advances')->where('id', $open->id)->update(['status' => 'active']);

    expect(LedgerCheck::mismatches())->toBe([$repaid->id, $open->id]);
});

it('runs the overdue job at 00:15 and the ledger check at 02:00 in Lusaka', function (): void {
    $events = collect(app(Schedule::class)->events());

    foreach (['MarkOverdueAdvances' => '15 0 * * *', 'ReconcileLedger' => '0 2 * * *'] as $name => $expression) {
        $event = $events->firstWhere('description', $name);
        expect($event?->expression)->toBe($expression)->and($event?->timezone)->toBe('Africa/Lusaka');
    }
});

// The staff page.

it('records and reverses a repayment from the advance page', function (): void {
    $advance = directAdvance();
    $accounts = staffMember(StaffRole::Accounts);
    onDay('2026-12-20');
    $page = route('admin.advances.show', $advance);

    $this->actingAs($accounts, 'staff')->get($page)->assertInertia(fn ($inertia) => $inertia
        ->where('repayments.owed.total', 'ZMW 1,050.00')
        ->where('repayments.canRecord', true)
        ->where('repayments.rows', []));

    $this->from($page)->post(route('admin.advances.repayments.store', $advance), ['amount' => '2000', 'channel' => 'bank_transfer', 'reference' => 'BT1', 'received_on' => '2026-12-20'])
        ->assertSessionHasErrors(['repayment' => 'This is more than the borrower owed on that date. Record ZMW 1,050.00, and arrange the rest with the borrower.']);
    $this->from($page)->post(route('admin.advances.repayments.store', $advance), ['amount' => '1.005', 'channel' => 'cash', 'reference' => '', 'received_on' => '2026-02-30'])
        ->assertSessionHasErrors(['amount', 'channel', 'reference', 'received_on']);
    $this->from($page)->post(route('admin.advances.repayments.store', $advance), ['amount' => '1050', 'channel' => 'bank_transfer', 'reference' => 'BT1', 'received_on' => '2026-12-20'])
        ->assertRedirect($page)->assertSessionHasNoErrors();

    $repayment = Repayment::query()->sole();
    $this->get($page)->assertInertia(fn ($inertia) => $inertia
        ->where('advance.status', 'repaid')
        ->where('repayments.owed', null)
        ->where('repayments.canRecord', false)
        ->where('repayments.rows.0.canReverse', true)
        ->where('instalments.0.status', 'settled'));

    $this->from($page)->post(route('admin.repayments.reverse', $repayment), ['reason' => ''])->assertSessionHasErrors('reason');
    $this->from($page)->post(route('admin.repayments.reverse', $repayment), ['reason' => 'Wrong amount'])->assertSessionHasNoErrors();
    expect($advance->refresh()->status)->toBe(AdvanceStatus::Active);
});

it('shows repayments without the form to staff who cannot record them', function (): void {
    $advance = directAdvance();
    pay($advance, '100', 'MM1');

    $this->actingAs(staffMember(StaffRole::LoanOfficer), 'staff')->get(route('admin.advances.show', $advance))->assertOk()->assertInertia(fn ($inertia) => $inertia
        ->where('repayments.canRecord', false)
        ->where('repayments.rows.0.canReverse', false));
});
