<?php

declare(strict_types=1);

use App\Domain\Identity\Models\Borrower;
use App\Domain\Identity\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Inertia\Testing\AssertableInertia;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->withoutVite();
});

it('sends guests to the login page', function (): void {
    $this->get('/app')->assertRedirect('/app/login');
});

it('shows a logged-in borrower their dashboard', function (): void {
    $user = User::factory()->has(Borrower::factory())->create();

    $this->actingAs($user, 'borrower')
        ->get('/app')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->component('borrower/dashboard'));
});

// CLAUDE.md section 10, rule 4: borrower A cannot see borrower B.
it('lets a borrower view only their own record', function (): void {
    $a = User::factory()->has(Borrower::factory())->create();
    $b = User::factory()->has(Borrower::factory())->create();

    expect(Gate::forUser($a)->allows('view', $a->borrower()->sole()))->toBeTrue()
        ->and(Gate::forUser($a)->denies('view', $b->borrower()->sole()))->toBeTrue();
});

it('does not treat a staff login as a borrower', function (): void {
    $staff = User::factory()->staff()->create();
    $borrower = Borrower::factory()->create(['user_id' => $staff->id]);

    expect(Gate::forUser($staff)->denies('view', $borrower))->toBeTrue();
});

it('cannot load a staff login through the borrower guard', function (): void {
    $staff = User::factory()->staff()->create(['phone' => '+260970000555']);
    $borrower = User::factory()->create();

    // A session holding a staff id therefore never becomes a logged-in borrower.
    expect(auth('borrower')->getProvider()->retrieveById($staff->id))->toBeNull()
        ->and(auth('borrower')->getProvider()->retrieveById($borrower->id))->not->toBeNull()
        ->and(auth('borrower')->getProvider()->retrieveByCredentials(['phone' => '+260970000555']))->toBeNull();
});
