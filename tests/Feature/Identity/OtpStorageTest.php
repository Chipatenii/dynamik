<?php

declare(strict_types=1);

use App\Domain\Notifications\Gateways\FakeSmsGateway;
use Illuminate\Cache\ArrayStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;

uses(RefreshDatabase::class);

// SECURITY.md item 11: SMS codes are stored hashed, never as the code itself.
it('keeps only a keyed hash of each SMS code', function (): void {
    $this->withoutVite();

    $this->post('/app/register', [
        'name' => 'Test Borrower',
        'nrc' => '000777/00/0',
        'phone' => '0970000777',
        'password' => 'a-long-test-password1',
        'password_confirmation' => 'a-long-test-password1',
        'employer_id' => (string) signUpEmployerId(),
        'employee_number' => 'EMP-0777',
    ])->assertRedirect('/app/register/verify');

    $code = (string) app(FakeSmsGateway::class)->lastMessageTo('+260970000777');
    $store = Cache::store()->getStore();

    expect($code)->toMatch('/^\d{6}$/')
        ->and($store)->toBeInstanceOf(ArrayStore::class);

    // Everything the cache holds, read from the test's in-memory store.
    $cached = serialize((fn (): array => $this->storage)->call($store));

    expect($cached)->toContain('otp-challenge:')
        ->toContain('code_hash')
        ->not->toContain('"'.$code.'"')
        ->not->toContain('i:'.$code.';');
});
