<?php

declare(strict_types=1);

use App\Domain\Affordability\Enums\EmploymentType;
use App\Domain\Affordability\Models\AffordabilityAssessment;
use App\Domain\Applications\Actions\ApproveAsEmployer;
use App\Domain\Applications\Actions\DeclineAsEmployer;
use App\Domain\Applications\Data\EmployerReview;
use App\Domain\Applications\Enums\AdvanceStatus;
use App\Domain\Applications\Exceptions\AdvanceTransitionRefused;
use App\Domain\Applications\Exceptions\UndertakingNotApproved;
use App\Domain\Applications\Models\Advance;
use App\Domain\Applications\Models\AdvanceEvent;
use App\Domain\Applications\Notifications\AdvanceUpdateMail;
use App\Domain\Decisioning\Enums\AdvanceRule;
use App\Domain\Decisioning\Models\AdvanceRuleResult;
use App\Domain\Employers\Models\Employer;
use App\Domain\Employers\Models\EmployerUser;
use App\Domain\Identity\Enums\StaffRole;
use App\Domain\Ledger\Models\LedgerEntry;
use App\Domain\Notifications\Gateways\FakeSmsGateway;
use App\Domain\Offers\Models\Offer;
use App\Domain\Pricing\Models\PricingPlan;
use Brick\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

// PHASES.md P2-X1, SYSTEM_DESIGN.md sections 6.2 and 6.3. Fake data only.

beforeEach(function (): void {
    $this->withoutVite();
    Mail::fake();
    Storage::fake('local');
    $this->travelTo(CarbonImmutable::parse('2026-12-10 09:00', 'Africa/Lusaka'));
});

// K1,000 over 2 months from the borrower's own form, repaid on 25 December and 25 January.
function requestFor(Employer $employer, array $overrides = []): Advance
{
    $borrower = readyBorrower($employer, 'Test Applicant');
    uploadApplicationFiles($borrower);

    test()->actingAs($borrower->user, 'borrower')->post('/app/advances', array_merge([
        'amount' => '1000',
        'net_pay' => '10000',
        'other_loans' => '321.09',
        'tenure_months' => '2',
        'application_key' => (string) Str::uuid(),
    ], $overrides))->assertSessionHasNoErrors();

    return Advance::query()->withoutGlobalScopes()->where('borrower_id', $borrower->id)->sole();
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function reviewAnswers(array $overrides = []): array
{
    return array_merge([
        'on_payroll' => true,
        'net_pay' => '9000.50',
        'past_probation' => 'yes',
        'employment_type' => 'permanent',
        'contract_end_date' => '',
        'undertaking' => true,
        'undertaking_version' => config('advances.undertaking_version'),
    ], $overrides);
}

function permanentReview(): EmployerReview
{
    return new EmployerReview(Money::of('9000', 'ZMW'), true, EmploymentType::Permanent, null);
}

it('lists only the requests of the employer\'s own staff', function (): void {
    $employer = Employer::factory()->create();
    $mine = requestFor($employer);
    requestFor(Employer::factory()->create());

    $this->actingAs(employerPortalUser($employer), 'employer')->get('/employer/advances')->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('employer/advances/index')
            ->has('advances.data', 1)
            ->where('advances.data.0.id', $mine->id)
            ->where('advances.data.0.outcome', 'waiting')
            ->where('advances.data.0.amount', 'ZMW 1,000.00')
            ->missing('advances.data.0.status'));

    $this->get('/employer')->assertInertia(fn (AssertableInertia $page) => $page->where('requestsWaiting', 1)
        ->has('requests', 1)
        ->where('requests.0.id', $mine->id)
        ->where('requests.0.amount', 'ZMW 1,000.00')
        ->missing('requests.0.netPay'));
});

it('lists requests with the same number of queries however many there are', function (): void {
    $employer = Employer::factory()->create();
    requestFor($employer);
    $this->actingAs(employerPortalUser($employer), 'employer');

    $count = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get('/employer/advances')->assertOk();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };

    $one = $count();
    requestFor($employer);
    requestFor($employer);
    $this->actingAs(employerPortalUser($employer), 'employer');

    expect($count())->toBe($one);
});

it('shows what the employer needs and never the other loans, NRC or phone', function (): void {
    $employer = Employer::factory()->create(['pre_approval_form_required' => true]);
    $advance = requestFor($employer);

    $response = $this->actingAs(employerPortalUser($employer), 'employer')->get("/employer/advances/{$advance->id}")->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('employer/advances/show')
            ->where('advance.name', 'Test Applicant')
            ->where('review.declaredNetPay', 'ZMW 10,000.00')
            ->where('review.netPay', '10000.00')
            ->has('review.documents', 3)
            ->has('review.undertaking', 2)
            ->where('review.earliestContractEnd', '2026-12-11')
            ->where('review.canApprove', true));

    expect($response->getContent())->not->toContain('321.09')
        ->not->toContain((string) $advance->borrower->nrc)
        ->not->toContain((string) $advance->borrower->user->phone);
});

it('asks only payroll employers to undertake deductions', function (): void {
    $employer = Employer::factory()->directSettlement()->create();
    $advance = requestFor($employer, ['tenure_months' => null, 'repayment_date' => '2026-12-30']);

    $this->actingAs(employerPortalUser($employer), 'employer')->get("/employer/advances/{$advance->id}")
        ->assertInertia(fn (AssertableInertia $page) => $page->has('review.undertaking', 1));
});

it('approves a request, saves the answers and sends the offer when every rule passes', function (): void {
    $employer = Employer::factory()->create();
    $user = employerPortalUser($employer);
    $officer = staffMember(StaffRole::LoanOfficer);
    $advance = requestFor($employer);

    $this->actingAs($user, 'employer')->post("/employer/advances/{$advance->id}/approve", reviewAnswers())
        ->assertRedirect('/employer/advances')
        ->assertSessionHas('status', 'You approved this request. Dynamik will take it from here.');

    $assessment = AffordabilityAssessment::query()->where('advance_id', $advance->id)->sole();

    expect($advance->refresh()->status)->toBe(AdvanceStatus::Offered)
        ->and($assessment->declared_net_pay_ngwee)->toBe(1000000)
        ->and($assessment->confirmed_net_pay_ngwee)->toBe(900050)
        ->and($assessment->confirmed_by)->toBe($user->id)
        ->and($assessment->confirmed_at?->equalTo(now()))->toBeTrue()
        ->and($assessment->past_probation)->toBeTrue()
        ->and($assessment->employment_type)->toBe(EmploymentType::Permanent)
        ->and($assessment->contract_end_date)->toBeNull()
        ->and($assessment->undertaking_version)->toBe(config('advances.undertaking_version'))
        ->and(Offer::query()->where('advance_id', $advance->id)->count())->toBe(1)
        ->and(AdvanceRuleResult::query()->where('advance_id', $advance->id)->where('passed', false)->count())->toBe(0)
        // No money moves until the payout.
        ->and(LedgerEntry::query()->count())->toBe(0);

    $event = AdvanceEvent::query()->where('advance_id', $advance->id)->where('to_status', AdvanceStatus::AutoCheck->value)->sole();
    expect($event->from_status)->toBe(AdvanceStatus::EmployerReview)->and($event->actor_id)->toBe($user->id);

    Mail::assertQueued(AdvanceUpdateMail::class, fn (AdvanceUpdateMail $mail): bool => $mail->hasTo((string) $officer->email) && $mail->event === 'employer_approved');
    Mail::assertQueued(AdvanceUpdateMail::class, fn (AdvanceUpdateMail $mail): bool => $mail->hasTo((string) $officer->email) && $mail->event === 'offered');
    expect(app(FakeSmsGateway::class)->lastMessageTo((string) $advance->borrower->user->phone))->not->toBeNull();
});

it('sends a request to a loan officer when an answer fails a rule', function (array $answers, AdvanceRule $rule): void {
    $employer = Employer::factory()->create();
    $advance = requestFor($employer);

    $this->actingAs(employerPortalUser($employer), 'employer')->post("/employer/advances/{$advance->id}/approve", reviewAnswers($answers))->assertSessionHasNoErrors();

    expect($advance->refresh()->status)->toBe(AdvanceStatus::OfficerReview)
        ->and(AdvanceRuleResult::query()->where('advance_id', $advance->id)->where('passed', false)->pluck('rule')->all())->toBe([$rule])
        ->and(Offer::query()->count())->toBe(0);

    // The employer still sees only its own decision.
    $this->get("/employer/advances/{$advance->id}")->assertInertia(fn (AssertableInertia $page) => $page->where('advance.outcome', 'approved')->where('review', null));
})->with([
    'probation not finished' => [['past_probation' => 'no'], AdvanceRule::Probation],
    // 40% of (K1,500 less K321.09) is K471.56, under the K612.50 repayment.
    'net pay too low' => [['net_pay' => '1500'], AdvanceRule::Limit],
    'contract ends before the last repayment' => [['employment_type' => 'fixed_term', 'contract_end_date' => '2027-01-24'], AdvanceRule::Contract],
    'contract ends on the last repayment' => [['employment_type' => 'fixed_term', 'contract_end_date' => '2027-01-25'], AdvanceRule::Contract],
]);

it('accepts a fixed-term contract that ends after the last repayment', function (): void {
    $employer = Employer::factory()->create();
    $advance = requestFor($employer);

    $this->actingAs(employerPortalUser($employer), 'employer')
        ->post("/employer/advances/{$advance->id}/approve", reviewAnswers(['employment_type' => 'fixed_term', 'contract_end_date' => '2027-01-26']))
        ->assertSessionHasNoErrors();

    expect($advance->refresh()->status)->toBe(AdvanceStatus::Offered)
        ->and(AffordabilityAssessment::query()->sole()->contract_end_date?->toDateString())->toBe('2027-01-26');
});

it('ignores a contract end date left behind by a permanent answer', function (): void {
    $employer = Employer::factory()->create();
    $advance = requestFor($employer);

    $this->actingAs(employerPortalUser($employer), 'employer')
        ->post("/employer/advances/{$advance->id}/approve", reviewAnswers(['contract_end_date' => '2020-01-01']))
        ->assertSessionHasNoErrors();

    expect(AffordabilityAssessment::query()->sole()->contract_end_date)->toBeNull();
});

it('asks for every answer', function (array $answers, string $field, string $message): void {
    $employer = Employer::factory()->create();
    $advance = requestFor($employer);

    $this->actingAs(employerPortalUser($employer), 'employer')
        ->post("/employer/advances/{$advance->id}/approve", reviewAnswers($answers))
        ->assertSessionHasErrors([$field => $message]);

    expect($advance->refresh()->status)->toBe(AdvanceStatus::EmployerReview);
})->with([
    [['on_payroll' => false], 'on_payroll', 'Confirm that this person is on your payroll. If they are not, decline the request.'],
    [['net_pay' => ''], 'net_pay', "Enter the employee's monthly net pay."],
    [['net_pay' => '-5'], 'net_pay', 'Enter the amount using digits and one decimal point, for example 2500.50.'],
    [['past_probation' => ''], 'past_probation', 'Choose one of the options.'],
    [['employment_type' => 'casual'], 'employment_type', 'Choose one of the options.'],
    [['employment_type' => 'fixed_term'], 'contract_end_date', 'Enter the date the contract ends.'],
    [['employment_type' => 'fixed_term', 'contract_end_date' => '2026-12-10'], 'contract_end_date', 'Enter a contract end date after today.'],
    [['undertaking' => false], 'undertaking', 'Accept the undertaking to approve this request.'],
    [['undertaking_version' => 'older'], 'undertaking_version', 'The undertaking has changed. Reload the page and read it again.'],
]);

it('declines a request with a reason the borrower sees', function (): void {
    $employer = Employer::factory()->create();
    $user = employerPortalUser($employer);
    $advance = requestFor($employer);

    $this->actingAs($user, 'employer');
    $this->post("/employer/advances/{$advance->id}/decline", ['reason' => ''])->assertSessionHasErrors(['reason' => 'Enter the reason Dynamik and the borrower will see.']);
    $this->post("/employer/advances/{$advance->id}/decline", ['reason' => 'Not on our payroll.'])
        ->assertRedirect('/employer/advances')
        ->assertSessionHas('status', 'You declined this request. We told the employee.');

    expect($advance->refresh()->status)->toBe(AdvanceStatus::Declined)
        ->and($advance->status_reason)->toBe('Not on our payroll.')
        ->and(AdvanceEvent::query()->where('advance_id', $advance->id)->latest('id')->firstOrFail()->actor_id)->toBe($user->id)
        ->and(app(FakeSmsGateway::class)->lastMessageTo((string) $advance->borrower->user->phone))->toStartWith('We could not approve this application.');

    $this->get("/employer/advances/{$advance->id}")->assertInertia(fn (AssertableInertia $page) => $page->where('advance.outcome', 'declined')->where('advance.reason', 'Not on our payroll.'));
    $this->actingAs($advance->borrower->user, 'borrower')->get("/app/advances/{$advance->id}")->assertInertia(fn (AssertableInertia $page) => $page->where('advance.reason', 'Not on our payroll.'));
});

it('decides a request only once', function (): void {
    $employer = Employer::factory()->create();
    $advance = requestFor($employer);
    $this->actingAs(employerPortalUser($employer), 'employer');

    $this->post("/employer/advances/{$advance->id}/approve", reviewAnswers())->assertSessionHasNoErrors();
    $this->post("/employer/advances/{$advance->id}/approve", reviewAnswers(['net_pay' => '1']))
        ->assertSessionHasErrors(['decision' => 'This request is not waiting for your decision any more.']);
    $this->post("/employer/advances/{$advance->id}/decline", ['reason' => 'Changed our mind.'])->assertSessionHasErrors('decision');

    expect($advance->refresh()->status)->toBe(AdvanceStatus::Offered)
        ->and(AffordabilityAssessment::query()->sole()->confirmed_net_pay_ngwee)->toBe(900050)
        ->and(Offer::query()->count())->toBe(1);
});

it('refuses both decisions from every other status', function (AdvanceStatus $status): void {
    $employer = Employer::factory()->create();
    $user = employerPortalUser($employer);
    $advance = requestFor($employer);
    DB::table('advances')->where('id', $advance->id)->update(['status' => $status->value]);

    expect(fn () => app(ApproveAsEmployer::class)->handle($advance, $user, permanentReview()))->toThrow(AdvanceTransitionRefused::class)
        ->and(fn () => app(DeclineAsEmployer::class)->handle($advance, $user, 'Test reason.'))->toThrow(AdvanceTransitionRefused::class)
        ->and($advance->refresh()->status)->toBe($status)
        ->and(AffordabilityAssessment::query()->sole()->confirmed_at)->toBeNull();
})->with(array_values(array_filter(AdvanceStatus::cases(), static fn (AdvanceStatus $status): bool => $status !== AdvanceStatus::EmployerReview)));

it('keeps another employer away from the request and its files', function (): void {
    $advance = requestFor(Employer::factory()->create());
    $stranger = employerPortalUser();
    $link = URL::temporarySignedRoute('employer.advances.documents.show', now()->addMinutes(5), ['advance' => $advance->id, 'document' => $advance->documents()->orderBy('id')->firstOrFail()->id]);

    $this->actingAs($stranger, 'employer');
    $this->get("/employer/advances/{$advance->id}")->assertNotFound();
    $this->post("/employer/advances/{$advance->id}/approve", reviewAnswers())->assertNotFound();
    $this->post("/employer/advances/{$advance->id}/decline", ['reason' => 'Not ours.'])->assertNotFound();
    $this->get($link)->assertNotFound();

    // The actions check too, not only the scope.
    expect(fn () => app(ApproveAsEmployer::class)->handle($advance, $stranger, permanentReview()))->toThrow(AuthorizationException::class)
        ->and(fn () => app(DeclineAsEmployer::class)->handle($advance, $stranger, 'Test reason.'))->toThrow(AuthorizationException::class)
        ->and(fn () => app(ApproveAsEmployer::class)->handle($advance, staffMember(), permanentReview()))->toThrow(AuthorizationException::class)
        ->and($advance->refresh()->status)->toBe(AdvanceStatus::EmployerReview);
});

it('refuses a disabled or unlinked employer user', function (): void {
    $employer = Employer::factory()->create();
    $advance = requestFor($employer);
    $disabled = employerPortalUser($employer, attributes: ['is_active' => false]);
    $unlinked = employerPortalUser($employer);
    EmployerUser::query()->where('user_id', $unlinked->id)->delete();

    expect($disabled->refresh()->can('reviewAsEmployer', $advance))->toBeFalse()
        ->and($unlinked->can('reviewAsEmployer', $advance))->toBeFalse();
});

it('opens documents only through a signed link while the request is waiting', function (): void {
    $employer = Employer::factory()->create();
    $advance = requestFor($employer);
    $payslip = $advance->documents()->orderBy('id')->firstOrFail()->id;
    $link = URL::temporarySignedRoute('employer.advances.documents.show', now()->addMinutes(5), ['advance' => $advance->id, 'document' => $payslip]);

    $this->actingAs(employerPortalUser($employer), 'employer');
    $this->get("/employer/advances/{$advance->id}/documents/{$payslip}")->assertForbidden();

    $response = $this->get($link)->assertOk()->assertDownload("payslip-{$advance->id}-1.pdf");
    expect($response->headers->get('Cache-Control'))->toContain('no-store')
        ->and($response->headers->get('X-Content-Type-Options'))->toBe('nosniff');

    $this->post("/employer/advances/{$advance->id}/approve", reviewAnswers())->assertSessionHasNoErrors();
    $this->get($link)->assertForbidden();
});

it('refuses approvals in production until the undertaking is approved', function (): void {
    $employer = Employer::factory()->create();
    $user = employerPortalUser($employer);
    $advance = requestFor($employer);
    app()->detectEnvironment(static fn (): string => 'production');

    expect(fn () => app(ApproveAsEmployer::class)->handle($advance, $user, permanentReview()))->toThrow(UndertakingNotApproved::class)
        ->and($advance->refresh()->status)->toBe(AdvanceStatus::EmployerReview);

    config(['advances.undertaking_approved' => true]);

    expect(app(ApproveAsEmployer::class)->handle($advance, $user, permanentReview())->status)->toBe(AdvanceStatus::Offered);
});

it('saves nothing when the automatic rules cannot run', function (): void {
    $employer = Employer::factory()->create();
    $user = employerPortalUser($employer);
    $advance = requestFor($employer);
    PricingPlan::query()->delete();
    Mail::fake();

    expect(fn () => app(ApproveAsEmployer::class)->handle($advance, $user, permanentReview()))->toThrow(Exception::class)
        ->and($advance->refresh()->status)->toBe(AdvanceStatus::EmployerReview)
        ->and(AffordabilityAssessment::query()->sole()->confirmed_at)->toBeNull();
    Mail::assertNothingQueued();
});

it('never writes net pay to the activity log or the application log', function (): void {
    $log = storage_path('logs/laravel.log');
    $before = is_file($log) ? (int) filesize($log) : 0;
    $employer = Employer::factory()->create();
    $advance = requestFor($employer);

    $this->actingAs(employerPortalUser($employer), 'employer')->post("/employer/advances/{$advance->id}/approve", reviewAnswers(['net_pay' => '9876.54']))->assertSessionHasNoErrors();

    clearstatcache();
    $written = is_file($log) ? (string) file_get_contents($log, offset: $before) : '';

    expect(Activity::query()->get()->toJson())->not->toContain('987654')->not->toContain('9876.54')
        ->and($written)->not->toContain('987654')->not->toContain('9876.54');
});

it('needs a new version when the undertaking wording changes', function (): void {
    $wording = require lang_path('en/undertaking.php');

    // Changing the words breaks this. Give advances.undertaking_version a new value, then
    // record the new pair here.
    expect([config('advances.undertaking_version'), hash('sha256', implode("\n", $wording))])
        ->toBe(['draft-2026-12-24', '1c58cd1d2771c1894a1900302daed7e119729b1c76df2f34980670e29db44d62']);
});

it('links the email about a new request to its review', function (): void {
    $employer = Employer::factory()->create();
    $user = employerPortalUser($employer);
    $advance = requestFor($employer);

    Mail::assertQueued(AdvanceUpdateMail::class, fn (AdvanceUpdateMail $mail): bool => $mail->hasTo((string) $user->email)
        && $mail->event === 'applied' && $mail->link === route('employer.advances.show', $advance->id));
});
