<?php

declare(strict_types=1);

use App\Domain\Identity\Models\Borrower;
use App\Domain\Identity\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Inertia\Testing\AssertableInertia;

// SECURITY.md item 2 and PHASES.md P1-R3: staff and employer users are signed out after 30
// minutes without a request to their portal, borrowers after 60. Fake data only.

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->withoutVite();
});

function idleBorrower(): User
{
    return User::factory()->has(Borrower::factory())->create(['name' => 'Test Borrower', 'phone' => '+260970000444']);
}

it('signs staff out after 30 idle minutes, and not before', function (int $idleMinutes, bool $stillSignedIn): void {
    staffLogIn(staffMember());
    $this->get('/admin')->assertOk();

    $this->travel($idleMinutes)->minutes();
    $response = $this->get('/admin');

    if ($stillSignedIn) {
        $response->assertOk();
        expect(Auth::guard('staff')->check())->toBeTrue();
    } else {
        $response->assertRedirect('/admin/login');
        expect(Auth::guard('staff')->check())->toBeFalse();
        $this->get('/admin')->assertRedirect('/admin/login');
    }
})->with([
    'after 29 minutes' => [29, true],
    'after 30 minutes' => [30, false],
    'after 31 minutes' => [31, false],
]);

it('signs employer users out after 30 idle minutes, and not before', function (int $idleMinutes, bool $stillSignedIn): void {
    $this->actingAs(employerPortalUser(), 'employer')->get('/employer')->assertOk();

    $this->travel($idleMinutes)->minutes();
    $response = $this->get('/employer');

    if ($stillSignedIn) {
        $response->assertOk();
    } else {
        $response->assertRedirect('/employer/login');
        expect(Auth::guard('employer')->check())->toBeFalse();
    }
})->with([
    'after 29 minutes' => [29, true],
    'after 31 minutes' => [31, false],
]);

it('signs borrowers out after 60 idle minutes, and not before', function (int $idleMinutes, bool $stillSignedIn): void {
    $this->actingAs(idleBorrower(), 'borrower')->get('/app')->assertOk();

    $this->travel($idleMinutes)->minutes();
    $response = $this->get('/app');

    if ($stillSignedIn) {
        $response->assertOk();
    } else {
        $response->assertRedirect('/app/login');
        expect(Auth::guard('borrower')->check())->toBeFalse();
    }
})->with([
    'after 59 minutes' => [59, true],
    'after 61 minutes' => [61, false],
]);

it('counts every request to the portal as activity', function (): void {
    staffLogIn(staffMember());

    foreach (range(1, 3) as $visit) {
        $this->travel(20)->minutes();
        $this->get('/admin')->assertOk();
    }

    expect(Auth::guard('staff')->check())->toBeTrue();
});

it('keeps each portal on its own clock and signs out only the idle one', function (): void {
    staffLogIn(staffMember());
    $this->get('/admin')->assertOk();
    $this->actingAs(idleBorrower(), 'borrower')->get('/app')->assertOk();

    // Borrower pages never keep a staff login alive.
    $this->travel(20)->minutes();
    $this->get('/app')->assertOk();
    $this->travel(11)->minutes();
    $this->get('/app')->assertOk();

    $this->get('/admin')->assertRedirect('/admin/login');
    expect(Auth::guard('staff')->check())->toBeFalse()
        ->and(Auth::guard('borrower')->check())->toBeTrue();
    $this->get('/app')->assertOk();
});

it('starts a fresh clock at every login', function (): void {
    $member = staffMember();
    staffLogIn($member);
    $this->travel(31)->minutes();
    $this->get('/admin')->assertRedirect('/admin/login');

    // The authenticator's clock does not travel with the test, so its code is still the one
    // just used. A real login half an hour later has a new code; clear the used one instead.
    $member->refresh()->forceFill(['two_factor_last_timestep' => null])->save();
    staffLogIn($member);
    $this->get('/admin')->assertOk();
});

it('gives signed-in portal pages their limit for the warning', function (): void {
    staffLogIn(staffMember());
    $this->get('/admin')->assertInertia(fn (AssertableInertia $page) => $page
        ->where('idle', ['portal' => 'staff', 'seconds' => 1800, 'warningSeconds' => 120]));

    $this->actingAs(employerPortalUser(), 'employer')->get('/employer')->assertInertia(fn (AssertableInertia $page) => $page
        ->where('idle', ['portal' => 'employer', 'seconds' => 1800, 'warningSeconds' => 120]));

    $this->actingAs(idleBorrower(), 'borrower')->get('/app')->assertInertia(fn (AssertableInertia $page) => $page
        ->where('idle', ['portal' => 'borrower', 'seconds' => 3600, 'warningSeconds' => 120]));
});

it('gives no limit to the public site or to signed-out visitors', function (): void {
    $this->get('/')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('idle', null));
    $this->get('/admin/login')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('idle', null));
    $this->get('/app/login')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('idle', null));

    // A borrower browsing the public site is not on a portal page.
    $this->actingAs(idleBorrower(), 'borrower')
        ->get('/')
        ->assertInertia(fn (AssertableInertia $page) => $page->where('idle', null));
});
