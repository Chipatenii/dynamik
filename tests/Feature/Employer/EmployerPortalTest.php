<?php

declare(strict_types=1);

use App\Domain\Employers\Models\Employer;
use App\Domain\Employers\Models\EmployerUser;
use App\Domain\Identity\Enums\AccountStatus;
use App\Domain\Identity\Enums\StaffRole;
use App\Domain\Identity\Notifications\AccountUpdateMail;
use App\Domain\Notifications\Gateways\FakeSmsGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route as RouteDefinition;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia;

uses(RefreshDatabase::class);

// PHASES.md P1-X2 and P1-C1, CLAUDE.md section 6 rule 3 and section 10 rule 4, SECURITY.md item 13.

beforeEach(function (): void {
    $this->withoutVite();
    Mail::fake();
});

const EMPLOYER_GUEST_ROUTES = [
    'employer.login', 'employer.login.store', 'employer.two-factor.challenge', 'employer.two-factor.verify',
    'employer.two-factor.setup', 'employer.two-factor.confirm', 'employer.password.request', 'employer.password.email',
    'employer.password.reset', 'employer.password.update',
    // Employer self-registration (DYN-CR-002, PHASES.md P1-D1).
    'employer.register', 'employer.register.store', 'employer.register.verify', 'employer.register.verify.store',
    'employer.register.resend', 'employer.register.sent',
];

it('logs employer users in with a password and an authenticator code', function (): void {
    $user = employerPortalUser();

    $this->get('/employer/login')->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow')
        ->assertInertia(fn (AssertableInertia $page) => $page->component('portal/login')->where('portal', 'employer'));

    $this->post('/employer/login', ['email' => $user->email, 'password' => STAFF_PASSWORD])->assertRedirect('/employer/two-factor');
    $this->post('/employer/two-factor', ['code' => currentTwoFactorCode((string) $user->two_factor_secret)])->assertRedirect('/employer');

    $this->assertAuthenticatedAs($user, 'employer');
    $this->assertGuest('staff');
});

it('keeps staff and employer logins apart', function (): void {
    $staff = staffMember();
    $employerUser = employerPortalUser();

    $this->post('/employer/login', ['email' => $staff->email, 'password' => STAFF_PASSWORD])
        ->assertSessionHasErrors(['email' => 'The email address or password is not right. Check them and try again.']);
    $this->post('/admin/login', ['email' => $employerUser->email, 'password' => STAFF_PASSWORD])
        ->assertSessionHasErrors(['email' => 'The email address or password is not right. Check them and try again.']);

    $this->actingAs($employerUser, 'employer')->get('/admin')->assertRedirect('/admin/login');

    // A fresh request with only the staff login.
    Auth::forgetGuards();
    $this->actingAs($staff, 'staff')->get('/employer')->assertRedirect('/employer/login');
});

it('puts every employer page behind the employer guard, an active account and 2FA', function (): void {
    $routes = array_filter(Route::getRoutes()->getRoutes(), static fn (RouteDefinition $route): bool => str_starts_with((string) $route->getName(), 'employer.'));

    expect($routes)->not->toBeEmpty();

    foreach ($routes as $route) {
        $name = (string) $route->getName();
        $required = in_array($name, EMPLOYER_GUEST_ROUTES, true)
            ? ['App\Http\Middleware\NoIndex', 'guest:employer']
            : ['App\Http\Middleware\NoIndex', 'auth:employer', 'active:employer', 'portal.2fa:employer'];

        expect(array_values(array_diff($required, $route->gatherMiddleware())))->toBe([], "{$name} is missing middleware");

        if (! in_array($name, EMPLOYER_GUEST_ROUTES, true)) {
            $uri = '/'.preg_replace('/\{[^}]+\}/', '1', $route->uri());

            foreach (array_diff($route->methods(), ['HEAD']) as $method) {
                expect($this->call($method, $uri)->getStatusCode())->toBeIn([302, 401, 403], "{$method} {$uri}");
            }
        }
    }
});

it('shows an employer only their own staff', function (): void {
    $mine = Employer::factory()->create();
    $theirs = Employer::factory()->create();
    employeeOf($mine, name: 'My Employee');
    employeeOf($theirs, name: 'Their Employee');

    $this->actingAs(employerPortalUser($mine), 'employer')
        ->get('/employer/employees?show=all')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('employer/employees')
            ->has('employees.data', 1)
            ->where('employees.data.0.name', 'My Employee'));

    $this->get('/employer')->assertInertia(fn (AssertableInertia $page) => $page->where('waiting', 1)->where('employees', 1));
});

it('never lets an employer confirm or reject another employer\'s staff', function (): void {
    $other = employeeOf(Employer::factory()->create());

    $this->actingAs(employerPortalUser(), 'employer');

    $this->post("/employer/employees/{$other->id}/confirm")->assertNotFound();
    $this->post("/employer/employees/{$other->id}/reject", ['reason' => 'Not ours.'])->assertNotFound();

    expect($other->refresh()->account_status)->toBe(AccountStatus::PendingEmployer);
});

it('moves a confirmed employee on to Dynamik and tells staff and the borrower', function (): void {
    $employer = Employer::factory()->create();
    $employee = employeeOf($employer);
    $officer = staffMember(StaffRole::LoanOfficer);
    $employerUser = employerPortalUser($employer);

    $this->actingAs($employerUser, 'employer')
        ->post("/employer/employees/{$employee->id}/confirm")
        ->assertSessionHas('status', 'You confirmed this employee. Dynamik will now check their documents.');

    $employee->refresh();
    expect($employee->account_status)->toBe(AccountStatus::PendingLender)
        ->and($employee->employer_confirmed_by)->toBe($employerUser->id)
        ->and($employee->employer_confirmed_at)->not->toBeNull();

    Mail::assertQueued(AccountUpdateMail::class, fn (AccountUpdateMail $mail): bool => $mail->hasTo((string) $officer->email) && $mail->event === 'employer_confirmed');
    expect(app(FakeSmsGateway::class)->lastMessageTo((string) $employee->user->phone))->toBe('Your employer confirmed you. Dynamik is now checking your documents.');

    // Only once.
    $this->post("/employer/employees/{$employee->id}/confirm")->assertSessionHasErrors(['employee' => 'This employee is not waiting for your confirmation any more.']);
});

it('closes the account when the employer says the person does not work there', function (): void {
    $employer = Employer::factory()->create();
    $employee = employeeOf($employer);

    $this->actingAs(employerPortalUser($employer), 'employer');

    $this->post("/employer/employees/{$employee->id}/reject", ['reason' => ''])->assertSessionHasErrors(['reason' => 'Enter the reason Dynamik and the borrower will see.']);
    $this->post("/employer/employees/{$employee->id}/reject", ['reason' => 'No one with this employee number works here.'])
        ->assertSessionHas('status', 'You told us this person is not your employee.');

    $employee->refresh();
    expect($employee->account_status)->toBe(AccountStatus::Rejected)
        ->and($employee->account_status_reason)->toBe('No one with this employee number works here.')
        ->and(app(FakeSmsGateway::class)->lastMessageTo((string) $employee->user->phone))->toStartWith('We could not open your Dynamik account.');
});

it('turns away employer users who are disabled or not linked to an employer', function (): void {
    $user = employerPortalUser();
    $user->is_active = false;
    $user->save();

    $this->actingAs($user, 'employer')->get('/employer')->assertRedirect('/employer/login');

    $unlinked = employerPortalUser();
    EmployerUser::query()->where('user_id', $unlinked->id)->delete();

    $this->actingAs($unlinked, 'employer')->get('/employer')->assertForbidden();
});

it('shows employers only what they need to recognise their staff', function (): void {
    $employer = Employer::factory()->create();
    $employee = employeeOf($employer);

    $content = $this->actingAs(employerPortalUser($employer), 'employer')->get('/employer/employees')->getContent();

    expect($content)->not->toContain((string) $employee->nrc)
        ->not->toContain((string) $employee->user->phone);
});

it('does not let an employer reject someone they already confirmed', function (): void {
    $employer = Employer::factory()->create();
    $employee = employeeOf($employer, AccountStatus::PendingLender);

    $this->actingAs(employerPortalUser($employer), 'employer')
        ->post("/employer/employees/{$employee->id}/reject", ['reason' => 'Changed our mind.'])
        ->assertSessionHasErrors(['employee' => 'This employee is not waiting for your confirmation any more.']);

    expect($employee->refresh()->account_status)->toBe(AccountStatus::PendingLender);
});

it('shows an employer their waiting staff and their staff by status, never another employer\'s', function (): void {
    $mine = Employer::factory()->create();
    $theirs = Employer::factory()->create();
    foreach (range(1, 6) as $number) {
        employeeOf($mine, name: "Waiting {$number}");
    }
    $active = employeeOf($mine, AccountStatus::Active, 'Active Employee');
    employeeOf($theirs, name: 'Their Employee');
    employeeOf($theirs, AccountStatus::Active);

    $response = $this->actingAs(employerPortalUser($mine), 'employer')
        ->get('/employer')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('employer/home')
            ->where('waiting', 6)
            ->where('employees', 7)
            ->where('statusCounts', ['pending_employer' => 6, 'pending_lender' => 0, 'active' => 1, 'rejected' => 0, 'suspended' => 0, 'left' => 0])
            // The oldest five, to confirm from the home page.
            ->has('waitingList', 5)
            ->where('waitingList.0.name', 'Waiting 1')
            ->where('waitingList.4.name', 'Waiting 5'));

    expect($response->getContent())->not->toContain('Their Employee')
        ->not->toContain((string) $active->nrc)
        ->not->toContain((string) $active->user->phone);
});

it('confirms an employee from the home page and comes back to it', function (): void {
    $employer = Employer::factory()->create();
    $employee = employeeOf($employer);

    $this->actingAs(employerPortalUser($employer), 'employer')
        ->from('/employer')
        ->post("/employer/employees/{$employee->id}/confirm")
        ->assertRedirect('/employer')
        ->assertSessionHas('status', 'You confirmed this employee. Dynamik will now check their documents.');

    expect($employee->refresh()->account_status)->toBe(AccountStatus::PendingLender);
});
