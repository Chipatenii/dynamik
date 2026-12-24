<?php

declare(strict_types=1);

use App\Mail\BackupFailedAlert;
use App\Support\Backup\BackupStep;
use App\Support\Backup\LastBackup;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Process;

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
    Log::shouldHaveReceived('error')->once()->with('The backup failed.', ['step' => 'database', 'reason' => 'pg_dump stopped with exit code 1']);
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

it('writes the alert in plain words with no borrower data', function (): void {
    $never = (new BackupFailedAlert(BackupStep::Database, null))->render();
    $before = (new BackupFailedAlert(BackupStep::RestoreCheck, CarbonImmutable::parse('2026-12-23 23:30', 'UTC')))->render();

    expect($never)->toContain('failed while copying the database')->toContain('No good backup has finished yet')
        ->and($before)->toContain('the test restore of the copy failed')->toContain('24 December 2026')->toContain('Dynamik Credit Solutions Limited');

    foreach (BackupStep::cases() as $step) {
        expect($step->alert())->not->toContain('monitoring.');
    }
});
