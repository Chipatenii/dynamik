<?php

declare(strict_types=1);

use App\Domain\Identity\Models\Borrower;
use App\Domain\Identity\Models\User;
use App\Domain\Kyc\Enums\KycStatus;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

// PHASES.md P1-10. CLAUDE.md section 5 and SECURITY.md item 4.

function ledgerEntry(array $overrides = []): int
{
    // Since P1-C6 every entry belongs to a real advance, with the types in SYSTEM_DESIGN.md section 4.
    return DB::table('ledger_entries')->insertGetId(array_merge([
        'advance_id' => $overrides['advance_id'] ?? advanceInAutoCheck(readyBorrower())->id,
        'entry_type' => 'application_fee_charged',
        'amount_ngwee' => 20000,
        'effective_date' => '2027-03-01',
        'created_by' => User::factory()->staff()->create()->id,
    ], $overrides));
}

it('accepts new ledger entries', function (): void {
    $id = ledgerEntry();

    expect(DB::table('ledger_entries')->where('id', $id)->value('amount_ngwee'))->toBe(20000);
});

it('refuses to update a ledger entry', function (): void {
    $id = ledgerEntry();

    expect(fn () => DB::table('ledger_entries')->where('id', $id)->update(['amount_ngwee' => 0]))
        ->toThrow(QueryException::class, 'ledger_entries is append-only');
});

it('refuses to delete a ledger entry', function (): void {
    $id = ledgerEntry();

    expect(fn () => DB::table('ledger_entries')->where('id', $id)->delete())
        ->toThrow(QueryException::class, 'ledger_entries is append-only');
});

it('refuses to empty the ledger', function (): void {
    ledgerEntry();

    // PostgreSQL refuses the plain form itself, as repayments point at the ledger. CASCADE gets
    // past that, so the ledger's own trigger must stop it.
    expect(fn () => DB::transaction(fn () => DB::statement('TRUNCATE ledger_entries')))
        ->toThrow(QueryException::class)
        ->and(fn () => DB::transaction(fn () => DB::statement('TRUNCATE ledger_entries CASCADE')))
        ->toThrow(QueryException::class, 'ledger_entries is append-only');
});

it('fixes a mistake only with a reversal that points at the original, once', function (): void {
    $original = ledgerEntry();
    $staff = User::factory()->staff()->create()->id;

    $reversal = ledgerEntry(['entry_type' => 'reversal', 'amount_ngwee' => -20000, 'reverses_entry_id' => $original, 'created_by' => $staff]);

    expect(DB::table('ledger_entries')->sum('amount_ngwee'))->toBe(0)
        ->and(DB::table('ledger_entries')->where('id', $reversal)->value('reverses_entry_id'))->toBe($original)
        ->and(fn () => ledgerEntry(['entry_type' => 'reversal', 'amount_ngwee' => -20000, 'reverses_entry_id' => $original, 'created_by' => $staff]))
        ->toThrow(QueryException::class);
});

it('refuses ledger entries that break the rules', function (array $entry): void {
    expect(fn () => ledgerEntry($entry))->toThrow(QueryException::class);
})->with([
    'an unknown entry type' => [['entry_type' => 'bonus']],
    'a type from the earlier daily-interest rules' => [['entry_type' => 'fee_charged']],
    'an advance that does not exist' => [['advance_id' => 999999]],
    'a zero amount' => [['amount_ngwee' => 0]],
    'a reversal without its original' => [['entry_type' => 'reversal']],
    'a normal entry pointing at another' => fn () => [['reverses_entry_id' => ledgerEntry()]],
]);

it('stores ledger amounts as whole ngwee, never decimals', function (): void {
    $column = DB::selectOne("SELECT data_type FROM information_schema.columns WHERE table_name = 'ledger_entries' AND column_name = 'amount_ngwee'");

    expect($column->data_type)->toBe('bigint');
});

it('records who changed a borrower, what changed and from where', function (): void {
    $staff = User::factory()->staff()->create();
    $borrower = Borrower::factory()->create();

    // Any logged-in user is recorded as the one who made the change.
    $this->actingAs($staff, 'borrower');
    $this->app['request']->server->set('REMOTE_ADDR', '10.1.2.3');

    $borrower->kyc_status = KycStatus::Submitted;
    $borrower->save();

    $activity = Activity::query()->where('subject_type', $borrower->getMorphClass())->where('event', 'updated')->sole();

    expect($activity->causer_id)->toBe($staff->id)
        ->and($activity->properties->get('old'))->toBe(['kyc_status' => 'not_submitted'])
        ->and($activity->properties->get('attributes'))->toBe(['kyc_status' => 'submitted'])
        ->and($activity->properties->get('ip'))->toBe('10.1.2.3');
});

it('never writes an NRC, phone number, password or 2FA secret to the activity log', function (): void {
    $user = User::factory()->create(['phone' => '+260970000654', 'password' => 'a-secret-password1']);
    Borrower::factory()->create(['user_id' => $user->id, 'nrc' => '000654/00/0']);
    $user->phone = '+260970000655';
    $user->two_factor_secret = 'JBSWY3DPEHPK3PXP';
    $user->save();

    $logged = Activity::query()->get()->toJson();

    expect(Activity::query()->count())->toBeGreaterThan(0)
        ->and($logged)->not->toContain('000654')
        ->and($logged)->not->toContain('970000654')
        ->and($logged)->not->toContain('970000655')
        ->and($logged)->not->toContain('a-secret-password1')
        ->and($logged)->not->toContain('JBSWY3DPEHPK3PXP')
        ->and($logged)->not->toContain('nrc_hash');
});
