<?php

declare(strict_types=1);

use App\Domain\Applications\Enums\AdvanceStatus;
use App\Domain\Applications\Exceptions\AdvanceTransitionRefused;
use App\Domain\Applications\Models\Advance;
use App\Domain\Applications\Notifications\AdvanceUpdateMail;
use App\Domain\Collections\Models\Instalment;
use App\Domain\Decisioning\Actions\ApproveAdvance;
use App\Domain\Decisioning\Actions\DeclineAdvance;
use App\Domain\Decisioning\Actions\RunAdvanceRules;
use App\Domain\Employers\Models\Employer;
use App\Domain\Identity\Enums\OtpPurpose;
use App\Domain\Identity\Enums\StaffPermission;
use App\Domain\Identity\Enums\StaffRole;
use App\Domain\Identity\Models\Borrower;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Otp\OtpChallengeStore;
use App\Domain\Ledger\Models\LedgerEntry;
use App\Domain\Ledger\Support\Ledger;
use App\Domain\Notifications\Gateways\FakeSmsGateway;
use App\Domain\Offers\Actions\AcceptOffer;
use App\Domain\Offers\Actions\RejectOffer;
use App\Domain\Offers\Exceptions\OfferExpired;
use App\Domain\Offers\Jobs\ExpireOffers;
use App\Domain\Offers\Models\Offer;
use App\Domain\Payouts\Actions\AddPayoutAccount;
use App\Domain\Payouts\Actions\DisburseAdvance;
use App\Domain\Payouts\Actions\FailPayout;
use App\Domain\Payouts\Actions\RequestPayout;
use App\Domain\Payouts\Actions\VerifyPayoutAccount;
use App\Domain\Payouts\Enums\MobileMoneyProvider;
use App\Domain\Payouts\Enums\PayoutStatus;
use App\Domain\Payouts\Exceptions\PayoutRefused;
use App\Domain\Payouts\Models\Payout;
use App\Domain\Payouts\Models\PayoutAccount;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

uses(RefreshDatabase::class);

// PHASES.md P1-C5 and P1-C6, SYSTEM_DESIGN.md sections 6.2 to 6.5: offers, officer
// decisions, payout numbers, "Get paid" and the ledger at payout (CLAUDE.md section 10).

beforeEach(function (): void {
    Mail::fake();
    $this->travelTo(CarbonImmutable::parse('2026-12-10 09:00', 'Africa/Lusaka'));
});

function offered(Borrower $borrower, ?string $repayOn = null): Advance
{
    return app(RunAdvanceRules::class)->handle(advanceInAutoCheck($borrower, principalNgwee: 100000, months: $repayOn === null ? 2 : null, repayOn: $repayOn));
}

function offerCode(User $user)
{
    return app(OtpChallengeStore::class)->create(OtpPurpose::OfferAcceptance, (string) $user->phone, $user->id, false);
}

function accepted(Borrower $borrower, ?string $repayOn = null): Advance
{
    $advance = offered($borrower, $repayOn);

    return app(AcceptOffer::class)->handle($advance, $borrower->user, offerCode($borrower->user), '192.0.2.10', 'Test browser');
}

function payingOut(Borrower $borrower, ?string $repayOn = null): Advance
{
    $advance = accepted($borrower, $repayOn);
    app(RequestPayout::class)->handle($advance, $borrower->user);

    return $advance->refresh();
}

/**
 * @return array<string, int>
 */
function ledgerOf(Advance $advance): array
{
    return LedgerEntry::query()->where('advance_id', $advance->id)->orderBy('id')->get()
        ->mapWithKeys(fn (LedgerEntry $entry): array => [$entry->entry_type->value => $entry->amount_ngwee])->all();
}

// Offers.

it('accepts an offer with the borrower\'s own code and keeps the time, IP address and device', function (): void {
    $borrower = readyBorrower();

    $advance = accepted($borrower);

    $offer = Offer::query()->where('advance_id', $advance->id)->firstOrFail();
    expect($advance->status)->toBe(AdvanceStatus::Accepted)
        ->and($offer->accepted_at)->not->toBeNull()
        ->and($offer->otp_verified_at)->not->toBeNull()
        ->and($offer->accepted_ip)->toBe('192.0.2.10')
        ->and($offer->accepted_user_agent)->toBe('Test browser');
});

it('refuses a code made for something else or for someone else', function (): void {
    $borrower = readyBorrower();
    $advance = offered($borrower);
    $other = readyBorrower(name: 'Other Borrower');

    $wrongPurpose = app(OtpChallengeStore::class)->create(OtpPurpose::NewDevice, (string) $borrower->user->phone, $borrower->user->id, false);

    expect(fn () => app(AcceptOffer::class)->handle($advance, $borrower->user, $wrongPurpose, '192.0.2.10', null))->toThrow(AuthorizationException::class)
        ->and(fn () => app(AcceptOffer::class)->handle($advance, $borrower->user, offerCode($other->user), '192.0.2.10', null))->toThrow(AuthorizationException::class)
        ->and(fn () => app(AcceptOffer::class)->handle($advance, $other->user, offerCode($other->user), '192.0.2.10', null))->toThrow(AuthorizationException::class)
        ->and($advance->refresh()->status)->toBe(AdvanceStatus::Offered);
});

it('refuses an offer after its 24 hours, and a second acceptance', function (): void {
    $borrower = readyBorrower();
    $late = offered($borrower);
    $this->travel(24)->hours();
    $this->travel(1)->minutes();

    expect(fn () => app(AcceptOffer::class)->handle($late, $borrower->user, offerCode($borrower->user), '192.0.2.10', null))->toThrow(OfferExpired::class)
        ->and($late->refresh()->status)->toBe(AdvanceStatus::Offered);

    $advance = accepted($borrower);

    expect(fn () => app(AcceptOffer::class)->handle($advance, $borrower->user, offerCode($borrower->user), '192.0.2.10', null))->toThrow(AdvanceTransitionRefused::class);
});

it('withdraws the advance when the borrower turns the offer down, and tells the employer', function (): void {
    $borrower = readyBorrower();
    $hr = employerPortalUser(Employer::query()->findOrFail($borrower->employer_id));
    $advance = offered($borrower);

    $moved = app(RejectOffer::class)->handle($advance, $borrower->user);

    expect($moved->status)->toBe(AdvanceStatus::Withdrawn)
        ->and(Offer::query()->where('advance_id', $advance->id)->value('withdrawn_at'))->not->toBeNull()
        ->and(fn () => app(RejectOffer::class)->handle($advance, $borrower->user))->toThrow(AdvanceTransitionRefused::class);

    Mail::assertQueued(AdvanceUpdateMail::class, fn (AdvanceUpdateMail $mail): bool => $mail->hasTo((string) $hr->email) && $mail->event === 'withdrawn');
});

it('expires only offers past their 24 hours, once, and tells the borrower', function (): void {
    $borrower = readyBorrower();
    $old = offered($borrower);
    $this->travel(20)->hours();
    $recent = offered($borrower);
    $this->travel(4)->hours();
    $this->travel(1)->minutes();

    (new ExpireOffers)->handle();
    (new ExpireOffers)->handle();

    expect($old->refresh()->status)->toBe(AdvanceStatus::Expired)
        ->and($recent->refresh()->status)->toBe(AdvanceStatus::Offered)
        ->and($old->events()->where('to_status', 'expired')->count())->toBe(1)
        ->and(app(FakeSmsGateway::class)->lastMessageTo((string) $borrower->user->phone))->toBe('Your Dynamik offer has expired. Call us on +260 962 663 638 if you need help.');
});

// Loan officer decisions.

it('lets a loan officer approve an advance that failed a rule, and records who approved it', function (): void {
    $borrower = readyBorrower();
    $advance = app(RunAdvanceRules::class)->handle(advanceInAutoCheck($borrower, netPayNgwee: null));
    $officer = staffMember(StaffRole::LoanOfficer);

    expect(fn () => app(ApproveAdvance::class)->handle($advance, staffMember(StaffRole::Accounts)))->toThrow(AuthorizationException::class);

    $moved = app(ApproveAdvance::class)->handle($advance, $officer);

    expect($moved->status)->toBe(AdvanceStatus::Offered)
        ->and($moved->approved_by)->toBe($officer->id)
        ->and(Offer::query()->where('advance_id', $advance->id)->count())->toBe(1)
        ->and(fn () => app(ApproveAdvance::class)->handle($advance, $officer))->toThrow(AdvanceTransitionRefused::class);
});

it('lets a loan officer decline with a reason the borrower is told about', function (): void {
    $borrower = readyBorrower();
    $advance = app(RunAdvanceRules::class)->handle(advanceInAutoCheck($borrower, netPayNgwee: null));

    $moved = app(DeclineAdvance::class)->handle($advance, staffMember(StaffRole::LoanOfficer), 'Net pay could not be confirmed.');

    expect($moved->status)->toBe(AdvanceStatus::Declined)
        ->and($moved->status_reason)->toBe('Net pay could not be confirmed.')
        ->and(app(FakeSmsGateway::class)->lastMessageTo((string) $borrower->user->phone))->toBe('We could not approve this application. Contact us on +260 962 663 638 for more information.');

    // An advance that passed its rules never waits for an officer.
    expect(fn () => app(DeclineAdvance::class)->handle(offered($borrower), staffMember(StaffRole::LoanOfficer), 'No.'))->toThrow(AdvanceTransitionRefused::class);
});

// Payout numbers.

it('keeps one current payout number, encrypted', function (): void {
    $borrower = readyBorrower();

    $account = app(AddPayoutAccount::class)->handle($borrower, MobileMoneyProvider::Airtel, '+260970000999');

    expect(PayoutAccount::query()->where('borrower_id', $borrower->id)->whereNull('replaced_at')->pluck('id')->all())->toBe([$account->id])
        ->and(PayoutAccount::query()->where('borrower_id', $borrower->id)->count())->toBe(2)
        ->and(DB::table('payout_accounts')->where('id', $account->id)->value('number'))->not->toContain('970000999')
        ->and($account->refresh()->number)->toBe('+260970000999');
});

it('refuses a new payout number while a payout is on its way', function (): void {
    $borrower = readyBorrower();
    payingOut($borrower);

    expect(fn () => app(AddPayoutAccount::class)->handle($borrower, MobileMoneyProvider::Mtn, '+260960000111'))->toThrow(PayoutRefused::class);
});

it('compares the registered name Accounts type in with the borrower\'s name', function (): void {
    $accounts = staffMember(StaffRole::Accounts);
    $borrower = readyBorrower(name: 'Test Mwila Borrower');
    $first = app(AddPayoutAccount::class)->handle($borrower, MobileMoneyProvider::Mtn, '+260960000222');

    expect(fn () => app(VerifyPayoutAccount::class)->handle($first, staffMember(StaffRole::LoanOfficer), 'Test Mwila Borrower'))->toThrow(AuthorizationException::class);

    // The same words in another order and case match.
    expect(app(VerifyPayoutAccount::class)->handle($first, $accounts, 'BORROWER, Test Mwila')->isUsable())->toBeTrue()
        ->and(fn () => app(VerifyPayoutAccount::class)->handle($first, $accounts, 'Test Mwila Borrower'))->toThrow(PayoutRefused::class);

    $second = app(AddPayoutAccount::class)->handle($borrower, MobileMoneyProvider::Mtn, '+260960000333');

    expect(app(VerifyPayoutAccount::class)->handle($second, $accounts, 'Test Borrower')->isUsable())->toBeFalse();
});

// Get paid.

it('asks for the payout once, however many times the borrower taps Get paid', function (): void {
    $accounts = staffMember(StaffRole::Accounts);
    $borrower = readyBorrower();
    $advance = payingOut($borrower);

    expect($advance->status)->toBe(AdvanceStatus::PayingOut)
        ->and(fn () => app(RequestPayout::class)->handle($advance, $borrower->user))->toThrow(AdvanceTransitionRefused::class);

    $payout = Payout::query()->where('advance_id', $advance->id)->sole();
    expect($payout->attempt)->toBe(1)
        // One fixed reference per advance, made on the first tap (SYSTEM_DESIGN.md section 6.5).
        ->and($payout->idempotency_key)->toBe($advance->refresh()->payout_reference)
        ->and(strlen((string) $advance->payout_reference))->toBe(26)
        ->and($payout->amount_ngwee)->toBe(95000)
        ->and($payout->status)->toBe(PayoutStatus::Requested)
        // No money is recorded until the payout is confirmed (SYSTEM_DESIGN.md section 6.4).
        ->and(LedgerEntry::query()->where('advance_id', $advance->id)->count())->toBe(0);

    Mail::assertQueued(AdvanceUpdateMail::class, fn (AdvanceUpdateMail $mail): bool => $mail->hasTo((string) $accounts->email) && $mail->event === 'payout_queued');

    // Each advance has its own reference.
    $other = payingOut(readyBorrower(name: 'Test Other'));
    expect($other->payout_reference)->not->toBeNull()
        ->and($other->payout_reference)->not->toBe($advance->payout_reference);
});

function uncheckedNumber(Borrower $borrower): PayoutAccount
{
    $account = PayoutAccount::query()->where('borrower_id', $borrower->id)->whereNull('replaced_at')->sole();
    $account->forceFill(['registered_name' => null, 'name_matches' => null, 'verified_at' => null])->save();

    return $account;
}

// Innocent, 31 December 2026: the name is checked when the money is about to be sent.
it('lets the borrower get paid on a number not checked yet, and records the payout only after the check', function (): void {
    $accounts = staffMember(StaffRole::Accounts);
    $borrower = readyBorrower();
    $account = uncheckedNumber($borrower);
    $advance = payingOut($borrower);

    expect($advance->status)->toBe(AdvanceStatus::PayingOut);

    try {
        app(DisburseAdvance::class)->handle($advance, $accounts, 'MP-UNCHECKED', CarbonImmutable::parse('2026-12-10'));
        $this->fail('The payout was recorded before the name was checked.');
    } catch (PayoutRefused $exception) {
        expect($exception->reason)->toBe('payout_name_not_checked')
            ->and($advance->refresh()->status)->toBe(AdvanceStatus::PayingOut)
            ->and(LedgerEntry::query()->where('advance_id', $advance->id)->count())->toBe(0);
    }

    app(VerifyPayoutAccount::class)->handle($account, $accounts, 'Test Borrower');

    expect(app(DisburseAdvance::class)->handle($advance, $accounts, 'MP-CHECKED', CarbonImmutable::parse('2026-12-10'))->status)->toBe(AdvanceStatus::Active)
        ->and(Ledger::balance($advance->id)->getMinorAmount()->toInt())->toBe(122500);
});

it('stops every payout waiting on a number in another name, and pays on a new one', function (): void {
    $accounts = staffMember(StaffRole::Accounts);
    $borrower = readyBorrower();
    $account = uncheckedNumber($borrower);
    $advances = [payingOut($borrower), payingOut($borrower)];

    app(VerifyPayoutAccount::class)->handle($account, $accounts, 'Another Person');

    foreach ($advances as $advance) {
        expect($advance->refresh()->status)->toBe(AdvanceStatus::PayoutFailed)
            ->and(Payout::query()->where('advance_id', $advance->id)->sole()->failure_reason)->toBe("The number is not registered in the borrower's name.")
            ->and(LedgerEntry::query()->where('advance_id', $advance->id)->count())->toBe(0)
            ->and(fn () => app(RequestPayout::class)->handle($advance, $borrower->user))->toThrow(PayoutRefused::class);
    }

    expect(app(FakeSmsGateway::class)->lastMessageTo((string) $borrower->user->phone))->toBe('We could not send your advance to your mobile money number. Log in to check your number, or call us on +260 962 663 638.');

    app(AddPayoutAccount::class)->handle($borrower, MobileMoneyProvider::Mtn, '+260960000444');

    expect(app(RequestPayout::class)->handle($advances[0], $borrower->user)->attempt)->toBe(2);
});

it('refuses Get paid with no payout number', function (): void {
    $borrower = readyBorrower();
    $advance = accepted($borrower);
    PayoutAccount::query()->where('borrower_id', $borrower->id)->delete();

    expect(fn () => app(RequestPayout::class)->handle($advance, $borrower->user))->toThrow(PayoutRefused::class)
        ->and($advance->refresh()->status)->toBe(AdvanceStatus::Accepted);
});

it('refuses Get paid on a number found to be in another name', function (): void {
    $borrower = readyBorrower();
    $advance = accepted($borrower);
    PayoutAccount::query()->where('borrower_id', $borrower->id)->update(['name_matches' => false]);

    expect(fn () => app(RequestPayout::class)->handle($advance, $borrower->user))->toThrow(PayoutRefused::class)
        ->and($advance->refresh()->status)->toBe(AdvanceStatus::Accepted)
        ->and(Payout::query()->where('advance_id', $advance->id)->count())->toBe(0);
});

// Recording the payout, with the exact ledger entries (CLAUDE.md section 10, rule 3).

it('posts the whole advance to the ledger and writes the schedule when the payout is recorded', function (): void {
    $borrower = readyBorrower();
    $hr = employerPortalUser(Employer::query()->findOrFail($borrower->employer_id));
    $advance = payingOut($borrower);

    $moved = app(DisburseAdvance::class)->handle($advance, staffMember(StaffRole::Accounts), 'MP261210.0900.A00001', CarbonImmutable::parse('2026-12-10'));

    expect($moved->status)->toBe(AdvanceStatus::Active)
        ->and(ledgerOf($advance))->toBe([
            'principal_disbursed' => 95000,
            'application_fee_charged' => 5000,
            'service_fee_charged' => 16500,
            'interest_charged' => 6000,
        ])
        ->and(Ledger::balance($advance->id)->getMinorAmount()->toInt())->toBe(122500)
        ->and($moved->total_repayment_ngwee)->toBe(122500)
        ->and(Instalment::query()->where('advance_id', $advance->id)->orderBy('number')->get()->map(fn ($i) => [$i->due_date->toDateString(), $i->amount_ngwee])->all())
        ->toBe([['2026-12-25', 61250], ['2027-01-25', 61250]])
        ->and(Payout::query()->where('advance_id', $advance->id)->value('provider_reference'))->toBe('MP261210.0900.A00001')
        ->and(app(FakeSmsGateway::class)->lastMessageTo((string) $borrower->user->phone))->toBe('You have been paid ZMW 950.00. You will repay ZMW 612.50 per month for 2 months.');

    Mail::assertQueued(AdvanceUpdateMail::class, fn (AdvanceUpdateMail $mail): bool => $mail->hasTo((string) $hr->email) && $mail->event === 'paid');

    // A second recording changes nothing (CLAUDE.md section 5, rule 3).
    expect(fn () => app(DisburseAdvance::class)->handle($advance, staffMember(StaffRole::Accounts), 'MP-AGAIN', CarbonImmutable::parse('2026-12-10')))->toThrow(AdvanceTransitionRefused::class)
        ->and(LedgerEntry::query()->where('advance_id', $advance->id)->count())->toBe(4);
});

it('works the charges out again from a later payout date and sends the new amounts', function (): void {
    $borrower = readyBorrower();
    $advance = payingOut($borrower);
    $this->travel(2)->days();

    // Paid on 12 December: 13 days to the 25th, then a full month. K65 + K150 in charges.
    app(DisburseAdvance::class)->handle($advance, staffMember(StaffRole::Accounts), 'MP261212.1000.A00002', CarbonImmutable::parse('2026-12-12'));

    expect(ledgerOf($advance))->toBe([
        'principal_disbursed' => 95000,
        'application_fee_charged' => 5000,
        'service_fee_charged' => 15767,
        'interest_charged' => 5733,
    ])
        ->and(Ledger::balance($advance->id)->getMinorAmount()->toInt())->toBe(121500)
        ->and($advance->refresh()->monthly_repayment_ngwee)->toBe(60750)
        ->and($advance->first_period_days)->toBe(13)
        // The offer keeps the figures the borrower accepted.
        ->and(Offer::query()->where('advance_id', $advance->id)->value('total_repayment_ngwee'))->toBe(122500)
        ->and(app(FakeSmsGateway::class)->lastMessageTo((string) $borrower->user->phone))
        ->toBe('You have been paid ZMW 950.00. Your charges were updated for your payout date. You will repay ZMW 607.50 per month for 2 months.');
});

it('posts a non-payroll advance as one repayment', function (): void {
    $borrower = readyBorrower(Employer::factory()->directSettlement()->create());
    $advance = payingOut($borrower, repayOn: '2026-12-30');

    app(DisburseAdvance::class)->handle($advance, staffMember(StaffRole::Accounts), 'AM261210.0900.B00001', CarbonImmutable::parse('2026-12-10'));

    expect(ledgerOf($advance))->toBe([
        'principal_disbursed' => 95000,
        'application_fee_charged' => 5000,
        'service_fee_charged' => 7333,
        'interest_charged' => 2667,
    ])
        ->and(Ledger::balance($advance->id)->getMinorAmount()->toInt())->toBe(110000)
        ->and(Instalment::query()->where('advance_id', $advance->id)->count())->toBe(1)
        ->and(app(FakeSmsGateway::class)->lastMessageTo((string) $borrower->user->phone))->toBe('You have been paid ZMW 950.00. You will repay ZMW 1,100.00 on 30 December 2026.');
});

it('never lets the officer who approved an advance record its payout', function (): void {
    $borrower = readyBorrower();
    $officer = staffMember(StaffRole::LoanOfficer);
    $officer->givePermissionTo(StaffPermission::RecordPayouts->value);
    $advance = app(RunAdvanceRules::class)->handle(advanceInAutoCheck($borrower, netPayNgwee: null));
    app(ApproveAdvance::class)->handle($advance, $officer);
    app(AcceptOffer::class)->handle($advance, $borrower->user, offerCode($borrower->user), '192.0.2.10', null);
    app(RequestPayout::class)->handle($advance, $borrower->user);

    expect(fn () => app(DisburseAdvance::class)->handle($advance, $officer, 'MP-1', CarbonImmutable::parse('2026-12-10')))->toThrow(AuthorizationException::class)
        ->and($advance->refresh()->status)->toBe(AdvanceStatus::PayingOut)
        ->and(LedgerEntry::query()->where('advance_id', $advance->id)->count())->toBe(0);

    app(DisburseAdvance::class)->handle($advance, staffMember(StaffRole::Accounts), 'MP-2', CarbonImmutable::parse('2026-12-10'));
    expect($advance->refresh()->status)->toBe(AdvanceStatus::Active);
});

it('refuses a payout recorded by someone without the permission, or with an impossible date', function (): void {
    $borrower = readyBorrower();
    $advance = payingOut($borrower);
    $accounts = staffMember(StaffRole::Accounts);

    expect(fn () => app(DisburseAdvance::class)->handle($advance, staffMember(StaffRole::Admin), 'MP-1', CarbonImmutable::parse('2026-12-10')))->toThrow(AuthorizationException::class)
        ->and(fn () => app(DisburseAdvance::class)->handle($advance, $accounts, 'MP-1', CarbonImmutable::parse('2026-12-11')))->toThrow(PayoutRefused::class)
        ->and(fn () => app(DisburseAdvance::class)->handle($advance, $accounts, 'MP-1', CarbonImmutable::parse('2026-12-09')))->toThrow(PayoutRefused::class)
        ->and(LedgerEntry::query()->where('advance_id', $advance->id)->count())->toBe(0)
        ->and(fn () => app(DisburseAdvance::class)->handle(accepted($borrower), $accounts, 'MP-1', CarbonImmutable::parse('2026-12-10')))->toThrow(AdvanceTransitionRefused::class);
});

it('refuses a payout reference already recorded for another advance', function (): void {
    $accounts = staffMember(StaffRole::Accounts);
    $first = payingOut(readyBorrower());
    $second = payingOut(readyBorrower());
    $day = CarbonImmutable::parse('2026-12-10');
    app(DisburseAdvance::class)->handle($first, $accounts, 'MP261210.0900.A00001', $day);

    expect(fn () => app(DisburseAdvance::class)->handle($second, $accounts, 'MP261210.0900.A00001', $day))->toThrow(PayoutRefused::class, 'payout_reference_used')
        ->and($second->refresh()->status)->toBe(AdvanceStatus::PayingOut)
        ->and(Payout::query()->where('advance_id', $second->id)->sole()->status)->toBe(PayoutStatus::Requested)
        ->and(LedgerEntry::query()->where('advance_id', $second->id)->count())->toBe(0);

    $page = route('admin.payouts.index');
    $this->actingAs($accounts, 'staff')->from($page)
        ->post(route('admin.payouts.confirm', $second), ['reference' => ' MP261210.0900.A00001 ', 'paid_on' => '2026-12-10'])
        ->assertRedirect($page)
        ->assertSessionHasErrors(["payout.{$second->id}" => 'A payout with this reference is already recorded. Check the reference and try again.']);

    // The database refuses it too, whatever the code does.
    expect(fn () => DB::transaction(fn () => DB::table('payouts')->where('advance_id', $second->id)->update(['status' => 'confirmed', 'provider_reference' => 'MP261210.0900.A00001'])))->toThrow(QueryException::class);

    app(DisburseAdvance::class)->handle($second, $accounts, 'MP261210.0900.A00002', $day);
    expect($second->refresh()->status)->toBe(AdvanceStatus::Active);
});

it('lets Accounts mark a payout failed, and the borrower tap Get paid again', function (): void {
    $borrower = readyBorrower();
    $advance = payingOut($borrower);

    expect(fn () => app(FailPayout::class)->handle($advance, staffMember(StaffRole::LoanOfficer), 'Wrong number.'))->toThrow(AuthorizationException::class);

    $moved = app(FailPayout::class)->handle($advance, staffMember(StaffRole::Accounts), 'The number is not registered.');

    expect($moved->status)->toBe(AdvanceStatus::PayoutFailed)
        ->and(Payout::query()->where('advance_id', $advance->id)->sole()->status)->toBe(PayoutStatus::Failed)
        ->and(LedgerEntry::query()->where('advance_id', $advance->id)->count())->toBe(0)
        ->and(app(FakeSmsGateway::class)->lastMessageTo((string) $borrower->user->phone))->toBe('We could not send your advance to your mobile money number. Log in to check your number, or call us on +260 962 663 638.');

    $first = Payout::query()->where('advance_id', $advance->id)->sole();
    $retry = app(RequestPayout::class)->handle($advance, $borrower->user);

    // SYSTEM_DESIGN.md section 6.5: the retry carries the advance's same fixed reference.
    expect($retry->attempt)->toBe(2)
        ->and($retry->idempotency_key)->toBe($first->idempotency_key)
        ->and($retry->idempotency_key)->toBe($advance->refresh()->payout_reference)
        ->and($advance->status)->toBe(AdvanceStatus::PayingOut)
        // Still only one payout in progress at a time.
        ->and(fn () => DB::table('payouts')->insert(['advance_id' => $advance->id, 'payout_account_id' => $first->payout_account_id, 'attempt' => 3, 'idempotency_key' => $first->idempotency_key, 'channel' => 'manual', 'amount_ngwee' => 95000, 'status' => 'requested', 'requested_by' => $borrower->user_id, 'requested_at' => now()]))->toThrow(QueryException::class);
});

// The ledger itself (CLAUDE.md section 5, rule 1).

it('never updates or deletes a ledger entry', function (): void {
    $borrower = readyBorrower();
    $advance = payingOut($borrower);
    app(DisburseAdvance::class)->handle($advance, staffMember(StaffRole::Accounts), 'MP-1', CarbonImmutable::parse('2026-12-10'));
    $entry = LedgerEntry::query()->where('advance_id', $advance->id)->firstOrFail();

    expect(fn () => $entry->update(['amount_ngwee' => 1]))->toThrow(LogicException::class)
        ->and(fn () => $entry->delete())->toThrow(LogicException::class)
        ->and(fn () => DB::table('ledger_entries')->where('id', $entry->id)->update(['amount_ngwee' => 1]))->toThrow(QueryException::class);
});
