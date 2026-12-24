<?php

declare(strict_types=1);

use App\Domain\Employers\Models\Employer;
use App\Domain\Identity\Actions\ReinstateAccount;
use App\Domain\Identity\Actions\RejectAccount;
use App\Domain\Identity\Actions\SuspendAccount;
use App\Domain\Identity\Enums\AccountStatus;
use App\Domain\Identity\Enums\StaffRole;
use App\Domain\Identity\Exceptions\AccountTransitionRefused;
use App\Domain\Identity\Models\Borrower;
use App\Domain\Identity\Notifications\AccountUpdateMail;
use App\Domain\Notifications\Gateways\FakeSmsGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia;

uses(RefreshDatabase::class);

// SYSTEM_DESIGN.md section 6.1, PHASES.md P1-C1, P1-07 and P1-08.

beforeEach(function (): void {
    $this->withoutVite();
    Mail::fake();
});

function registerWith(Employer $employer, string $employeeNumber = 'EMP-0123', string $phone = '0970000123', string $nrc = '000123/45/6'): void
{
    test()->post('/app/register', [
        'name' => 'Test Borrower',
        'nrc' => $nrc,
        'phone' => $phone,
        'employer_id' => (string) $employer->id,
        'employee_number' => $employeeNumber,
        'password' => 'a-long-test-password1',
        'password_confirmation' => 'a-long-test-password1',
    ])->assertRedirect('/app/register/verify');

    $normalised = '+260'.substr($phone, 1);
    test()->post('/app/register/verify', ['code' => app(FakeSmsGateway::class)->lastMessageTo($normalised)]);
}

it('only ever allows the moves in the design', function (AccountStatus $from, AccountStatus $to, bool $allowed): void {
    expect($from->canMoveTo($to))->toBe($allowed);
})->with(function (): array {
    $allowed = [
        'pending_employer' => ['pending_lender', 'rejected'],
        'pending_lender' => ['active', 'rejected'],
        'active' => ['suspended', 'left'],
        // PHASES.md P2-17.
        'left' => ['active'],
        'suspended' => ['active'],
        'rejected' => [],
    ];
    $cases = [];

    foreach (AccountStatus::cases() as $from) {
        foreach (AccountStatus::cases() as $to) {
            $cases["{$from->value} to {$to->value}"] = [$from, $to, in_array($to->value, $allowed[$from->value], true)];
        }
    }

    return $cases;
});

it('lists only active employers at sign-up', function (): void {
    $active = Employer::factory()->create(['name' => 'Test Active Employer']);
    Employer::factory()->inactive()->create(['name' => 'Test Inactive Employer']);

    $this->get('/app/register')->assertInertia(fn (AssertableInertia $page) => $page
        ->where('employers', [['id' => $active->id, 'name' => 'Test Active Employer']]));
});

it('starts a new account waiting for the employer and tells their portal users and the loan officers', function (): void {
    $employer = Employer::factory()->create();
    $portalUser = employerPortalUser($employer, attributes: ['phone' => '+260970000901']);
    $officer = staffMember(StaffRole::LoanOfficer);
    staffMember(StaffRole::Viewer);

    registerWith($employer);

    $borrower = Borrower::query()->sole();

    expect($borrower->account_status)->toBe(AccountStatus::PendingEmployer)
        ->and($borrower->employer_id)->toBe($employer->id)
        ->and($borrower->employee_number)->toBe('EMP-0123');

    Mail::assertQueued(AccountUpdateMail::class, fn (AccountUpdateMail $mail): bool => $mail->hasTo((string) $portalUser->email) && $mail->audience === 'employer' && $mail->event === 'registered');
    Mail::assertQueued(AccountUpdateMail::class, fn (AccountUpdateMail $mail): bool => $mail->hasTo((string) $officer->email) && $mail->audience === 'admin');
    Mail::assertQueued(AccountUpdateMail::class, 2);
    expect(app(FakeSmsGateway::class)->lastMessageTo('+260970000901'))->toBe('A new employee is waiting for your confirmation on the Dynamik employer portal.');
});

it('refuses an employer that is not active and an employee number already registered there', function (): void {
    $employer = Employer::factory()->create();
    registerWith($employer, 'EMP-1');

    $this->post('/app/logout');

    $this->post('/app/register', [
        'name' => 'Test Borrower', 'nrc' => '000124/45/6', 'phone' => '0970000124', 'employer_id' => (string) $employer->id,
        'employee_number' => 'EMP-1', 'password' => 'a-long-test-password1', 'password_confirmation' => 'a-long-test-password1',
    ])->assertSessionHasErrors(['employee_number' => 'This employee number is already registered with your employer. Log in or call us on +260 962 663 638.']);

    $this->post('/app/register', [
        'name' => 'Test Borrower', 'nrc' => '000124/45/6', 'phone' => '0970000124', 'employer_id' => (string) Employer::factory()->inactive()->create()->id,
        'employee_number' => 'EMP-1', 'password' => 'a-long-test-password1', 'password_confirmation' => 'a-long-test-password1',
    ])->assertSessionHasErrors(['employer_id' => 'Choose your employer from the list.']);
});

it('shows the borrower their account status and any reason', function (AccountStatus $status): void {
    $borrower = employeeOf(Employer::factory()->create(['name' => 'Test Employer Shown']), $status);

    $this->actingAs($borrower->user, 'borrower')
        ->get('/app')
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('account.status', $status->value)
            ->where('account.employer', 'Test Employer Shown')
            ->where('account.employeeNumber', $borrower->employee_number)
            ->where('account.reason', $borrower->account_status_reason));
})->with(AccountStatus::cases());

it('lets a loan officer reject an account once the employer confirmed it', function (): void {
    $borrower = employeeOf(Employer::factory()->create(), AccountStatus::PendingLender);
    $officer = staffMember(StaffRole::LoanOfficer);

    $this->actingAs($officer, 'staff')
        ->post("/admin/accounts/{$borrower->id}/reject", ['reason' => ''])
        ->assertSessionHasErrors(['reason' => 'Enter the reason the borrower will see.']);
    $this->post("/admin/accounts/{$borrower->id}/reject", ['reason' => 'The NRC does not match the name given.'])
        ->assertSessionHas('status', 'The account was rejected. The borrower was told.');

    $borrower->refresh();
    expect($borrower->account_status)->toBe(AccountStatus::Rejected)
        ->and($borrower->account_status_reason)->toBe('The NRC does not match the name given.')
        ->and($borrower->lender_confirmed_by)->toBe($officer->id);
});

it('refuses account moves the design does not allow', function (AccountStatus $from, Closure $move): void {
    $borrower = employeeOf(Employer::factory()->create(), $from);

    expect(fn () => $move($borrower))->toThrow(AccountTransitionRefused::class);
    expect($borrower->refresh()->account_status)->toBe($from);
})->with([
    'reject before the employer confirms' => [AccountStatus::PendingEmployer, fn (Borrower $b) => app(RejectAccount::class)->handle($b, staffMember(StaffRole::LoanOfficer), 'Reason.')],
    'suspend an account that is not active' => [AccountStatus::PendingLender, fn (Borrower $b) => app(SuspendAccount::class)->handle($b, 'Reason.')],
    'reinstate an account that is not suspended' => [AccountStatus::Active, fn (Borrower $b) => app(ReinstateAccount::class)->handle($b)],
    'reopen a rejected account' => [AccountStatus::Rejected, fn (Borrower $b) => app(ReinstateAccount::class)->handle($b)],
]);

it('lets an admin suspend and reinstate an active account, telling the borrower', function (): void {
    $borrower = employeeOf(Employer::factory()->create(), AccountStatus::Active);

    $this->actingAs(staffMember(StaffRole::Admin), 'staff')
        ->post("/admin/accounts/{$borrower->id}/suspend", ['reason' => 'Suspected fraud under review.'])
        ->assertSessionHas('status', 'The account was paused. The borrower was told.');

    expect($borrower->refresh()->account_status)->toBe(AccountStatus::Suspended)
        ->and(app(FakeSmsGateway::class)->lastMessageTo((string) $borrower->user->phone))->toBe('Your Dynamik account is paused. Call us on +260 962 663 638 for help.');

    $this->post("/admin/accounts/{$borrower->id}/reinstate")->assertSessionHas('status', 'The account is active again. The borrower was told.');

    expect($borrower->refresh()->account_status)->toBe(AccountStatus::Active)
        ->and($borrower->account_status_reason)->toBeNull();
});

it('lets only admins suspend and only loan officers reject', function (): void {
    $active = employeeOf(Employer::factory()->create(), AccountStatus::Active);
    $waiting = employeeOf(Employer::factory()->create(), AccountStatus::PendingLender);

    $this->actingAs(staffMember(StaffRole::LoanOfficer), 'staff')->post("/admin/accounts/{$active->id}/suspend", ['reason' => 'x'])->assertForbidden();
    Auth::forgetGuards();
    $this->actingAs(staffMember(StaffRole::Admin), 'staff')->post("/admin/accounts/{$waiting->id}/reject", ['reason' => 'x'])->assertForbidden();

    expect($active->refresh()->account_status)->toBe(AccountStatus::Active)
        ->and($waiting->refresh()->account_status)->toBe(AccountStatus::PendingLender);
});

it('lists accounts for staff who may view borrowers, filtered by status', function (): void {
    employeeOf(Employer::factory()->create(), AccountStatus::Active, 'Test Active Borrower');
    employeeOf(Employer::factory()->create(), AccountStatus::PendingEmployer, 'Test Waiting Borrower');

    $this->actingAs(staffMember(StaffRole::LoanOfficer), 'staff')
        ->get('/admin/accounts?status=active')
        ->assertInertia(fn (AssertableInertia $page) => $page->component('admin/accounts')->has('borrowers.data', 1)->where('borrowers.data.0.name', 'Test Active Borrower'));

    Auth::forgetGuards();
    $this->actingAs(staffMember(StaffRole::Viewer), 'staff')->get('/admin/accounts')->assertForbidden();
});

it('keeps the shared message on the account list, with the filter under its own name', function (): void {
    $this->actingAs(staffMember(StaffRole::LoanOfficer), 'staff');

    // "status" is the shared flash message prop, so the filter must not use that name.
    $this->get('/admin/accounts?status=active')
        ->assertInertia(fn (AssertableInertia $page) => $page->where('filter', 'active')->where('status', null));
    $this->withSession(['status' => 'Test saved message.'])->get('/admin/accounts?status=active')
        ->assertInertia(fn (AssertableInertia $page) => $page->where('filter', 'active')->where('status', 'Test saved message.'));
    $this->get('/admin/accounts')
        ->assertInertia(fn (AssertableInertia $page) => $page->where('filter', null));
});
