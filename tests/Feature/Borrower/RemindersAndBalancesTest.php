<?php

declare(strict_types=1);

use App\Domain\Applications\Enums\AdvanceStatus;
use App\Domain\Applications\Models\Advance;
use App\Domain\Applications\Notifications\AdvanceSms;
use App\Domain\Applications\Notifications\AdvanceUpdateMail;
use App\Domain\Collections\Actions\RecordRepayment;
use App\Domain\Collections\Actions\ReverseRepayment;
use App\Domain\Collections\Enums\RepaymentChannel;
use App\Domain\Collections\Jobs\MarkOverdueAdvances;
use App\Domain\Collections\Jobs\RemindAboutRepayment;
use App\Domain\Collections\Jobs\SendRepaymentReminders;
use App\Domain\Collections\Models\Instalment;
use App\Domain\Collections\Models\Repayment;
use App\Domain\Employers\Models\Employer;
use App\Domain\Identity\Enums\AccountStatus;
use App\Domain\Identity\Enums\StaffRole;
use App\Domain\Identity\Mail\BorrowerUpdateMail;
use App\Domain\Identity\Models\Borrower;
use App\Domain\Notifications\Gateways\FakeSmsGateway;
use App\Domain\Payouts\Actions\DisburseAdvance;
use App\Domain\Payouts\Jobs\FlagDisbursementSla;
use App\Support\LusakaTime;
use Brick\Money\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

uses(RefreshDatabase::class);

// PHASES.md P2-12 and P2-13. ZMW 1,000 paid out on 10 December: by payroll it is 2 x K612.50 on
// 25 December and 25 January, directly it is K1,100 on 30 December.

beforeEach(function (): void {
    Mail::fake();
    $this->withoutVite();
    deductionDay('2026-12-10');
});

function directLoan(string $repayOn = '2026-12-30'): Advance
{
    $advance = askedToBePaid(readyBorrower(Employer::factory()->directSettlement()->create()), $repayOn);

    return app(DisburseAdvance::class)->handle($advance, staffMember(StaffRole::Accounts), 'MP-'.$advance->id, LusakaTime::today());
}

function takeMoney(Advance $advance, string $amount, string $reference = 'MM1'): Repayment
{
    return app(RecordRepayment::class)->handle($advance, staffMember(StaffRole::Accounts), Money::of($amount, 'ZMW'), RepaymentChannel::MobileMoney, $reference, LusakaTime::today());
}

/**
 * The reminders a borrower got when the job ran on these days.
 *
 * @param  list<string>  $dates
 * @return array<string, list<string>>
 */
function remindersOn(array $dates): array
{
    $sent = [];

    foreach ($dates as $date) {
        deductionDay($date);
        $gateway = app(FakeSmsGateway::class);
        $gateway->sent = [];
        SendRepaymentReminders::dispatchSync();
        $sent[$date] = array_column($gateway->sent, 'message');
    }

    return array_filter($sent);
}

it('reminds 7, 3 and 1 day before a payroll repayment and on the day', function (): void {
    deductedAdvance(Employer::factory()->create());

    expect(remindersOn(['2026-12-17', '2026-12-18', '2026-12-19', '2026-12-21', '2026-12-22', '2026-12-23', '2026-12-24', '2026-12-25', '2026-12-26']))->toBe([
        '2026-12-18' => ['Your Dynamik repayment of ZMW 612.50 will be deducted from your pay on 25 December 2026.'],
        '2026-12-22' => ['Your Dynamik repayment of ZMW 612.50 will be deducted from your pay on 25 December 2026.'],
        '2026-12-24' => ['Your Dynamik repayment of ZMW 612.50 will be deducted from your pay on 25 December 2026.'],
        '2026-12-25' => ['Your Dynamik repayment of ZMW 612.50 will be deducted from your pay today, 25 December 2026.'],
    ]);
});

it('counts the days across a leap day', function (): void {
    deductionDay('2028-02-10');
    directLoan('2028-03-01');

    expect(array_keys(remindersOn(['2028-02-22', '2028-02-23', '2028-02-26', '2028-02-27', '2028-02-28', '2028-02-29', '2028-03-01', '2028-03-02'])))
        ->toBe(['2028-02-23', '2028-02-27', '2028-02-29', '2028-03-01']);
});

it('names what is left after a part payment, and stops once it is repaid', function (): void {
    $advance = directLoan();
    deductionDay('2026-12-20');
    takeMoney($advance, '550');

    // K500 of the K1,000 is left, so the last 10 days cost K25 instead of K50.
    expect(remindersOn(['2026-12-23', '2026-12-30']))->toBe([
        '2026-12-23' => ['Your Dynamik repayment of ZMW 525.00 is due on 30 December 2026. Log in at dynamik.co.zm to repay.'],
        '2026-12-30' => ['Your Dynamik repayment of ZMW 525.00 is due today, 30 December 2026. Log in at dynamik.co.zm to repay.'],
    ]);

    takeMoney($advance, '525', 'MM2');
    expect($advance->refresh()->status)->toBe(AdvanceStatus::Repaid);
    Instalment::query()->update(['last_reminded_on' => null]);
    expect(remindersOn(['2026-12-30']))->toBe([]);
});

it('sends a reminder once a day, and never late', function (): void {
    $advance = directLoan();
    remindersOn(['2026-12-23']);
    // Run again the same day.
    expect(remindersOn(['2026-12-23']))->toBe([]);
    expect(Instalment::query()->sole()->last_reminded_on?->toDateString())->toBe('2026-12-23');

    // Queued on the 27th but run on the 28th.
    deductionDay('2026-12-28');
    $gateway = app(FakeSmsGateway::class);
    $gateway->sent = [];
    RemindAboutRepayment::dispatchSync(Instalment::query()->where('advance_id', $advance->id)->sole()->id, '2026-12-27');
    expect($gateway->sent)->toBe([]);
});

it('does not tell someone who left that it comes off their pay', function (): void {
    $advance = deductedAdvance(Employer::factory()->create());
    $advance->borrower->account_status = AccountStatus::Left;
    $advance->borrower->account_status_reason = 'Test reason.';
    $advance->borrower->save();

    expect(remindersOn(['2026-12-24'])['2026-12-24'])->toBe(['Your Dynamik repayment of ZMW 612.50 is due on 25 December 2026. Log in at dynamik.co.zm to repay.']);
});

it('emails a copy only once borrower email is on and the address is confirmed', function (bool $on, bool $confirmed, int $emails): void {
    Config::set('identity.email_codes', $on);
    $advance = directLoan();
    $user = $advance->borrower->user;
    $user->email = 'test.borrower@example.com';
    $user->email_verified_at = $confirmed ? now()->toImmutable() : null;
    $user->save();
    remindersOn(['2026-12-23']);

    Mail::assertSent(BorrowerUpdateMail::class, $emails);

    if ($emails === 1) {
        Mail::assertSent(BorrowerUpdateMail::class, function (BorrowerUpdateMail $mail): bool {
            $mail->assertHasSubject('Your next repayment');
            $mail->assertSeeInHtml('ZMW 1,100.00 is due on 30 December 2026');

            return $mail->hasTo('test.borrower@example.com');
        });
    }
})->with([[true, true, 1], [true, false, 0], [false, true, 0]]);

it('emails the offer and the payout as well', function (): void {
    Config::set('identity.email_codes', true);
    $borrower = readyBorrower(Employer::factory()->directSettlement()->create());
    $borrower->user->email = 'test.borrower@example.com';
    $borrower->user->email_verified_at = now()->toImmutable();
    $borrower->user->save();
    $advance = askedToBePaid($borrower, '2026-12-30');
    app(DisburseAdvance::class)->handle($advance, staffMember(StaffRole::Accounts), 'MP1', LusakaTime::today());

    $subjects = Mail::sent(BorrowerUpdateMail::class)->map(fn (BorrowerUpdateMail $mail): string => $mail->envelope()->subject ?? '')->all();
    expect($subjects)->toBe(['Your offer is ready', 'You have been paid']);
});

it('emails every message about an advance, and texts only a confirmed number', function (bool $confirmed): void {
    Config::set('identity.email_codes', true);
    $loan = directLoan();
    $user = $loan->borrower->user;
    $user->forceFill(['email' => 'test.borrower@example.com', 'email_verified_at' => now(), 'phone_verified_at' => $confirmed ? now() : null])->save();
    $gateway = app(FakeSmsGateway::class);
    $gateway->sent = [];

    // Part of it, corrected, then late, then repaid in full.
    $messages = [
        [fn () => app(RecordRepayment::class)->handle($loan, staffMember(StaffRole::Accounts), Money::of('150', 'ZMW'), RepaymentChannel::MobileMoney, 'M1', LusakaTime::today()), 'We received your repayment of ZMW 150.00.'],
        [fn () => app(ReverseRepayment::class)->handle(Repayment::query()->sole(), staffMember(StaffRole::Accounts), 'Test reason.'), 'We corrected a repayment of ZMW 150.00'],
        [function (): void {
            deductionDay('2026-12-31');
            MarkOverdueAdvances::dispatchSync();
        }, 'was due on 30 December 2026'],
        [fn () => takeMoney($loan->refresh(), '1100', 'M2'), 'Your advance is fully repaid.'],
    ];

    foreach ($messages as $index => [$act, $text]) {
        $act();
        $mail = Mail::sent(BorrowerUpdateMail::class)->last();
        expect(Mail::sent(BorrowerUpdateMail::class))->toHaveCount($index + 1)
            ->and($mail?->hasTo('test.borrower@example.com'))->toBeTrue()
            ->and($mail?->envelope()->subject)->toBe('Update on your salary advance');
        $mail?->assertSeeInHtml($text);
        expect($gateway->sent)->toHaveCount($confirmed ? $index + 1 : 0);
    }

    // Offers, payouts and reminders use their own subjects but the same rule for the number.
    foreach (['offer', 'expired', 'declined', 'paid', 'paid_updated', 'payout_failed', 'overdue'] as $template) {
        expect((new AdvanceSms($loan->id, $template))->prepare()?->recipient)->toBe($confirmed ? $user->phone : null);
    }
})->with(['number confirmed' => true, 'number not confirmed' => false]);

it('sends no reminder SMS to a number that is not confirmed', function (): void {
    Config::set('identity.email_codes', true);
    $user = directLoan()->borrower->user;
    $user->forceFill(['email' => 'test.borrower@example.com', 'email_verified_at' => now(), 'phone_verified_at' => null])->save();

    expect(remindersOn(['2026-12-23']))->toBe([]);
    Mail::assertSent(BorrowerUpdateMail::class, 1);
});

it('tells Accounts once about a payout waiting 24 hours', function (): void {
    $accounts = staffMember(StaffRole::Accounts);
    $officer = staffMember(StaffRole::LoanOfficer);
    $advance = askedToBePaid(readyBorrower(Employer::factory()->directSettlement()->create()), '2026-12-30');
    $late = fn () => Mail::queued(AdvanceUpdateMail::class, fn (AdvanceUpdateMail $mail): bool => $mail->event === 'payout_late');

    $this->travel(23)->hours();
    FlagDisbursementSla::dispatchSync();
    expect($late())->toHaveCount(0);

    $this->travel(1)->hours();
    FlagDisbursementSla::dispatchSync();
    FlagDisbursementSla::dispatchSync();
    expect($late())->toHaveCount(1)
        ->and($late()->first()?->hasTo((string) $accounts->email))->toBeTrue()
        ->and($late()->first()?->hasTo((string) $officer->email))->toBeFalse();
    $late()->first()?->assertSeeInHtml('has waited more than 24 hours');
    expect($advance->refresh()->status)->toBe(AdvanceStatus::PayingOut);
});

it('leads the dashboard with the balance and the next repayment', function (): void {
    $borrower = deductedAdvance(Employer::factory()->create())->borrower;
    $this->actingAs($borrower->user, 'borrower')->get('/app')->assertInertia(fn ($page) => $page
        ->where('owed.total', 'ZMW 1,225.00')
        ->where('owed.reminder', null)
        ->where('owed.advances.0.balance', 'ZMW 1,225.00')
        ->where('owed.advances.0.next', ['amount' => 'ZMW 612.50', 'date' => '25 December 2026', 'late' => false])
        ->has('history.data', 0));

    deductionDay('2026-12-18');
    $this->flushSession();
    $this->actingAs($borrower->user, 'borrower')->get('/app')
        ->assertInertia(fn ($page) => $page->where('owed.reminder', ['amount' => 'ZMW 612.50', 'date' => '25 December 2026']));
});

it('follows a payroll repayment from payday through the employer\'s answer', function (bool $deducted, array $next, string $balance, int $repayments): void {
    $employer = Employer::factory()->create();
    $advance = deductedAdvance($employer);
    listFor($employer);
    deductionDay('2026-12-26');
    $see = fn () => $this->actingAs($advance->borrower->user, 'borrower')->get('/app');

    // Not late while the employer has not answered.
    $see()->assertInertia(fn ($page) => $page->where('owed.advances.0.next', ['amount' => 'ZMW 612.50', 'date' => '25 January 2027', 'late' => false]));
    answerLine($advance, employerPortalUser($employer), $deducted);
    $see()->assertInertia(fn ($page) => $page
        ->where('owed.advances.0.next', $next)->where('owed.advances.0.balance', $balance)->has('history.data', $repayments));
})->with([
    'deducted' => [true, ['amount' => 'ZMW 612.50', 'date' => '25 January 2027', 'late' => false], 'ZMW 612.50', 1],
    'not deducted' => [false, ['amount' => 'ZMW 612.50', 'date' => '25 December 2026', 'late' => true], 'ZMW 1,225.00', 0],
]);

it('includes late penalties in what is due', function (): void {
    $advance = directLoan();
    // Day 4 after the due date: one day's penalty of K5.
    deductionDay('2027-01-03');
    MarkOverdueAdvances::dispatchSync();

    $this->actingAs($advance->borrower->user, 'borrower')->get('/app')->assertInertia(fn ($page) => $page
        ->where('owed.reminder', null)
        ->where('owed.advances.0.next', ['amount' => 'ZMW 1,105.00', 'date' => '30 December 2026', 'late' => true]));
});

it('lists only the borrower\'s own repayments, without reversed ones', function (): void {
    $mine = directLoan();
    $other = directLoan();
    takeMoney($mine, '100', 'A1');
    $wrong = takeMoney($mine, '50', 'A2');
    app(ReverseRepayment::class)->handle($wrong, staffMember(StaffRole::Accounts), 'Test');
    takeMoney($other, '200', 'B1');

    $this->actingAs($mine->borrower->user, 'borrower')->get('/app')->assertInertia(fn ($page) => $page
        ->has('owed.advances', 1)
        ->where('owed.advances.0.id', $mine->id)
        ->has('history.data', 1)
        ->where('history.data.0.amount', 'ZMW 100.00')
        ->where('history.data.0.channel', 'mobile_money')
        ->missing('history.data.0.reference'));
});

it('shows nothing owed once everything is repaid, and keeps the history', function (): void {
    $advance = directLoan();
    deductionDay('2026-12-30');
    takeMoney($advance, '1100');

    $this->actingAs($advance->borrower->user, 'borrower')->get('/app')
        ->assertInertia(fn ($page) => $page->where('owed', null)->has('history.data', 1)->has('advances', 1));
});

it('uses the same number of queries however many repayments an advance has', function (): void {
    $employer = Employer::factory()->create();
    $advance = deductedAdvance($employer);
    $count = function () use ($advance): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($advance->borrower->user, 'borrower')->get('/app')->assertOk();

        return count(DB::getQueryLog());
    };
    $before = $count();
    listFor($employer);
    deductionDay('2026-12-26');
    answerLine($advance, employerPortalUser($employer), true);

    $this->flushSession();

    // One more for the confirmation that now exists.
    expect($count())->toBeLessThanOrEqual($before + 1);
});

it('shows what was repaid, not the first figures, once an advance is repaid early', function (): void {
    $advance = directLoan();
    $borrower = $advance->borrower->user;
    $page = route('borrower.advances.show', $advance);

    $this->actingAs($borrower, 'borrower')->get($page)->assertInertia(fn ($inertia) => $inertia
        ->where('repaid', null)
        ->where('figures.totalRepayment', 'ZMW 1,100.00')
        ->has('instalments', 1));

    deductionDay('2026-12-15');
    $wrong = takeMoney($advance, '100', 'MM1');
    app(ReverseRepayment::class)->handle($wrong, staffMember(StaffRole::Accounts), 'Wrong advance');
    deductionDay('2026-12-20');
    takeMoney($advance, '1050', 'MM2');

    // Ten days on, so the first visit has been signed out. A reversed repayment does not count.
    $this->flushSession();
    $this->actingAs($borrower, 'borrower')->get($page)->assertInertia(fn ($inertia) => $inertia
        ->where('advance.status', 'repaid')
        ->where('repaid', ['amount' => 'ZMW 1,050.00', 'date' => '20 December 2026'])
        ->where('instalments', []));
});
