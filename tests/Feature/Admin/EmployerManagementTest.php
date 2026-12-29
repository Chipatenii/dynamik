<?php

declare(strict_types=1);

use App\Domain\Employers\Enums\RepaymentMethod;
use App\Domain\Employers\Models\Employer;
use App\Domain\Employers\Models\EmployerUser;
use App\Domain\Identity\Enums\StaffRole;
use App\Domain\Identity\Enums\UserType;
use App\Domain\Identity\Mail\PortalPasswordLink;
use App\Domain\Identity\Models\User;
use App\Domain\Pricing\Models\PricingPlan;
use App\Domain\Pricing\Support\PricingPlans;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

// PHASES.md P1-X1, P1-X2, P1-X3 and P1-C4.

beforeEach(function (): void {
    $this->withoutVite();
    Mail::fake();
    // 10:00 on 24 March 2027 in Lusaka.
    $this->travelTo(CarbonImmutable::parse('2027-03-24 08:00:00', 'UTC'));
});

function employerDetails(array $overrides = []): array
{
    return array_merge([
        'name' => 'Test Mining Limited',
        'mou_reference' => 'TEST-MOU-001',
        'mou_start_date' => '2027-01-01',
        'mou_end_date' => '',
        'payday_day' => '25',
        'repayment_method' => 'payroll_deduction',
        'max_tenure_months' => '6',
        'payroll_cutoff_days' => '7',
        'status' => 'active',
        'max_portal_users' => '2',
        'payslips_required' => true,
        'bank_statements_required' => false,
        'pre_approval_form_required' => false,
    ], $overrides);
}

function pricingDetails(array $overrides = []): array
{
    return array_merge([
        'application_fee_percent' => '5',
        'service_fee_percent' => '11',
        'interest_percent' => '4',
        'limit_share_percent' => '40',
        'min_amount' => '500',
        'effective_from' => '2027-03-24',
    ], $overrides);
}

it('lets an admin add an employer with its payroll settings, recorded in the activity log', function (): void {
    $admin = staffMember();

    $this->actingAs($admin, 'staff')->post('/admin/employers', employerDetails())->assertRedirect();

    $employer = Employer::query()->sole();

    expect($employer->repayment_method)->toBe(RepaymentMethod::PayrollDeduction)
        ->and($employer->max_tenure_months)->toBe(6)
        ->and($employer->payroll_cutoff_days)->toBe(7)
        ->and($employer->payrollTerms()->paydayOfMonth)->toBe(25)
        ->and(Activity::query()->where('subject_type', $employer->getMorphClass())->where('event', 'created')->sole()->causer_id)->toBe($admin->id);
});

it('keeps a direct settlement employer to one repayment', function (): void {
    $this->actingAs(staffMember(), 'staff')->post('/admin/employers', employerDetails(['repayment_method' => 'direct_settlement', 'max_tenure_months' => '6']));

    expect(Employer::query()->sole()->max_tenure_months)->toBe(1);
});

it('checks employer details', function (array $details, string $field, string $message): void {
    Employer::factory()->create(['mou_reference' => 'TEST-MOU-TAKEN']);

    $this->actingAs(staffMember(), 'staff')->post('/admin/employers', employerDetails($details))->assertSessionHasErrors([$field => $message]);
})->with([
    'no name' => [['name' => ''], 'name', 'Enter the employer\'s name.'],
    'a used MOU reference' => [['mou_reference' => 'TEST-MOU-TAKEN'], 'mou_reference', 'Another employer already uses this MOU reference.'],
    'an end before the start' => [['mou_end_date' => '2026-12-31'], 'mou_end_date', 'The MOU end date cannot be before its start date.'],
    'a payday of 32' => [['payday_day' => '32'], 'payday_day', 'Enter the payday as a day of the month from 1 to 31.'],
    'a tenure over 12 months' => [['max_tenure_months' => '13'], 'max_tenure_months', 'Enter a maximum tenure of 1 to 12 months.'],
    'a cut-off of 0' => [['payroll_cutoff_days' => '0'], 'payroll_cutoff_days', 'Enter a payroll cut-off of 1 to 30 days.'],
    'one portal user' => [['max_portal_users' => '1'], 'max_portal_users', 'Enter a number of portal users from 2 to 10.'],
    'eleven portal users' => [['max_portal_users' => '11'], 'max_portal_users', 'Enter a number of portal users from 2 to 10.'],
    'no portal user limit' => [['max_portal_users' => ''], 'max_portal_users', 'Enter a number of portal users from 2 to 10.'],
]);

it('lets only admins manage employers and pricing', function (StaffRole $role): void {
    $employer = Employer::factory()->create();
    $employerUser = employerPortalUser($employer);
    $link = EmployerUser::query()->where('user_id', $employerUser->id)->sole();
    $this->actingAs(staffMember($role), 'staff');

    $this->get('/admin/employers')->assertForbidden();
    $this->post('/admin/employers', employerDetails())->assertForbidden();
    $this->put("/admin/employers/{$employer->id}", employerDetails())->assertForbidden();
    $this->post('/admin/pricing', pricingDetails())->assertForbidden();
    $this->post("/admin/employer-users/{$link->id}/reset-two-factor")->assertForbidden();

    expect(Employer::query()->count())->toBe(1)
        ->and($employerUser->refresh()->two_factor_confirmed_at)->not->toBeNull();
})->with([StaffRole::LoanOfficer, StaffRole::Accounts, StaffRole::Viewer]);

it('adds employer portal users with an emailed link, at most two active', function (): void {
    $employer = Employer::factory()->create();
    $this->actingAs(staffMember(), 'staff');

    foreach (['first@example.com' => '0970000950', 'second@example.com' => '0970000951'] as $email => $phone) {
        $this->post("/admin/employers/{$employer->id}/users", ['name' => 'Test HR', 'email' => $email, 'phone' => $phone])
            ->assertSessionHas('status', 'The employer user was added. We emailed them a link to set their password.');
    }

    $this->post("/admin/employers/{$employer->id}/users", ['name' => 'Test HR', 'email' => 'third@example.com', 'phone' => '0970000950'])
        ->assertSessionHasErrors(['phone' => 'Another Dynamik account already uses this mobile number. Leave it empty or use another number.']);
    $this->post("/admin/employers/{$employer->id}/users", ['name' => 'Test HR', 'email' => 'third@example.com'])
        ->assertSessionHasErrors(['users' => 'This employer already has as many active users as it allows. Turn one off first, or raise the limit in Edit employer.']);

    $user = User::query()->where('email', 'first@example.com')->sole();

    expect($user->type)->toBe(UserType::Employer)
        ->and($user->phone)->toBe('+260970000950')
        ->and(EmployerUser::query()->where('employer_id', $employer->id)->count())->toBe(2);

    Mail::assertSent(PortalPasswordLink::class, fn (PortalPasswordLink $mail): bool => $mail->hasTo('first@example.com')
        && $mail->invitation
        && str_contains($mail->url, '/employer/reset-password/'));
});

it('names any Dynamik account, not only staff, when an employer user\'s email is taken', function (): void {
    $employer = Employer::factory()->create();
    employerPortalUser($employer, attributes: ['email' => 'taken@example.com']);

    $this->actingAs(staffMember(), 'staff')
        ->post("/admin/employers/{$employer->id}/users", ['name' => 'Test HR', 'email' => 'taken@example.com'])
        ->assertSessionHasErrors(['email' => 'Another Dynamik account already uses this email address. Use another address.']);
});

it('turns an employer user off, ending their sessions, and on again within the limit', function (): void {
    $employer = Employer::factory()->create();
    $first = employerPortalUser($employer);
    employerPortalUser($employer);
    DB::table('sessions')->insert(['id' => str_repeat('a', 40), 'user_id' => $first->id, 'payload' => '', 'last_activity' => now()->getTimestamp()]);
    $link = EmployerUser::query()->where('user_id', $first->id)->sole();

    $this->actingAs(staffMember(), 'staff');
    $this->put("/admin/employer-users/{$link->id}", ['active' => false])->assertSessionHas('status');

    expect($first->refresh()->is_active)->toBeFalse()
        ->and(DB::table('sessions')->where('user_id', $first->id)->count())->toBe(0);

    employerPortalUser($employer);

    $this->put("/admin/employer-users/{$link->id}", ['active' => true])
        ->assertSessionHasErrors(['users' => 'This employer already has as many active users as it allows. Turn one off first, or raise the limit in Edit employer.']);
});

it('lets an admin raise the portal user limit, which adding and turning on users follow', function (): void {
    $employer = Employer::factory()->create(['mou_reference' => 'TEST-MOU-001']);
    employerPortalUser($employer);
    $off = employerPortalUser($employer, attributes: ['is_active' => false]);
    employerPortalUser($employer);
    $this->actingAs(staffMember(), 'staff');

    $this->post("/admin/employers/{$employer->id}/users", ['name' => 'Test Third', 'email' => 'third@example.com'])
        ->assertSessionHasErrors('users');

    $this->put("/admin/employers/{$employer->id}", employerDetails(['max_portal_users' => '3']))->assertSessionHasNoErrors();

    expect($employer->refresh()->max_portal_users)->toBe(3)
        ->and(Activity::query()->where('subject_type', $employer->getMorphClass())->where('event', 'updated')->latest('id')->first()?->getExtraProperty('attributes'))
        ->toMatchArray(['max_portal_users' => 3]);

    $this->post("/admin/employers/{$employer->id}/users", ['name' => 'Test Third', 'email' => 'third@example.com'])
        ->assertSessionHasNoErrors();

    $link = EmployerUser::query()->where('user_id', $off->id)->sole();
    $this->put("/admin/employer-users/{$link->id}", ['active' => true])
        ->assertSessionHasErrors(['users' => 'This employer already has as many active users as it allows. Turn one off first, or raise the limit in Edit employer.']);

    $this->get("/admin/employers/{$employer->id}/edit")
        ->assertInertia(fn (AssertableInertia $page) => $page->where('employer.maxPortalUsers', 3));
});

it('resets a lost authenticator app for an employer user, so they set up 2FA again at their next login', function (): void {
    $employer = Employer::factory()->create();
    $employerUser = employerPortalUser($employer);
    DB::table('sessions')->insert(['id' => str_repeat('b', 40), 'user_id' => $employerUser->id, 'payload' => '', 'last_activity' => now()->getTimestamp()]);
    $link = EmployerUser::query()->where('user_id', $employerUser->id)->sole();
    $admin = staffMember();

    $this->actingAs($admin, 'staff')
        ->post("/admin/employer-users/{$link->id}/reset-two-factor")
        ->assertSessionHas('status', 'Their 2FA was reset. They will set up their authenticator app again at their next login.');

    $employerUser->refresh();
    expect($employerUser->two_factor_secret)->toBeNull()
        ->and($employerUser->two_factor_recovery_codes)->toBeNull()
        ->and($employerUser->two_factor_confirmed_at)->toBeNull()
        ->and(DB::table('sessions')->where('user_id', $employerUser->id)->count())->toBe(0)
        ->and(Activity::query()->where('subject_type', $employerUser->getMorphClass())->where('subject_id', $employerUser->id)->where('event', 'updated')->latest('id')->first()?->causer_id)->toBe($admin->id);

    // A retry does no harm.
    $this->post("/admin/employer-users/{$link->id}/reset-two-factor")->assertSessionHasNoErrors();

    $this->get("/admin/employers/{$employer->id}")->assertInertia(fn (AssertableInertia $page) => $page->where('users.0.twoFactor', false));

    // Their next login goes to the authenticator setup, not straight in.
    Auth::forgetGuards();
    $this->post('/employer/login', ['email' => $employerUser->email, 'password' => STAFF_PASSWORD])->assertRedirect('/employer/two-factor/setup');
});

it('only finds employer users through the employer user reset', function (): void {
    $this->actingAs(staffMember(), 'staff')->post('/admin/employer-users/999999/reset-two-factor')->assertNotFound();
});

it('adds a pricing version that ends the one in force, as exact basis points', function (): void {
    $this->actingAs(staffMember(), 'staff')
        ->post('/admin/pricing', pricingDetails(['application_fee_percent' => '4.5', 'service_fee_percent' => '10.75', 'effective_from' => '2027-04-01']))
        ->assertSessionHas('status', 'The new pricing was saved.');

    $old = PricingPlan::query()->whereNull('employer_id')->orderBy('effective_from')->first();
    $new = PricingPlan::query()->whereNull('employer_id')->orderByDesc('effective_from')->first();

    expect($old?->effective_to?->toDateString())->toBe('2027-03-31')
        ->and($new?->application_fee_bps)->toBe(450)
        ->and($new?->service_fee_monthly_bps)->toBe(1075)
        ->and($new?->min_amount_ngwee)->toBe(50000)
        ->and(PricingPlans::inForce(null, CarbonImmutable::parse('2027-03-31'))->application_fee_bps)->toBe(500)
        ->and(PricingPlans::inForce(null, CarbonImmutable::parse('2027-04-01'))->application_fee_bps)->toBe(450);
});

it('distinguishes current, scheduled and past pricing on the Lusaka start date', function (): void {
    $staff = staffMember();
    $this->actingAs($staff, 'staff');
    $this->post('/admin/pricing', pricingDetails(['effective_from' => '2027-03-25']))->assertSessionHasNoErrors();

    $this->get('/admin/pricing')->assertInertia(fn (AssertableInertia $page) => $page
        ->where('versions.0.scheduled', true)
        ->where('versions.0.inForce', false)
        ->where('versions.1.inForce', true));

    $this->travelTo(CarbonImmutable::parse('2027-03-24 22:00:00', 'UTC'));
    // Months later the staff member has signed in again (SECURITY.md item 2, PHASES.md P1-R3).
    $this->flushSession();
    $this->actingAs($staff, 'staff');
    $this->get('/admin/pricing')->assertInertia(fn (AssertableInertia $page) => $page
        ->where('versions.0.scheduled', false)
        ->where('versions.0.inForce', true)
        ->where('versions.1.scheduled', false)
        ->where('versions.1.inForce', false));
});

it('shows the default rates for an employer until its own pricing starts', function (): void {
    $employer = Employer::factory()->create();
    $staff = staffMember();
    $this->actingAs($staff, 'staff');
    $this->post("/admin/employers/{$employer->id}/pricing", pricingDetails([
        'service_fee_percent' => '9',
        'effective_from' => '2027-03-25',
    ]))->assertSessionHasNoErrors();

    $this->get("/admin/employers/{$employer->id}")->assertInertia(fn (AssertableInertia $page) => $page
        ->where('defaultPricing.serviceFee', '11%')
        ->where('pricing.0.scheduled', true));

    $this->travelTo(CarbonImmutable::parse('2027-03-25 00:00:00', 'Africa/Lusaka'));
    // Months later the staff member has signed in again (SECURITY.md item 2, PHASES.md P1-R3).
    $this->flushSession();
    $this->actingAs($staff, 'staff');
    $this->get("/admin/employers/{$employer->id}")->assertInertia(fn (AssertableInertia $page) => $page
        ->where('defaultPricing', null)
        ->where('pricing.0.serviceFee', '9%')
        ->where('pricing.0.inForce', true));
});

it('never rewrites past pricing or clashes with a version already scheduled', function (): void {
    $this->actingAs(staffMember(), 'staff');

    $this->post('/admin/pricing', pricingDetails(['effective_from' => '2027-03-23']))
        ->assertSessionHasErrors(['effective_from' => 'Choose a start date from today on, after any pricing already scheduled.']);

    $this->post('/admin/pricing', pricingDetails(['effective_from' => '2027-05-01']))->assertSessionHasNoErrors();
    $this->post('/admin/pricing', pricingDetails(['effective_from' => '2027-04-15']))->assertSessionHasErrors('effective_from');

    expect(PricingPlan::query()->whereNull('employer_id')->count())->toBe(2);
});

it('checks pricing figures', function (array $details): void {
    $this->actingAs(staffMember(), 'staff')->post('/admin/pricing', pricingDetails($details))->assertSessionHasErrors(array_keys($details)[0]);
})->with([
    'over 100%' => [['interest_percent' => '101']],
    'three decimals' => [['service_fee_percent' => '11.005']],
    'a negative rate' => [['application_fee_percent' => '-5']],
    'an amount with letters' => [['min_amount' => 'K500']],
]);

it('uses an employer\'s own pricing, falling back to the default', function (): void {
    $employer = Employer::factory()->create();

    expect(PricingPlans::inForce($employer->id, CarbonImmutable::parse('2027-03-24'))->employer_id)->toBeNull();

    $this->actingAs(staffMember(), 'staff')
        ->post("/admin/employers/{$employer->id}/pricing", pricingDetails(['service_fee_percent' => '9']))
        ->assertSessionHas('status', 'The new pricing was saved.');

    $plan = PricingPlans::inForce($employer->id, CarbonImmutable::parse('2027-03-24'));

    expect($plan->employer_id)->toBe($employer->id)
        ->and($plan->terms()->monthlyChargeBps())->toBe(1300)
        ->and(PricingPlans::inForce(null, CarbonImmutable::parse('2027-03-24'))->service_fee_monthly_bps)->toBe(1100);
});
