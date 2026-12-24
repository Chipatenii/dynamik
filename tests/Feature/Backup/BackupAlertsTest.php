<?php

declare(strict_types=1);

use App\Mail\BackupFailedAlert;
use App\Support\Backup\BackupReason;
use App\Support\Backup\BackupStep;
use App\Support\Backup\LastBackup;
use App\Support\LusakaTime;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Process\Exceptions\ProcessTimedOutException;
use Illuminate\Process\ProcessResult;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Process;
use Symfony\Component\Process\Exception\ProcessTimedOutException as SymfonyTimeout;
use Symfony\Component\Process\Process as SymfonyProcess;

// PHASES.md P1-01, SYSTEM_DESIGN.md sections 7 and 9.

beforeEach(function (): void {
    Mail::fake();
    $this->root = useBackupFolders();
});

afterEach(function (): void {
    File::deleteDirectory($this->root);
});

it('does nothing while backups are switched off', function (): void {
    Process::fake();
    config(['backup.enabled' => false]);

    $this->artisan('app:backup')->expectsOutputToContain('no backup was made')->assertSuccessful();

    Process::assertNothingRan();
    $this->get('/health')->assertJsonMissingPath('checks.backup');
});

it('emails the alert address and leaves nothing behind when a step fails', function (): void {
    Log::spy();
    Process::fake(['*' => Process::result(output: 'fake row 000000/00/0', errorOutput: 'fake row 000000/00/0', exitCode: 1)]);

    $this->artisan('app:backup')
        ->doesntExpectOutputToContain('000000/00/0')
        ->assertFailed();

    Mail::assertSent(BackupFailedAlert::class, 1);
    Mail::assertSent(BackupFailedAlert::class, fn (BackupFailedAlert $mail): bool => $mail->hasTo('alerts@example.com') && $mail->step === BackupStep::Database);
    // The output of the tools can quote borrower data, so it is never logged.
    Log::shouldHaveReceived('error')->once()->with('The backup failed.', ['step' => 'database', 'reason' => 'unknown', 'detail' => 'pg_dump stopped with exit code 1']);
    expect(File::directories("{$this->root}/backups"))->toBe([])
        ->and(File::glob("{$this->root}/backups/.partial-*"))->toBe([])
        ->and(LastBackup::finishedAt())->toBeNull();
});

it('stops before copying anything when a setting is wrong', function (string $setting, string $value): void {
    Process::fake();
    config([$setting => $value]);

    $this->artisan('app:backup')->assertFailed();

    Process::assertNothingRan();
    Mail::assertSent(BackupFailedAlert::class, fn (BackupFailedAlert $mail): bool => $mail->step === BackupStep::Settings);
})->with([
    'no folder' => ['backup.path', '/does/not/exist'],
    'no developer key' => ['backup.public_keys.developer', '/does/not/exist.asc'],
    'no company key' => ['backup.public_keys.company', '/does/not/exist.asc'],
]);

it('refuses the same key twice', function (): void {
    Process::fake();
    File::copy("{$this->root}/developer.asc", "{$this->root}/company.asc");

    $this->artisan('app:backup')->assertFailed();
    Process::assertNothingRan();
});

it('refuses a file that holds the private key', function (): void {
    Process::fake();
    File::append("{$this->root}/company.asc", "-----BEGIN PGP PRIVATE KEY BLOCK-----\n");

    $this->artisan('app:backup')->assertFailed();
    Process::assertNothingRan();
});

it('never runs two backups at once', function (): void {
    Process::fake();
    Cache::lock('backup:running', 60)->get();

    $this->artisan('app:backup')->assertFailed();

    Process::assertNothingRan();
    Mail::assertSent(BackupFailedAlert::class, fn (BackupFailedAlert $mail): bool => $mail->step === BackupStep::Lock);
});

it('fails loudly when there is no alert address', function (): void {
    Process::fake(['*' => Process::result(exitCode: 1)]);
    config(['monitoring.alert_email' => null]);

    $this->artisan('app:backup')->expectsOutputToContain('ALERT_EMAIL is not set')->assertFailed();
    Mail::assertNothingSent();
});

it('reports the backup on the health page until it is 26 hours old', function (): void {
    $this->get('/health')->assertStatus(503)->assertJsonPath('checks.backup', 'fail');

    $this->freezeSecond();
    LastBackup::recordFinished();
    $this->travel(26)->hours();
    $this->get('/health')->assertJsonPath('checks.backup', 'ok');

    $this->travel(1)->minutes();
    $this->get('/health')->assertJsonPath('checks.backup', 'fail');
});

it('runs every night at 02:30 in Lusaka and tests a restore on Sundays', function (): void {
    $events = collect(app(Schedule::class)->events());
    $nightly = $events->firstWhere('description', 'BackupDatabase');
    $sunday = $events->firstWhere('description', 'BackupDatabaseWithRestoreCheck');

    expect($nightly?->expression)->toBe('30 2 * * 1,2,3,4,5,6')
        ->and($nightly?->timezone)->toBe('Africa/Lusaka')
        ->and($sunday?->expression)->toBe('30 2 * * 0')
        ->and($sunday?->timezone)->toBe('Africa/Lusaka')
        ->and((string) $sunday?->command)->toContain('app:backup --check-restore');
});

it('gives the reason for each error it knows, and never the error itself', function (string $error, int $exitCode, BackupReason $reason): void {
    Process::fake(['*' => Process::result(errorOutput: "{$error} fake row 000000/00/0", exitCode: $exitCode)]);

    $this->artisan('app:backup')
        ->expectsOutputToContain($reason->alert())
        ->doesntExpectOutputToContain('000000/00/0')
        ->assertFailed();

    Mail::assertSent(BackupFailedAlert::class, function (BackupFailedAlert $mail) use ($reason, $exitCode): bool {
        $html = $mail->render();

        return $mail->reason === $reason
            && str_contains($html, e($reason->alert()))
            && str_contains($html, "pg_dump stopped with exit code {$exitCode}")
            && ! str_contains($html, '000000/00/0');
    });
})->with([
    'disk full' => ['pg_dump: error: could not write to file: No space left on device', 1, BackupReason::DiskFull],
    'wrong password' => ['connection to server at "127.0.0.1", port 5432 failed: FATAL:  password authentication failed for user "x"', 1, BackupReason::DatabaseLogin],
    'no such database' => ['connection to server at "127.0.0.1", port 5432 failed: FATAL:  database "x" does not exist', 1, BackupReason::DatabaseMissing],
    'database down' => ['connection to server at "127.0.0.1", port 5432 failed: Connection refused', 1, BackupReason::DatabaseUnreachable],
    'table not allowed' => ['pg_dump: error: query failed: ERROR:  permission denied for table x', 1, BackupReason::DatabasePermission],
    'folder not allowed' => ['pg_dump: error: could not open output file: Permission denied', 1, BackupReason::FilePermission],
    'older client' => ['pg_dump: error: aborting because of server version mismatch', 1, BackupReason::DatabaseVersion],
    'bad key' => ['gpg: x.asc: skipped: Unusable public key', 2, BackupReason::KeyUnusable],
    'not installed' => ['sh: 1: exec: pg_dump: not found', 127, BackupReason::ToolMissing],
    'killed' => ['', 137, BackupReason::OutOfMemory],
    'anything else' => ['something new', 1, BackupReason::Unknown],
]);

it('says when a step took too long', function (): void {
    Process::fake(fn () => throw new ProcessTimedOutException(
        new SymfonyTimeout(new SymfonyProcess(['pg_dump']), SymfonyTimeout::TYPE_GENERAL),
        new ProcessResult(new SymfonyProcess(['pg_dump'])),
    ));

    $this->artisan('app:backup')->assertFailed();

    Mail::assertSent(BackupFailedAlert::class, fn (BackupFailedAlert $mail): bool => $mail->step === BackupStep::Database && $mail->reason === BackupReason::TimedOut);
});

it('still emails the reason when the database holding the lock and the dates is down', function (): void {
    Process::fake();
    // Nothing listens on port 1, so this is a real refused connection.
    config([
        'database.connections.down' => ['url' => null, 'host' => '127.0.0.1', 'port' => 1] + config('database.connections.pgsql'),
        'cache.default' => 'database',
        'cache.stores.database.connection' => 'down',
        'cache.stores.database.lock_connection' => 'down',
    ]);
    Cache::forgetDriver('database');

    $this->artisan('app:backup')->assertFailed();

    Mail::assertSent(BackupFailedAlert::class, fn (BackupFailedAlert $mail): bool => $mail->reason === BackupReason::DatabaseUnreachable
        && str_contains($mail->render(), 'could not be read'));
});

it('writes the alert in plain words', function (): void {
    LastBackup::recordFinished();
    $this->travelTo(now());
    config(['backup.path' => '/does/not/exist']);

    $this->artisan('app:backup')->assertFailed();

    Mail::assertSent(BackupFailedAlert::class, function (BackupFailedAlert $mail): bool {
        $html = $mail->render();

        return str_contains($html, 'failed while reading the backup settings')
            && str_contains($html, 'the backup folder is missing or the app cannot write to it')
            && str_contains($html, 'The last good backup finished on '.LusakaTime::formatForText(CarbonImmutable::now()))
            && str_contains($html, 'Dynamik Credit Solutions Limited');
    });

    foreach ([...BackupStep::cases(), ...BackupReason::cases()] as $case) {
        expect($case->alert())->not->toContain('monitoring.');
    }
});
