<?php

declare(strict_types=1);

use App\Domain\Identity\Enums\StaffRole;
use App\Domain\Identity\Models\Borrower;
use App\Domain\Kyc\Enums\KycStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;

uses(RefreshDatabase::class);

// PHASES.md P1-09: admins read who changed what.

it('shows admins the changes with before and after values, but no NRC', function (): void {
    $this->withoutVite();
    $admin = staffMember();
    $borrower = Borrower::factory()->create(['nrc' => '000777/77/7']);
    $this->actingAs($admin, 'staff');
    $borrower->kyc_status = KycStatus::Approved;
    $borrower->save();

    $response = $this->get('/admin/activity')->assertOk();

    $response->assertInertia(fn (AssertableInertia $page) => $page
        ->component('admin/activity')
        ->where('activities.data.0.event', 'updated')
        ->where('activities.data.0.who', $admin->name)
        ->where('activities.data.0.old', ['kyc_status' => 'not_submitted'])
        ->where('activities.data.0.new', ['kyc_status' => 'approved']));

    expect($response->getContent())->not->toContain('000777');
});

it('keeps the activity log from everyone but admins', function (StaffRole $role): void {
    $this->actingAs(staffMember($role), 'staff')->get('/admin/activity')->assertForbidden();
})->with([StaffRole::LoanOfficer, StaffRole::Accounts, StaffRole::Viewer]);
