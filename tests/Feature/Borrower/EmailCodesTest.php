<?php

declare(strict_types=1);

use App\Domain\Applications\Enums\AdvanceStatus;
use App\Domain\Decisioning\Actions\RunAdvanceRules;
use App\Domain\Identity\Actions\RequestOtp;
use App\Domain\Identity\Enums\OtpPurpose;
use App\Domain\Identity\Mail\OtpCodeMail;
use App\Domain\Identity\Models\Borrower;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Otp\OtpChallengeStore;
use App\Domain\Identity\Otp\OtpEmail;
use App\Domain\Identity\Support\EmailCodes;
use App\Domain\Identity\Support\TrustedDevices;
use App\Domain\Notifications\Enums\NotificationChannel;
use App\Domain\Notifications\Enums\NotificationStatus;
use App\Domain\Notifications\Gateways\FakeSmsGateway;
use App\Domain\Notifications\Jobs\SendEmail;
use App\Domain\Notifications\Jobs\SendSms;
use App\Domain\Notifications\Models\NotificationLog;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia;

uses(RefreshDatabase::class);

// Borrower email and email codes, and login by phone or email (PHASES.md P1-R5).

const MAIL_PHONE = '+260970000555';
const MAIL_ADDRESS = 'test.borrower@example.com';
const MAIL_PASSWORD = 'a-long-test-password1';

function borrowerWithEmail(array $state = []): User
{
    return User::factory()->has(Borrower::factory())->create([
        'phone' => MAIL_PHONE,
        'email' => MAIL_ADDRESS,
        'email_verified_at' => now(),
        'password' => Hash::make(MAIL_PASSWORD),
        ...$state,
    ]);
}

function emailSignUp(array $overrides = []): array
{
    return [
        'name' => 'Test Borrower',
        'nrc' => '000555/00/0',
        'phone' => MAIL_PHONE,
        'email' => MAIL_ADDRESS,
        'employer_id' => (string) signUpEmployerId(),
        'employee_number' => 'EMP-0555',
        'password' => MAIL_PASSWORD,
        'password_confirmation' => MAIL_PASSWORD,
        ...$overrides,
    ];
}

function smsCode(): string
{
    return (string) app(FakeSmsGateway::class)->lastMessageTo(MAIL_PHONE);
}

function emailedCode(string $address = MAIL_ADDRESS): string
{
    $mail = Mail::sent(OtpCodeMail::class, fn (OtpCodeMail $mail): bool => $mail->hasTo($address))->last();

    return $mail instanceof OtpCodeMail ? $mail->code : throw new LogicException("No code was emailed to {$address}.");
}

function otherCode(string $code): string
{
    return $code === '000000' ? '111111' : '000000';
}

beforeEach(function (): void {
    $this->withoutVite();
    config(['identity.email_codes' => true]);
    Mail::fake();
});

it('creates the account only after the phone and the email are each confirmed with their own code', function (): void {
    $this->post('/app/register', emailSignUp(['email' => ' Test.Borrower@Example.com ']))->assertRedirect('/app/register/verify');
    Mail::assertNothingSent();

    $this->post('/app/register/verify', ['code' => smsCode()])->assertRedirect('/app/register/email')->assertSessionHasNoErrors();
    expect(User::query()->where('phone', MAIL_PHONE)->exists())->toBeFalse()
        ->and(app(FakeSmsGateway::class)->sent)->toHaveCount(1);

    // The phone step is done and cannot be used again.
    $this->get('/app/register/verify')->assertRedirect('/app/register/email');
    $this->get('/app/register/email')->assertInertia(fn (AssertableInertia $page) => $page
        ->component('borrower/verify-email')->where('email', MAIL_ADDRESS)->where('signingUp', true)->where('localCode', null));

    $this->post('/app/register/email', ['code' => otherCode(emailedCode())])->assertSessionHasErrors('code');
    $this->post('/app/register/email', ['code' => emailedCode()])->assertRedirect('/app/documents')->assertCookie(TrustedDevices::COOKIE);

    $user = User::query()->where('phone', MAIL_PHONE)->sole();
    expect($user->email)->toBe(MAIL_ADDRESS)
        ->and($user->email_verified_at)->not->toBeNull()
        ->and($user->phone_verified_at)->not->toBeNull();
});

it('does not open the email step before the phone is confirmed', function (): void {
    $this->post('/app/register', emailSignUp());

    $this->get('/app/register/email')->assertRedirect('/app/register');
    $this->post('/app/register/email', ['code' => '123456'])->assertRedirect('/app/register');
    Mail::assertNothingSent();
});

it('keeps the sign-up going when the email code has to wait', function (): void {
    $this->post('/app/register', emailSignUp());

    foreach (range(1, 2) as $resend) {
        $this->travel(61)->seconds();
        $this->post('/app/register/resend')->assertSessionHasNoErrors();
    }

    // Three codes already went to this number, and SMS and email count together.
    $this->post('/app/register/verify', ['code' => smsCode()])->assertRedirect('/app/register/email')->assertSessionHasErrors('code');
    Mail::assertNothingSent();
    $this->get('/app/register/email')->assertOk();
    $this->post('/app/register/verify', ['code' => '123456'])->assertRedirect('/app/register/email');

    $this->travel(15)->minutes();
    $this->post('/app/register/resend')->assertSessionHasNoErrors();
    $this->post('/app/register/email', ['code' => emailedCode()])->assertRedirect('/app/documents');
});

it('needs a usable email address nobody else has', function (string $email, string $message): void {
    User::factory()->staff()->create(['email' => 'taken@example.com']);

    $this->post('/app/register', emailSignUp(['email' => $email]))->assertSessionHasErrors(['email' => $message]);
    expect(app(FakeSmsGateway::class)->sent)->toBe([]);
})->with([
    'none' => ['', 'Enter your email address.'],
    'not an address' => ['not-an-address', 'Enter an email address in the format name@example.com.'],
    'two addresses' => ['one@example.com,two@example.com', 'Enter an email address in the format name@example.com.'],
    'used in another portal' => ['Taken@Example.com', 'This email address is already registered. Use a different one, or log in with your account.'],
]);

it('refuses the sign-up when the address was taken while its code was on the way', function (): void {
    $this->post('/app/register', emailSignUp());
    $this->post('/app/register/verify', ['code' => smsCode()]);
    User::factory()->staff()->create(['email' => MAIL_ADDRESS]);

    $this->post('/app/register/email', ['code' => emailedCode()])->assertRedirect('/app/register')->assertSessionHasErrors('phone');
    expect(Borrower::query()->count())->toBe(0);
});

it('logs in with the phone number or the confirmed email address', function (string $typed): void {
    $user = borrowerWithEmail();

    $this->withCookie(TrustedDevices::COOKIE, (string) app(TrustedDevices::class)->cookieFor($user)->getValue())
        ->post('/app/login', ['phone' => $typed, 'password' => MAIL_PASSWORD])
        ->assertRedirect('/app');

    $this->assertAuthenticatedAs($user, 'borrower');
})->with(['0970000555', MAIL_ADDRESS, ' Test.Borrower@EXAMPLE.com ']);

it('sends one new-device code to both places and accepts either copy once', function (string $copy): void {
    $user = borrowerWithEmail();
    $this->post('/app/login', ['phone' => MAIL_ADDRESS, 'password' => MAIL_PASSWORD])->assertRedirect('/app/login/verify');

    expect(smsCode())->toMatch('/^\d{6}$/')->toBe(emailedCode());
    $this->get('/app/login/verify')->assertInertia(fn (AssertableInertia $page) => $page->where('emailed', true)->missing('email'));

    $code = $copy === 'sms' ? smsCode() : emailedCode();
    $this->post('/app/login/verify', ['code' => $code])->assertRedirect('/app');
    $this->assertAuthenticatedAs($user, 'borrower');
})->with(['sms', 'email']);

it('never logs in with an address that is not confirmed', function (): void {
    borrowerWithEmail(['email_verified_at' => null]);

    $this->post('/app/login', ['phone' => MAIL_ADDRESS, 'password' => MAIL_PASSWORD])
        ->assertSessionHasErrors(['phone' => 'These login details are not right. Check them and try again.']);
    $this->assertGuest('borrower');
});

it('never lets staff or employer addresses through the borrower login', function (): void {
    User::factory()->staff()->create(['email' => MAIL_ADDRESS, 'password' => Hash::make(MAIL_PASSWORD)]);

    $this->post('/app/login', ['phone' => MAIL_ADDRESS, 'password' => MAIL_PASSWORD])->assertSessionHasErrors('phone');
    $this->assertGuest('borrower');
});

it('counts failed logins by phone and by email together', function (): void {
    borrowerWithEmail();

    foreach (['0970000555', MAIL_ADDRESS, '0970000555', MAIL_ADDRESS] as $typed) {
        $this->post('/app/login', ['phone' => $typed, 'password' => 'wrong-password1'])
            ->assertSessionHasErrors(['phone' => 'These login details are not right. Check them and try again.']);
    }

    $this->post('/app/login', ['phone' => MAIL_ADDRESS, 'password' => 'wrong-password1'])
        ->assertSessionHasErrors(['phone' => 'Too many failed logins. Try again in 15 minutes.']);

    // Locked for the number too, even with the right password.
    $this->post('/app/login', ['phone' => '0970000555', 'password' => MAIL_PASSWORD])
        ->assertSessionHasErrors(['phone' => 'Too many failed logins. Try again in 15 minutes.']);
    $this->assertGuest('borrower');
});

it('locks an unknown address the same way as a known one', function (): void {
    foreach (range(1, 4) as $try) {
        $this->post('/app/login', ['phone' => 'nobody@example.com', 'password' => 'wrong-password1'])
            ->assertSessionHasErrors(['phone' => 'These login details are not right. Check them and try again.']);
    }

    $this->post('/app/login', ['phone' => 'NOBODY@example.com', 'password' => 'wrong-password1'])
        ->assertSessionHasErrors(['phone' => 'Too many failed logins. Try again in 15 minutes.']);
});

it('resets the password by email address with either copy of the code', function (): void {
    $user = borrowerWithEmail();
    $this->post('/app/forgot-password', ['phone' => MAIL_ADDRESS])->assertRedirect('/app/reset-password');
    expect(emailedCode())->toBe(smsCode());

    // Only what the visitor typed is shown, never the account's number.
    $page = $this->get('/app/reset-password')->assertInertia(fn (AssertableInertia $page) => $page->where('loginName', MAIL_ADDRESS)->missing('phone'));
    expect($page->getContent())->not->toContain('970 000 555');

    $this->post('/app/reset-password', ['code' => emailedCode(), 'password' => 'the-new-password1', 'password_confirmation' => 'the-new-password1'])
        ->assertRedirect('/app/login');
    expect(Hash::check('the-new-password1', $user->refresh()->password))->toBeTrue();
});

it('gives the same reset pages and limits for an address with and without an account', function (string $address): void {
    borrowerWithEmail();
    borrowerWithEmail(['phone' => '+260970000556', 'email' => 'unconfirmed@example.com', 'email_verified_at' => null]);

    $this->post('/app/forgot-password', ['phone' => $address])->assertRedirect('/app/reset-password')->assertSessionHasNoErrors();
    $this->get('/app/reset-password')->assertInertia(fn (AssertableInertia $page) => $page->where('loginName', $address)->where('localCode', null));
    $this->post('/app/reset-password/resend')->assertSessionHasErrors('code');
    $this->post('/app/reset-password/resend');
    $this->post('/app/reset-password/resend')->assertStatus(429);

    Mail::assertSentCount($address === MAIL_ADDRESS ? 1 : 0);
})->with([MAIL_ADDRESS, 'nobody@example.com', 'unconfirmed@example.com']);

it('asks for a phone number or an email address on the reset page', function (): void {
    $this->post('/app/forgot-password', ['phone' => 'abc'])
        ->assertSessionHasErrors(['phone' => 'Enter a Zambian mobile number that starts with 07 or 09, or an email address.']);
});

it('sends the offer code to both places', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-10 09:00', 'Africa/Lusaka'));
    $borrower = readyBorrower();
    $advance = app(RunAdvanceRules::class)->handle(advanceInAutoCheck($borrower));
    $user = $borrower->user;
    $user->forceFill(['email' => MAIL_ADDRESS, 'email_verified_at' => now()])->save();
    Mail::fake();

    $this->actingAs($user, 'borrower')->post("/app/advances/{$advance->id}/offer/code")
        ->assertSessionHas('status', 'We sent a 6-digit code to your mobile number and email address.');
    expect(app(FakeSmsGateway::class)->lastMessageTo((string) $user->phone))->toBe(emailedCode());

    $this->post("/app/advances/{$advance->id}/offer/accept", ['code' => emailedCode()])->assertSessionHasNoErrors();
    expect($advance->refresh()->status)->toBe(AdvanceStatus::Accepted);
});

it('asks an older account to add and confirm an address before anything else', function (): void {
    $user = borrowerWithEmail(['email' => null, 'email_verified_at' => null]);
    $this->actingAs($user, 'borrower');

    foreach (['/app', '/app/documents', '/app/payout-account'] as $page) {
        $this->get($page)->assertRedirect('/app/email');
    }

    $this->get('/app/email')->assertInertia(fn (AssertableInertia $page) => $page->component('borrower/add-email'));
    $this->get('/app/email/verify')->assertRedirect('/app/email');
    $this->post('/app/email', ['email' => 'Test.Borrower@example.com'])->assertRedirect('/app/email/verify');

    // Nothing is saved, and nobody else is blocked from the address, until the code is right.
    expect($user->refresh()->email)->toBeNull();
    $this->post('/app/email/verify', ['code' => otherCode(emailedCode())])->assertSessionHasErrors('code');
    $this->get('/app')->assertRedirect('/app/email');

    $this->post('/app/email/verify', ['code' => emailedCode()])->assertRedirect('/app');
    expect($user->refresh()->email)->toBe(MAIL_ADDRESS)->and($user->email_verified_at)->not->toBeNull();
    $this->get('/app')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('account.email', MAIL_ADDRESS));
});

it('refuses an address another account confirmed while its code was on the way', function (): void {
    $user = borrowerWithEmail(['email' => null, 'email_verified_at' => null]);
    $this->actingAs($user, 'borrower')->post('/app/email', ['email' => MAIL_ADDRESS]);
    User::factory()->staff()->create(['email' => MAIL_ADDRESS]);

    $this->post('/app/email/verify', ['code' => emailedCode()])->assertRedirect('/app/email')->assertSessionHasErrors('email');
    expect($user->refresh()->email)->toBeNull();
});

it('does not let a confirmed address be replaced', function (): void {
    $user = borrowerWithEmail();
    $this->actingAs($user, 'borrower');

    $this->get('/app/email')->assertRedirect('/app');
    $this->post('/app/email', ['email' => 'other@example.com'])->assertRedirect('/app');
    Mail::assertNothingSent();
    expect($user->refresh()->email)->toBe(MAIL_ADDRESS);
});

it('keeps guests out of the add email pages, and lets a borrower log out from them', function (): void {
    $this->get('/app/email')->assertRedirect('/app/login');
    $this->post('/app/email', ['email' => MAIL_ADDRESS])->assertRedirect('/app/login');

    $this->actingAs(borrowerWithEmail(['email' => null, 'email_verified_at' => null]), 'borrower')->post('/app/logout')->assertRedirect('/');
    $this->assertGuest('borrower');
});

it('queues both copies on the high queue without the code, number or address', function (): void {
    Queue::fake();
    $user = borrowerWithEmail();
    $challenge = app(RequestOtp::class)->handle(OtpPurpose::NewDevice, MAIL_PHONE, $user->id, '127.0.0.1');

    foreach ([SendSms::class, SendEmail::class] as $job) {
        Queue::assertPushedOn('high', $job, function (object $job) use ($challenge): bool {
            $payload = serialize($job);

            return str_contains($payload, $challenge->id)
                && ! str_contains($payload, '970000555')
                && ! str_contains($payload, MAIL_ADDRESS)
                && preg_match('/\b\d{6}\b/', $payload) !== 1;
        });
    }
});

it('sends an email that holds the code and nothing personal', function (): void {
    $html = (new OtpCodeMail('123456'))->render();

    expect($html)->toContain('123456')->not->toContain('http')
        ->and((new OtpCodeMail('123456'))->envelope()->subject)->toBe('Your Dynamik code');
});

it('records the email without its code and never sends it twice', function (): void {
    $challenge = app(OtpChallengeStore::class)->create(OtpPurpose::NewDevice, MAIL_PHONE, null, true, MAIL_ADDRESS);
    $job = new SendEmail(new OtpEmail($challenge->id));
    $job->handle();
    $job->handle();

    Mail::assertSentCount(1);
    $log = NotificationLog::query()->sole();
    expect($log->channel)->toBe(NotificationChannel::Email)
        ->and($log->status)->toBe(NotificationStatus::Sent)
        ->and($log->template)->toBe('otp_new_device')
        ->and(json_encode($log->getAttributes()))->not->toContain(emailedCode());
});

it('records a failed email, lets the queue retry it, and still sends the SMS copy', function (): void {
    $challenge = app(OtpChallengeStore::class)->create(OtpPurpose::NewDevice, MAIL_PHONE, null, true, MAIL_ADDRESS);
    Mail::shouldReceive('to')->once()->andThrow(new RuntimeException('The mail server is down.'));

    expect(fn () => (new SendEmail(new OtpEmail($challenge->id)))->handle())->toThrow(RuntimeException::class)
        ->and(NotificationLog::query()->sole()->status)->toBe(NotificationStatus::Failed)
        ->and(app(OtpChallengeStore::class)->wasSent($challenge->id, NotificationChannel::Email))->toBeFalse()
        ->and(app(OtpChallengeStore::class)->wasSent($challenge->id, NotificationChannel::Sms))->toBeFalse();
});

it('does not send the slower copy once the code was used', function (): void {
    $store = app(OtpChallengeStore::class);
    $challenge = $store->create(OtpPurpose::NewDevice, MAIL_PHONE, null, true, MAIL_ADDRESS);
    $store->forget($challenge->id);

    (new SendEmail(new OtpEmail($challenge->id)))->handle();
    $store->markSent($challenge->id, NotificationChannel::Email);

    Mail::assertNothingSent();
    expect($store->find($challenge->id))->toBeNull();
});

it('counts a code sent to both places as one code', function (): void {
    $user = borrowerWithEmail();

    foreach (range(1, 3) as $code) {
        app(RequestOtp::class)->handle(OtpPurpose::NewDevice, MAIL_PHONE, $user->id, '127.0.0.1');
        $this->travel(61)->seconds();
    }

    Mail::assertSentCount(3);
    expect(app(FakeSmsGateway::class)->sent)->toHaveCount(3);
});

it('works by SMS only while email codes are switched off', function (): void {
    config(['identity.email_codes' => false]);
    $user = borrowerWithEmail(['email' => null, 'email_verified_at' => null]);

    $this->get('/app/register')->assertInertia(fn (AssertableInertia $page) => $page->where('asksForEmail', false));
    $this->get('/app/login')->assertInertia(fn (AssertableInertia $page) => $page->where('emailLogin', false));
    $this->actingAs($user, 'borrower')->get('/app')->assertOk();
    $this->get('/app/email')->assertRedirect('/app');
    Mail::assertNothingSent();
});

it('refuses to start with email codes and a mailer that would log or drop them', function (string $environment, bool $enabled, string $mailer, bool $graphConfigured, bool $refused): void {
    $check = fn () => EmailCodes::guardMailer($environment, $enabled, $mailer, $graphConfigured);

    $refused ? expect($check)->toThrow(RuntimeException::class) : expect($check)->not->toThrow(RuntimeException::class);
})->with([
    ['production', true, 'log', true, true],
    ['staging', true, 'array', true, true],
    ['local', true, 'log', true, true],
    ['production', true, 'smtp', true, true],
    ['production', true, 'microsoft-graph', false, true],
    ['local', true, 'microsoft-graph', false, true],
    ['production', true, 'microsoft-graph', true, false],
    ['staging', true, 'microsoft-graph', true, false],
    ['local', true, 'array', false, false],
    ['production', false, 'array', false, false],
]);
