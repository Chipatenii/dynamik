<?php

declare(strict_types=1);

use App\Domain\Applications\Enums\AdvanceStatus;
use App\Domain\Applications\Exceptions\ApplicationRefused;
use App\Domain\Applications\Support\ApplicationTerms;
use App\Domain\Decisioning\Actions\RunAdvanceRules;
use App\Domain\Identity\Actions\ConfirmBorrowerPhone;
use App\Domain\Identity\Actions\RequestOtp;
use App\Domain\Identity\Enums\OtpPurpose;
use App\Domain\Identity\Exceptions\InvalidOtp;
use App\Domain\Identity\Mail\OtpCodeMail;
use App\Domain\Identity\Models\Borrower;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Notifications\AccountStatusSms;
use App\Domain\Identity\Otp\AccountLockedSms;
use App\Domain\Identity\Otp\OtpChallengeStore;
use App\Domain\Identity\Otp\OtpEmail;
use App\Domain\Identity\Otp\OtpSms;
use App\Domain\Identity\Support\EmailCodes;
use App\Domain\Identity\Support\TrustedDevices;
use App\Domain\Notifications\Enums\NotificationChannel;
use App\Domain\Notifications\Enums\NotificationStatus;
use App\Domain\Notifications\Gateways\FakeSmsGateway;
use App\Domain\Notifications\Jobs\SendEmail;
use App\Domain\Notifications\Jobs\SendSms;
use App\Domain\Notifications\Models\NotificationLog;
use App\Domain\Notifications\Support\SmsHealth;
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

function startSmsOutage(): void
{
    foreach (range(1, 3) as $failure) {
        SmsHealth::failed();
    }
}

it('sends the phone and the email their own codes at once, and creates the account with the email code', function (): void {
    $this->post('/app/register', emailSignUp(['email' => ' Test.Borrower@Example.com ']))->assertRedirect('/app/register/email');
    expect(app(FakeSmsGateway::class)->sent)->toHaveCount(1);
    Mail::assertSentCount(1);

    $this->get('/app/register/verify')->assertRedirect('/app/register/email');
    $this->get('/app/register/email')->assertInertia(fn (AssertableInertia $page) => $page
        ->component('borrower/verify-email')->where('email', MAIL_ADDRESS)->where('signingUp', true)
        ->where('phoneCodeSent', true)->where('smsPaused', false)->where('localCode', null));

    $this->post('/app/register/email', ['code' => otherCode(emailedCode())])->assertSessionHasErrors('code');
    expect(User::query()->where('phone', MAIL_PHONE)->exists())->toBeFalse();
    $this->post('/app/register/email', ['code' => emailedCode()])->assertRedirect('/app/phone/verify')->assertCookie(TrustedDevices::COOKIE);

    $user = User::query()->where('phone', MAIL_PHONE)->sole();
    expect($user->email)->toBe(MAIL_ADDRESS)
        ->and($user->email_verified_at)->not->toBeNull()
        ->and($user->phone_verified_at)->toBeNull();

    // The code sent at sign-up still works for the number.
    $this->get('/app/phone/verify')->assertInertia(fn (AssertableInertia $page) => $page
        ->component('borrower/verify-phone')->where('phone', '+260 970 000 555')->where('laterUrl', route('borrower.documents.index')));
    $this->post('/app/phone/verify', ['code' => smsCode()])->assertRedirect('/app/documents')->assertSessionHas('status', 'Your mobile number is confirmed.');
    expect($user->refresh()->phone_verified_at)->not->toBeNull();

    // A confirmed number cannot be changed here.
    $this->get('/app/phone')->assertRedirect('/app');
    $this->post('/app/phone', ['phone' => '0970000556'])->assertRedirect('/app');
    expect($user->refresh()->phone)->toBe(MAIL_PHONE);
});

it('gives the phone and the email different codes, and neither works for the other', function (): void {
    // Codes come from a random ID, so ask again in the rare case both are equal.
    do {
        $this->travel(16)->minutes();
        $this->post('/app/register', emailSignUp())->assertRedirect('/app/register/email');
    } while (smsCode() === emailedCode());

    $this->post('/app/register/email', ['code' => smsCode()])->assertSessionHasErrors('code');
    expect(User::query()->where('phone', MAIL_PHONE)->exists())->toBeFalse();

    $this->post('/app/register/email', ['code' => emailedCode()])->assertRedirect('/app/phone/verify');
    $this->post('/app/phone/verify', ['code' => emailedCode()])->assertSessionHasErrors('code');
    expect(User::query()->where('phone', MAIL_PHONE)->sole()->phone_verified_at)->toBeNull();
});

it('lets a sign-up finish by email alone while SMS is not working, and confirms the number later', function (): void {
    startSmsOutage();
    $this->post('/app/register', emailSignUp())->assertRedirect('/app/register/email');
    expect(app(FakeSmsGateway::class)->sent)->toBe([]);

    $this->get('/app/register/email')->assertInertia(fn (AssertableInertia $page) => $page->where('smsPaused', true)->where('phoneCodeSent', false));
    $this->post('/app/register/email', ['code' => emailedCode()])->assertRedirect('/app/documents')
        ->assertSessionHas('status', 'We cannot send SMS right now. You can confirm your mobile number later.');

    $this->get('/app')->assertInertia(fn (AssertableInertia $page) => $page->where('account.phoneConfirmed', false)->where('canApply', false));
    $this->post('/app/phone', ['phone' => MAIL_PHONE])
        ->assertSessionHasErrors(['phone' => 'We cannot send SMS right now. You can confirm your mobile number later.']);

    // SMS is tried again after the pause.
    $this->travel(11)->minutes();
    $this->post('/app/phone', ['phone' => MAIL_PHONE])->assertRedirect('/app/phone/verify');
    $this->post('/app/phone/verify', ['code' => smsCode()])->assertSessionHasNoErrors();
    expect(User::query()->where('phone', MAIL_PHONE)->sole()->phone_verified_at)->not->toBeNull()
        ->and(SmsHealth::paused())->toBeFalse();
});

it('keeps the sign-up going when the number has had its codes', function (): void {
    foreach (range(1, 3) as $code) {
        app(RequestOtp::class)->confirmPhone(MAIL_PHONE, null, '127.0.0.9');
        $this->travel(61)->seconds();
    }

    // The number has had three codes, and SMS and email count together.
    $this->post('/app/register', emailSignUp())->assertSessionHasErrors('email');
    Mail::assertNothingSent();

    $this->travel(15)->minutes();
    $this->post('/app/register', emailSignUp())->assertRedirect('/app/register/email');
    $this->travel(61)->seconds();
    $this->post('/app/register/resend')->assertSessionHasNoErrors();
    $this->post('/app/register/email', ['code' => emailedCode()])->assertRedirect('/app/phone/verify');
});

it('corrects a mistyped number only once the new one is proven', function (): void {
    $user = borrowerWithEmail(['phone_verified_at' => null]);
    User::factory()->create(['phone' => '+260970000777']);
    $this->actingAs($user, 'borrower');

    $this->get('/app/phone/verify')->assertRedirect('/app/phone');
    $this->post('/app/phone', ['phone' => '0970000777'])->assertSessionHasErrors(['phone' => 'This mobile number is already registered. Log in or reset your password.']);
    $this->post('/app/phone', ['phone' => '0212000000'])->assertSessionHasErrors('phone');
    $this->post('/app/phone', ['phone' => '0970000556'])->assertRedirect('/app/phone/verify');
    expect($user->refresh()->phone)->toBe(MAIL_PHONE);

    $code = (string) app(FakeSmsGateway::class)->lastMessageTo('+260970000556');
    $this->post('/app/phone/verify', ['code' => otherCode($code)])->assertSessionHasErrors('code');
    $this->post('/app/phone/verify', ['code' => $code])->assertSessionHasNoErrors();
    expect($user->refresh()->phone)->toBe('+260970000556')->and($user->phone_verified_at)->not->toBeNull();
});

it('refuses a number another account took while its code was on the way', function (): void {
    $user = borrowerWithEmail(['phone_verified_at' => null]);
    $this->actingAs($user, 'borrower')->post('/app/phone', ['phone' => '0970000556']);
    User::factory()->create(['phone' => '+260970000556']);

    $this->post('/app/phone/verify', ['code' => (string) app(FakeSmsGateway::class)->lastMessageTo('+260970000556')])
        ->assertRedirect('/app/phone')->assertSessionHasErrors('phone');
    expect($user->refresh()->phone)->toBe(MAIL_PHONE)->and($user->phone_verified_at)->toBeNull();
});

it('refuses a code that was sent for another borrower or another purpose', function (OtpPurpose $purpose, bool $ownCode): void {
    $user = borrowerWithEmail(['phone_verified_at' => null]);
    $other = borrowerWithEmail(['phone' => '+260970000556', 'email' => 'other@example.com']);
    $challenge = app(OtpChallengeStore::class)->create($purpose, MAIL_PHONE, $ownCode ? $user->id : $other->id, true);

    expect(fn () => app(ConfirmBorrowerPhone::class)->handle($user, $challenge))->toThrow(InvalidOtp::class)
        ->and($user->refresh()->phone_verified_at)->toBeNull();
})->with([
    'another borrower' => [OtpPurpose::PhoneConfirmation, false],
    'another purpose' => [OtpPurpose::NewDevice, true],
]);

it('keeps guests out of the phone pages', function (): void {
    $this->get('/app/phone')->assertRedirect('/app/login');
    $this->post('/app/phone', ['phone' => MAIL_PHONE])->assertRedirect('/app/login');
    $this->post('/app/phone/verify', ['code' => '123456'])->assertRedirect('/app/login');
    $this->post('/app/phone/resend')->assertRedirect('/app/login');
});

it('never uses an unconfirmed number to log in, to reset a password or for an SMS', function (): void {
    $user = borrowerWithEmail(['phone_verified_at' => null]);

    $this->post('/app/login', ['phone' => '0970000555', 'password' => MAIL_PASSWORD])
        ->assertSessionHasErrors(['phone' => 'These login details are not right. Check them and try again.']);
    $this->post('/app/forgot-password', ['phone' => '0970000555'])->assertRedirect('/app/reset-password')->assertSessionHasNoErrors();
    Mail::assertNothingSent();

    // By email address the login works, and its code goes to the email only.
    $this->travel(61)->seconds();
    $this->post('/app/login', ['phone' => MAIL_ADDRESS, 'password' => MAIL_PASSWORD])->assertRedirect('/app/login/verify');
    $this->get('/app/login/verify')->assertInertia(fn (AssertableInertia $page) => $page->where('phone', null)->where('onlyEmail', MAIL_ADDRESS)->where('smsPaused', false));

    (new SendSms(new AccountStatusSms($user->id, 'borrower.sms_account_active')))->handle(app(FakeSmsGateway::class));
    (new SendSms(new AccountLockedSms($user->id)))->handle(app(FakeSmsGateway::class));
    expect(app(FakeSmsGateway::class)->sent)->toBe([]);

    $this->post('/app/login/verify', ['code' => emailedCode()])->assertRedirect('/app');
    $this->assertAuthenticatedAs($user, 'borrower');
});

it('needs a confirmed number or email address before an application', function (bool $phone, bool $email, bool $canApply): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-10 09:00', 'Africa/Lusaka'));
    $borrower = readyBorrower();
    $borrower->user->forceFill([
        'phone_verified_at' => $phone ? now() : null,
        'email' => MAIL_ADDRESS,
        'email_verified_at' => $email ? now() : null,
    ])->save();
    $check = fn () => app(ApplicationTerms::class)->employer($borrower->refresh(), CarbonImmutable::parse('2026-12-10'));

    if (! $canApply) {
        expect($check)->toThrow(fn (ApplicationRefused $refused) => expect($refused->messageKey)->toBe('borrower.apply_phone_unconfirmed'));

        return;
    }

    expect($check()->id)->toBe($borrower->employer_id);

    // The page itself also asks every borrower to confirm their email address first.
    if ($email) {
        $this->actingAs($borrower->user, 'borrower')->get('/app/advances/apply')->assertOk();
        $this->get('/app')->assertInertia(fn (AssertableInertia $page) => $page->where('canApply', true)->where('account.phoneConfirmed', $phone));
    }
})->with([
    'both confirmed' => [true, true, true],
    'email address only' => [false, true, true],
    'number only' => [true, false, true],
    'neither' => [false, false, false],
]);

it('lets a borrower accept an offer by email alone when their number is not confirmed', function (): void {
    $borrower = readyBorrower();
    $borrower->user->forceFill(['phone_verified_at' => null, 'email' => MAIL_ADDRESS, 'email_verified_at' => now()])->save();
    $advance = app(RunAdvanceRules::class)->handle(advanceInAutoCheck($borrower->refresh()));
    expect($advance->status)->toBe(AdvanceStatus::Offered);

    $this->actingAs($borrower->user, 'borrower')->post("/app/advances/{$advance->id}/offer/code")->assertSessionHas('status', 'We sent a new code.');
    $this->post("/app/advances/{$advance->id}/offer/accept", ['code' => emailedCode()])->assertSessionHasNoErrors();
    $this->post("/app/advances/{$advance->id}/payout")->assertSessionHasNoErrors();

    expect($advance->refresh()->status)->toBe(AdvanceStatus::PayingOut)
        ->and(app(FakeSmsGateway::class)->sent)->toBe([]);
});

it('sends codes by email only while SMS is not working, except to an account with no address', function (): void {
    $user = borrowerWithEmail();
    startSmsOutage();

    $this->post('/app/login', ['phone' => '0970000555', 'password' => MAIL_PASSWORD])->assertRedirect('/app/login/verify');
    $this->get('/app/login/verify')->assertInertia(fn (AssertableInertia $page) => $page->where('smsPaused', true)->missing('email'));
    expect(app(FakeSmsGateway::class)->sent)->toBe([]);
    $this->post('/app/login/verify', ['code' => emailedCode()])->assertRedirect('/app');

    $user->forceFill(['email' => null, 'email_verified_at' => null])->save();
    $this->travel(61)->seconds();
    app(RequestOtp::class)->handle(OtpPurpose::NewDevice, MAIL_PHONE, $user->id, '127.0.0.1');
    expect(app(FakeSmsGateway::class)->sent)->toHaveCount(1);
});

it('says the same on the reset page for every visitor while SMS is not working', function (string $typed): void {
    borrowerWithEmail();
    startSmsOutage();
    $this->post('/app/forgot-password', ['phone' => $typed])->assertRedirect('/app/reset-password');
    $this->get('/app/reset-password')->assertInertia(fn (AssertableInertia $page) => $page->where('smsPaused', true)->where('loginName', $typed));
})->with([MAIL_ADDRESS, 'nobody@example.com']);

it('pauses SMS codes after three failed sends in a row, and again if SMS still fails after the pause', function (): void {
    $gateway = app(FakeSmsGateway::class);
    $send = function (bool $works) use ($gateway): void {
        $gateway->failNext = ! $works;
        $challenge = app(OtpChallengeStore::class)->create(OtpPurpose::NewDevice, MAIL_PHONE, null, true);

        try {
            (new SendSms(new OtpSms($challenge->id)))->handle($gateway);
        } catch (RuntimeException) {
            // The queue would retry it.
        }
    };

    foreach ([false, false, true, false, false] as $works) {
        $send($works);
    }

    expect(SmsHealth::paused())->toBeFalse();
    $send(false);
    expect(SmsHealth::paused())->toBeTrue();

    $this->travel(11)->minutes();
    expect(SmsHealth::paused())->toBeFalse();
    $send(false);
    expect(SmsHealth::paused())->toBeTrue();

    // Any SMS that goes through ends the pause.
    $send(true);
    expect(SmsHealth::paused())->toBeFalse();
});

it('gives the page the seconds left before a new code, so the message can count down', function (): void {
    $this->post('/app/register', emailSignUp());
    $this->travel(14)->seconds();

    $this->from('/app/register/email')->post('/app/register/resend')->assertSessionHasErrors(['code' => 'You can ask for a new code in 46 seconds.']);
    $this->get('/app/register/email')->assertInertia(fn (AssertableInertia $page) => $page->where('codeWait', ['seconds' => 46, 'tooMany' => false]));
    $this->get('/app/register/email')->assertInertia(fn (AssertableInertia $page) => $page->where('codeWait', null));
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
