<?php

declare(strict_types=1);

use App\Domain\Identity\Models\Borrower;
use App\Domain\Identity\Models\User;
use App\Domain\Notifications\Gateways\FakeSmsGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia;

uses(RefreshDatabase::class);

const RESET_PHONE = '+260970000333';

function resetBorrower(): User
{
    return User::factory()
        ->has(Borrower::factory())
        ->create(['phone' => RESET_PHONE, 'password' => Hash::make('the-old-password')]);
}

beforeEach(function (): void {
    $this->withoutVite();
});

it('shows the reset page', function (): void {
    $this->get('/app/forgot-password')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->component('borrower/forgot-password'));
});

it('changes the password after the SMS code is confirmed', function (): void {
    $user = resetBorrower();

    $this->post('/app/forgot-password', ['phone' => '0970000333'])->assertRedirect('/app/reset-password');

    $this->get('/app/reset-password')->assertInertia(fn (AssertableInertia $page) => $page
        ->component('borrower/reset-password')
        ->where('loginName', '+260 970 000 333'));

    $this->post('/app/reset-password', [
        'code' => app(FakeSmsGateway::class)->lastMessageTo(RESET_PHONE),
        'password' => 'the-new-password1',
        'password_confirmation' => 'the-new-password1',
    ])
        ->assertRedirect('/app/login')
        ->assertSessionHas('status', 'Your password has been changed. Log in with your new password.');

    $user->refresh();

    expect($user->password)->toStartWith('$argon2id$')
        ->and(Hash::check('the-new-password1', $user->password))->toBeTrue()
        ->and(Hash::check('the-old-password', $user->password))->toBeFalse();
});

it('behaves the same for a number with no account, without sending an SMS', function (): void {
    $this->post('/app/forgot-password', ['phone' => '0970000444'])->assertRedirect('/app/reset-password');

    $this->get('/app/reset-password')->assertInertia(fn (AssertableInertia $page) => $page
        ->component('borrower/reset-password')
        ->where('loginName', '+260 970 000 444'));

    expect(app(FakeSmsGateway::class)->sent)->toBe([]);

    $this->post('/app/reset-password', [
        'code' => '123456',
        'password' => 'the-new-password1',
        'password_confirmation' => 'the-new-password1',
    ])->assertSessionHasErrors(['code' => 'This code is not right. Check the SMS and try again.']);
});

it('keeps the old password when the code is wrong', function (): void {
    $user = resetBorrower();
    $this->post('/app/forgot-password', ['phone' => '0970000333']);
    $code = (string) app(FakeSmsGateway::class)->lastMessageTo(RESET_PHONE);

    $this->post('/app/reset-password', [
        'code' => $code === '000000' ? '111111' : '000000',
        'password' => 'the-new-password1',
        'password_confirmation' => 'the-new-password1',
    ])->assertSessionHasErrors('code');

    expect(Hash::check('the-old-password', $user->refresh()->password))->toBeTrue();
});

it('checks the new password before the code is used', function (array $password, string $message): void {
    resetBorrower();
    $this->post('/app/forgot-password', ['phone' => '0970000333']);

    $this->post('/app/reset-password', [
        'code' => app(FakeSmsGateway::class)->lastMessageTo(RESET_PHONE),
        ...$password,
    ])->assertSessionHasErrors(['password' => $message]);
})->with([
    'too short' => [['password' => 'short-pw', 'password_confirmation' => 'short-pw'], 'Use at least 10 characters for your password.'],
    'different' => [['password' => 'the-new-password1', 'password_confirmation' => 'other-new-password1'], 'The two passwords are different. Enter the same password twice.'],
    'no numbers' => [['password' => 'only-letters-here', 'password_confirmation' => 'only-letters-here'], 'Use at least one number in your password.'],
    'no letters' => [['password' => '1234567890123', 'password_confirmation' => '1234567890123'], 'Use at least one letter in your password.'],
    'common password' => [['password' => 'password1234', 'password_confirmation' => 'password1234'], 'This password is too easy to guess. Choose a different one.'],
]);

// SECURITY.md item 7: 3 reset requests an hour for each number, then a 429.
it('allows 3 reset requests an hour for each number', function (): void {
    foreach (range(1, 3) as $request) {
        $this->post('/app/forgot-password', ['phone' => '0970000444'])->assertRedirect();
    }

    $this->post('/app/forgot-password', ['phone' => '0970000444'])
        ->assertStatus(429)
        ->assertInertia(fn (AssertableInertia $page) => $page->component('error')->where('status', 429));

    // The same number typed another way counts as the same number.
    $this->post('/app/forgot-password', ['phone' => '+260 970 000 444'])->assertStatus(429);

    // Another number has its own limit.
    $this->post('/app/forgot-password', ['phone' => '0970000445'])->assertRedirect('/app/reset-password');

    $this->travel(61)->minutes();

    $this->post('/app/forgot-password', ['phone' => '0970000444'])->assertRedirect('/app/reset-password');
});

it('asks for a valid mobile number', function (): void {
    $this->post('/app/forgot-password', ['phone' => 'abc'])
        ->assertSessionHasErrors(['phone' => 'Enter a Zambian mobile number that starts with 07 or 09 and has 10 digits.']);
});

it('applies the same code limits to numbers with and without accounts', function (string $phone): void {
    $this->post('/app/forgot-password', ['phone' => $phone])->assertRedirect('/app/reset-password');

    $this->post('/app/reset-password/resend')->assertSessionHasErrors('code');
    expect(session('errors')->first('code'))->toMatch('/^You can ask for a new code in \d+ seconds\.$/');
})->with(['0970000333', '0970000444']);
