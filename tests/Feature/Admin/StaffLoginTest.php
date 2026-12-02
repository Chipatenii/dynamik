<?php

declare(strict_types=1);

use App\Domain\Identity\Enums\StaffRole;
use App\Domain\Identity\Mail\PortalAccountLocked;
use App\Domain\Identity\Models\Borrower;
use App\Domain\Identity\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;

uses(RefreshDatabase::class);

// PHASES.md P1-08, SECURITY.md items 2, 5 and 13.

beforeEach(function (): void {
    $this->withoutVite();
    Mail::fake();
});

it('shows the staff login page and keeps it out of search engines', function (): void {
    $this->get('/admin/login')
        ->assertOk()
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
        ->assertInertia(fn (AssertableInertia $page) => $page->component('portal/login'));
});

it('logs staff in only after the password and an authenticator code', function (): void {
    $user = staffMember();

    $this->post('/admin/login', ['email' => $user->email, 'password' => STAFF_PASSWORD])->assertRedirect('/admin/two-factor');
    $this->assertGuest('staff');

    $this->get('/admin/two-factor')->assertInertia(fn (AssertableInertia $page) => $page->component('portal/two-factor-challenge'));
    $this->post('/admin/two-factor', ['code' => currentTwoFactorCode((string) $user->two_factor_secret)])->assertRedirect('/admin');

    $this->assertAuthenticatedAs($user, 'staff');
    $this->get('/admin')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('admin/home'));
});

it('accepts each code only once', function (): void {
    $user = staffMember();
    $code = currentTwoFactorCode((string) $user->two_factor_secret);

    $this->post('/admin/login', ['email' => $user->email, 'password' => STAFF_PASSWORD]);
    $this->post('/admin/two-factor', ['code' => $code])->assertRedirect('/admin');
    $this->post('/admin/logout');

    $this->post('/admin/login', ['email' => $user->email, 'password' => STAFF_PASSWORD]);
    $this->post('/admin/two-factor', ['code' => $code])
        ->assertSessionHasErrors(['code' => 'This code is not right. Check your authenticator app and try again.']);

    $this->assertGuest('staff');
});

it('accepts each recovery code once', function (): void {
    $user = staffMember();

    $this->post('/admin/login', ['email' => $user->email, 'password' => STAFF_PASSWORD]);
    $this->post('/admin/two-factor', ['code' => STAFF_RECOVERY_CODES[0], 'recovery' => true])->assertRedirect('/admin');
    $this->post('/admin/logout');

    expect($user->refresh()->two_factor_recovery_codes)->toHaveCount(1);

    $this->post('/admin/login', ['email' => $user->email, 'password' => STAFF_PASSWORD]);
    $this->post('/admin/two-factor', ['code' => STAFF_RECOVERY_CODES[0], 'recovery' => true])->assertSessionHasErrors('code');
    $this->assertGuest('staff');
});

it('sets up the authenticator app at the first login and shows recovery codes once', function (): void {
    $user = staffMember(twoFactor: false);

    $this->post('/admin/login', ['email' => $user->email, 'password' => STAFF_PASSWORD])->assertRedirect('/admin/two-factor/setup');

    $secret = '';
    $this->get('/admin/two-factor/setup')->assertInertia(function (AssertableInertia $page) use (&$secret): void {
        $page->component('portal/two-factor-setup')
            ->where('qrCode', fn (string $qr): bool => str_starts_with($qr, 'data:image/svg+xml;base64,'));
        $secret = $page->toArray()['props']['secret'];
    });

    // Nothing is saved until a code proves the app works.
    expect($user->refresh()->two_factor_secret)->toBeNull();

    $this->post('/admin/two-factor/setup', ['code' => '000000'])->assertSessionHasErrors('code');
    $this->post('/admin/two-factor/setup', ['code' => currentTwoFactorCode($secret)])->assertRedirect('/admin/two-factor/recovery-codes');

    $codes = [];
    $this->get('/admin/two-factor/recovery-codes')->assertInertia(function (AssertableInertia $page) use (&$codes): void {
        $page->component('portal/recovery-codes')->has('codes', 8);
        $codes = $page->toArray()['props']['codes'];
    });

    // SECURITY.md item 11: the secret is encrypted and the codes are kept only as hashes.
    $row = DB::table('users')->where('id', $user->id)->first();
    expect($row->two_factor_secret)->not->toContain($secret)
        ->and($row->two_factor_recovery_codes)->not->toContain($codes[0])
        ->and(decrypt($row->two_factor_recovery_codes, false))->not->toContain($codes[0])
        ->and($user->refresh()->two_factor_confirmed_at)->not->toBeNull();

    $this->assertAuthenticatedAs($user, 'staff');

    // Shown once only.
    $this->get('/admin/two-factor/recovery-codes')->assertRedirect('/admin');
});

it('locks the account for 15 minutes after 5 wrong passwords and emails the holder', function (): void {
    $user = staffMember();

    foreach (range(1, 4) as $try) {
        $this->post('/admin/login', ['email' => $user->email, 'password' => 'wrong-password1'])
            ->assertSessionHasErrors(['email' => 'The email address or password is not right. Check them and try again.']);
    }

    Mail::assertNothingSent();

    $this->post('/admin/login', ['email' => $user->email, 'password' => 'wrong-password1'])
        ->assertSessionHasErrors(['email' => 'Too many failed logins. Try again in 15 minutes.']);

    Mail::assertSent(PortalAccountLocked::class, fn (PortalAccountLocked $mail): bool => $mail->hasTo($user->email) && $mail->minutes === 15);

    $this->travel(1)->minutes();
    $this->post('/admin/login', ['email' => $user->email, 'password' => STAFF_PASSWORD])
        ->assertSessionHasErrors(['email' => 'Too many failed logins. Try again in 14 minutes.']);
});

it('locks an unknown address the same way, without an email', function (): void {
    foreach (range(1, 5) as $try) {
        $this->post('/admin/login', ['email' => 'nobody@example.com', 'password' => 'wrong-password1']);
    }

    $this->post('/admin/login', ['email' => 'nobody@example.com', 'password' => 'wrong-password1'])->assertStatus(429);
    $this->travel(1)->minutes();
    $this->post('/admin/login', ['email' => 'nobody@example.com', 'password' => 'wrong-password1'])
        ->assertSessionHasErrors(['email' => 'Too many failed logins. Try again in 14 minutes.']);

    Mail::assertNothingSent();
});

it('counts wrong codes towards the lockout', function (): void {
    $user = staffMember();
    $this->post('/admin/login', ['email' => $user->email, 'password' => STAFF_PASSWORD]);

    foreach (range(1, 4) as $try) {
        $this->post('/admin/two-factor', ['code' => '000000'])->assertSessionHasErrors('code');
    }

    $this->travel(1)->minutes();
    $this->post('/admin/two-factor', ['code' => '000000'])
        ->assertRedirect('/admin/login')
        ->assertSessionHasErrors(['email' => 'Too many failed logins. Try again in 15 minutes.']);

    $this->get('/admin/two-factor')->assertRedirect('/admin/login');
    $this->assertGuest('staff');
});

it('asks for the password again when the code step takes over 10 minutes', function (): void {
    $user = staffMember();
    $this->post('/admin/login', ['email' => $user->email, 'password' => STAFF_PASSWORD]);

    $this->travel(11)->minutes();

    $this->post('/admin/two-factor', ['code' => currentTwoFactorCode((string) $user->two_factor_secret)])->assertRedirect('/admin/login');
    $this->assertGuest('staff');
});

it('never lets a borrower log in to the staff portal', function (): void {
    $borrower = User::factory()->has(Borrower::factory())->create(['email' => 'borrower@example.com', 'password' => Hash::make(STAFF_PASSWORD)]);

    $this->post('/admin/login', ['email' => 'borrower@example.com', 'password' => STAFF_PASSWORD])
        ->assertSessionHasErrors(['email' => 'The email address or password is not right. Check them and try again.']);

    $this->actingAs($borrower, 'borrower')->get('/admin')->assertRedirect('/admin/login');
    $this->assertGuest('staff');
});

it('refuses a disabled account at login and logs it out on its next request', function (): void {
    $user = staffMember(attributes: ['is_active' => false]);

    $this->post('/admin/login', ['email' => $user->email, 'password' => STAFF_PASSWORD])
        ->assertSessionHasErrors(['email' => 'The email address or password is not right. Check them and try again.']);

    $active = staffMember();
    staffLogIn($active);

    $active->is_active = false;
    $active->save();
    Auth::forgetGuards();

    $this->get('/admin')->assertRedirect('/admin/login')->assertSessionHas('status', 'Your account is disabled. Ask an admin for help.');
    $this->assertGuest('staff');
});

it('logs out staff whose 2FA was reset', function (): void {
    $user = staffMember(StaffRole::LoanOfficer);

    $this->actingAs($user, 'staff')->get('/admin')->assertOk();

    $user->two_factor_confirmed_at = null;
    $user->two_factor_secret = null;
    $user->save();
    Auth::forgetGuards();

    $this->actingAs($user->refresh(), 'staff')->get('/admin')->assertRedirect('/admin/login');
});

it('gives staff a new session ID on login', function (): void {
    $user = staffMember();
    $sessionId = Str::random(40);
    $this->withCookie(config('session.cookie'), $sessionId);

    $this->post('/admin/login', ['email' => $user->email, 'password' => STAFF_PASSWORD]);
    expect(session()->getId())->toBe($sessionId);

    $this->post('/admin/two-factor', ['code' => currentTwoFactorCode((string) $user->two_factor_secret)])->assertRedirect('/admin');
    expect(session()->getId())->not->toBe($sessionId);
});

it('logs staff out', function (): void {
    staffLogIn(staffMember());

    $this->post('/admin/logout')->assertRedirect('/admin/login');
    $this->assertGuest('staff');
});
