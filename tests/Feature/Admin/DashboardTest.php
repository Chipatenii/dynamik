<?php

declare(strict_types=1);

use App\Domain\Employers\Models\Employer;
use App\Domain\Identity\Enums\AccountStatus;
use App\Domain\Identity\Enums\StaffRole;
use App\Domain\Kyc\Enums\KycStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;

uses(RefreshDatabase::class);

// PHASES.md P1-08 and P1-09: the staff home shows each panel only to roles that can open
// the page behind it (CLAUDE.md section 6, rule 2).

beforeEach(function (): void {
    $this->withoutVite();
});

function dashboardData(): Employer
{
    $employer = Employer::factory()->create();
    employeeOf($employer, AccountStatus::PendingEmployer);
    $documentsIn = employeeOf($employer, AccountStatus::PendingLender);
    $documentsIn->kyc_status = KycStatus::Submitted;
    $documentsIn->save();
    // Confirmed by the employer, but their documents are not all in yet.
    employeeOf($employer, AccountStatus::PendingLender);
    employeeOf($employer, AccountStatus::Active);
    employeeOf($employer, AccountStatus::Suspended);

    return $employer;
}

it('shows an admin every panel with counts that match the lists behind them', function (): void {
    $employer = dashboardData();
    employerPortalUser($employer, twoFactor: false);
    // An active employer nobody can log in for, and an inactive one that does not count.
    Employer::factory()->create();
    Employer::factory()->inactive()->create();
    staffMember(StaffRole::LoanOfficer, twoFactor: false);

    $this->actingAs(staffMember(), 'staff')
        ->get('/admin')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('admin/home')
            ->where('accounts.kycWaiting', 1)
            ->where('accounts.byStatus', [
                'pending_employer' => 1,
                'pending_lender' => 2,
                'active' => 1,
                'rejected' => 0,
                'suspended' => 1, 'left' => 0,
            ])
            ->where('employers.active', 2)
            ->where('employers.withoutUsers', 1)
            ->where('employers.usersWithoutTwoFactor', 1)
            ->where('staffWithoutTwoFactor', 1)
            ->where('pricing.applicationFee', '5%')
            ->where('pricing.serviceFee', '11%')
            ->where('pricing.interest', '4%')
            ->where('pricing.minAmount', 'ZMW 500.00')
            ->has('activity', 5)
            // Only when, who, what and which record: never the values or the IP address.
            ->has('activity.0', fn (AssertableInertia $row) => $row->hasAll(['id', 'when', 'who', 'event', 'subject'])));
});

it('shows a loan officer only the borrower accounts', function (): void {
    dashboardData();

    $this->actingAs(staffMember(StaffRole::LoanOfficer), 'staff')
        ->get('/admin')
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('accounts.kycWaiting', 1)
            ->where('employers', null)
            ->where('staffWithoutTwoFactor', null)
            ->where('pricing', null)
            ->where('activity', null));
});

it('shows roles without Phase 1 permissions no figures at all', function (StaffRole $role): void {
    dashboardData();

    $this->actingAs(staffMember($role), 'staff')
        ->get('/admin')
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('accounts', null)
            ->where('employers', null)
            ->where('staffWithoutTwoFactor', null)
            ->where('pricing', null)
            ->where('activity', null));
})->with([StaffRole::Accounts, StaffRole::Viewer]);

// CLAUDE.md section 9: no N+1 queries. More records must not mean more queries.
it('loads the home page in the same number of queries however many records there are', function (): void {
    $admin = staffMember();
    // Logged in first, so every batch of records has a person in the activity log.
    $this->actingAs($admin, 'staff');
    dashboardData();

    $count = function () use ($admin): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($admin, 'staff')->get('/admin')->assertOk();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };

    // The first request also fills the permission cache, so measure from the second.
    $count();
    $before = $count();
    dashboardData();
    dashboardData();

    expect($count())->toBe($before);
});
