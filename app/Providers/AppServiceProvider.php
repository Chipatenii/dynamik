<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domain\Identity\Enums\UserType;
use App\Domain\Identity\Models\Borrower;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Policies\BorrowerPolicy;
use App\Domain\Identity\Support\ZambianMobile;
use App\Domain\Kyc\Models\KycDocument;
use App\Domain\Kyc\Policies\KycDocumentPolicy;
use App\Domain\Notifications\Contracts\SmsGateway;
use App\Domain\Notifications\Gateways\FakeSmsGateway;
use App\Domain\Notifications\Gateways\LocalScreenSmsGateway;
use App\Domain\Notifications\Gateways\UnconfiguredSmsGateway;
use App\Http\Support\BorrowerFlows\PasswordResetFlow;
use App\Http\Support\FlowState;
use Carbon\CarbonImmutable;
use Illuminate\Auth\EloquentUserProvider;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\Hashing\Hasher;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use RuntimeException;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Error traces never include argument values, so a password, NRC or SMS code passed
        // to a function cannot reach a log (CLAUDE.md section 6, rule 13).
        ini_set('zend.exception_ignore_args', '1');

        $this->app->singleton(FakeSmsGateway::class);
        $this->app->singleton(SmsGateway::class, fn (Application $app): SmsGateway => match (self::smsDriver()) {
            'local-screen' => $app->make(LocalScreenSmsGateway::class),
            'fake' => $app->make(FakeSmsGateway::class),
            'unconfigured' => new UnconfiguredSmsGateway,
            default => throw new RuntimeException('Unknown SMS_DRIVER. Use unconfigured, local-screen or fake.'),
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        self::guardSmsDriver((string) $this->app->environment(), self::smsDriver());

        // CLAUDE.md section 9: dates are CarbonImmutable.
        Date::use(CarbonImmutable::class);
        Model::shouldBeStrict(! $this->app->isProduction());

        // The borrower guard only ever finds borrower users (CLAUDE.md section 6, rule 1).
        Auth::provider('borrowers', fn (Application $app): EloquentUserProvider => (new EloquentUserProvider($app->make(Hasher::class), User::class))
            ->withQuery(fn (Builder $query) => $query->where('type', UserType::Borrower->value)));

        Gate::policy(Borrower::class, BorrowerPolicy::class);
        Gate::policy(KycDocument::class, KycDocumentPolicy::class);

        $this->defineRateLimiters();
    }

    /**
     * SECURITY.md item 7. A route limiter answers with a 429 and the plain error page.
     * SMS codes also have the limits Innocent confirmed, inside RequestOtp and VerifyOtp,
     * and failed logins lock the account in LoginRequest.
     */
    private function defineRateLimiters(): void
    {
        // Every web request, per user or visitor.
        RateLimiter::for('web', static fn (Request $request): Limit => Limit::perMinute(120)
            ->by('web:'.(string) ($request->user('borrower')?->getAuthIdentifier() ?? $request->ip())));

        RateLimiter::for('login', static fn (Request $request): Limit => Limit::perMinute(5)
            ->by('login:'.self::phoneKey($request->string('phone')->toString()).'|'.$request->ip()));

        // The first request and every resend count against the same number.
        RateLimiter::for('password-reset', static function (Request $request): Limit {
            $phone = $request->routeIs('borrower.password.email')
                ? $request->string('phone')->toString()
                : (FlowState::get($request->session(), PasswordResetFlow::KEY, PasswordResetFlow::class)->phone ?? '');

            return Limit::perHour(3)->by('password-reset:'.self::phoneKey($phone));
        });

        RateLimiter::for('uploads', static fn (Request $request): Limit => Limit::perHour(Config::integer('kyc.uploads_per_hour'))
            ->by('uploads:'.(string) $request->user('borrower')?->getAuthIdentifier()));

        // Not in SECURITY.md's table, kept as extra protection.
        RateLimiter::for('loan-estimator', static fn (Request $request): Limit => Limit::perMinute(30)->by((string) $request->ip()));
        RateLimiter::for('borrower-register', static fn (Request $request): Limit => Limit::perMinutes(15, 10)->by((string) $request->ip()));
        RateLimiter::for('otp-verify', static fn (Request $request): Limit => Limit::perMinute(10)->by((string) $request->ip()));
    }

    // A number counts once however it is typed. Anything else counts as typed.
    private static function phoneKey(string $input): string
    {
        return hash('sha256', ZambianMobile::normalise($input) ?? $input);
    }

    /**
     * Codes shown on screen or kept in memory must never reach staging or production.
     */
    public static function guardSmsDriver(string $environment, string $driver): void
    {
        if ($driver === 'local-screen' && $environment !== 'local') {
            throw new RuntimeException('SMS_DRIVER=local-screen only works with APP_ENV=local.');
        }

        if ($driver === 'fake' && $environment !== 'testing') {
            throw new RuntimeException('SMS_DRIVER=fake only works with APP_ENV=testing.');
        }
    }

    private static function smsDriver(): string
    {
        return Config::string('sms.driver');
    }
}
