<?php

declare(strict_types=1);

use App\Domain\Identity\Enums\UserType;
use App\Domain\Identity\Models\Borrower;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Support\NrcHasher;
use App\Domain\Identity\Support\TrustedDevices;
use App\Domain\Kyc\Enums\KycStatus;
use App\Domain\Notifications\Enums\NotificationStatus;
use App\Domain\Notifications\Gateways\FakeSmsGateway;
use App\Domain\Notifications\Jobs\SendSms;
use App\Domain\Notifications\Models\NotificationLog;
use App\Http\Support\BorrowerFlows\RegistrationFlow;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia;

uses(RefreshDatabase::class);

const SIGN_UP_PHONE = '+260970000123';

/**
 * Fake details only (CLAUDE.md section 3, rule 8).
 *
 * @return array<string, string>
 */
function signUpDetails(array $overrides = []): array
{
    return array_merge([
        'name' => 'Test Borrower',
        'nrc' => '000123/45/6',
        'phone' => '0970000123',
        'employer_id' => (string) signUpEmployerId(),
        'employee_number' => 'EMP-0123',
        'password' => 'a-long-test-password1',
        'password_confirmation' => 'a-long-test-password1',
    ], $overrides);
}

function lastCodeSentTo(string $phone): string
{
    return app(FakeSmsGateway::class)->lastMessageTo($phone) ?? throw new LogicException("No SMS was sent to {$phone}.");
}

beforeEach(function (): void {
    $this->withoutVite();
});

it('shows the sign-up page', function (): void {
    $this->get('/app/register')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->component('borrower/register')->where('passwordMinLength', 10));
});

it('creates the account only after the mobile number is confirmed', function (): void {
    $this->post('/app/register', signUpDetails())->assertRedirect('/app/register/verify');

    expect(User::query()->count())->toBe(0);

    $this->get('/app/register/verify')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('borrower/verify-phone')
            ->where('phone', '+260 970 000 123')
            ->where('localCode', null));

    $this->post('/app/register/verify', ['code' => lastCodeSentTo(SIGN_UP_PHONE)])
        ->assertRedirect('/app/documents')
        ->assertCookie(TrustedDevices::COOKIE);

    $user = User::query()->sole();
    $borrower = $user->borrower()->sole();

    expect($user->type)->toBe(UserType::Borrower)
        ->and($user->name)->toBe('Test Borrower')
        ->and($user->phone)->toBe(SIGN_UP_PHONE)
        ->and($user->phone_verified_at)->not->toBeNull()
        ->and($borrower->nrc)->toBe('000123/45/6')
        ->and($borrower->nrc_hash)->toBe(app(NrcHasher::class)->hash('000123/45/6'))
        // SECURITY.md item 11.
        ->and($user->password)->toStartWith('$argon2id$');

    $this->assertAuthenticatedAs($user, 'borrower');
});

// SECURITY.md item 9: fields the form does not have are ignored.
it('ignores fields a borrower must not set, such as the account type or KYC status', function (): void {
    $this->post('/app/register', signUpDetails([
        'type' => 'staff',
        'kyc_status' => 'approved',
        'email' => 'not-asked-for@example.com',
    ]))->assertRedirect('/app/register/verify');

    $this->post('/app/register/verify', ['code' => lastCodeSentTo(SIGN_UP_PHONE)]);

    $user = User::query()->sole();

    expect($user->type)->toBe(UserType::Borrower)
        ->and($user->email)->toBeNull()
        ->and($user->borrower()->sole()->kyc_status)->toBe(KycStatus::NotSubmitted);
});

it('stores the NRC encrypted, never as plain text', function (): void {
    $this->post('/app/register', signUpDetails());
    $this->post('/app/register/verify', ['code' => lastCodeSentTo(SIGN_UP_PHONE)]);

    $stored = DB::table('borrowers')->value('nrc');

    expect($stored)->toBeString()
        ->and($stored)->not->toContain('000123')
        ->and(decrypt($stored, false))->toBe('000123/45/6');
});

it('accepts an NRC without slashes and a mobile number in any common form', function (string $nrc, string $phone): void {
    $this->post('/app/register', signUpDetails(['nrc' => $nrc, 'phone' => $phone]))->assertRedirect('/app/register/verify');
    $this->post('/app/register/verify', ['code' => lastCodeSentTo(SIGN_UP_PHONE)]);

    expect(Borrower::query()->sole()->nrc)->toBe('000123/45/6')
        ->and(User::query()->sole()->phone)->toBe(SIGN_UP_PHONE);
})->with([
    ['000123456', '0970000123'],
    ['000123/45/6', '+260 970 000 123'],
    [' 000123/45/6 ', '260970000123'],
    ['000123/45/6', '970-000-123'],
]);

it('rejects details that say what to fix', function (array $details, string $field, string $message): void {
    $this->from('/app/register')
        ->post('/app/register', signUpDetails($details))
        ->assertRedirect('/app/register')
        ->assertSessionHasErrors([$field => $message]);

    expect(app(FakeSmsGateway::class)->sent)->toBe([]);
})->with([
    'no name' => [['name' => ''], 'name', 'Enter your full name.'],
    'no NRC' => [['nrc' => ''], 'nrc', 'Enter your NRC number.'],
    'NRC too short' => [['nrc' => '12345/67/8'], 'nrc', 'Enter a 9-digit NRC number in the format 123456/78/9.'],
    'NRC with letters' => [['nrc' => 'ABC123/45/6'], 'nrc', 'Enter a 9-digit NRC number in the format 123456/78/9.'],
    'no mobile number' => [['phone' => ''], 'phone', 'Enter your mobile number.'],
    'landline' => [['phone' => '0212000000'], 'phone', 'Enter a Zambian mobile number that starts with 07 or 09 and has 10 digits.'],
    'too few digits' => [['phone' => '09700001'], 'phone', 'Enter a Zambian mobile number that starts with 07 or 09 and has 10 digits.'],
    'short password' => [['password' => 'short-pw', 'password_confirmation' => 'short-pw'], 'password', 'Use at least 10 characters for your password.'],
    'passwords differ' => [['password_confirmation' => 'another-long-password'], 'password', 'The two passwords are different. Enter the same password twice.'],
    // SECURITY.md item 2: letters, numbers and not a common password.
    'password with no letters' => [['password' => '1234567890123', 'password_confirmation' => '1234567890123'], 'password', 'Use at least one letter in your password.'],
    'password with no numbers' => [['password' => 'only-letters-here', 'password_confirmation' => 'only-letters-here'], 'password', 'Use at least one number in your password.'],
    'common password' => [['password' => 'password123', 'password_confirmation' => 'password123'], 'password', 'This password is too easy to guess. Choose a different one.'],
    'common password in capitals' => [['password' => 'PASSWORD123', 'password_confirmation' => 'PASSWORD123'], 'password', 'This password is too easy to guess. Choose a different one.'],
]);

it('refuses an NRC that is already registered, found by its hash', function (): void {
    Borrower::factory()->create([
        'nrc' => '000123/45/6',
        'nrc_hash' => app(NrcHasher::class)->hash('000123/45/6'),
    ]);

    $this->post('/app/register', signUpDetails())
        ->assertSessionHasErrors(['nrc' => 'This NRC number is already registered. Log in or reset your password.']);
});

it('refuses a mobile number that is already registered', function (): void {
    User::factory()->create(['phone' => SIGN_UP_PHONE]);

    $this->post('/app/register', signUpDetails())
        ->assertSessionHasErrors(['phone' => 'This mobile number is already registered. Log in or reset your password.']);
});

it('never puts the NRC or password back into the session after a failed form', function (): void {
    $this->post('/app/register', signUpDetails(['phone' => 'not-a-number']))->assertSessionHasErrors('phone');

    $oldInput = session('_old_input', []);

    // The name is flashed back as usual, which proves this checks a real flash.
    expect($oldInput)->toHaveKey('name', 'Test Borrower')
        ->and($oldInput)->not->toHaveKey('nrc')
        ->and($oldInput)->not->toHaveKey('password')
        ->and($oldInput)->not->toHaveKey('password_confirmation');
});

it('keeps the pending sign-up encrypted in the session', function (): void {
    $this->post('/app/register', signUpDetails());

    $stored = session(RegistrationFlow::KEY);

    expect($stored)->toBeString()
        ->and($stored)->not->toContain('000123')
        ->and($stored)->not->toContain('970000123')
        ->and($stored)->not->toContain('Test Borrower');
});

it('sends an SMS that holds the 6-digit code and nothing else', function (): void {
    $this->post('/app/register', signUpDetails());

    expect(lastCodeSentTo(SIGN_UP_PHONE))->toMatch('/^\d{6}$/');
});

it('queues the SMS on the high-priority queue without the code or number in the payload', function (): void {
    Queue::fake();

    $this->post('/app/register', signUpDetails());

    Queue::assertPushedOn('high', SendSms::class, function (SendSms $job): bool {
        $payload = serialize($job);

        return ! str_contains($payload, '970000123') && preg_match('/\b\d{6}\b/', $payload) !== 1;
    });
});

it('records the SMS in the notifications table without its text', function (): void {
    $this->post('/app/register', signUpDetails());
    $code = lastCodeSentTo(SIGN_UP_PHONE);

    $record = NotificationLog::query()->sole();

    expect($record->template)->toBe('otp_registration')
        ->and($record->recipient)->toBe(SIGN_UP_PHONE)
        ->and($record->status)->toBe(NotificationStatus::Sent)
        ->and(json_encode($record->getAttributes()))->not->toContain($code);
});

it('says when the code is wrong and cancels it after five wrong tries', function (): void {
    $this->post('/app/register', signUpDetails());
    $code = lastCodeSentTo(SIGN_UP_PHONE);
    $wrong = $code === '000000' ? '111111' : '000000';

    foreach (range(1, 4) as $try) {
        $this->post('/app/register/verify', ['code' => $wrong])
            ->assertSessionHasErrors(['code' => 'This code is not right. Check the SMS and try again.']);
    }

    $this->post('/app/register/verify', ['code' => $wrong])
        ->assertSessionHasErrors(['code' => 'This code was cancelled after 5 wrong tries. Ask for a new code.']);

    $this->post('/app/register/verify', ['code' => $code])
        ->assertSessionHasErrors(['code' => 'This code has expired. Ask for a new code.']);

    expect(User::query()->count())->toBe(0);
});

it('lets a code expire after 10 minutes', function (): void {
    $this->post('/app/register', signUpDetails());
    $code = lastCodeSentTo(SIGN_UP_PHONE);

    $this->travel(10)->minutes();
    $this->travel(1)->seconds();

    $this->post('/app/register/verify', ['code' => $code])
        ->assertSessionHasErrors(['code' => 'This code has expired. Ask for a new code.']);
});

it('asks the borrower to wait 60 seconds before a new code', function (): void {
    $this->post('/app/register', signUpDetails());

    $this->post('/app/register/resend')->assertSessionHasErrors('code');
    expect(session('errors')->first('code'))->toMatch('/^You can ask for a new code in \d+ seconds\.$/');

    $this->travel(61)->seconds();

    $this->post('/app/register/resend')->assertSessionHas('status', 'We sent a new code.');
    expect(app(FakeSmsGateway::class)->sent)->toHaveCount(2);
});

it('makes the previous code stop working when a new one is sent', function (): void {
    $this->post('/app/register', signUpDetails());
    $first = lastCodeSentTo(SIGN_UP_PHONE);
    $this->travel(61)->seconds();
    $this->post('/app/register/resend');
    $second = lastCodeSentTo(SIGN_UP_PHONE);

    if ($first !== $second) {
        $this->post('/app/register/verify', ['code' => $first])->assertSessionHasErrors('code');
    }

    $this->post('/app/register/verify', ['code' => $second])->assertRedirect('/app/documents');
});

it('sends at most 3 codes to a number in 15 minutes', function (): void {
    $this->post('/app/register', signUpDetails());

    foreach (range(1, 2) as $resend) {
        $this->travel(61)->seconds();
        $this->post('/app/register/resend')->assertSessionHasNoErrors();
    }

    $this->travel(61)->seconds();
    $this->post('/app/register/resend')->assertSessionHasErrors('code');

    expect(session('errors')->first('code'))->toMatch('/^Too many codes were sent\. Try again in \d+ minutes\.$/')
        ->and(app(FakeSmsGateway::class)->sent)->toHaveCount(3);
});

it('tells the borrower to start again when the sign-up has expired', function (): void {
    $this->get('/app/register/verify')
        ->assertRedirect('/app/register')
        ->assertSessionHas('status', 'This page has expired. Start again.');
});

it('refuses the sign-up if the number was registered while waiting for the code', function (): void {
    $this->post('/app/register', signUpDetails());
    $code = lastCodeSentTo(SIGN_UP_PHONE);

    User::factory()->create(['phone' => SIGN_UP_PHONE]);

    $this->post('/app/register/verify', ['code' => $code])
        ->assertRedirect('/app/register')
        ->assertSessionHasErrors(['phone' => 'This mobile number or NRC number is already registered. Log in or reset your password.']);

    expect(Borrower::query()->count())->toBe(0);
});

it('limits sign-up attempts from one visitor', function (): void {
    foreach (range(1, 10) as $attempt) {
        $this->post('/app/register', signUpDetails(['nrc' => 'bad']))->assertSessionHasErrors('nrc');
    }

    $this->post('/app/register', signUpDetails(['nrc' => 'bad']))->assertTooManyRequests();
});

it('sends a logged-in borrower to the dashboard instead of the sign-up page', function (): void {
    $user = User::factory()->has(Borrower::factory())->create();

    $this->actingAs($user, 'borrower')->get('/app/register')->assertRedirect('/app');
});
