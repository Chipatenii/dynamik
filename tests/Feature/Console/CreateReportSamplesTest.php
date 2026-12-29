<?php

declare(strict_types=1);

use App\Domain\Applications\Enums\AdvanceStatus;
use App\Domain\Applications\Models\Advance;
use App\Domain\Applications\Notifications\AdvanceUpdateMail;
use App\Domain\Collections\Jobs\BuildDeductionSchedules;
use App\Domain\Collections\Jobs\MarkOverdueAdvances;
use App\Domain\Collections\Jobs\SendRepaymentReminders;
use App\Domain\Collections\Notifications\DeductionListMail;
use App\Domain\EmployerPayments\Notifications\RemittanceMail;
use App\Domain\EmployerPayments\Support\EmployerBalance;
use App\Domain\Employers\Models\Employer;
use App\Domain\Identity\Enums\StaffRole;
use App\Domain\Identity\Enums\UserType;
use App\Domain\Identity\Models\Borrower;
use App\Domain\Identity\Models\User;
use App\Domain\Ledger\Enums\LedgerEntryType;
use App\Domain\Ledger\Models\LedgerEntry;
use App\Domain\Ledger\Support\Ledger;
use App\Domain\Notifications\Gateways\FakeSmsGateway;
use App\Domain\Notifications\Models\NotificationLog;
use App\Domain\Reporting\Data\ReportFilters;
use App\Domain\Reporting\Enums\ReportType;
use App\Domain\Reporting\Support\Reports;
use App\Support\LusakaTime;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

uses(RefreshDatabase::class);

// Sample advances for the staff reports on staging (PHASES.md P2-14). Fake data only.

function reportSampleAccountsUser(): User
{
    $user = staffMember(StaffRole::Accounts);
    $user->email = 'test.accounts@example.com';
    $user->save();

    return $user;
}

it('fills every report, with a ledger that adds up, whatever day it runs on', function (string $now): void {
    $this->travelTo(CarbonImmutable::parse($now, 'Africa/Lusaka'));
    reportSampleAccountsUser();

    $this->artisan('app:create-report-samples')->assertSuccessful();

    expect(now()->setTimezone('Africa/Lusaka')->format('Y-m-d H:i'))->toBe($now)
        ->and(Borrower::query()->count())->toBe(12)
        ->and(Employer::query()->count())->toBe(3)
        ->and(Advance::query()->count())->toBeGreaterThanOrEqual(19)
        ->and(Advance::query()->where('status', AdvanceStatus::Overdue->value)->count())->toBe(5)
        ->and(Advance::query()->where('status', AdvanceStatus::Repaid->value)->count())->toBeGreaterThanOrEqual(8)
        ->and(LedgerEntry::query()->where('entry_type', LedgerEntryType::PenaltyCharged->value)->exists())->toBeTrue()
        ->and(LedgerEntry::query()->whereDate('effective_date', '>', LusakaTime::today()->toDateString())->exists())->toBeFalse()
        ->and(EmployerBalance::owed((int) Employer::query()->where('name', 'Test Report Schools Limited')->value('id'))->isPositive())->toBeTrue();

    foreach (ReportType::cases() as $type) {
        expect(Reports::build(new ReportFilters($type, null, null, null))->count)->toBeGreaterThan(0, $type->value);
    }

    Advance::query()->where('status', AdvanceStatus::Repaid->value)->each(fn (Advance $advance) => expect(Ledger::balance($advance->id)->isZero())->toBeTrue());
    $this->artisan('app:reconcile-ledger')->assertSuccessful();
})->with([
    'late in the month' => '2026-12-29 11:00',
    'the first of the month' => '2027-01-01 08:30',
    'the 10th' => '2027-02-10 09:00',
    'the end of a short month' => '2027-02-28 23:30',
    'just after a short month' => '2027-03-01 00:10',
    'a payday' => '2027-03-25 06:00',
    'a leap day' => '2028-02-29 12:00',
    'the end of a long month' => '2027-08-31 12:00',
]);

it('sends nothing to anyone while it runs, or to the sample people later', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-29 11:00', 'Africa/Lusaka'));
    reportSampleAccountsUser();
    // Queued messages land in the jobs table, and anything sent at once in the array mailer.
    Config::set('queue.default', 'database');

    $this->artisan('app:create-report-samples')->assertSuccessful();

    expect(DB::table('jobs')->count())->toBe(0)
        ->and(Config::get('queue.default'))->toBe('database')
        ->and(User::query()->where('type', '<>', UserType::Staff->value)->where('is_active', true)->exists())->toBeFalse();
    $mailer = Mail::mailer('array')->getSymfonyTransport();
    expect($mailer)->toBeInstanceOf(ArrayTransport::class)->and($mailer->messages()->count())->toBe(0);

    // The nightly jobs over the next weeks, run for real.
    Config::set('queue.default', 'sync');
    Mail::fake();

    for ($day = 1; $day <= 40; $day++) {
        $this->travel(1)->days();
        MarkOverdueAdvances::dispatchSync();
        BuildDeductionSchedules::dispatchSync();
        SendRepaymentReminders::dispatchSync();
    }

    $sample = User::query()->where('type', '<>', UserType::Staff->value)->pluck('email')->filter()->all();
    expect(app(FakeSmsGateway::class)->sent)->toBe([])
        ->and(NotificationLog::query()->exists())->toBeFalse();

    foreach ([AdvanceUpdateMail::class, DeductionListMail::class, RemittanceMail::class] as $class) {
        Mail::assertNotQueued($class, fn (Mailable $mail): bool => collect($sample)->contains(fn (string $email): bool => $mail->hasTo($email)));
    }

});

it('changes nothing when it runs again', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-29 11:00', 'Africa/Lusaka'));
    reportSampleAccountsUser();
    $this->artisan('app:create-report-samples')->assertSuccessful();
    $entries = LedgerEntry::query()->count();

    $this->artisan('app:create-report-samples')->expectsOutputToContain('already here')->assertSuccessful();

    expect(LedgerEntry::query()->count())->toBe($entries)->and(Employer::query()->count())->toBe(3);
});

it('needs the test accounts first', function (): void {
    $this->artisan('app:create-report-samples')->expectsOutputToContain('Run app:create-test-accounts first')->assertFailed();

    expect(Employer::query()->exists())->toBeFalse();
});

it('never adds sample advances in production', function (): void {
    reportSampleAccountsUser();
    app()['env'] = 'production';

    $this->artisan('app:create-report-samples')->expectsOutputToContain('never created in production')->assertFailed();

    expect(Employer::query()->exists())->toBeFalse();
});
