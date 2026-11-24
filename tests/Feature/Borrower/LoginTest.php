<?php

declare(strict_types=1);

use App\Domain\Identity\Actions\ResetBorrowerPassword;
use App\Domain\Identity\Models\Borrower;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Support\TrustedDevices;
use App\Domain\Notifications\Gateways\FakeSmsGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;

uses(RefreshDatabase::class);

const LOGIN_PHONE = '+260970000222';
const LOGIN_PASSWORD = 'a-long-test-password';

function loginBorrower(): User
{
    return User::factory()
        ->has(Borrower::factory())
        ->create(['phone' => LOGIN_PHONE, 'password' => Hash::make(LOGIN_PASSWORD)]);
}

function trustedDeviceCookie(User $user): string
{
    return app(TrustedDevices::class)->cookieFor($user)->getValue() ?? '';
}

beforeEach(function (): void {
    $this->withoutVite();
});

it('shows the login page', function (): void {
    $this->get('/app/login')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('borrower/login'));
});

it('logs in straight away on a remembered device', function (): void {
    $user = loginBorrower();

    $this->withCookie(TrustedDevices::COOKIE, trustedDeviceCookie($user))
        ->post('/app/login', ['phone' => '0970000222', 'password' => LOGIN_PASSWORD])
        ->assertRedirect('/app');

    $this->assertAuthenticatedAs($user, 'borrower');
    expect(app(FakeSmsGateway::class)->sent)->toBe([]);
});

it('asks for an SMS code on a new device, then remembers it', function (): void {
    $user = loginBorrower();

    $this->post('/app/login', ['phone' => '0970000222', 'password' => LOGIN_PASSWORD])
        ->assertRedirect('/app/login/verify');

    $this->assertGuest('borrower');

    $this->get('/app/login/verify')->assertInertia(fn (AssertableInertia $page) => $page
        ->component('borrower/verify-device')
        ->where('phone', '+260 970 000 222'));

    $code = app(FakeSmsGateway::class)->lastMessageTo(LOGIN_PHONE);

    $this->post('/app/login/verify', ['code' => $code])
        ->assertRedirect('/app')
        ->assertCookie(TrustedDevices::COOKIE);

    $this->assertAuthenticatedAs($user, 'borrower');
});

it('does not log in with a wrong SMS code', function (): void {
    loginBorrower();
    $this->post('/app/login', ['phone' => '0970000222', 'password' => LOGIN_PASSWORD]);
    $code = (string) app(FakeSmsGateway::class)->lastMessageTo(LOGIN_PHONE);

    $this->post('/app/login/verify', ['code' => $code === '000000' ? '111111' : '000000'])
        ->assertSessionHasErrors(['code' => 'This code is not right. Check the SMS and try again.']);

    $this->assertGuest('borrower');
});

it('gives the same message for a wrong password and an unknown number', function (string $phone, string $password): void {
    loginBorrower();

    $this->post('/app/login', ['phone' => $phone, 'password' => $password])
        ->assertSessionHasErrors(['phone' => 'The mobile number or password is not right. Check them and try again.']);

    $this->assertGuest('borrower');
})->with([
    'wrong password' => ['0970000222', 'not-the-password'],
    'unknown number' => ['0970000999', LOGIN_PASSWORD],
    'not a mobile number' => ['12345', LOGIN_PASSWORD],
]);

it('never lets a staff login through the borrower login', function (): void {
    User::factory()->staff()->create(['phone' => LOGIN_PHONE, 'password' => Hash::make(LOGIN_PASSWORD)]);

    $this->post('/app/login', ['phone' => '0970000222', 'password' => LOGIN_PASSWORD])
        ->assertSessionHasErrors(['phone' => 'The mobile number or password is not right. Check them and try again.']);

    $this->assertGuest('borrower');
});

// SECURITY.md item 2: 5 failed logins lock the account for 15 minutes and tell the holder.
it('locks the account for 15 minutes after 5 failed logins and tells the holder by SMS', function (): void {
    loginBorrower();

    foreach (range(1, 4) as $try) {
        $this->post('/app/login', ['phone' => '0970000222', 'password' => 'wrong-password1'])
            ->assertSessionHasErrors(['phone' => 'The mobile number or password is not right. Check them and try again.']);
    }

    expect(app(FakeSmsGateway::class)->sent)->toBe([]);

    $this->post('/app/login', ['phone' => '0970000222', 'password' => 'wrong-password1'])
        ->assertSessionHasErrors(['phone' => 'Too many failed logins. Try again in 15 minutes.']);

    expect(app(FakeSmsGateway::class)->sent)->toHaveCount(1)
        ->and(app(FakeSmsGateway::class)->lastMessageTo(LOGIN_PHONE))
        ->toBe('There were 5 failed attempts to log in to your Dynamik account, so logins are paused for 15 minutes. If this was not you, call us on +260 962 663 638.');

    // A minute later the route limit has reset, but the account stays locked, even for the right password.
    $this->travel(1)->minutes();

    $this->post('/app/login', ['phone' => '0970000222', 'password' => LOGIN_PASSWORD])
        ->assertSessionHasErrors(['phone' => 'Too many failed logins. Try again in 14 minutes.']);

    $this->assertGuest('borrower');
});

it('locks an unknown number the same way, without sending an SMS', function (): void {
    foreach (range(1, 4) as $try) {
        $this->post('/app/login', ['phone' => '0970000999', 'password' => 'wrong-password1'])
            ->assertSessionHasErrors(['phone' => 'The mobile number or password is not right. Check them and try again.']);
    }

    $this->post('/app/login', ['phone' => '0970000999', 'password' => 'wrong-password1'])
        ->assertSessionHasErrors(['phone' => 'Too many failed logins. Try again in 15 minutes.']);

    expect(app(FakeSmsGateway::class)->sent)->toBe([]);
});

it('lets the borrower log in again once the 15 minutes are over', function (): void {
    $user = loginBorrower();

    foreach (range(1, 5) as $try) {
        $this->post('/app/login', ['phone' => '0970000222', 'password' => 'wrong-password1']);
    }

    $this->travel(14)->minutes();

    $this->post('/app/login', ['phone' => '0970000222', 'password' => LOGIN_PASSWORD])
        ->assertSessionHasErrors(['phone' => 'Too many failed logins. Try again in 1 minute.']);

    $this->travel(1)->minutes();

    $this->withCookie(TrustedDevices::COOKIE, trustedDeviceCookie($user))
        ->post('/app/login', ['phone' => '0970000222', 'password' => LOGIN_PASSWORD])
        ->assertRedirect('/app');

    $this->assertAuthenticatedAs($user, 'borrower');
});

it('starts counting failed logins again after a successful login', function (): void {
    $user = loginBorrower();

    foreach (range(1, 4) as $try) {
        $this->post('/app/login', ['phone' => '0970000222', 'password' => 'wrong-password1']);
    }

    // Past the route limit of 5 a minute.
    $this->travel(1)->minutes();

    $this->withCookie(TrustedDevices::COOKIE, trustedDeviceCookie($user))
        ->post('/app/login', ['phone' => '0970000222', 'password' => LOGIN_PASSWORD])
        ->assertRedirect('/app');
    $this->post('/app/logout');

    foreach (range(1, 4) as $try) {
        $this->post('/app/login', ['phone' => '0970000222', 'password' => 'wrong-password1'])
            ->assertSessionHasErrors(['phone' => 'The mobile number or password is not right. Check them and try again.']);
    }
});

it('locks only the account that had the failed logins', function (): void {
    loginBorrower();
    $other = User::factory()->has(Borrower::factory())->create(['phone' => '+260970000223', 'password' => Hash::make(LOGIN_PASSWORD)]);

    foreach (range(1, 5) as $try) {
        $this->post('/app/login', ['phone' => '0970000222', 'password' => 'wrong-password1']);
    }

    $this->withCookie(TrustedDevices::COOKIE, trustedDeviceCookie($other))
        ->post('/app/login', ['phone' => '0970000223', 'password' => LOGIN_PASSWORD])
        ->assertRedirect('/app');

    $this->assertAuthenticatedAs($other, 'borrower');
});

// SECURITY.md item 7: 5 login requests a minute for each number and visitor, then a 429.
it('answers a sixth login request in one minute with the too many attempts page', function (): void {
    foreach (range(1, 5) as $try) {
        $this->post('/app/login', ['phone' => '0970000999', 'password' => 'wrong-password1'])->assertRedirect();
    }

    $this->post('/app/login', ['phone' => '0970000999', 'password' => 'wrong-password1'])
        ->assertStatus(429)
        ->assertHeader('Retry-After')
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('error')
            ->where('status', 429)
            ->where('retryAfterMinutes', 1));
});

// SECURITY.md item 11.
it('moves an older password hash to the current settings on login', function (): void {
    config(['hashing.argon.time' => 3]);
    $user = User::factory()->has(Borrower::factory())->create([
        'phone' => LOGIN_PHONE,
        'password' => Hash::driver('argon2id')->make(LOGIN_PASSWORD, ['time' => 2]),
    ]);

    expect($user->password)->toContain(',t=2,');

    $this->post('/app/login', ['phone' => '0970000222', 'password' => LOGIN_PASSWORD]);

    $hash = (string) $user->refresh()->password;

    expect($hash)->toStartWith('$argon2id$')
        ->and($hash)->toContain(',t=3,')
        ->and(Hash::check(LOGIN_PASSWORD, $hash))->toBeTrue();
});

// SECURITY.md item 2: a new session ID on login.
it('gives the borrower a new session ID on login', function (): void {
    $user = loginBorrower();
    $sessionId = Str::random(40);

    $this->withCookie(config('session.cookie'), $sessionId)
        ->withCookie(TrustedDevices::COOKIE, trustedDeviceCookie($user));

    // A failed login keeps the session ID, so the check below cannot pass by accident.
    $this->post('/app/login', ['phone' => '0970000222', 'password' => 'wrong-password1']);
    expect(session()->getId())->toBe($sessionId);

    $this->post('/app/login', ['phone' => '0970000222', 'password' => LOGIN_PASSWORD])->assertRedirect('/app');
    expect(session()->getId())->not->toBe($sessionId);
});

// SECURITY.md item 2: borrowers are logged out after 60 idle minutes.
it('logs the borrower out after 60 idle minutes', function (int $idleMinutes, bool $stillLoggedIn): void {
    $user = loginBorrower();

    $this->withCookie(TrustedDevices::COOKIE, trustedDeviceCookie($user))
        ->post('/app/login', ['phone' => '0970000222', 'password' => LOGIN_PASSWORD])
        ->assertRedirect('/app');

    // Come back like a browser would, with only the session cookie. The test forgets what
    // it holds in memory, so the stored session decides.
    $sessionId = session()->getId();
    session()->flush();
    Auth::forgetGuards();
    $this->travel($idleMinutes)->minutes();

    $response = $this->withCookie(config('session.cookie'), $sessionId)->get('/app');

    if ($stillLoggedIn) {
        $response->assertOk();
    } else {
        $response->assertRedirect('/app/login');
    }
})->with([
    'after 59 minutes' => [59, true],
    'after 61 minutes' => [61, false],
]);

it('forgets every remembered device when the password changes', function (): void {
    $user = loginBorrower();
    $cookie = trustedDeviceCookie($user);

    app(ResetBorrowerPassword::class)->handle($user, 'another-long-password1');

    $this->withCookie(TrustedDevices::COOKIE, $cookie)
        ->post('/app/login', ['phone' => '0970000222', 'password' => 'another-long-password1'])
        ->assertRedirect('/app/login/verify');
});

it('does not accept another borrower\'s remembered device', function (): void {
    $user = loginBorrower();
    $other = User::factory()->has(Borrower::factory())->create();

    $this->withCookie(TrustedDevices::COOKIE, trustedDeviceCookie($other))
        ->post('/app/login', ['phone' => '0970000222', 'password' => LOGIN_PASSWORD])
        ->assertRedirect('/app/login/verify');

    $this->assertGuest('borrower');
    expect($user->exists)->toBeTrue();
});

it('sends the borrower back to login when the code step has expired', function (): void {
    $this->get('/app/login/verify')->assertRedirect('/app/login');
});

it('logs out', function (): void {
    $user = loginBorrower();

    $this->actingAs($user, 'borrower')->post('/app/logout')->assertRedirect('/');

    $this->assertGuest('borrower');
});
