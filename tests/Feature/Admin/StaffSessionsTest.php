<?php

declare(strict_types=1);

use App\Domain\Identity\Enums\StaffRole;
use App\Domain\Identity\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;

uses(RefreshDatabase::class);

// SECURITY.md item 2: staff can see and end their other active sessions. Production keeps
// sessions in the database, so these tests do too.

beforeEach(function (): void {
    $this->withoutVite();
    config(['session.driver' => 'database']);
});

function storedSession(User $user, string $agent): string
{
    $id = Str::random(40);
    DB::table('sessions')->insert(['id' => $id, 'user_id' => $user->id, 'ip_address' => '10.0.0.9', 'user_agent' => $agent, 'payload' => '', 'last_activity' => now()->getTimestamp()]);

    return $id;
}

it('lists only the staff member\'s own sessions, without their IDs', function (): void {
    $staff = staffMember(StaffRole::Viewer);
    $current = storedSession($staff, 'Current browser');
    $other = storedSession($staff, 'Old laptop');
    storedSession(staffMember(), 'Someone else');

    $response = $this->withCookie(config('session.cookie'), $current)->actingAs($staff, 'staff')->get('/admin/sessions');

    $response->assertInertia(fn (AssertableInertia $page) => $page
        ->component('admin/sessions')
        ->has('sessions', 2)
        ->where('sessions', fn ($sessions): bool => collect($sessions)->pluck('device')->sort()->values()->all() === ['Current browser', 'Old laptop']
            && collect($sessions)->firstWhere('device', 'Current browser')['current'] === true));

    expect($response->getContent())->not->toContain($current)->not->toContain($other);
});

it('ends another of the staff member\'s sessions, never the current one or someone else\'s', function (): void {
    $staff = staffMember(StaffRole::Viewer);
    $current = storedSession($staff, 'Current browser');
    $other = storedSession($staff, 'Old laptop');
    $someoneElse = storedSession(staffMember(), 'Someone else');
    $this->withCookie(config('session.cookie'), $current)->actingAs($staff, 'staff');

    $this->delete('/admin/sessions/'.hash('sha256', $someoneElse))->assertSessionHasErrors('session');
    $this->delete('/admin/sessions/'.hash('sha256', $current))->assertSessionHasErrors('session');
    $this->delete('/admin/sessions/'.hash('sha256', $other))->assertSessionHas('status', 'The session was ended.');

    expect(DB::table('sessions')->where('id', $other)->exists())->toBeFalse()
        ->and(DB::table('sessions')->where('id', $someoneElse)->exists())->toBeTrue();
});
