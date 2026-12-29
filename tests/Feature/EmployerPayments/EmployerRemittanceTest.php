<?php

declare(strict_types=1);

use App\Domain\Applications\Enums\AdvanceStatus;
use App\Domain\Applications\Exceptions\AdvanceTransitionRefused;
use App\Domain\Collections\Jobs\BuildDeductionSchedules;
use App\Domain\Collections\Models\DeductionSchedule;
use App\Domain\Decisioning\Actions\ApproveAdvance;
use App\Domain\Decisioning\Actions\RunAdvanceRules;
use App\Domain\EmployerPayments\Actions\CorrectDeduction;
use App\Domain\EmployerPayments\Actions\LiftEmployerHold;
use App\Domain\EmployerPayments\Actions\RecordRemittance;
use App\Domain\EmployerPayments\Actions\ReverseRemittance;
use App\Domain\EmployerPayments\Actions\UploadRemittanceProof;
use App\Domain\EmployerPayments\Exceptions\RemittanceRefused;
use App\Domain\EmployerPayments\Jobs\CheckEmployerRemittances;
use App\Domain\EmployerPayments\Models\EmployerBalanceEntry;
use App\Domain\EmployerPayments\Models\EmployerRemittance;
use App\Domain\EmployerPayments\Notifications\RemittanceMail;
use App\Domain\EmployerPayments\Support\EmployerBalance;
use App\Domain\Employers\Enums\EmployerStatus;
use App\Domain\Employers\Models\Employer;
use App\Domain\Identity\Enums\StaffPermission;
use App\Domain\Identity\Enums\StaffRole;
use App\Domain\Identity\Models\User;
use App\Domain\Ledger\Support\LedgerCheck;
use App\Mail\LedgerMismatch;
use App\Support\LusakaTime;
use Brick\Money\Money;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

// PHASES.md P2-E3 to P2-E5, SYSTEM_DESIGN.md section 6.7. One employee's deduction of K612.50
// on payday 25 December: due by day 3 (28 December), alerts on days 4 and 7, hold on day 10
// (4 January).

beforeEach(function (): void {
    Mail::fake();
    Storage::fake('local');
    $this->withoutVite();
    deductionDay('2026-12-10');
    $this->employer = Employer::factory()->create();
    $this->hr = employerPortalUser($this->employer);
    $this->advance = deductedAdvance($this->employer);
    $this->schedule = listFor($this->employer);
    $this->accounts = staffMember(StaffRole::Accounts);
    $this->ceo = staffMember(StaffRole::Viewer);
    $this->ceo->givePermissionTo(StaffPermission::ApproveEmployers->value);
    deductionDay('2026-12-25');
});

function remit(DeductionSchedule $schedule, string $amount, string $reference = 'BANK 1'): EmployerRemittance
{
    return app(RecordRemittance::class)->handle($schedule, test()->accounts, Money::of($amount, 'ZMW'), $reference, LusakaTime::today());
}

function remittanceRefusal(Closure $attempt): ?string
{
    try {
        $attempt();
    } catch (RemittanceRefused $exception) {
        return $exception->reason;
    }

    return null;
}

function checkRemittances(string $date): void
{
    deductionDay($date);
    CheckEmployerRemittances::dispatchSync();
}

/**
 * Who got which email, in order, for example "employer.late".
 *
 * @return list<string>
 */
function remittanceMails(User $user): array
{
    return array_values(Mail::queued(RemittanceMail::class, fn (RemittanceMail $mail): bool => $mail->hasTo((string) $user->email))
        ->map(fn (RemittanceMail $mail): string => "{$mail->audience}.{$mail->event}")->all());
}

/**
 * @return list<array{string, int}>
 */
function balanceEntries(): array
{
    return array_values(EmployerBalanceEntry::query()->orderBy('id')->get()->map(fn (EmployerBalanceEntry $entry): array => [$entry->entry_type->value, $entry->amount_ngwee])->all());
}

it('lowers what the employer owes, and a short payment leaves the rest owing', function (): void {
    answerLine($this->advance, $this->hr, true);

    remit($this->schedule, '600');
    expect(employerOwes($this->employer))->toBe(1250);

    remit($this->schedule, '12.50', 'BANK 2');
    expect(employerOwes($this->employer))->toBe(0)
        ->and(balanceEntries())->toBe([['deduction_confirmed', 61250], ['remittance_received', -60000], ['remittance_received', -1250]])
        ->and(LedgerCheck::employerMismatches())->toBe([])
        ->and(LedgerCheck::mismatches())->toBe([])
        ->and(remittanceRefusal(fn () => remit($this->schedule, '1', 'BANK 3')))->toBe('remittance_nothing_owed');
});

it('refuses a payment that cannot be right', function (string $amount, string $reference, string $reason): void {
    answerLine($this->advance, $this->hr, true);
    remit($this->schedule, '100');

    expect(remittanceRefusal(fn () => remit($this->schedule, $amount, $reference)))->toBe($reason)
        ->and(employerOwes($this->employer))->toBe(51250);
})->with([
    'the same payment sent twice' => ['100', 'bank1', 'remittance_reference_used'],
    'one ngwee too much' => ['512.51', 'BANK 2', 'remittance_too_much'],
    'nothing' => ['0', 'BANK 2', 'repayment_amount_positive'],
]);

it('refuses money dated in the future or before anything was confirmed', function (): void {
    expect(remittanceRefusal(fn () => remit($this->schedule, '612.50')))->toBe('remittance_nothing_owed');
    answerLine($this->advance, $this->hr, true);
    expect(remittanceRefusal(fn () => app(RecordRemittance::class)->handle($this->schedule, $this->accounts, Money::of('1', 'ZMW'), 'B1', LusakaTime::today()->addDay())))->toBe('repayment_date_future');
});

it('reverses a payment recorded by mistake, once', function (): void {
    answerLine($this->advance, $this->hr, true);
    $payment = remit($this->schedule, '612.50');
    $reverse = fn (): EmployerRemittance => app(ReverseRemittance::class)->handle($payment, $this->accounts, 'Wrong employer.');
    $reversed = $reverse();

    expect([$reversed->reversal_reason, $reversed->reversed_by])->toBe(['Wrong employer.', $this->accounts->id])
        ->and(employerOwes($this->employer))->toBe(61250)
        ->and(balanceEntries())->toBe([['deduction_confirmed', 61250], ['remittance_received', -61250], ['reversal', 61250]])
        ->and(remittanceRefusal($reverse))->toBe('remittance_already_reversed')
        ->and(LedgerCheck::employerMismatches())->toBe([]);

    // The same reference can be used again for the right record.
    remit($this->schedule, '612.50');
    expect(employerOwes($this->employer))->toBe(0);
});

it('keeps a credit when an answer is corrected after the employer paid', function (): void {
    answerLine($this->advance, $this->hr, true);
    remit($this->schedule, '612.50');
    app(CorrectDeduction::class)->handle(lineOf($this->advance), $this->accounts, false, 'Wrong file.');

    expect(employerOwes($this->employer))->toBe(-61250);
    $this->actingAs($this->accounts, 'staff')->get(route('admin.deductions.show', $this->schedule))->assertInertia(fn ($page) => $page
        ->where('owed', 'ZMW 0.00')->where('credit', 'ZMW 612.50')->where('payment.credit', 'ZMW 612.50')->where('payment.canRecord', false));
    $this->get(route('admin.deductions.index'))->assertInertia(fn ($page) => $page->where('schedules.data.0.owed', 'ZMW 0.00'));
    $this->actingAs($this->hr, 'employer')->get(route('employer.deductions.index'))->assertInertia(fn ($page) => $page->where('credit', 'ZMW 612.50'));

    checkRemittances('2027-01-04');
    expect($this->employer->refresh()->status)->toBe(EmployerStatus::Active);
});

it('takes a proof of payment from the employer and replaces it until the money is recorded', function (): void {
    $send = fn (UploadedFile $file) => $this->actingAs($this->hr, 'employer')->from(route('employer.deductions.index'))->post(route('employer.deductions.proof', $this->schedule), ['proof' => $file]);

    $send(employerPdf())->assertSessionHasErrors(['proof' => 'You owe nothing for this payday, so no proof of payment is needed.']);
    expect(Storage::disk('local')->allFiles('employer-payments'))->toBe([]);

    answerLine($this->advance, $this->hr, true);
    $send(employerPdf('one'))->assertSessionHas('status', 'Your proof of payment was sent to Dynamik.');
    $first = EmployerRemittance::query()->sole()->proof_path;
    $send(employerPdf('two'))->assertSessionHasNoErrors();
    $proof = EmployerRemittance::query()->sole();

    expect($proof->proof_path)->not->toBe($first)
        ->and(Storage::disk('local')->allFiles('employer-payments'))->toBe([$proof->proof_path])
        ->and(employerOwes($this->employer))->toBe(61250)
        ->and(remittanceMails($this->accounts))->toBe(['admin.proof', 'admin.proof'])
        ->and(remittanceMails($this->ceo))->toBe([]);

    // Recording the money uses the waiting proof. A shortfall can then have its own.
    $paid = remit($this->schedule, '600');
    $send(employerPdf('three'))->assertSessionHasNoErrors();
    expect([$paid->id, $paid->proof_path])->toBe([$proof->id, $proof->proof_path])
        ->and(EmployerRemittance::query()->count())->toBe(2);
    $this->get(route('employer.deductions.index'))->assertInertia(fn ($page) => $page
        ->where('schedules.0.payment.owed', 'ZMW 12.50')
        ->where('schedules.0.payment.payBy', '28 December 2026')
        ->where('schedules.0.payment.proofUploadedOn', '25 December 2026')
        ->where('schedules.0.payment.received.0.amount', 'ZMW 600.00')
        ->missing('schedules.0.payment.received.0.reference'));
});

it('refuses a proof that is not a PDF or picture, or is too large', function (): void {
    answerLine($this->advance, $this->hr, true);
    $path = tempnam(sys_get_temp_dir(), 'proof-test-');
    file_put_contents($path, '<?php echo 1;');
    $big = UploadedFile::fake()->create('big.pdf', Config::integer('kyc.max_file_kilobytes') + 1, 'application/pdf');

    foreach ([new UploadedFile($path, 'proof.pdf', null, UPLOAD_ERR_OK, true), $big] as $file) {
        $this->actingAs($this->hr, 'employer')->post(route('employer.deductions.proof', $this->schedule), ['proof' => $file])->assertSessionHasErrors('proof');
    }

    expect(EmployerRemittance::query()->count())->toBe(0);
});

it('keeps employers away from each other\'s payments and proofs', function (): void {
    answerLine($this->advance, $this->hr, true);
    $other = employerPortalUser();

    $this->actingAs($other, 'employer')->post(route('employer.deductions.proof', $this->schedule), ['proof' => employerPdf()])->assertNotFound();
    $this->get(route('employer.deductions.index'))->assertInertia(fn ($page) => $page->where('owed', 'ZMW 0.00')->has('schedules', 0));
    expect(fn () => app(UploadRemittanceProof::class)->handle($this->schedule, $other, employerPdf()))->toThrow(AuthorizationException::class);
    expect(EmployerRemittance::query()->withoutGlobalScopes()->count())->toBe(0);
});

it('lets only Accounts record, reverse and open proofs', function (): void {
    answerLine($this->advance, $this->hr, true);
    app(UploadRemittanceProof::class)->handle($this->schedule, $this->hr, employerPdf());
    $page = route('admin.deductions.show', $this->schedule);
    $store = route('admin.remittances.store', $this->schedule);
    $fields = ['amount' => '612.50', 'reference' => 'BANK 1', 'received_on' => '2026-12-25'];
    $url = null;
    $this->actingAs($this->accounts, 'staff')->get($page)->assertInertia(function ($inertia) use (&$url): void {
        $url = $inertia->toArray()['props']['payment']['proof']['url'];
    });

    $officer = staffMember(StaffRole::LoanOfficer);
    $this->actingAs($officer, 'staff')->post($store, $fields)->assertForbidden();
    $this->get($url)->assertForbidden();
    $this->get($page)->assertInertia(fn ($inertia) => $inertia->where('payment.proof.url', null)->where('payment.canRecord', false));
    expect(fn () => app(RecordRemittance::class)->handle($this->schedule, $officer, Money::of('1', 'ZMW'), 'B', LusakaTime::today()))->toThrow(AuthorizationException::class);

    $this->actingAs($this->accounts, 'staff')->get($url)->assertOk()->assertDownload();
    $this->get(strtok((string) $url, '?'))->assertForbidden();
    $this->from($page)->post($store, [...$fields, 'amount' => '612.51'])->assertSessionHasErrors(['remittance' => 'This is more than the employer owes for this payday. Record ZMW 612.50, and arrange the rest with the employer.']);
    $this->from($page)->post($store, [...$fields, 'amount' => '1.234'])->assertSessionHasErrors('amount');
    $this->from($page)->post($store, $fields)->assertRedirect($page)->assertSessionHas('status', 'The employer payment was recorded.');

    $payment = EmployerRemittance::query()->sole();
    $reverse = route('admin.remittances.reverse', $payment);
    expect(fn () => app(ReverseRemittance::class)->handle($payment, $officer, 'Test'))->toThrow(AuthorizationException::class);
    $this->actingAs($officer, 'staff')->post($reverse, ['reason' => 'Test'])->assertForbidden();
    $this->actingAs($this->accounts, 'staff')->from($page)->post($reverse, ['reason' => ''])->assertSessionHasErrors('reason');
    $this->from($page)->post($reverse, ['reason' => 'Typed twice.'])->assertSessionHas('status', 'The employer payment was reversed. The employer owes the amount again.');
    $this->get($page)->assertInertia(fn ($inertia) => $inertia->where('payment.owed', 'ZMW 612.50')->where('payment.rows.0.reversalReason', 'Typed twice.'));
});

it('alerts on days 4 and 7 and holds on day 10, each once', function (): void {
    answerLine($this->advance, $this->hr, true);

    checkRemittances('2026-12-28');
    expect(remittanceMails($this->hr))->toBe([]);
    checkRemittances('2026-12-29');
    checkRemittances('2026-12-29');
    checkRemittances('2026-12-31');
    expect(remittanceMails($this->hr))->toBe(['employer.late'])
        ->and(remittanceMails($this->accounts))->toBe(['admin.late'])
        ->and(remittanceMails($this->ceo))->toBe(['admin.late']);
    checkRemittances('2027-01-01');
    checkRemittances('2027-01-03');
    expect(remittanceMails($this->hr))->toBe(['employer.late', 'employer.final'])
        ->and($this->employer->refresh()->status)->toBe(EmployerStatus::Active);

    checkRemittances('2027-01-04');
    checkRemittances('2027-01-05');
    expect(remittanceMails($this->hr))->toBe(['employer.late', 'employer.final', 'employer.hold'])
        ->and(remittanceMails($this->ceo))->toBe(['admin.late', 'admin.final', 'admin.hold'])
        ->and($this->employer->refresh()->status)->toBe(EmployerStatus::OnHold)
        ->and($this->employer->hold_reason)->toBe('Not fully paid 10 days after payday 25 December 2026.')
        ->and(Activity::query()->where('subject_type', Employer::class)->latest('id')->first()?->changes()->get('attributes'))->toMatchArray(['status' => 'on_hold']);

    Mail::assertQueued(RemittanceMail::class, function (RemittanceMail $mail): bool {
        if ("{$mail->audience}.{$mail->event}" !== 'employer.final') {
            return false;
        }
        $mail->assertSeeInHtml('still owed on 4 January 2027');
        $mail->assertDontSeeInHtml('612.50');

        return true;
    });
});

it('leaves an employer who paid in full alone, but not one who paid short', function (string $amount, EmployerStatus $status): void {
    answerLine($this->advance, $this->hr, true);
    remit($this->schedule, $amount);
    checkRemittances('2026-12-29');
    checkRemittances('2027-01-04');

    expect($this->employer->refresh()->status)->toBe($status)
        ->and(remittanceMails($this->hr))->toBe($status === EmployerStatus::Active ? [] : ['employer.late', 'employer.hold']);
})->with([['612.50', EmployerStatus::Active], ['612.49', EmployerStatus::OnHold]]);

it('alerts about an employer who never answers, but does not hold them', function (): void {
    foreach (['2026-12-28', '2026-12-29', '2027-01-01', '2027-01-04', '2027-01-20'] as $date) {
        checkRemittances($date);
    }

    expect(remittanceMails($this->hr))->toBe(['employer.unanswered', 'employer.unanswered'])
        ->and(remittanceMails($this->accounts))->toBe(['admin.unanswered', 'admin.unanswered'])
        ->and($this->employer->refresh()->status)->toBe(EmployerStatus::Active);

    // Once the amount is known, the rule for day 10 applies.
    answerLine($this->advance, $this->hr, true);
    checkRemittances('2027-01-21');
    expect($this->employer->refresh()->status)->toBe(EmployerStatus::OnHold);
});

it('stops new advances only while on hold', function (): void {
    $inReview = advanceInAutoCheck(readyBorrower($this->employer, 'Test Review'));
    answerLine($this->advance, $this->hr, true);
    checkRemittances('2027-01-04');

    // The Employer rule fails, and a loan officer cannot approve around the hold.
    $moved = app(RunAdvanceRules::class)->handle($inReview);
    expect($moved->status)->toBe(AdvanceStatus::OfficerReview);
    $officer = staffMember(StaffRole::LoanOfficer);
    expect(fn () => app(ApproveAdvance::class)->handle($moved, $officer))->toThrow(AdvanceTransitionRefused::class);
    $this->actingAs($officer, 'staff')->from('/admin')->post(route('admin.advances.approve', $moved))
        ->assertSessionHasErrors(['decision' => 'This borrower\'s employer is on hold, so the advance cannot be approved until the hold is lifted.']);
    $this->actingAs($this->hr, 'employer')->get(route('employer.home'))->assertInertia(fn ($page) => $page->where('onHold', true));

    // The next payday's list is still built.
    deductionDay('2027-01-20');
    BuildDeductionSchedules::dispatchSync();
    expect(DeductionSchedule::query()->withoutGlobalScopes()->whereDate('payday', '2027-01-25')->exists())->toBeTrue();
});

it('lets the CEO lift the hold with a reason, and the same payday does not hold again', function (): void {
    answerLine($this->advance, $this->hr, true);
    checkRemittances('2027-01-04');
    $lift = route('admin.employer-holds.lift', $this->employer);
    $page = route('admin.employer-holds.index');

    foreach ([StaffRole::Admin, StaffRole::Accounts] as $role) {
        $this->actingAs(staffMember($role), 'staff')->post($lift, ['reason' => 'Test'])->assertForbidden();
        $this->get($page)->assertInertia(fn ($inertia) => $inertia->where('canLift', false)->where('employers.data.0.owed', 'ZMW 612.50'));
    }
    $this->actingAs(staffMember(StaffRole::LoanOfficer), 'staff')->get($page)->assertForbidden();
    expect(fn () => app(LiftEmployerHold::class)->handle($this->employer, staffMember(), 'Test'))->toThrow(AuthorizationException::class);

    $this->actingAs($this->ceo, 'staff')->get($page)->assertInertia(fn ($inertia) => $inertia->where('canLift', true));
    $this->from($page)->post($lift, ['reason' => ''])->assertSessionHasErrors('reason');
    $this->from($page)->post($lift, ['reason' => 'They pay on Friday.'])->assertSessionHas('status', 'The hold was lifted. The employer was told.');
    $this->from($page)->post($lift, ['reason' => 'Again'])->assertSessionHasErrors(['hold' => 'This employer is not on hold.']);

    $logged = Activity::query()->where('event', 'hold_lifted')->sole();
    expect([$logged->causer_id, $logged->properties->get('attributes')])->toBe([$this->ceo->id, ['reason' => 'They pay on Friday.']])
        ->and(remittanceMails($this->hr))->toContain('employer.lifted');

    checkRemittances('2027-01-05');
    expect([$this->employer->refresh()->status, $this->employer->hold_reason])->toBe([EmployerStatus::Active, null]);

    // A later unpaid payday can.
    listFor($this->employer, '2027-01-25');
    deductionDay('2027-01-25');
    answerLine($this->advance, $this->hr, true, 2);
    checkRemittances('2027-02-04');
    expect($this->employer->refresh()->status)->toBe(EmployerStatus::OnHold);
});

it('covers every payday that came due during a hold when it is lifted', function (): void {
    answerLine($this->advance, $this->hr, true);
    checkRemittances('2027-01-04');
    listFor($this->employer, '2027-01-25');
    deductionDay('2027-01-25');
    answerLine($this->advance, $this->hr, true, 2);
    checkRemittances('2027-02-04');
    app(LiftEmployerHold::class)->handle($this->employer, $this->ceo, 'Agreed a plan.');
    checkRemittances('2027-02-05');

    expect($this->employer->refresh()->status)->toBe(EmployerStatus::Active)
        ->and(array_count_values(remittanceMails($this->hr))['employer.hold'])->toBe(1);
});

it('does not let the employer form start or end a hold', function (): void {
    $admin = staffMember();
    $fields = [
        'name' => $this->employer->name, 'mou_reference' => $this->employer->mou_reference, 'mou_start_date' => $this->employer->mou_start_date->toDateString(),
        'payday_day' => 25, 'repayment_method' => 'payroll_deduction', 'max_tenure_months' => 3, 'payroll_cutoff_days' => 7, 'max_portal_users' => 2,
        'payslips_required' => 1, 'bank_statements_required' => 0, 'pre_approval_form_required' => 0,
    ];
    $update = route('admin.employers.update', $this->employer);
    $this->actingAs($admin, 'staff')->put($update, [...$fields, 'status' => 'on_hold'])->assertSessionHasErrors('status');

    answerLine($this->advance, $this->hr, true);
    checkRemittances('2027-01-04');
    // Their session ended in the days that passed.
    $this->flushSession();
    $this->actingAs($admin, 'staff');
    foreach (['active', 'inactive'] as $status) {
        $this->put($update, [...$fields, 'status' => $status])->assertSessionHasErrors('status');
    }
    $this->get(route('admin.employers.edit', $this->employer))->assertInertia(fn ($page) => $page->where('statuses', ['on_hold']));
    $this->put($update, [...$fields, 'name' => 'New Test Name', 'status' => 'on_hold'])->assertSessionHasNoErrors();
    expect([$this->employer->refresh()->status, $this->employer->name])->toBe([EmployerStatus::OnHold, 'New Test Name']);
});

it('holds an inactive employer only once it is active again', function (): void {
    answerLine($this->advance, $this->hr, true);
    $this->employer->update(['status' => EmployerStatus::Inactive]);
    checkRemittances('2027-01-04');
    expect($this->employer->refresh()->status)->toBe(EmployerStatus::Inactive);

    $this->employer->update(['status' => EmployerStatus::Active]);
    checkRemittances('2027-01-05');
    expect($this->employer->refresh()->status)->toBe(EmployerStatus::OnHold);
});

it('finds an employer payment the balance does not match', function (): void {
    answerLine($this->advance, $this->hr, true);
    $payment = remit($this->schedule, '100');
    DB::transaction(fn () => EmployerBalance::reverseReceived($payment, $this->accounts->id));
    Config::set('monitoring.alert_email', 'alerts@example.com');

    expect(LedgerCheck::employerMismatches())->toBe([$this->employer->id])
        ->and(LedgerCheck::mismatches())->toBe([]);
    $this->artisan('app:reconcile-ledger')->assertFailed();
    Mail::assertSent(LedgerMismatch::class, function (LedgerMismatch $mail): bool {
        $mail->assertSeeInHtml("The employer numbers are {$this->employer->id}.");
        $mail->assertDontSeeInHtml('The advance numbers are');

        return true;
    });
});

it('refuses impossible payments in the database itself', function (string $sql): void {
    answerLine($this->advance, $this->hr, true);
    remit($this->schedule, '100');

    expect(fn () => DB::transaction(fn () => DB::statement($sql)))->toThrow(QueryException::class);
})->with([
    'no money' => 'UPDATE employer_remittances SET amount_ngwee = 0',
    'half recorded' => 'UPDATE employer_remittances SET recorded_by = NULL',
    'a hold without a reason' => "UPDATE employers SET status = 'on_hold'",
    'a deleted entry' => "DELETE FROM employer_balance_entries WHERE entry_type = 'remittance_received'",
]);
