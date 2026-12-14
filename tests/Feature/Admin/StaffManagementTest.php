<?php

declare(strict_types=1);

use App\Domain\Identity\Enums\StaffRole;
use App\Domain\Identity\Enums\UserType;
use App\Domain\Identity\Mail\PortalPasswordLink;
use App\Domain\Identity\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

// PHASES.md P1-09, SECURITY.md items 2 and 5.

beforeEach(function (): void {
    $this->withoutVite();
    Mail::fake();
});

function addSession(User $user): void
{
    DB::table('sessions')->insert(['id' => Str::random(40), 'user_id' => $user->id, 'payload' => '', 'last_activity' => now()->getTimestamp()]);
}

it('lets an admin add a staff member, who gets a link to set their own password', function (): void {
    $admin = staffMember();

    $this->actingAs($admin, 'staff')
        ->post('/admin/staff', ['name' => 'Test Officer', 'email' => 'Officer@Example.com', 'role' => 'loan_officer'])
        ->assertRedirect('/admin/staff')
        ->assertSessionHas('status', 'The staff account was created. We emailed them a link to set their password.');

    $member = User::query()->where('email', 'officer@example.com')->sole();

    expect($member->type)->toBe(UserType::Staff)
        ->and($member->hasRole('loan_officer'))->toBeTrue()
        ->and($member->email_verified_at)->toBeNull()
        ->and($member->two_factor_confirmed_at)->toBeNull();

    Mail::assertSent(PortalPasswordLink::class, fn (PortalPasswordLink $mail): bool => $mail->hasTo('officer@example.com')
        && $mail->invitation
        && str_contains($mail->url, '/admin/reset-password/'));

    $logged = Activity::query()->where('subject_id', $member->id)->where('event', 'role_assigned')->sole();
    expect($logged->causer_id)->toBe($admin->id);
});

it('checks the details of a new staff member', function (array $details, string $field, string $message): void {
    staffMember(attributes: ['email' => 'taken@example.com']);

    $this->actingAs(staffMember(), 'staff')
        ->post('/admin/staff', array_merge(['name' => 'Test Officer', 'email' => 'new@example.com', 'role' => 'viewer'], $details))
        ->assertSessionHasErrors([$field => $message]);

    Mail::assertNothingSent();
})->with([
    'no name' => [['name' => ''], 'name', 'Enter the staff member\'s full name.'],
    'a used email' => [['email' => 'taken@example.com'], 'email', 'A staff account already uses this email address.'],
    'not an email' => [['email' => 'not-an-email'], 'email', 'Enter an email address in the format name@example.com.'],
    'an unknown role' => [['role' => 'owner'], 'role', 'Choose a role.'],
]);

it('records role changes in the activity log', function (): void {
    $admin = staffMember();
    $member = staffMember(StaffRole::Viewer);

    $this->actingAs($admin, 'staff')
        ->put("/admin/staff/{$member->id}", ['name' => $member->name, 'role' => 'accounts', 'active' => true])
        ->assertRedirect('/admin/staff');

    expect($member->refresh()->getRoleNames()->all())->toBe(['accounts']);

    $logged = Activity::query()->where('subject_id', $member->id)->where('event', 'role_changed')->sole();
    expect($logged->causer_id)->toBe($admin->id)
        ->and($logged->getExtraProperty('old'))->toBe(['role' => 'viewer'])
        ->and($logged->getExtraProperty('attributes'))->toBe(['role' => 'accounts']);
});

it('ends every session of a staff member who is disabled', function (): void {
    $member = staffMember(StaffRole::LoanOfficer);
    addSession($member);

    $this->actingAs(staffMember(), 'staff')
        ->put("/admin/staff/{$member->id}", ['name' => $member->name, 'role' => 'loan_officer', 'active' => false])
        ->assertRedirect('/admin/staff');

    expect($member->refresh()->is_active)->toBeFalse()
        ->and(DB::table('sessions')->where('user_id', $member->id)->count())->toBe(0);
});

it('stops an admin locking themselves out', function (array $change): void {
    $admin = staffMember();

    $this->actingAs($admin, 'staff')
        ->put("/admin/staff/{$admin->id}", array_merge(['name' => $admin->name, 'role' => 'admin', 'active' => true], $change))
        ->assertSessionHasErrors('active');

    expect($admin->refresh()->is_active)->toBeTrue()
        ->and($admin->hasRole('admin'))->toBeTrue();
})->with([
    'disabling themselves' => [['active' => false]],
    'changing their own role' => [['role' => 'viewer']],
]);

it('sends a new link and resets a lost authenticator app', function (): void {
    $member = staffMember(StaffRole::LoanOfficer);
    addSession($member);
    $admin = staffMember();

    $this->actingAs($admin, 'staff')->post("/admin/staff/{$member->id}/link")->assertSessionHas('status', 'We emailed a new link.');
    Mail::assertSent(PortalPasswordLink::class, fn (PortalPasswordLink $mail): bool => $mail->hasTo((string) $member->email) && ! $mail->invitation);

    $this->actingAs($admin, 'staff')->post("/admin/staff/{$member->id}/reset-two-factor")->assertSessionHasNoErrors();

    $member->refresh();
    expect($member->two_factor_secret)->toBeNull()
        ->and($member->two_factor_confirmed_at)->toBeNull()
        ->and(DB::table('sessions')->where('user_id', $member->id)->count())->toBe(0);

    $this->actingAs($admin, 'staff')->post("/admin/staff/{$admin->id}/reset-two-factor")->assertSessionHasErrors('twoFactor');
});

it('lets only admins manage staff', function (StaffRole $role): void {
    $member = staffMember(StaffRole::Viewer);

    $this->actingAs(staffMember($role), 'staff');

    $this->post('/admin/staff', ['name' => 'Test', 'email' => 'test@example.com', 'role' => 'admin'])->assertForbidden();
    $this->put("/admin/staff/{$member->id}", ['name' => 'Test', 'role' => 'admin', 'active' => true])->assertForbidden();
    $this->post("/admin/staff/{$member->id}/reset-two-factor")->assertForbidden();

    expect(User::query()->where('email', 'test@example.com')->exists())->toBeFalse()
        ->and($member->refresh()->hasRole('viewer'))->toBeTrue();
})->with([StaffRole::LoanOfficer, StaffRole::Accounts, StaffRole::Viewer]);

it('keeps the admin menu on the staff list, which uses its own prop name', function (): void {
    $admin = staffMember();
    staffMember(StaffRole::Viewer);

    // "staff" is the shared prop with the logged-in member's name and permissions for the menu.
    $this->actingAs($admin, 'staff')->get('/admin/staff')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('admin/staff/index')
            ->where('staff.name', $admin->name)
            ->where('staff.permissions', fn ($permissions): bool => collect($permissions)->contains('manage staff'))
            ->has('members', 2));
});
