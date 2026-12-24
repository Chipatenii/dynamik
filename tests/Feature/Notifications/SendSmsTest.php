<?php

declare(strict_types=1);

use App\Domain\Identity\Enums\OtpPurpose;
use App\Domain\Identity\Otp\OtpChallengeStore;
use App\Domain\Identity\Otp\OtpSms;
use App\Domain\Notifications\Contracts\SmsGateway;
use App\Domain\Notifications\Enums\NotificationStatus;
use App\Domain\Notifications\Gateways\FakeSmsGateway;
use App\Domain\Notifications\Gateways\LocalScreenSmsGateway;
use App\Domain\Notifications\Gateways\UnconfiguredSmsGateway;
use App\Domain\Notifications\Jobs\SendSms;
use App\Domain\Notifications\Models\NotificationLog;
use App\Providers\AppServiceProvider;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;

uses(RefreshDatabase::class);

const SMS_PHONE = '+260970000666';

function otpJobFor(OtpPurpose $purpose = OtpPurpose::Registration, bool $deliver = true): SendSms
{
    $challenge = app(OtpChallengeStore::class)->create($purpose, SMS_PHONE, null, $deliver);

    return new SendSms(new OtpSms($challenge->id));
}

it('records a failed send and lets the queue retry it', function (): void {
    app(FakeSmsGateway::class)->failNext = true;
    $job = otpJobFor();

    expect(fn () => $job->handle(app(SmsGateway::class)))->toThrow(RuntimeException::class);

    expect(NotificationLog::query()->sole()->status)->toBe(NotificationStatus::Failed);
});

it('sends the code on the retry after a failure', function (): void {
    app(FakeSmsGateway::class)->failNext = true;
    $job = otpJobFor();

    try {
        $job->handle(app(SmsGateway::class));
    } catch (RuntimeException) {
        // The queue would retry the same job.
    }

    $job->handle(app(SmsGateway::class));

    expect(app(FakeSmsGateway::class)->sent)->toHaveCount(1)
        ->and(NotificationLog::query()->orderBy('id')->pluck('status')->all())->toBe([NotificationStatus::Failed, NotificationStatus::Sent]);
});

it('does not send the same code twice when a job runs again after success', function (): void {
    $job = otpJobFor();

    $job->handle(app(SmsGateway::class));
    $job->handle(app(SmsGateway::class));

    expect(app(FakeSmsGateway::class)->sent)->toHaveCount(1);
});

it('sends nothing once the code has expired', function (): void {
    $job = otpJobFor();

    $this->travel(11)->minutes();
    $job->handle(app(SmsGateway::class));

    expect(app(FakeSmsGateway::class)->sent)->toBe([])
        ->and(NotificationLog::query()->count())->toBe(0);
});

it('sends nothing for a number without an account during a password reset', function (): void {
    otpJobFor(OtpPurpose::PasswordReset, deliver: false)->handle(app(SmsGateway::class));

    expect(app(FakeSmsGateway::class)->sent)->toBe([]);
});

it('refuses to send while no SMS provider is configured', function (): void {
    (new UnconfiguredSmsGateway)->send(SMS_PHONE, '123456');
})->throws(RuntimeException::class, 'No SMS provider is configured.');

it('refuses to start with a development SMS driver in the wrong environment', function (string $environment, string $driver): void {
    AppServiceProvider::guardSmsDriver($environment, $driver);
})->with([
    ['production', 'local-screen'],
    ['staging', 'local-screen'],
    ['testing', 'local-screen'],
    ['production', 'fake'],
    ['local', 'fake'],
])->throws(RuntimeException::class);

it('starts with each SMS driver in its own environment', function (string $environment, string $driver): void {
    expect(fn () => AppServiceProvider::guardSmsDriver($environment, $driver))->not->toThrow(RuntimeException::class);
})->with([
    ['local', 'local-screen'],
    ['testing', 'fake'],
    ['production', 'unconfigured'],
    ['staging', 'unconfigured'],
]);

it('shows the code on screen only in local development', function (): void {
    $this->withoutVite();
    // Outside the testing environment Laravel checks CSRF tokens again, which this test does not send.
    $this->withoutMiddleware(ValidateCsrfToken::class);
    $this->app['env'] = 'local';
    config(['sms.driver' => 'local-screen']);
    $this->app->forgetInstance(SmsGateway::class);

    $this->post('/app/register', [
        'name' => 'Test Borrower',
        'nrc' => '000666/00/0',
        'phone' => '0970000666',
        'password' => 'a-long-test-password1',
        'password_confirmation' => 'a-long-test-password1',
        'employer_id' => (string) signUpEmployerId(),
        'employee_number' => 'EMP-0777',
    ]);

    $code = app(LocalScreenSmsGateway::class)->latestFor(SMS_PHONE);

    expect($code)->toMatch('/^\d{6}$/');

    $this->get('/app/register/verify')->assertInertia(fn (AssertableInertia $page) => $page->where('localCode', $code));

    $this->app['env'] = 'testing';

    $this->get('/app/register/verify')->assertInertia(fn (AssertableInertia $page) => $page->where('localCode', null));
});
