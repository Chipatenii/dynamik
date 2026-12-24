<?php

declare(strict_types=1);

use App\Domain\Applications\Enums\AdvanceStatus;
use App\Domain\Applications\Exceptions\AdvanceTransitionRefused;
use App\Domain\Applications\Models\Advance;
use App\Domain\Decisioning\Actions\ApproveAdvance;
use App\Domain\Decisioning\Actions\DeclineAdvance;
use App\Domain\Decisioning\Actions\RunAdvanceRules;
use App\Domain\Employers\Models\Employer;
use App\Domain\Identity\Actions\MarkAsLeft;
use App\Domain\Identity\Actions\UndoLeft;
use App\Domain\Identity\Enums\AccountStatus;
use App\Domain\Identity\Enums\OtpPurpose;
use App\Domain\Identity\Enums\StaffRole;
use App\Domain\Identity\Exceptions\AccountTransitionRefused;
use App\Domain\Identity\Models\Borrower;
use App\Domain\Identity\Notifications\AccountUpdateMail;
use App\Domain\Identity\Otp\OtpChallengeStore;
use App\Domain\Ledger\Models\LedgerEntry;
use App\Domain\Notifications\Gateways\FakeSmsGateway;
use App\Domain\Offers\Actions\AcceptOffer;
use App\Domain\Payouts\Actions\DisburseAdvance;
use App\Domain\Payouts\Actions\FailPayout;
use App\Domain\Payouts\Actions\RequestPayout;
use App\Domain\Payouts\Exceptions\PayoutRefused;
use App\Support\LusakaTime;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

// PHASES.md P2-17, SYSTEM_DESIGN.md section 6.1: a borrower who left cannot borrow, but can
// still repay.

beforeEach(function (): void {
    Mail::fake();
    $this->withoutVite();
    $this->travelTo(CarbonImmutable::parse('2026-12-10 09:00', 'Africa/Lusaka'));
});

function leave(Borrower $borrower): void
{
    app(MarkAsLeft::class)->handle($borrower, staffMember(StaffRole::Admin), 'Contract ended');
}

function leaverAccepts(Borrower $borrower): Advance
{
    $advance = app(RunAdvanceRules::class)->handle(advanceInAutoCheck($borrower));
    $code = app(OtpChallengeStore::class)->create(OtpPurpose::OfferAcceptance, (string) $borrower->user->phone, $borrower->user->id, false);

    return app(AcceptOffer::class)->handle($advance, $borrower->user, $code, '192.0.2.10', null);
}

it('lets the employer mark their own employee as left', function (): void {
    $employer = Employer::factory()->create();
    $borrower = readyBorrower($employer);
    staffMember(StaffRole::LoanOfficer);

    $this->actingAs(employerPortalUser($employer), 'employer')->from('/employer/employees')
        ->post(route('employer.employees.left', $borrower), ['reason' => ''])->assertSessionHasErrors('reason');
    $this->post(route('employer.employees.left', $borrower), ['reason' => 'Resigned'])->assertSessionHasNoErrors();

    $borrower->refresh();
    expect($borrower->account_status)->toBe(AccountStatus::Left)
        ->and($borrower->account_status_reason)->toBe('Resigned')
        ->and(app(FakeSmsGateway::class)->lastMessageTo((string) $borrower->user->phone))->toContain('You can still log in and repay');
    Mail::assertQueued(AccountUpdateMail::class, fn (AccountUpdateMail $mail): bool => $mail->audience === 'admin' && $mail->event === 'left');
    Mail::assertQueued(AccountUpdateMail::class, fn (AccountUpdateMail $mail): bool => $mail->audience === 'employer' && $mail->event === 'left');
});

it('never lets another employer mark someone as left', function (): void {
    $borrower = readyBorrower();
    $stranger = employerPortalUser(Employer::factory()->create());

    $this->actingAs($stranger, 'employer')->post(route('employer.employees.left', $borrower), ['reason' => 'Resigned'])->assertNotFound();
    expect(fn () => app(MarkAsLeft::class)->handle($borrower, $stranger, 'Resigned'))->toThrow(AuthorizationException::class)
        ->and($borrower->refresh()->account_status)->toBe(AccountStatus::Active);
});

it('lets only an admin mark or undo it from the staff portal', function (StaffRole $role): void {
    $borrower = readyBorrower();
    $user = staffMember($role);

    $this->actingAs($user, 'staff')->post(route('admin.accounts.left', $borrower), ['reason' => 'Test'])->assertForbidden();
    $this->post(route('admin.accounts.undo-left', $borrower), ['reason' => 'Test'])->assertForbidden();
    expect(fn () => app(UndoLeft::class)->handle($borrower, $user, 'Test'))->toThrow(AuthorizationException::class);
})->with([StaffRole::LoanOfficer, StaffRole::Accounts, StaffRole::Viewer]);

it('lets an admin undo a mistake with a reason that is kept', function (): void {
    $borrower = readyBorrower();
    $admin = staffMember(StaffRole::Admin);
    $this->actingAs($admin, 'staff')->post(route('admin.accounts.left', $borrower), ['reason' => 'Left'])->assertSessionHasNoErrors();
    $this->post(route('admin.accounts.reinstate', $borrower))->assertSessionHasErrors('review');
    $this->post(route('admin.accounts.undo-left', $borrower), ['reason' => 'Wrong person'])->assertSessionHasNoErrors();

    expect($borrower->refresh()->account_status)->toBe(AccountStatus::Active)
        ->and($borrower->borrowing_stopped_on)->toBeNull()
        ->and(Activity::query()->where('event', 'left_undone')->sole()->getExtraProperty('attributes.reason'))->toBe('Wrong person');
});

it('refuses to mark an account that is not active', function (AccountStatus $status): void {
    $borrower = employeeOf(Employer::factory()->create(), $status);

    expect(fn () => leave($borrower))->toThrow(AccountTransitionRefused::class);
})->with([AccountStatus::PendingEmployer, AccountStatus::PendingLender, AccountStatus::Rejected, AccountStatus::Suspended, AccountStatus::Left]);

it('stops every step up to the payout', function (): void {
    $offered = readyBorrower(name: 'Test Offered');
    $offer = app(RunAdvanceRules::class)->handle(advanceInAutoCheck($offered));
    $code = app(OtpChallengeStore::class)->create(OtpPurpose::OfferAcceptance, (string) $offered->user->phone, $offered->user->id, false);
    leave($offered);
    expect(fn () => app(AcceptOffer::class)->handle($offer, $offered->user, $code, '192.0.2.10', null))->toThrow(AdvanceTransitionRefused::class);

    $reviewed = readyBorrower(name: 'Test Reviewed');
    $review = app(RunAdvanceRules::class)->handle(advanceInAutoCheck($reviewed, netPayNgwee: null));
    leave($reviewed);
    expect(fn () => app(ApproveAdvance::class)->handle($review, staffMember(StaffRole::LoanOfficer)))->toThrow(AdvanceTransitionRefused::class);

    $accepted = readyBorrower(name: 'Test Accepted');
    $advance = leaverAccepts($accepted);
    leave($accepted);
    expect(fn () => app(RequestPayout::class)->handle($advance, $accepted->user))->toThrow(AdvanceTransitionRefused::class);

    // A loan officer closes it, with a reason.
    $this->actingAs(staffMember(StaffRole::LoanOfficer), 'staff')->get(route('admin.advances.show', $advance))->assertInertia(fn ($page) => $page->where('canClose', true));
    $this->post(route('admin.advances.decline', $advance), ['reason' => 'Left the employer'])->assertSessionHasNoErrors();
    expect($advance->refresh()->status)->toBe(AdvanceStatus::Declined);
});

it('does not close an accepted advance while the account is active', function (): void {
    $advance = leaverAccepts(readyBorrower());

    expect(fn () => app(DeclineAdvance::class)->handle($advance, staffMember(StaffRole::LoanOfficer), 'Test'))->toThrow(AdvanceTransitionRefused::class)
        ->and($advance->refresh()->status)->toBe(AdvanceStatus::Accepted);
});

it('blocks a payout sent after the borrower left, but records one sent before', function (): void {
    $borrower = readyBorrower();
    $advance = leaverAccepts($borrower);
    app(RequestPayout::class)->handle($advance, $borrower->user);
    leave($borrower);
    $accounts = staffMember(StaffRole::Accounts);
    $this->travelTo(CarbonImmutable::parse('2026-12-11 09:00', 'Africa/Lusaka'));

    $this->actingAs($accounts, 'staff')->get(route('admin.payouts.index'))->assertInertia(fn ($page) => $page->where('payouts.0.stopped', true));
    expect(fn () => app(DisburseAdvance::class)->handle($advance, $accounts, 'MP-1', LusakaTime::today()))->toThrow(PayoutRefused::class, 'payout_borrower_stopped')
        ->and(LedgerEntry::query()->count())->toBe(0);

    app(DisburseAdvance::class)->handle($advance, $accounts, 'MP-1', CarbonImmutable::parse('2026-12-10'));
    expect($advance->refresh()->status)->toBe(AdvanceStatus::Active);

    // Repaying stays open.
    $this->actingAs($borrower->user, 'borrower')->get(route('borrower.advances.repay', $advance))->assertOk()
        ->assertInertia(fn ($page) => $page->where('full.type', 'full'));
});

it('lets a failed payout for someone who left be closed', function (): void {
    $borrower = readyBorrower();
    $advance = leaverAccepts($borrower);
    app(RequestPayout::class)->handle($advance, $borrower->user);
    leave($borrower);
    app(FailPayout::class)->handle($advance, staffMember(StaffRole::Accounts), 'Left the employer');

    app(DeclineAdvance::class)->handle($advance, staffMember(StaffRole::LoanOfficer), 'Left the employer');
    expect($advance->refresh()->status)->toBe(AdvanceStatus::Declined);
});
