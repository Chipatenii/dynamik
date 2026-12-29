<?php

declare(strict_types=1);

use App\Domain\Employers\Enums\EmployerStatus;
use App\Domain\Employers\Models\Employer;
use App\Domain\Identity\Actions\ReinstateAccount;
use App\Domain\Identity\Actions\SuspendAccount;
use App\Domain\Identity\Enums\AccountStatus;
use App\Domain\Identity\Enums\StaffRole;
use App\Domain\Identity\Mail\BorrowerUpdateMail;
use App\Domain\Identity\Models\Borrower;
use App\Domain\Kyc\Enums\DocumentReviewStatus;
use App\Domain\Kyc\Enums\KycDocumentType;
use App\Domain\Kyc\Enums\KycStatus;
use App\Domain\Kyc\Models\KycDocument;
use App\Domain\Notifications\Enums\NotificationChannel;
use App\Domain\Notifications\Enums\NotificationStatus;
use App\Domain\Notifications\Gateways\FakeSmsGateway;
use App\Domain\Notifications\Jobs\SendEmail;
use App\Domain\Notifications\Jobs\SendSms;
use App\Domain\Notifications\Models\NotificationLog;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

// The email a borrower gets besides the SMS when their account moves (SYSTEM_DESIGN.md
// section 6.1, PHASES.md P1-R5).

const EMPLOYEE_ADDRESS = 'test.employee@example.com';

beforeEach(function (): void {
    Mail::fake();
    $this->withoutVite();
    $this->travelTo(CarbonImmutable::parse('2026-12-10 09:00', 'Africa/Lusaka'));
    Config::set('identity.email_codes', true);
});

// A borrower with a confirmed email address, whose mobile number may not be confirmed yet.
function emailedEmployee(AccountStatus $status, bool $phoneConfirmed = true, ?Employer $employer = null): Borrower
{
    $borrower = employeeOf($employer ?? Employer::factory()->create(), $status);
    $borrower->user->forceFill([
        'email' => EMPLOYEE_ADDRESS,
        'email_verified_at' => now(),
        'phone_verified_at' => $phoneConfirmed ? now() : null,
    ])->save();

    return $borrower;
}

// Every document uploaded and accepted, ready for a loan officer to approve the account.
function withAcceptedDocuments(Borrower $borrower): void
{
    $borrower->kyc_status = KycStatus::Submitted;
    $borrower->save();

    foreach (['nrc' => 1, 'payslip' => 3, 'bank_statement' => 1, 'proof_of_residence' => 1] as $type => $count) {
        KycDocument::factory()->count($count)->create([
            'borrower_id' => $borrower->id,
            'type' => KycDocumentType::from($type),
            'review_status' => DocumentReviewStatus::Accepted,
        ]);
    }
}

/**
 * What the borrower was emailed so far, each as its subject and text.
 *
 * @return list<array{string, string}>
 */
function accountEmails(): array
{
    return Mail::sent(BorrowerUpdateMail::class, fn (BorrowerUpdateMail $mail): bool => $mail->hasTo(EMPLOYEE_ADDRESS))
        ->map(fn (BorrowerUpdateMail $mail): array => [(string) $mail->envelope()->subject, (string) $mail->content()->with['text']])
        ->values()->all();
}

it('emails the borrower when their account moves, even while their number is not confirmed', function (AccountStatus $from, string $path, string $subject, string $text, bool $phoneConfirmed): void {
    $borrower = emailedEmployee($from, $phoneConfirmed);
    str_starts_with($path, '/employer')
        ? $this->actingAs(employerPortalUser($borrower->employer), 'employer')
        : $this->actingAs(staffMember($from === AccountStatus::PendingLender ? StaffRole::LoanOfficer : StaffRole::Admin), 'staff');

    $this->post(sprintf($path, $borrower->id), ['reason' => 'Test reason.'])->assertSessionHasNoErrors();

    expect(accountEmails())->toBe([[$subject, $text]])
        ->and(app(FakeSmsGateway::class)->sent)->toBe($phoneConfirmed ? [['phone' => $borrower->user->phone, 'message' => $text]] : []);
})->with([
    'employer confirms them' => [AccountStatus::PendingEmployer, '/employer/employees/%d/confirm', 'Your employer confirmed you', 'Your employer confirmed you. Dynamik is now checking your documents.'],
    'employer rejects them' => [AccountStatus::PendingEmployer, '/employer/employees/%d/reject', 'We could not open your account', 'We could not open your Dynamik account. Log in to see why, or call us on +260 962 663 638.'],
    'Dynamik rejects them' => [AccountStatus::PendingLender, '/admin/accounts/%d/reject', 'We could not open your account', 'We could not open your Dynamik account. Log in to see why, or call us on +260 962 663 638.'],
    'admin pauses the account' => [AccountStatus::Active, '/admin/accounts/%d/suspend', 'Your account is paused', 'Your Dynamik account is paused. Call us on +260 962 663 638 for help.'],
    'employer marks them as left' => [AccountStatus::Active, '/employer/employees/%d/left', 'Your account has changed', 'Your account shows that you left your employer. You can still log in and repay, but you cannot borrow. Call us on +260 962 663 638 for help.'],
])->with(['number confirmed' => true, 'number not confirmed' => false]);

it('says what to do next once the account is active', function (AccountStatus $from, string $path, bool $phoneConfirmed, string $next): void {
    $borrower = emailedEmployee($from, $phoneConfirmed);
    withAcceptedDocuments($borrower);

    $this->actingAs(staffMember($from === AccountStatus::PendingLender ? StaffRole::LoanOfficer : StaffRole::Admin), 'staff')
        ->post(sprintf($path, $borrower->id), ['reason' => 'Test reason.'])->assertSessionHasNoErrors();

    expect($borrower->refresh()->account_status)->toBe(AccountStatus::Active)
        ->and(accountEmails())->toBe([['Your account is active', "Your Dynamik account is now active. {$next}"]])
        ->and(app(FakeSmsGateway::class)->sent)->toBe($phoneConfirmed ? [['phone' => $borrower->user->phone, 'message' => 'Your Dynamik account is now active.']] : []);

    $log = NotificationLog::query()->where('channel', NotificationChannel::Email->value)->sole();
    expect([$log->template, $log->status])->toBe(['borrower_email_account_active', NotificationStatus::Sent]);
})->with([
    'documents approved' => [AccountStatus::PendingLender, '/admin/kyc/%d/approve'],
    'reopened after a pause' => [AccountStatus::Suspended, '/admin/accounts/%d/reinstate'],
    'marked as left by mistake' => [AccountStatus::Left, '/admin/accounts/%d/undo-left'],
])->with([
    'number confirmed' => [true, 'You can log in and apply for a salary advance.'],
    'number not confirmed' => [false, 'Confirm your mobile number before you apply for an advance.'],
]);

it('does not invite a borrower to apply while their employer cannot take new advances', function (EmployerStatus $status, ?string $holdReason): void {
    $borrower = emailedEmployee(AccountStatus::Suspended, employer: Employer::factory()->create(['status' => $status, 'hold_reason' => $holdReason]));
    app(ReinstateAccount::class)->handle($borrower);

    expect(accountEmails())->toBe([['Your account is active', 'Your Dynamik account is now active.']]);
})->with(['on hold' => [EmployerStatus::OnHold, 'Test reason.'], 'inactive' => [EmployerStatus::Inactive, null]]);

it('has a button to the account and nothing personal', function (): void {
    $borrower = emailedEmployee(AccountStatus::Suspended);
    app(ReinstateAccount::class)->handle($borrower);

    expect(Mail::sent(BorrowerUpdateMail::class)->sole()->render())
        ->toContain('Open your account')->toContain('href="'.route('borrower.dashboard').'"')
        ->not->toContain($borrower->user->name)
        ->not->toContain($borrower->nrc)
        ->not->toContain((string) $borrower->employee_number)
        ->not->toContain(substr((string) $borrower->user->phone, 4));
});

it('sends only the SMS without a confirmed address or while borrower email is off', function (bool $emailOn, bool $addressConfirmed): void {
    Config::set('identity.email_codes', $emailOn);
    $borrower = emailedEmployee(AccountStatus::Suspended);
    $borrower->user->forceFill(['email_verified_at' => $addressConfirmed ? now() : null])->save();
    app(ReinstateAccount::class)->handle($borrower);

    Mail::assertNotSent(BorrowerUpdateMail::class);
    expect(app(FakeSmsGateway::class)->sent)->toHaveCount(1);
})->with(['address not confirmed' => [true, false], 'borrower email off' => [false, true]]);

it('leaves out an email that is out of date by the time it is sent', function (): void {
    Queue::fake();
    $borrower = emailedEmployee(AccountStatus::Suspended);
    app(ReinstateAccount::class)->handle($borrower);
    app(SuspendAccount::class)->handle($borrower, 'Test reason.');

    expect(Queue::pushed(SendEmail::class)->each(fn (SendEmail $job) => $job->handle()))->toHaveCount(2)
        ->and(accountEmails())->toBe([['Your account is paused', 'Your Dynamik account is paused. Call us on +260 962 663 638 for help.']]);
});

it('still sends the email when the SMS fails, and queues both without personal details', function (): void {
    Queue::fake();
    $borrower = emailedEmployee(AccountStatus::Suspended);
    app(ReinstateAccount::class)->handle($borrower);

    $sms = Queue::pushed(SendSms::class)->sole();
    $email = Queue::pushed(SendEmail::class)->sole();

    foreach ([$sms, $email] as $job) {
        // Not on the queue for login codes, so a code never waits behind it.
        expect($job->queue)->toBeNull()
            ->and(serialize($job))->not->toContain(EMPLOYEE_ADDRESS)
            ->not->toContain($borrower->user->name)
            ->not->toContain(substr((string) $borrower->user->phone, 4));
    }

    $gateway = app(FakeSmsGateway::class);
    $gateway->failNext = true;
    expect(fn () => $sms->handle($gateway))->toThrow(RuntimeException::class);

    $email->handle();
    expect(accountEmails())->toHaveCount(1);
});
