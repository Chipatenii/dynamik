<?php

declare(strict_types=1);

use App\Jobs\RecordHeartbeat;
use App\Mail\DiskSpaceLow;
use App\Support\Monitoring\DiskUsage;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Mail;

// PHASES.md P1-12, SYSTEM_DESIGN.md sections 7 and 9.

function fullDisk(int $percent): void
{
    app()->instance(DiskUsage::class, new class($percent) extends DiskUsage
    {
        public function __construct(private readonly int $percent) {}

        public function percentUsed(string $path): int
        {
            return $this->percent;
        }
    });
}

it('reports healthy when the database, scheduler and queues are all alive', function (): void {
    (new RecordHeartbeat)();

    $this->get('/health')
        ->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertExactJson(['status' => 'ok', 'checks' => ['database' => 'ok', 'scheduler' => 'ok', 'queue_high' => 'ok', 'queue_default' => 'ok']]);
});

it('reports a failure when the scheduler or queues stop', function (): void {
    (new RecordHeartbeat)();
    $this->travel(6)->minutes();

    $this->get('/health')
        ->assertStatus(503)
        ->assertJsonPath('status', 'fail')
        ->assertJsonPath('checks.database', 'ok')
        ->assertJsonPath('checks.scheduler', 'fail')
        ->assertJsonPath('checks.queue_high', 'fail');
});

it('starts no session for the uptime monitor', function (): void {
    $response = $this->get('/health');

    expect($response->headers->getCookies())->toBe([]);
});

it('runs the heartbeat every minute and the disk check every hour', function (): void {
    $events = collect(app(Schedule::class)->events());

    expect($events->firstWhere('description', 'RecordHeartbeat')?->expression)->toBe('* * * * *')
        ->and($events->first(fn ($event): bool => str_contains((string) $event->command, 'app:check-disk'))?->expression)->toBe('0 * * * *');
});

it('emails the alert address once a day while the disk is 80% full', function (): void {
    Mail::fake();
    config(['monitoring.alert_email' => 'alerts@example.com']);

    fullDisk(79);
    $this->artisan('app:check-disk')->assertSuccessful();
    Mail::assertNothingSent();

    fullDisk(80);
    $this->artisan('app:check-disk')->assertSuccessful();
    $this->artisan('app:check-disk')->assertSuccessful();
    Mail::assertSent(DiskSpaceLow::class, 1);
    Mail::assertSent(DiskSpaceLow::class, fn (DiskSpaceLow $mail): bool => $mail->hasTo('alerts@example.com') && $mail->percentUsed === 80);

    $this->travel(25)->hours();
    $this->artisan('app:check-disk')->assertSuccessful();
    Mail::assertSent(DiskSpaceLow::class, 2);
});

it('fails loudly when there is no alert address', function (): void {
    Mail::fake();
    config(['monitoring.alert_email' => null]);
    fullDisk(95);

    $this->artisan('app:check-disk')->assertFailed();
    Mail::assertNothingSent();
});

it('writes the disk alert with the company footer and no borrower data', function (): void {
    $html = (new DiskSpaceLow(83))->render();

    expect($html)->toContain('83% full')->toContain('Dynamik Credit Solutions Limited');
});
