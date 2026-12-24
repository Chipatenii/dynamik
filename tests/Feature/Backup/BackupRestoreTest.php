<?php

declare(strict_types=1);

use App\Domain\Identity\Models\User;
use App\Mail\BackupFailedAlert;
use App\Support\Backup\BackupFailed;
use App\Support\Backup\BackupReason;
use App\Support\Backup\BackupStep;
use App\Support\Backup\DatabaseContents;
use App\Support\Backup\LastBackup;
use App\Support\Backup\RestoreCheck;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Process;

// PHASES.md P1-01, SYSTEM_DESIGN.md section 9. Runs the real pg_dump, pg_restore, tar and
// gpg. Real migrations rather than a rolled-back transaction, because pg_dump only sees
// saved rows.
uses(DatabaseMigrations::class);

beforeEach(function (): void {
    $this->root = useBackupFolders();
    makeBackupKeys($this->root);

    $main = DB::connection()->getDatabaseName();
    $this->restoreDatabase = $main.'_restore';
    config(['backup.restore.database' => $this->restoreDatabase]);
    // The name comes from phpunit.xml, never from input.
    DB::statement("DROP DATABASE IF EXISTS \"{$this->restoreDatabase}\"");
    DB::statement("CREATE DATABASE \"{$this->restoreDatabase}\"");

    $user = User::factory()->staff()->create();
    $advance = advanceInAutoCheck(readyBorrower());
    foreach ([['principal_disbursed', 100000], ['repayment_received', -40000]] as [$type, $amount]) {
        DB::table('ledger_entries')->insert(['advance_id' => $advance->id, 'entry_type' => $type, 'amount_ngwee' => $amount, 'effective_date' => '2026-12-24', 'created_by' => $user->id]);
    }
});

afterEach(function (): void {
    DB::purge('backup_restore');
    DB::statement("DROP DATABASE IF EXISTS \"{$this->restoreDatabase}\"");
    removeBackupFolders($this->root);
});

function restoreDatabaseTables(string $database): int
{
    config(['database.connections.look' => ['url' => null, 'database' => $database] + Config::array('database.connections.pgsql')]);
    $tables = DB::connection('look')->table('pg_catalog.pg_tables')->where('schemaname', 'public')->count();
    DB::purge('look');

    return $tables;
}

it('makes a locked backup that restores to the same data', function (): void {
    Mail::fake();
    $path = Config::string('backup.path');
    File::makeDirectory("{$path}/2020-01-01-003000");
    File::makeDirectory("{$path}/not-a-backup");
    File::makeDirectory("{$path}/.partial-2020-01-01-003000");
    File::put("{$path}/.partial-2020-01-01-003000/database.dump", 'left behind');

    $this->artisan('app:backup', ['--check-restore' => true])->assertSuccessful();
    Mail::assertNothingSent();

    // The old backup and the leftovers went. A folder this app did not name stayed.
    $folders = finishedBackups();
    expect($folders)->toHaveCount(2)
        ->and(File::exists("{$path}/not-a-backup"))->toBeTrue()
        ->and(File::glob("{$path}/.partial-*"))->toBe([]);

    $folder = $folders[0];
    $files = array_map(fn ($file): string => $file->getFilename(), File::files($folder, true));
    sort($files);
    expect($files)->toBe(['SHA256SUMS', 'database.dump.gpg', 'documents.tar.gpg', 'settings.tar.gpg'])
        ->and(File::chmod($folder))->toBe('0700')
        ->and(File::chmod("{$folder}/database.dump.gpg"))->toBe('0600')
        ->and(Process::path($folder)->run(['sha256sum', '--check', '--quiet', 'SHA256SUMS'])->successful())->toBeTrue()
        ->and(File::get("{$folder}/settings.tar.gpg"))->not->toContain('fake-app-key')
        ->and(File::get("{$folder}/documents.tar.gpg"))->not->toContain('a fake document');

    // Either private key opens every file on its own.
    foreach (['settings.tar', 'documents.tar', 'database.dump'] as $file) {
        openBackupFile($this->root, "{$folder}/{$file}.gpg", "{$this->root}/{$file}");
        openBackupFile($this->root, "{$folder}/{$file}.gpg", "{$this->root}/company-{$file}", 'gpg-company');
        expect(hash_file('sha256', "{$this->root}/company-{$file}"))->toBe(hash_file('sha256', "{$this->root}/{$file}"));
    }

    $settings = app()->environmentFile();
    expect(Process::run(['tar', '-xOf', "{$this->root}/settings.tar", $settings])->output())->toContain('fake-app-key')
        ->and(Process::run(['tar', '-tf', "{$this->root}/settings.tar"])->output())->toContain('.env.migrate')
        ->and(Process::run(['tar', '-xOf', "{$this->root}/documents.tar", './kyc/fake.pdf'])->output())->toBe('a fake document')
        ->and(Process::run(['pg_restore', '--list', "{$this->root}/database.dump"])->output())->toContain('TABLE DATA public ledger_entries');

    // The restored copy never stays.
    expect(restoreDatabaseTables($this->restoreDatabase))->toBe(0)
        ->and(LastBackup::isGood())->toBeTrue()
        ->and(DB::table('ledger_entries')->count())->toBe(2);

    $this->get('/health')->assertJsonPath('checks.backup', 'ok');
});

it('notices when the restored copy differs from the database', function (): void {
    $dump = "{$this->root}/database.dump";
    Process::run(['pg_dump', '--format=custom', '--host='.Config::string('database.connections.pgsql.host'), "--file={$dump}", DB::connection()->getDatabaseName()])->throw();
    $contents = DatabaseContents::of(DB::connection());
    expect($contents)->toMatchArray(['ledger_entries' => '2', 'ledger principal_disbursed' => '1 entries, 100000 ngwee', 'ledger repayment_received' => '1 entries, -40000 ngwee']);

    $check = app(RestoreCheck::class);
    $check->run($dump, 'pgsql', $contents);

    $changed = ['ledger repayment_received' => '1 entries, -40001 ngwee'] + $contents;
    expect(fn () => $check->run($dump, 'pgsql', $changed))->toThrow(BackupFailed::class, 'the copy differs in ledger repayment_received')
        ->and(restoreDatabaseTables($this->restoreDatabase))->toBe(0);
});

it('keeps the backup but raises the alarm when the restore test fails', function (): void {
    Mail::fake();
    $path = Config::string('backup.path');
    File::makeDirectory("{$path}/2020-01-01-003000");
    // Pointing the test at the real database must never empty it.
    config(['backup.restore.database' => DB::connection()->getDatabaseName()]);

    $this->artisan('app:backup', ['--check-restore' => true])->assertFailed();

    expect(finishedBackups())->toHaveCount(2)
        ->and(DB::table('ledger_entries')->count())->toBe(2)
        ->and(LastBackup::isGood())->toBeFalse();
    Mail::assertSent(BackupFailedAlert::class, fn (BackupFailedAlert $mail): bool => $mail->hasTo('alerts@example.com') && $mail->step === BackupStep::RestoreCheck && $mail->reason === BackupReason::RestoreSettings);

    // An ordinary good backup does not clear the failed test or remove the older backups.
    $this->travel(1)->minutes();
    $this->artisan('app:backup')->assertSuccessful();
    expect(finishedBackups())->toHaveCount(3)->and(LastBackup::isGood())->toBeFalse();
    $this->get('/health')->assertStatus(503)->assertJsonPath('checks.backup', 'fail');

    config(['backup.restore.database' => $this->restoreDatabase]);
    $this->travel(1)->minutes();
    $this->artisan('app:backup', ['--check-restore' => true])->assertSuccessful();
    expect(LastBackup::isGood())->toBeTrue()->and(File::exists("{$path}/2020-01-01-003000"))->toBeFalse();
});

it('gives the real reason when a real tool fails', function (): void {
    Mail::fake();
    $goodKey = File::get("{$this->root}/company.asc");
    File::put("{$this->root}/company.asc", "-----BEGIN PGP PUBLIC KEY BLOCK-----\ndamaged\n");
    $this->artisan('app:backup')->assertFailed();
    Mail::assertSent(BackupFailedAlert::class, fn (BackupFailedAlert $mail): bool => $mail->step === BackupStep::Database && $mail->reason === BackupReason::KeyUnusable);

    File::put("{$this->root}/company.asc", $goodKey);
    config(['backup.restore.database' => 'dynamik_missing_restore']);
    $this->artisan('app:backup', ['--check-restore' => true])->assertFailed();
    Mail::assertSent(BackupFailedAlert::class, fn (BackupFailedAlert $mail): bool => $mail->step === BackupStep::RestoreCheck && $mail->reason === BackupReason::DatabaseMissing);
});
