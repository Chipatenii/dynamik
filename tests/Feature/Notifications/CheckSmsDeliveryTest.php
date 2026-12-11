<?php

declare(strict_types=1);

use App\Domain\Identity\Enums\OtpPurpose;
use App\Domain\Identity\Otp\OtpChallengeStore;
use App\Domain\Identity\Otp\OtpSms;
use App\Domain\Notifications\Contracts\SmsGateway;
use App\Domain\Notifications\Enums\NotificationStatus;
use App\Domain\Notifications\Exceptions\SmsProviderError;
use App\Domain\Notifications\Gateways\ExciteSmsGateway;
use App\Domain\Notifications\Jobs\CheckSmsDelivery;
use App\Domain\Notifications\Jobs\SendSms;
use App\Domain\Notifications\Models\NotificationLog;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

// SYSTEM_DESIGN.md section 7: ExciteSMS has no delivery callbacks, so CheckSmsDelivery asks
// 5 and 30 minutes after each SMS, until it is delivered. Fake key and numbers only.

beforeEach(function (): void {
    config(['sms.excitesms.api_key' => 'tests-only-key-not-real']);
    app()->instance(SmsGateway::class, app(ExciteSmsGateway::class));
    Http::preventStrayRequests();
    $this->travelTo(CarbonImmutable::parse('2026-12-12 09:00', 'Africa/Lusaka'));
});

function sentThroughExciteSms(): NotificationLog
{
    Http::fake(['https://gateway.excitesms.com/api/v3/sms/send' => Http::response(['status' => 'success', 'data' => ['uid' => 'RPTYZAAQ2C', 'status' => 'Delivered']])]);
    $challenge = app(OtpChallengeStore::class)->create(OtpPurpose::Registration, '+260970000124', null, true);
    (new SendSms(new OtpSms($challenge->id)))->handle(app(SmsGateway::class));

    return NotificationLog::query()->latest('id')->firstOrFail();
}

function exciteSmsStatus(string $status): void
{
    Http::fake(['https://gateway.excitesms.com/api/v3/sms/RPTYZAAQ2C' => Http::response(['status' => 'success', 'data' => ['uid' => 'RPTYZAAQ2C', 'status' => $status]])]);
}

it('keeps the message ID and asks about delivery 5 minutes later', function (): void {
    Queue::fake([CheckSmsDelivery::class]);

    $log = sentThroughExciteSms();

    expect($log->status)->toBe(NotificationStatus::Sent)
        ->and($log->provider_reference)->toBe('RPTYZAAQ2C');
    Queue::assertPushed(CheckSmsDelivery::class, fn (CheckSmsDelivery $job): bool => $job->notificationId === $log->id
        && $job->check === 0
        && $job->delay instanceof DateTimeInterface
        && CarbonImmutable::instance($job->delay)->equalTo(now()->addMinutes(5)));
});

it('marks the message delivered and asks no more', function (): void {
    Queue::fake([CheckSmsDelivery::class]);
    $log = sentThroughExciteSms();
    Queue::fake([CheckSmsDelivery::class]);
    exciteSmsStatus('Delivered');

    (new CheckSmsDelivery($log->id, 0))->handle(app(SmsGateway::class));

    $log->refresh();
    expect($log->status)->toBe(NotificationStatus::Delivered)
        ->and($log->provider_status)->toBe('Delivered')
        ->and($log->status_checked_at)->not->toBeNull();
    Queue::assertNothingPushed();
});

it('asks again at 30 minutes, then stops, while ExciteSMS gives another word', function (): void {
    Queue::fake([CheckSmsDelivery::class]);
    $log = sentThroughExciteSms();
    Queue::fake([CheckSmsDelivery::class]);
    exciteSmsStatus('Pending');

    (new CheckSmsDelivery($log->id, 0))->handle(app(SmsGateway::class));

    expect($log->refresh()->status)->toBe(NotificationStatus::Sent)
        ->and($log->provider_status)->toBe('Pending');
    Queue::assertPushed(CheckSmsDelivery::class, fn (CheckSmsDelivery $job): bool => $job->check === 1
        && CarbonImmutable::instance($job->delay)->equalTo($log->created_at?->addMinutes(30)));

    Queue::fake([CheckSmsDelivery::class]);
    (new CheckSmsDelivery($log->id, 1))->handle(app(SmsGateway::class));

    Queue::assertNothingPushed();
});

it('leaves the row as it was when the status check fails, so the job can retry', function (): void {
    Queue::fake([CheckSmsDelivery::class]);
    $log = sentThroughExciteSms();
    Http::fake(['*' => Http::response(['status' => 'error', 'message' => 'Unauthenticated.'], 500)]);

    expect(fn () => (new CheckSmsDelivery($log->id, 0))->handle(app(SmsGateway::class)))->toThrow(SmsProviderError::class)
        ->and($log->refresh()->status)->toBe(NotificationStatus::Sent)
        ->and($log->status_checked_at)->toBeNull();
});

it('does not check failed messages, or gateways that cannot say', function (): void {
    Queue::fake([CheckSmsDelivery::class]);
    $log = sentThroughExciteSms();
    $log->status = NotificationStatus::Failed;
    $log->save();

    (new CheckSmsDelivery($log->id, 0))->handle(app(SmsGateway::class));
    expect($log->refresh()->status_checked_at)->toBeNull();

    // The fake gateway used by the other tests cannot report delivery, so nothing is queued.
    app()->forgetInstance(SmsGateway::class);
    Queue::fake([CheckSmsDelivery::class]);
    $challenge = app(OtpChallengeStore::class)->create(OtpPurpose::Registration, '+260970000125', null, true);
    (new SendSms(new OtpSms($challenge->id)))->handle(app(SmsGateway::class));

    Queue::assertNothingPushed();
});
