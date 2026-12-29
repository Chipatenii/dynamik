<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domain\Applications\Models\Advance;
use App\Domain\Applications\Models\AdvanceDocument;
use App\Domain\Applications\Policies\AdvanceDocumentPolicy;
use App\Domain\Applications\Policies\AdvancePolicy;
use App\Domain\Employers\Models\EmployerApplication;
use App\Domain\Employers\Models\EmployerDocument;
use App\Domain\Employers\Models\EmployerUser;
use App\Domain\Employers\Policies\EmployerApplicationPolicy;
use App\Domain\Employers\Policies\EmployerDocumentPolicy;
use App\Domain\Identity\Enums\Portal;
use App\Domain\Identity\Enums\UserType;
use App\Domain\Identity\Models\Borrower;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Policies\BorrowerPolicy;
use App\Domain\Identity\Support\EmailCodes;
use App\Domain\Identity\Support\LoginName;
use App\Domain\Identity\Support\StaffAccounts;
use App\Domain\Kyc\Models\KycDocument;
use App\Domain\Kyc\Policies\KycDocumentPolicy;
use App\Domain\Notifications\Contracts\SmsGateway;
use App\Domain\Notifications\Gateways\ExciteSmsGateway;
use App\Domain\Notifications\Gateways\FakeSmsGateway;
use App\Domain\Notifications\Gateways\LocalScreenSmsGateway;
use App\Domain\Notifications\Gateways\MicrosoftGraphMail;
use App\Domain\Notifications\Gateways\UnconfiguredSmsGateway;
use App\Domain\Payouts\Contracts\PayoutGateway;
use App\Domain\Payouts\Gateways\ManualPayoutGateway;
use App\Http\Middleware\SignOutWhenIdle;
use App\Http\Support\BorrowerFlows\PasswordResetFlow;
use App\Http\Support\FlowState;
use App\Http\Support\PortalFlows\PortalLoginFlow;
use Carbon\CarbonImmutable;
use Illuminate\Auth\EloquentUserProvider;
use Illuminate\Auth\Events\Login;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\Hashing\Hasher;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Mail\MailManager;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use RuntimeException;
use Spatie\Activitylog\Models\Activity;
use Symfony\Component\Mailer\Bridge\MicrosoftGraph\Transport\MicrosoftGraphApiTransport;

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
            'excitesms' => $app->make(ExciteSmsGateway::class),
            'local-screen' => $app->make(LocalScreenSmsGateway::class),
            'fake' => $app->make(FakeSmsGateway::class),
            'unconfigured' => new UnconfiguredSmsGateway,
            default => throw new RuntimeException('Unknown SMS_DRIVER. Use excitesms, unconfigured, local-screen or fake.'),
        });

        // SYSTEM_DESIGN.md section 6.5: payouts go to the accounts queue until the ZynlePay
        // adapter (PHASES.md P1-C7) is switched on.
        $this->app->bind(PayoutGateway::class, ManualPayoutGateway::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        self::guardSmsDriver((string) $this->app->environment(), self::smsDriver());
        EmailCodes::guardMailer(
            (string) $this->app->environment(),
            EmailCodes::enabled(),
            Config::string('mail.default'),
            MicrosoftGraphMail::isConfigured(Config::get('mail.mailers.microsoft-graph')),
        );

        $this->callAfterResolving('mail.manager', fn (MailManager $mail): MailManager => $mail->extend(
            MicrosoftGraphMail::MAILER,
            fn (array $config): MicrosoftGraphApiTransport => MicrosoftGraphMail::transport($config),
        ));

        // CLAUDE.md section 9: dates are CarbonImmutable.
        Date::use(CarbonImmutable::class);
        Model::shouldBeStrict(! $this->app->isProduction());

        // The borrower guard only ever finds borrower users (CLAUDE.md section 6, rule 1).
        Auth::provider('borrowers', fn (Application $app): EloquentUserProvider => (new EloquentUserProvider($app->make(Hasher::class), User::class))
            ->withQuery(fn (Builder $query) => $query->where('type', UserType::Borrower->value)));

        // The staff guard only ever finds staff users.
        Auth::provider('staff', fn (Application $app): EloquentUserProvider => (new EloquentUserProvider($app->make(Hasher::class), User::class))
            ->withQuery(fn (Builder $query) => $query->where('type', UserType::Staff->value)));

        // The employer guard only ever finds employer portal users.
        Auth::provider('employers', fn (Application $app): EloquentUserProvider => (new EloquentUserProvider($app->make(Hasher::class), User::class))
            ->withQuery(fn (Builder $query) => $query->where('type', UserType::Employer->value)));

        Gate::policy(Borrower::class, BorrowerPolicy::class);
        Gate::policy(KycDocument::class, KycDocumentPolicy::class);
        Gate::policy(Advance::class, AdvancePolicy::class);
        Gate::policy(AdvanceDocument::class, AdvanceDocumentPolicy::class);
        Gate::policy(EmployerApplication::class, EmployerApplicationPolicy::class);
        Gate::policy(EmployerDocument::class, EmployerDocumentPolicy::class);

        // Any active staff member may open the staff portal's own pages, such as their
        // sessions. Everything else needs a role's permission (SECURITY.md item 5).
        Gate::define('use-staff-portal', static fn (User $user): bool => $user->type === UserType::Staff && $user->is_active);

        // An active employer user linked to an employer may use the employer portal. What
        // they see is limited to that employer's staff by the employer scope.
        Gate::define('use-employer-portal', static fn (User $user): bool => $user->type === UserType::Employer
            && $user->is_active
            && EmployerUser::query()->where('user_id', $user->id)->exists());

        // SECURITY.md item 2: each login starts its portal's idle clock afresh.
        Event::listen(Login::class, SignOutWhenIdle::loggedIn(...));

        // Staff pages name a staff member by ID. Only staff accounts are ever found.
        Route::bind('member', static fn (string $value): User => StaffAccounts::find((int) $value) ?? abort(404));

        $this->defineRateLimiters();

        // SYSTEM_DESIGN.md section 8, Audit: every activity entry records the IP address
        // of the request that caused it. Console commands have no visitor to record.
        Activity::saving(static function (Activity $activity): void {
            if (App::runningInConsole() && ! App::runningUnitTests()) {
                return;
            }

            $activity->properties = ($activity->properties ?? collect())->put('ip', request()->ip());
        });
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
            ->by('web:'.(string) ($request->user('borrower')?->getAuthIdentifier() ?? $request->user('staff')?->getAuthIdentifier() ?? $request->user('employer')?->getAuthIdentifier() ?? $request->ip())));

        RateLimiter::for('login', static fn (Request $request): Limit => Limit::perMinute(5)
            ->by('login:'.self::loginNameKey($request->string('phone')->toString()).'|'.$request->ip()));

        // The first request and every resend count against the same number or email address.
        RateLimiter::for('password-reset', static function (Request $request): Limit {
            $loginName = $request->routeIs('borrower.password.email')
                ? $request->string('phone')->toString()
                : (FlowState::get($request->session(), PasswordResetFlow::KEY, PasswordResetFlow::class)->loginName ?? '');

            return Limit::perHour(3)->by('password-reset:'.self::loginNameKey($loginName));
        });

        // Staff and employer logins: 5 a minute per email address and visitor, 3 reset emails
        // an hour per address, and 5 2FA codes a minute per pending login.
        foreach (Portal::cases() as $portal) {
            $name = $portal->value;
            $email = static fn (Request $request): string => hash('sha256', strtolower(trim($request->string('email')->toString())));

            RateLimiter::for("{$name}-login", static fn (Request $request): Limit => Limit::perMinute(5)->by("{$name}-login:".$email($request).'|'.$request->ip()));
            RateLimiter::for("{$name}-password-reset", static fn (Request $request): Limit => Limit::perHour(3)->by("{$name}-password-reset:".$email($request)));
            RateLimiter::for("{$name}-reset-submit", static fn (Request $request): Limit => Limit::perMinute(10)->by("{$name}-reset-submit:".$request->ip()));
            RateLimiter::for("{$name}-two-factor", static fn (Request $request): Limit => Limit::perMinute(5)
                ->by("{$name}-two-factor:".(string) (FlowState::get($request->session(), PortalLoginFlow::key($portal), PortalLoginFlow::class)->userId ?? $request->ip())));
        }

        RateLimiter::for('uploads', static fn (Request $request): Limit => Limit::perHour(Config::integer('kyc.uploads_per_hour'))
            ->by('uploads:'.(string) $request->user('borrower')?->getAuthIdentifier()));

        // SECURITY.md item 7: 5 applications an hour per borrower.
        RateLimiter::for('application-submit', static fn (Request $request): Limit => Limit::perHour(5)
            ->by('application-submit:'.(string) $request->user('borrower')?->getAuthIdentifier()));
        // The same limit as the public estimator, for the charges on the application form.
        RateLimiter::for('application-quote', static fn (Request $request): Limit => Limit::perMinute(30)
            ->by('application-quote:'.(string) $request->user('borrower')?->getAuthIdentifier()));

        // The uptime monitor's checks of /health (P1-12).
        RateLimiter::for('health', static fn (Request $request): Limit => Limit::perMinute(60)->by('health:'.(string) $request->ip()));

        // Not in SECURITY.md's table, kept as extra protection.
        RateLimiter::for('loan-estimator', static fn (Request $request): Limit => Limit::perMinute(30)->by((string) $request->ip()));
        // Each PDF takes real work to make (PHASES.md P2-12 and P2-16).
        RateLimiter::for('borrower-documents', static fn (Request $request): Limit => Limit::perMinute(10)
            ->by('borrower-documents:'.(string) $request->user('borrower')?->getAuthIdentifier()));
        // Report files, by staff member (PHASES.md P2-14).
        RateLimiter::for('report-downloads', static fn (Request $request): Limit => Limit::perMinute(10)
            ->by('report-downloads:'.(string) $request->user('staff')?->getAuthIdentifier()));
        RateLimiter::for('borrower-register', static fn (Request $request): Limit => Limit::perMinutes(15, 10)->by((string) $request->ip()));
        RateLimiter::for('otp-verify', static fn (Request $request): Limit => Limit::perMinute(10)->by((string) $request->ip()));
        // Employer self-registration (DYN-CR-002): the same limit as borrower sign-up.
        RateLimiter::for('employer-register', static fn (Request $request): Limit => Limit::perMinutes(15, 10)->by((string) $request->ip()));
    }

    // A number or email address counts once however it is typed.
    private static function loginNameKey(string $input): string
    {
        return hash('sha256', LoginName::normalise($input));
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
