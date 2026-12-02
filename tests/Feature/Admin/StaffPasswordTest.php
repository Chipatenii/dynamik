<?php

declare(strict_types=1);

use App\Domain\Identity\Enums\StaffRole;
use App\Domain\Identity\Mail\PortalPasswordLink;
use App\Domain\Identity\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

uses(RefreshDatabase::class);

// SECURITY.md item 2: staff reset links expire in 30 minutes, work once and never show
// whether an account exists.

beforeEach(function (): void {
    $this->withoutVite();
    Mail::fake();
});

function sentLink(): string
{
    $url = '';
    Mail::assertSent(PortalPasswordLink::class, function (PortalPasswordLink $mail) use (&$url): bool {
        $url = $mail->url;

        return true;
    });

    return $url;
}

function resetWith(string $url, string $password = 'a-new-staff-password1'): TestResponse
{
    parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
    $token = basename((string) parse_url($url, PHP_URL_PATH));

    return test()->post('/admin/reset-password', [
        'token' => $token,
        'email' => $query['email'] ?? '',
        'password' => $password,
        'password_confirmation' => $password,
    ]);
}

it('emails a reset link, and says the same for an unknown address', function (): void {
    $user = staffMember();

    $this->post('/admin/forgot-password', ['email' => 'nobody@example.com'])
        ->assertSessionHas('status', 'If this email address belongs to a staff account, we sent a link to set a new password.');
    Mail::assertNothingSent();

    $this->post('/admin/forgot-password', ['email' => $user->email])
        ->assertSessionHas('status', 'If this email address belongs to a staff account, we sent a link to set a new password.');
    Mail::assertSent(PortalPasswordLink::class, fn (PortalPasswordLink $mail): bool => $mail->hasTo((string) $user->email) && ! $mail->invitation);
});

it('sets a new password once, and ends the old sessions', function (): void {
    $user = staffMember();
    DB::table('sessions')->insert(['id' => Str::random(40), 'user_id' => $user->id, 'payload' => '', 'last_activity' => now()->getTimestamp()]);
    $this->post('/admin/forgot-password', ['email' => $user->email]);
    $url = sentLink();

    $this->get(parse_url($url, PHP_URL_PATH).'?'.parse_url($url, PHP_URL_QUERY))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('portal/reset-password')->where('email', $user->email));

    resetWith($url)->assertRedirect('/admin/login')->assertSessionHas('status', 'Your password has been saved. Log in with your new password.');

    expect(Hash::check('a-new-staff-password1', (string) $user->refresh()->password))->toBeTrue()
        ->and(DB::table('sessions')->where('user_id', $user->id)->count())->toBe(0);

    resetWith($url, 'another-staff-password2')->assertSessionHasErrors(['password' => 'This link has expired or was already used. Ask for a new one.']);
    expect(Hash::check('a-new-staff-password1', (string) $user->refresh()->password))->toBeTrue();
});

it('stops a link working after 30 minutes', function (): void {
    $user = staffMember();
    $this->post('/admin/forgot-password', ['email' => $user->email]);

    $this->travel(31)->minutes();

    resetWith(sentLink())->assertSessionHasErrors('password');
    expect(Hash::check(STAFF_PASSWORD, (string) $user->refresh()->password))->toBeTrue();
});

it('applies the password rules to staff passwords', function (): void {
    $user = staffMember();
    $this->post('/admin/forgot-password', ['email' => $user->email]);

    resetWith(sentLink(), 'password123')->assertSessionHasErrors(['password' => 'This password is too easy to guess. Choose a different one.']);
});

it('marks the email address confirmed when a new staff member sets their password', function (): void {
    $this->actingAs(staffMember(), 'staff')->post('/admin/staff', ['name' => 'New Officer', 'email' => 'new@example.com', 'role' => 'viewer']);
    $this->post('/admin/logout');

    resetWith(sentLink())->assertRedirect('/admin/login');

    expect(User::query()->where('email', 'new@example.com')->sole()->email_verified_at)->not->toBeNull();
});

it('allows 3 reset requests an hour for each address', function (): void {
    foreach (range(1, 3) as $request) {
        $this->post('/admin/forgot-password', ['email' => 'someone@example.com'])->assertRedirect();
    }

    $this->post('/admin/forgot-password', ['email' => 'someone@example.com'])->assertStatus(429);
});

it('creates the first admin from the command line with a one-time link', function (): void {
    $this->artisan('app:create-staff', ['email' => 'first-admin@example.com', 'name' => 'First Admin'])
        ->expectsOutputToContain('/admin/reset-password/')
        ->assertSuccessful();

    $admin = User::query()->where('email', 'first-admin@example.com')->sole();

    expect($admin->hasRole(StaffRole::Admin->value))->toBeTrue();
    Mail::assertNothingSent();

    $this->artisan('app:create-staff', ['email' => 'first-admin@example.com', 'name' => 'Again'])->assertFailed();
    $this->artisan('app:create-staff', ['email' => 'other@example.com', 'name' => 'Other', 'role' => 'owner'])->assertFailed();
});
