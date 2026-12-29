<?php

declare(strict_types=1);

use App\Domain\Affordability\Models\AffordabilityAssessment;
use App\Domain\Applications\Actions\ApplyForAdvance;
use App\Domain\Applications\Data\AdvanceRequest;
use App\Domain\Applications\Enums\AdvanceDocumentType;
use App\Domain\Applications\Enums\AdvanceStatus;
use App\Domain\Applications\Exceptions\DocumentsMissing;
use App\Domain\Applications\Models\Advance;
use App\Domain\Applications\Models\AdvanceDocument;
use App\Domain\Applications\Models\AdvanceEvent;
use App\Domain\Applications\Notifications\AdvanceUpdateMail;
use App\Domain\Decisioning\Actions\RunAdvanceRules;
use App\Domain\Employers\Enums\EmployerStatus;
use App\Domain\Employers\Models\Employer;
use App\Domain\Identity\Enums\AccountStatus;
use App\Domain\Identity\Enums\StaffRole;
use App\Domain\Identity\Models\Borrower;
use App\Domain\Kyc\Enums\KycStatus;
use Brick\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

// PHASES.md P2-01 to P2-06, P2-18 and P2-19. Fake data only (CLAUDE.md section 3, rule 8). The
// uploads themselves are in ApplicationDocumentsTest.php.

beforeEach(function (): void {
    $this->withoutVite();
    Mail::fake();
    Storage::fake('local');
    $this->travelTo(CarbonImmutable::parse('2026-12-10 09:00', 'Africa/Lusaka'));
});

/**
 * The client's example: K1,000 over 2 months, moved to a payout on 10 December, payday 25th.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function application(array $overrides = []): array
{
    return array_merge([
        'amount' => '1000',
        'net_pay' => '10000',
        'other_loans' => '0',
        'tenure_months' => '2',
        'application_key' => (string) Str::uuid(),
    ], $overrides);
}

function directApplication(string $repayOn, array $overrides = []): array
{
    $answers = application(['repayment_date' => $repayOn, ...$overrides]);
    unset($answers['tenure_months']);

    return $answers;
}

/**
 * @return list<string>
 */
function storedAdvanceFiles(): array
{
    return Storage::disk('local')->allFiles('advance-documents');
}

function applyThroughPortal(Borrower $borrower, array $overrides = []): Advance
{
    uploadApplicationFiles($borrower);
    test()->actingAs($borrower->user, 'borrower')->post('/app/advances', application($overrides))->assertSessionHasNoErrors();

    return Advance::query()->where('borrower_id', $borrower->id)->latest('id')->firstOrFail();
}

it('shows the form with the employer, payday and repayment method locked', function (): void {
    $borrower = readyBorrower(Employer::factory()->create(['name' => 'Test Mining Limited', 'max_tenure_months' => 6]));

    $this->actingAs($borrower->user, 'borrower')->get('/app')
        ->assertInertia(fn (AssertableInertia $page) => $page->where('canApply', true));

    $this->get('/app/advances/apply')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->component('borrower/apply')
        ->where('employer', ['name' => 'Test Mining Limited', 'payroll' => true, 'paydayDay' => 25, 'maxTenureMonths' => 6])
        ->where('documents', [['type' => 'payslip', 'complete' => false, 'canUpload' => true, 'files' => []]])
        ->where('earliestDate', '2026-12-11')
        ->where('latestDate', '2027-01-10')
        ->has('applicationKey'));
});

it('works out the charges on the server and stores nothing', function (): void {
    $borrower = readyBorrower();
    $this->actingAs($borrower->user, 'borrower');

    $this->postJson('/app/advances/quote', application())->assertOk()->assertJson([
        'amount' => 'ZMW 1,000.00',
        'applicationFee' => 'ZMW 50.00',
        'youReceive' => 'ZMW 950.00',
        'charges' => 'ZMW 225.00',
        'monthlyRepayment' => 'ZMW 612.50',
        'totalRepayment' => 'ZMW 1,225.00',
        'firstRepaymentDate' => '25 December 2026',
        'payroll' => true,
    ]);

    expect(Advance::query()->count())->toBe(0);
});

it('works out a direct settlement advance by the day', function (): void {
    $borrower = readyBorrower(Employer::factory()->directSettlement()->create());

    $this->actingAs($borrower->user, 'borrower')->postJson('/app/advances/quote', directApplication('2026-12-30'))
        ->assertOk()
        ->assertJson(['charges' => 'ZMW 100.00', 'totalRepayment' => 'ZMW 1,100.00', 'firstRepaymentDate' => '30 December 2026', 'payroll' => false]);
});

it('sends an application to the employer with its declared pay and payslips', function (): void {
    $employer = Employer::factory()->create();
    $hr = employerPortalUser($employer);
    $otherHr = employerPortalUser();
    $officer = staffMember(StaffRole::LoanOfficer);
    $borrower = readyBorrower($employer);
    uploadApplicationFiles($borrower);

    $response = $this->actingAs($borrower->user, 'borrower')->post('/app/advances', application(['net_pay' => '10000.50', 'other_loans' => '250.25']));
    $advance = Advance::query()->sole();
    $response->assertRedirect("/app/advances/{$advance->id}")->assertSessionHas('status', 'Your application was sent. Your employer will review it first.');

    expect($advance->status)->toBe(AdvanceStatus::EmployerReview)
        ->and($advance->employer_id)->toBe($employer->id)
        ->and($advance->principal_ngwee)->toBe(100000)
        ->and($advance->tenure_months)->toBe(2)
        ->and($advance->repayment_date)->toBeNull()
        ->and($advance->applied_on->toDateString())->toBe('2026-12-10')
        // Pricing is copied when the offer is made, not here (CLAUDE.md section 5, rule 7).
        ->and($advance->pricing_plan_id)->toBeNull()
        ->and($advance->total_repayment_ngwee)->toBeNull()
        ->and(DB::table('ledger_entries')->count())->toBe(0);

    $assessment = AffordabilityAssessment::query()->sole();
    expect($assessment->declared_net_pay_ngwee)->toBe(1000050)
        ->and($assessment->other_loan_repayments_ngwee)->toBe(25025)
        // Only the employer confirms it.
        ->and($assessment->confirmed_net_pay_ngwee)->toBeNull();

    $documents = $advance->documents()->orderBy('id')->get();
    expect($documents->map(fn (AdvanceDocument $document): array => [$document->type, $document->borrower_id])->all())
        ->toBe([[AdvanceDocumentType::Payslip, $borrower->id], [AdvanceDocumentType::Payslip, $borrower->id]])
        ->and($documents->pluck('path')->all())->each->toMatch('#^advance-documents/[0-9a-f]{40}\.pdf$#')
        ->and(storedAdvanceFiles())->toEqualCanonicalizing($documents->pluck('path')->all());

    $event = AdvanceEvent::query()->sole();
    expect($event->from_status)->toBeNull()
        ->and($event->to_status)->toBe(AdvanceStatus::EmployerReview)
        ->and($event->actor_id)->toBe($borrower->user_id);

    foreach ([$hr, $officer] as $told) {
        Mail::assertQueued(AdvanceUpdateMail::class, fn (AdvanceUpdateMail $mail): bool => $mail->hasTo((string) $told->email) && $mail->event === 'applied');
    }
    Mail::assertNotQueued(AdvanceUpdateMail::class, fn (AdvanceUpdateMail $mail): bool => $mail->hasTo((string) $otherHr->email));
});

it('puts no amount or pay in the emails', function (): void {
    $borrower = readyBorrower();
    $advance = applyThroughPortal($borrower);

    foreach (['admin', 'employer'] as $audience) {
        $html = (new AdvanceUpdateMail($advance, $audience, 'applied', 'https://example.com'))->render();
        expect($html)->toContain('Test Borrower')->not->toContain('1,000')->not->toContain('10,000')->not->toContain('mail_advance');
    }
});

it('never writes net pay to the activity log or back to the session', function (): void {
    $borrower = readyBorrower();
    applyThroughPortal($borrower, ['net_pay' => '9876.54', 'other_loans' => '123.45']);

    expect(Activity::query()->get()->toJson())->not->toContain('987654')->not->toContain('9876.54')->not->toContain('advance-documents');

    $this->post('/app/advances', application(['net_pay' => '9876.54', 'amount' => '']))->assertSessionHasErrors('amount');
    expect(session()->getOldInput())->not->toHaveKeys(['net_pay', 'other_loans']);
});

it('makes one advance when the same form is sent twice', function (): void {
    $borrower = readyBorrower();
    $key = (string) Str::uuid();
    $first = applyThroughPortal($borrower, ['application_key' => $key]);

    $this->post('/app/advances', application(['application_key' => $key]))
        ->assertRedirect("/app/advances/{$first->id}");

    expect(Advance::query()->count())->toBe(1)
        ->and(AdvanceEvent::query()->count())->toBe(1)
        ->and(storedAdvanceFiles())->toHaveCount(2);
    Mail::assertNotQueued(AdvanceUpdateMail::class, 2);
});

it('keeps form keys apart for different borrowers', function (): void {
    $key = (string) Str::uuid();
    $first = applyThroughPortal(readyBorrower(), ['application_key' => $key]);
    $second = applyThroughPortal(readyBorrower(name: 'Other Borrower'), ['application_key' => $key]);

    expect($second->id)->not->toBe($first->id);
});

it('checks every answer', function (array $overrides, string $field, string $message): void {
    $borrower = readyBorrower(Employer::factory()->create(['max_tenure_months' => 3]));

    $this->actingAs($borrower->user, 'borrower')->post('/app/advances', application($overrides))->assertSessionHasErrors([$field => $message]);

    expect(Advance::query()->count())->toBe(0)->and(storedAdvanceFiles())->toBe([]);
})->with([
    'no amount' => [['amount' => ''], 'amount', 'Enter the amount you want to apply for.'],
    'three decimals' => [['amount' => '1000.555'], 'amount', 'Enter the amount using digits and one decimal point, for example 2500.50.'],
    'one ngwee under the minimum' => [['amount' => '499.99'], 'amount', 'Enter an amount of at least ZMW 500.00.'],
    'no net pay' => [['net_pay' => ''], 'net_pay', 'Enter your monthly net pay.'],
    'negative net pay' => [['net_pay' => '-1'], 'net_pay', 'Enter the amount using digits and one decimal point, for example 2500.50.'],
    'no other loans answer' => [['other_loans' => ''], 'other_loans', 'Enter what you repay each month on other loans. Enter 0 if you have none.'],
    'no months' => [['tenure_months' => '0'], 'tenure_months', 'Choose a repayment period from the list.'],
    'past the employer maximum' => [['tenure_months' => '4'], 'tenure_months', 'Choose a repayment period from the list.'],
    'no payslips' => [[], 'payslip', 'Upload your payslips for the last 2 months.'],
    'no key' => [['application_key' => 'x'], 'application_key', 'We could not submit this form. Open the application page again and apply from there.'],
]);

it('accepts the minimum exactly', function (): void {
    expect(applyThroughPortal(readyBorrower(), ['amount' => '500'])->principal_ngwee)->toBe(50000);
});

it('applies the 40% limit to the ngwee on declared pay', function (string $netPay, string $otherLoans, bool $allowed): void {
    $borrower = readyBorrower();
    uploadApplicationFiles($borrower);
    $response = $this->actingAs($borrower->user, 'borrower')->post('/app/advances', application(['net_pay' => $netPay, 'other_loans' => $otherLoans]));

    $allowed
        ? $response->assertSessionHasNoErrors()
        : $response->assertSessionHasErrors(['amount' => 'The monthly repayment is more than you can take on. Enter a smaller amount or choose a longer repayment period.']);

    expect(Advance::query()->count())->toBe($allowed ? 1 : 0);
})->with([
    // K612.50 a month is 40% of K1,531.25.
    'exactly at the limit' => ['1531.25', '0', true],
    'one ngwee under' => ['1531.24', '0', false],
    'at the limit after other loans' => ['1631.25', '100', true],
    'one ngwee more on other loans' => ['1631.25', '100.01', false],
    'other loans above net pay' => ['100', '5000', false],
]);

it('counts advances already offered towards the limit', function (): void {
    $borrower = readyBorrower();
    // K612.50 a month is held from the offer.
    app(RunAdvanceRules::class)->handle(advanceInAutoCheck($borrower));
    uploadApplicationFiles($borrower);
    $this->actingAs($borrower->user, 'borrower');

    // Two at K612.50 need K3,062.50 of net pay.
    $this->post('/app/advances', application(['net_pay' => '3062.49']))->assertSessionHasErrors('amount');
    $this->post('/app/advances', application(['net_pay' => '3062.50']))->assertSessionHasNoErrors();

    expect(Advance::query()->count())->toBe(2);
});

it('offers repayment dates from tomorrow to the end of the window', function (string $today, string $date, bool $allowed): void {
    $this->travelTo(CarbonImmutable::parse("{$today} 09:00", 'Africa/Lusaka'));
    $borrower = readyBorrower(Employer::factory()->directSettlement()->create());
    uploadApplicationFiles($borrower);
    $response = $this->actingAs($borrower->user, 'borrower')->post('/app/advances', directApplication($date));

    $allowed ? $response->assertSessionHasNoErrors() : $response->assertSessionHasErrors('repayment_date');
})->with([
    'same day' => ['2026-12-10', '2026-12-10', false],
    'tomorrow' => ['2026-12-10', '2026-12-11', true],
    'applied on the 20th, the 10th' => ['2026-12-20', '2027-01-10', true],
    'applied on the 20th, the 11th' => ['2026-12-20', '2027-01-11', false],
    'applied on the 21st, month end' => ['2026-12-21', '2027-01-31', true],
    'applied in January, end of February' => ['2027-01-31', '2027-02-28', true],
    'applied in January, after February' => ['2027-01-31', '2027-03-01', false],
    'leap year' => ['2028-01-31', '2028-02-29', true],
    'not a real date' => ['2027-01-31', '2027-02-30', false],
]);

it('uses the day in Lusaka just after midnight', function (): void {
    // 00:30 on the 21st in Lusaka is still the 20th in UTC.
    $this->travelTo(CarbonImmutable::parse('2026-12-21 00:30', 'Africa/Lusaka'));
    $borrower = readyBorrower(Employer::factory()->directSettlement()->create());
    uploadApplicationFiles($borrower);

    $this->actingAs($borrower->user, 'borrower')->post('/app/advances', directApplication('2027-01-31'))->assertSessionHasNoErrors();

    expect(Advance::query()->sole()->applied_on->toDateString())->toBe('2026-12-21')
        ->and(Advance::query()->sole()->repayment_date?->toDateString())->toBe('2027-01-31');
});

it('ignores an employer or repayment method sent with the form', function (): void {
    $borrower = readyBorrower();
    $other = Employer::factory()->directSettlement()->create();
    $advance = applyThroughPortal($borrower, ['employer_id' => $other->id, 'repayment_method' => 'direct_settlement', 'repayment_date' => '2026-12-30', 'status' => 'offered', 'borrower_id' => 999]);

    expect($advance->employer_id)->toBe($borrower->employer_id)
        ->and($advance->isPayroll())->toBeTrue()
        ->and($advance->repayment_date)->toBeNull()
        ->and($advance->status)->toBe(AdvanceStatus::EmployerReview);
});

it('refuses a borrower whose account is not active', function (AccountStatus $status): void {
    $borrower = readyBorrower();
    $borrower->account_status = $status;
    $borrower->account_status_reason = in_array($status, [AccountStatus::Rejected, AccountStatus::Suspended], true) ? 'Test reason.' : null;
    $borrower->save();
    $this->actingAs($borrower->user, 'borrower');

    $this->get('/app')->assertInertia(fn (AssertableInertia $page) => $page->where('canApply', false));
    $this->get('/app/advances/apply')->assertRedirect('/app');
    $this->postJson('/app/advances/quote', application())->assertJsonValidationErrors(['application' => 'You can apply once your account is active.']);
    $this->post('/app/advances', application())->assertSessionHasErrors('application');

    expect(Advance::query()->count())->toBe(0)->and(storedAdvanceFiles())->toBe([]);
})->with([AccountStatus::PendingEmployer, AccountStatus::PendingLender, AccountStatus::Rejected, AccountStatus::Suspended]);

it('refuses a borrower whose documents are not approved', function (): void {
    $borrower = readyBorrower();
    $borrower->kyc_status = KycStatus::Submitted;
    $borrower->save();

    $this->actingAs($borrower->user, 'borrower')->post('/app/advances', application())->assertSessionHasErrors('application');
});

it('refuses new applications when the employer cannot take them, without saying why', function (array $employer): void {
    $borrower = readyBorrower(Employer::factory()->create($employer));
    $this->actingAs($borrower->user, 'borrower');

    $this->get('/app')->assertInertia(fn (AssertableInertia $page) => $page->where('canApply', false));
    $this->post('/app/advances', application())
        ->assertSessionHasErrors(['application' => 'New applications are not available at the moment. Please contact your HR.']);
})->with([
    'inactive' => [['status' => EmployerStatus::Inactive]],
    'MOU ended yesterday' => [['mou_end_date' => '2026-12-09']],
    'MOU starts tomorrow' => [['mou_start_date' => '2026-12-11']],
]);

it('takes applications on the first and last day of the MOU', function (array $employer): void {
    expect(applyThroughPortal(readyBorrower(Employer::factory()->create($employer)))->status)->toBe(AdvanceStatus::EmployerReview);
})->with([
    'first day' => [['mou_start_date' => '2026-12-10']],
    'last day' => [['mou_end_date' => '2026-12-10']],
]);

it('requires the pre-approval form only when the employer asks for it', function (): void {
    $borrower = readyBorrower(Employer::factory()->create(['pre_approval_form_required' => true]));
    $this->actingAs($borrower->user, 'borrower');

    $this->get('/app/advances/apply')->assertInertia(fn (AssertableInertia $page) => $page->has('documents', 2)->where('documents.1.type', 'pre_approval_form'));
    $this->post('/app/advances', application())->assertSessionHasErrors(['pre_approval_form' => 'Upload your signed employment confirmation letter or pre-approval form.']);

    $advance = applyThroughPortal($borrower);
    expect($advance->documents()->where('type', AdvanceDocumentType::PreApprovalForm)->count())->toBe(1)
        ->and(storedAdvanceFiles())->toHaveCount(3);

    // On every application, not only the first.
    $this->post('/app/advances', application())->assertSessionHasErrors('pre_approval_form');
});

it('does not keep a pre-approval form the employer did not ask for', function (): void {
    $this->actingAs(readyBorrower()->user, 'borrower')->post('/app/advances/documents', ['type' => 'pre_approval_form', 'file' => employerPdf('form')])
        ->assertSessionHasErrors(['file' => 'We could not submit this form. Open the application page again and apply from there.']);

    expect(AdvanceDocument::query()->count())->toBe(0)->and(storedAdvanceFiles())->toBe([]);
});

it('refuses an application without the form when the setting was turned on after the page opened', function (): void {
    $employer = Employer::factory()->create();
    $borrower = readyBorrower($employer);
    uploadApplicationFiles($borrower);
    $employer->update(['pre_approval_form_required' => true]);
    $request = new AdvanceRequest(Money::of(1000, 'ZMW'), Money::of(10000, 'ZMW'), Money::zero('ZMW'), 2, null);

    expect(fn () => app(ApplyForAdvance::class)->handle($borrower, $request, (string) Str::uuid()))->toThrow(DocumentsMissing::class);
    // The payslips stay for the next try.
    expect(Advance::query()->count())->toBe(0)->and(storedAdvanceFiles())->toHaveCount(2);
});

it('refuses files that are not a real PDF, JPEG or PNG, or are too large', function (Closure $file, string $message): void {
    $this->actingAs(readyBorrower()->user, 'borrower')->post('/app/advances/documents', ['type' => 'payslip', 'file' => $file()])
        ->assertSessionHasErrors(['file' => $message]);

    expect(AdvanceDocument::query()->count())->toBe(0)->and(storedAdvanceFiles())->toBe([]);
})->with([
    'a script named as a PDF' => [function (): UploadedFile {
        $path = (string) tempnam(sys_get_temp_dir(), 'payslip-test-');
        file_put_contents($path, '<?php echo 1;');

        return new UploadedFile($path, 'payslip.pdf', 'application/pdf', UPLOAD_ERR_OK, true);
    }, 'Upload a PDF, JPEG or PNG file.'],
    'over 10 MB' => [fn (): UploadedFile => UploadedFile::fake()->create('big.pdf', 10241, 'application/pdf'), 'Upload a file of up to 10 MB.'],
]);

it('writes images out again under a random name', function (): void {
    $this->actingAs(readyBorrower()->user, 'borrower')->post('/app/advances/documents', ['type' => 'payslip', 'file' => UploadedFile::fake()->image('my-payslip.jpg', 60, 60)])
        ->assertSessionHasNoErrors();

    expect(AdvanceDocument::query()->sole()->path)->toMatch('#^advance-documents/[0-9a-f]{40}\.jpg$#');
});

it('opens the payslip for loan officers only, through a signed link', function (): void {
    $borrower = readyBorrower(Employer::factory()->create(['pre_approval_form_required' => true]));
    $advance = applyThroughPortal($borrower);
    $payslip = $advance->documents()->where('type', AdvanceDocumentType::Payslip)->orderBy('id')->firstOrFail()->id;
    $link = fn (int $document): string => URL::temporarySignedRoute('admin.advances.documents.show', now()->addMinutes(5), ['advance' => $advance->id, 'document' => $document]);

    // Not signed in as staff.
    $this->get($link($payslip))->assertRedirect('/admin/login');

    $this->actingAs(staffMember(StaffRole::LoanOfficer), 'staff');
    $this->get("/admin/advances/{$advance->id}")->assertInertia(fn (AssertableInertia $page) => $page
        ->where('application.netPay', 'ZMW 10,000.00')
        ->where('application.otherLoans', 'ZMW 0.00')
        ->has('application.documents', 3));
    $this->get($link($payslip))->assertOk()->assertDownload("payslip-{$advance->id}-1.pdf")->assertHeader('X-Content-Type-Options', 'nosniff');
    $this->get("/admin/advances/{$advance->id}/documents/{$payslip}")->assertForbidden();
    $this->get($link($payslip + 1000))->assertNotFound();

    $expired = $link($payslip);
    $this->travel(6)->minutes();
    $this->get($expired)->assertForbidden();
});

it('hides salary figures and the payslip from other staff', function (StaffRole $role): void {
    $borrower = readyBorrower(Employer::factory()->create(['pre_approval_form_required' => true]));
    $advance = applyThroughPortal($borrower);
    $link = fn (AdvanceDocumentType $type): string => URL::temporarySignedRoute('admin.advances.documents.show', now()->addMinutes(5), [
        'advance' => $advance->id,
        'document' => $advance->documents()->where('type', $type)->orderBy('id')->firstOrFail()->id,
    ]);
    $this->actingAs(staffMember($role), 'staff');

    $this->get("/admin/advances/{$advance->id}")->assertInertia(fn (AssertableInertia $page) => $page
        ->where('application.netPay', null)
        ->where('application.otherLoans', null)
        ->has('application.documents', 1)
        ->where('application.documents.0.type', 'pre_approval_form'));
    $this->get($link(AdvanceDocumentType::Payslip))->assertForbidden();
    $this->get($link(AdvanceDocumentType::PreApprovalForm))->assertOk();
})->with([StaffRole::Admin, StaffRole::Accounts]);

it('keeps applications private to the borrower', function (): void {
    $advance = applyThroughPortal(readyBorrower());

    $this->actingAs(readyBorrower(name: 'Other Borrower')->user, 'borrower')->get("/app/advances/{$advance->id}")->assertForbidden();
});

it('needs a borrower login', function (): void {
    $this->get('/app/advances/apply')->assertRedirect('/app/login');
    $this->post('/app/advances', application())->assertRedirect('/app/login');
    $this->post('/app/advances/quote', application())->assertRedirect('/app/login');
});

it('allows 5 applications an hour for each borrower', function (): void {
    $borrower = readyBorrower();
    $this->actingAs($borrower->user, 'borrower');

    foreach (range(1, 5) as $try) {
        $this->post('/app/advances', application(['amount' => '']))->assertSessionHasErrors('amount');
    }

    $this->post('/app/advances', application())->assertTooManyRequests();
    applyThroughPortal(readyBorrower(name: 'Other Borrower'));
});

it('saves the document ticks and logs the change', function (): void {
    $employer = Employer::factory()->create();
    $details = ['name' => $employer->name, 'mou_reference' => $employer->mou_reference, 'mou_start_date' => '2026-01-01', 'mou_end_date' => '', 'payday_day' => '25', 'repayment_method' => 'payroll_deduction', 'max_tenure_months' => '6', 'payroll_cutoff_days' => '7', 'status' => 'active', 'max_portal_users' => '2'];
    $this->actingAs(staffMember(), 'staff');

    // Payslips start ticked for every employer, and nothing else does.
    $ticks = ['payslips_required' => false, 'bank_statements_required' => true, 'pre_approval_form_required' => true];
    expect($employer->refresh()->only(array_keys($ticks)))->toBe(array_map(static fn (bool $tick): bool => ! $tick, $ticks));

    foreach (array_keys($ticks) as $tick) {
        $this->put("/admin/employers/{$employer->id}", [...$details, ...Arr::except($ticks, $tick)])->assertSessionHasErrors([$tick => 'Choose which documents employees must upload.']);
    }
    $this->put("/admin/employers/{$employer->id}", [...$details, ...$ticks])->assertSessionHasNoErrors();

    expect($employer->refresh()->only(array_keys($ticks)))->toBe($ticks)
        ->and(Activity::query()->where('subject_type', $employer->getMorphClass())->where('subject_id', $employer->id)->latest('id')->firstOrFail()->properties['attributes'])
        ->toMatchArray($ticks);
    $this->get("/admin/employers/{$employer->id}")->assertInertia(fn (AssertableInertia $page) => $page
        ->where('employer.payslipsRequired', false)
        ->where('employer.bankStatementsRequired', true)
        ->where('employer.preApprovalFormRequired', true));
});
