<?php

declare(strict_types=1);

use App\Domain\Employers\Actions\RemoveEmployerDocument;
use App\Domain\Employers\Actions\SaveEmployerApplication;
use App\Domain\Employers\Actions\SubmitEmployerApplication;
use App\Domain\Employers\Actions\UploadEmployerDocument;
use App\Domain\Employers\Enums\ApplicantRole;
use App\Domain\Employers\Enums\ApplicationStatus;
use App\Domain\Employers\Enums\EmployerDocumentType;
use App\Domain\Employers\Mail\ApplicantPasswordLink;
use App\Domain\Employers\Models\EmployerApplication;
use App\Domain\Employers\Models\EmployerDocument;
use App\Domain\Identity\Enums\UserType;
use App\Domain\Identity\Mail\OtpCodeMail;
use App\Domain\Identity\Models\User;
use App\Domain\Notifications\Gateways\FakeSmsGateway;
use App\Domain\Notifications\Support\SmsHealth;
use App\Http\Support\PortalFlows\EmployerRegistrationFlow;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Inertia\Testing\AssertableInertia;

uses(RefreshDatabase::class);

// Employer self-registration (DYN-CR-002, PHASES.md P1-D1 to P1-D3), CLAUDE.md section 10
// rules 4 and 5, SECURITY.md items 5, 6, 7, 9 and 13. Fake data only (section 3, rule 8).
// The applicant helpers are in tests/StaffHelpers.php.

beforeEach(function (): void {
    $this->withoutVite();
    Mail::fake();
    Storage::fake('local');
});

/**
 * @return array<string, string>
 */
function applicantDetails(array $overrides = []): array
{
    return array_merge([
        'name' => 'Test Applicant',
        'email' => 'HR.Applicant@Example.com',
        'phone' => '0970000456',
        'role' => 'hr',
    ], $overrides);
}

function applicantCodeSentTo(string $phone): string
{
    return app(FakeSmsGateway::class)->lastMessageTo($phone) ?? throw new LogicException('No SMS was sent.');
}

function applicantEmailedCode(): string
{
    $mail = Mail::sent(OtpCodeMail::class, fn (OtpCodeMail $mail): bool => $mail->hasTo(APPLICANT_EMAIL))->last();

    return $mail instanceof OtpCodeMail ? $mail->code : throw new LogicException('No code was emailed.');
}

it('links the public employers page to the sign-up and keeps the sign-up out of search engines', function (): void {
    $this->get('/employer/register')
        ->assertOk()
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
        ->assertInertia(fn (AssertableInertia $page) => $page->component('employer/register'));

    expect((string) file_get_contents(base_path('resources/js/pages/public/employers.tsx')))->toContain("route('employer.register')");
});

it('creates the account and draft application only after the mobile number is confirmed', function (): void {
    $this->post('/employer/register', applicantDetails())->assertRedirect('/employer/register/verify');

    expect(User::query()->count())->toBe(0);

    $this->get('/employer/register/verify')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('employer/register-verify')
            ->where('phone', '+260 970 000 456')
            ->where('localCode', null));

    $this->post('/employer/register/verify', ['code' => applicantCodeSentTo(APPLICANT_PHONE)])
        ->assertRedirect('/employer/register/sent');

    $user = User::query()->sole();
    $application = applicationOf($user);

    expect($user->type)->toBe(UserType::Employer)
        ->and($user->email)->toBe(APPLICANT_EMAIL)
        ->and($user->phone)->toBe(APPLICANT_PHONE)
        ->and($user->phone_verified_at)->not->toBeNull()
        // The emailed link confirms the email address.
        ->and($user->email_verified_at)->toBeNull()
        ->and($application->status)->toBe(ApplicationStatus::Draft)
        ->and($application->applicant_role)->toBe(ApplicantRole::Hr)
        ->and($application->hr_name)->toBe('Test Applicant')
        ->and($application->hr_phone)->toBe(APPLICANT_PHONE)
        ->and($application->hr_email)->toBe(APPLICANT_EMAIL)
        ->and($application->payroll_phone)->toBeNull();

    // Not logged in: they choose a password from the email first.
    $this->assertGuest('employer');

    Mail::assertSent(ApplicantPasswordLink::class, fn (ApplicantPasswordLink $mail): bool => $mail->hasTo(APPLICANT_EMAIL)
        && str_contains($mail->url, '/employer/reset-password/'));

    $this->get('/employer/register/sent')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('employer/register-sent'));
});

it('lets the applicant set a password from the emailed link and then log in to their application', function (): void {
    $this->post('/employer/register', applicantDetails());
    $this->post('/employer/register/verify', ['code' => applicantCodeSentTo(APPLICANT_PHONE)]);

    $url = '';
    Mail::assertSent(ApplicantPasswordLink::class, function (ApplicantPasswordLink $mail) use (&$url): bool {
        $url = $mail->url;

        return true;
    });

    parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
    $token = basename((string) parse_url($url, PHP_URL_PATH));

    $this->post('/employer/reset-password', [
        'token' => $token,
        'email' => $query['email'] ?? '',
        'password' => 'a-new-applicant-password1',
        'password_confirmation' => 'a-new-applicant-password1',
    ])->assertSessionHasNoErrors();

    $user = User::query()->sole();
    expect($user->email_verified_at)->not->toBeNull();

    // 2FA is set up at the first login, as for every employer user.
    $this->post('/employer/login', ['email' => APPLICANT_EMAIL, 'password' => 'a-new-applicant-password1'])
        ->assertRedirect('/employer/two-factor/setup');
});

it('checks the applicant details before sending a code', function (array $details, string $field, string $message): void {
    $this->post('/employer/register', $details)->assertSessionHasErrors([$field => $message]);

    expect(app(FakeSmsGateway::class)->lastMessageTo(APPLICANT_PHONE))->toBeNull();
})->with([
    'no name' => [applicantDetails(['name' => '']), 'name', 'Enter your full name.'],
    'bad email' => [applicantDetails(['email' => 'not-an-email']), 'email', 'Enter an email address in the format name@example.com.'],
    'landline' => [applicantDetails(['phone' => '0212000000']), 'phone', 'Enter a Zambian mobile number that starts with 07 or 09 and has 10 digits.'],
    'other role' => [applicantDetails(['role' => 'director']), 'role', 'Choose whether you are the HR or the payroll contact.'],
]);

it('refuses a sign-up whose email address or mobile number is already in use', function (): void {
    employerPortalUser(attributes: ['email' => APPLICANT_EMAIL]);

    $this->post('/employer/register', applicantDetails());
    $this->post('/employer/register/verify', ['code' => applicantCodeSentTo(APPLICANT_PHONE)])
        ->assertRedirect('/employer/register')
        ->assertSessionHasErrors(['email' => 'This email address or mobile number is already in use. Log in, or contact Dynamik on +260 962 663 638.']);

    expect(EmployerApplication::query()->count())->toBe(0);
    Mail::assertNothingSent();
});

it('rejects a wrong code and starts again when the sign-up has expired', function (): void {
    $this->post('/employer/register', applicantDetails());

    $code = applicantCodeSentTo(APPLICANT_PHONE);
    $wrong = $code === '000000' ? '111111' : '000000';

    $this->post('/employer/register/verify', ['code' => $wrong])->assertSessionHasErrors('code');
    expect(User::query()->count())->toBe(0);

    $this->withSession([])->flushSession();
    $this->get('/employer/register/verify')
        ->assertRedirect('/employer/register')
        ->assertSessionHas('status', 'Your sign-up took too long. Start again.');
});

it('finishes with either code when both are sent, and says which contact was confirmed', function (string $with): void {
    config(['identity.email_codes' => true]);
    $this->post('/employer/register', applicantDetails())->assertRedirect('/employer/register/verify');

    $this->get('/employer/register/verify')->assertInertia(fn (AssertableInertia $page) => $page
        ->where('emailSent', true)->where('smsSent', true)->where('localCode', null));

    $emailed = applicantEmailedCode();
    $texted = applicantCodeSentTo(APPLICANT_PHONE);
    $this->post('/employer/register/verify', ['code' => $with === 'email' ? $emailed : $texted])->assertRedirect('/employer/register/sent');

    $user = User::query()->sole();
    expect($user->phone_verified_at === null)->toBe($with === 'email')
        // Only the emailed link confirms the address.
        ->and($user->email_verified_at)->toBeNull();
    Mail::assertSent(ApplicantPasswordLink::class, 1);

    // The other code is used up as well.
    $this->post('/employer/register/verify', ['code' => $with === 'email' ? $texted : $emailed])->assertRedirect('/employer/register');
    expect(User::query()->count())->toBe(1);
})->with(['email', 'sms']);

it('signs an employer up by email alone while SMS is not working', function (): void {
    config(['identity.email_codes' => true]);
    foreach (range(1, 3) as $failure) {
        SmsHealth::failed();
    }

    $this->post('/employer/register', applicantDetails());
    $this->get('/employer/register/verify')->assertInertia(fn (AssertableInertia $page) => $page->where('emailSent', true)->where('smsSent', false));
    expect(app(FakeSmsGateway::class)->sent)->toBe([]);

    $this->post('/employer/register/verify', ['code' => applicantEmailedCode()])->assertRedirect('/employer/register/sent');
    expect(User::query()->sole()->phone_verified_at)->toBeNull();
});

it('gives five tries in total for the two codes, not five each', function (): void {
    config(['identity.email_codes' => true]);
    $this->post('/employer/register', applicantDetails());
    $codes = [applicantEmailedCode(), applicantCodeSentTo(APPLICANT_PHONE)];
    $wrong = array_values(array_diff(['000000', '111111', '222222'], $codes))[0];

    foreach (range(1, 4) as $try) {
        $this->post('/employer/register/verify', ['code' => $wrong])->assertSessionHasErrors('code');
    }

    $this->post('/employer/register/verify', ['code' => $wrong])
        ->assertSessionHasErrors(['code' => 'This code was cancelled after 5 wrong tries. Ask for a new code.']);

    foreach ($codes as $code) {
        $this->post('/employer/register/verify', ['code' => $code])->assertSessionHasErrors('code');
    }

    expect(User::query()->count())->toBe(0);
});

it('sends two new codes when asked, and the old ones stop working', function (): void {
    config(['identity.email_codes' => true]);
    $this->post('/employer/register', applicantDetails());
    $old = applicantEmailedCode();
    $this->travel(61)->seconds();
    $this->post('/employer/register/resend')->assertSessionHas('status', 'We sent a new code.');

    $new = applicantEmailedCode();
    if ($old !== $new && $old !== applicantCodeSentTo(APPLICANT_PHONE)) {
        $this->post('/employer/register/verify', ['code' => $old])->assertSessionHasErrors('code');
    }
    $this->post('/employer/register/verify', ['code' => $new])->assertRedirect('/employer/register/sent');
});

it('keeps the pending sign-up encrypted in the session', function (): void {
    $this->post('/employer/register', applicantDetails());

    $stored = session()->get(EmployerRegistrationFlow::KEY);

    expect($stored)->toBeString()
        ->and((string) $stored)->not->toContain(APPLICANT_EMAIL)
        ->and((string) $stored)->not->toContain('970000456');
});

it('rate-limits the sign-up and its codes', function (): void {
    foreach (['employer.register.store' => 'throttle:employer-register', 'employer.register.resend' => 'throttle:employer-register', 'employer.register.verify.store' => 'throttle:otp-verify'] as $name => $throttle) {
        expect(Route::getRoutes()->getByName($name)?->gatherMiddleware())->toContain($throttle);
    }
});

it('takes an applicant to their application, and nowhere else in the portal', function (): void {
    $user = employerApplicant();

    $this->actingAs($user, 'employer')->get('/employer')->assertRedirect('/employer/application');

    $this->actingAs($user, 'employer')->get('/employer/application')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('employer/application')
            ->where('applicationStatus', 'draft')->where('status', null)
            ->where('canChange', true)
            ->where('applicantRole', 'hr')
            ->where('answers.hr_phone', '+260 970 000 456')
            ->where('employerUser.applicant', true)
            ->has('documents', 5));

    // No employer yet, so no staff, deductions or employer data of any kind.
    $this->actingAs($user, 'employer')->get('/employer/employees')->assertForbidden();
    $this->actingAs($user, 'employer')->get('/employer/deductions')->assertForbidden();
});

it('sends a portal user added by Dynamik back home from the application page', function (): void {
    $this->actingAs(employerPortalUser(), 'employer')->get('/employer/application')->assertRedirect('/employer');
});

it('saves the answers in the stored form and ignores fields the applicant must not set', function (): void {
    $user = employerApplicant();

    $this->actingAs($user, 'employer')->put('/employer/application', completeAnswers([
        'pacra_number' => '120000000001 ',
        'official_email' => 'Info@Example.com',
        'website' => 'www.example.com',
        'preferred_limit' => '2,500',
        'programme' => 'several_months',
        'repayment_method' => 'payroll_deduction',
        'minimum_service_months' => '6',
        // The applicant's own number and email come from their account.
        'hr_phone' => '0970000999',
        'hr_email' => 'someone.else@example.com',
        // SECURITY.md item 9.
        'status' => 'approved',
        'employer_id' => '1',
        'user_id' => '999',
    ]))->assertSessionHasNoErrors()->assertSessionHas('status', 'Your answers are saved.');

    $application = applicationOf($user);

    expect($application->status)->toBe(ApplicationStatus::Draft)
        ->and($application->employer_id)->toBeNull()
        ->and($application->user_id)->toBe($user->id)
        ->and($application->official_email)->toBe('info@example.com')
        ->and($application->website)->toBe('https://www.example.com')
        ->and($application->average_gross_payroll_ngwee)->toBe(25000050)
        ->and($application->preferred_limit_ngwee)->toBe(250000)
        ->and($application->payroll_phone)->toBe('+260970000789')
        ->and($application->hr_phone)->toBe(APPLICANT_PHONE)
        ->and($application->hr_email)->toBe(APPLICANT_EMAIL)
        ->and($application->minimum_service_months)->toBe(6);

    // The form shows the amount back in kwacha.
    $this->actingAs($user, 'employer')->get('/employer/application')
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('answers.average_gross_payroll', '250000.50')
            ->where('answers.preferred_limit', '2500.00'));
});

it('checks each answer', function (string $field, string $value, string $message): void {
    $user = employerApplicant();

    $this->actingAs($user, 'employer')->put('/employer/application', completeAnswers([$field => $value]))
        ->assertSessionHasErrors([$field => $message]);
})->with([
    'amount with letters' => ['average_gross_payroll', 'K250000', 'Enter an amount in kwacha, such as 250000 or 250000.50.'],
    'amount with three decimals' => ['preferred_limit', '10.505', 'Enter an amount in kwacha, such as 250000 or 250000.50.'],
    'pay day 32' => ['pay_day', '32', 'Enter a day of the month from 1 to 31.'],
    'negative staff' => ['casual_employees', '-1', 'Enter a whole number of 0 or more.'],
    'landline contact' => ['payroll_phone', '0212000000', 'Enter a Zambian mobile number that starts with 07 or 09 and has 10 digits.'],
    'unknown programme' => ['programme', 'forever', 'Choose one of the options.'],
    'odd PACRA number' => ['pacra_number', '12<script>', 'Use only letters, numbers, spaces, hyphens and slashes.'],
]);

it('stores company documents privately under random names and serves them only by signed link', function (): void {
    $user = employerApplicant();

    $this->actingAs($user, 'employer')
        ->post('/employer/application/documents', ['type' => 'tax_certificate', 'file' => employerPdf('tax', 'our-tax-certificate.pdf')])
        ->assertSessionHasNoErrors()
        ->assertSessionHas('status', 'Your file has been uploaded.');

    $document = EmployerDocument::query()->sole();

    expect($document->path)->toStartWith('employer-documents/')
        ->and($document->path)->not->toContain('our-tax-certificate')
        ->and($document->mime_type)->toBe('application/pdf');
    Storage::disk('local')->assertExists($document->path);
    Storage::disk('public')->assertMissing($document->path);

    // Unsigned, the link is refused.
    $this->actingAs($user, 'employer')->get("/employer/application/documents/{$document->id}")->assertForbidden();

    $signed = URL::temporarySignedRoute('employer.application.documents.show', now()->addMinutes(5), ['document' => $document->id]);
    $this->actingAs($user, 'employer')->get($signed)
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf')
        ->assertDownload('document.pdf');
});

it('rejects the wrong file type, an oversized file, a duplicate and a full document', function (): void {
    $user = employerApplicant();
    $as = $this->actingAs($user, 'employer');

    $as->post('/employer/application/documents', ['type' => 'sample_payroll', 'file' => UploadedFile::fake()->createWithContent('payroll.txt', 'plain text')])
        ->assertSessionHasErrors(['file' => 'Upload a PDF, JPEG or PNG file.']);

    $as->post('/employer/application/documents', ['type' => 'sample_payroll', 'file' => UploadedFile::fake()->create('big.pdf', 10241, 'application/pdf')])
        ->assertSessionHasErrors(['file' => 'Upload a file of up to 10 MB.']);

    $as->post('/employer/application/documents', ['type' => 'sample_payroll', 'file' => employerPdf('same')])->assertSessionHasNoErrors();
    $as->post('/employer/application/documents', ['type' => 'bank_statement', 'file' => employerPdf('same')])->assertSessionHasErrors('file');

    // One certificate of incorporation at most.
    $as->post('/employer/application/documents', ['type' => 'certificate_of_incorporation', 'file' => employerPdf('first')])->assertSessionHasNoErrors();
    $as->post('/employer/application/documents', ['type' => 'certificate_of_incorporation', 'file' => employerPdf('second')])->assertSessionHasErrors('file');

    expect(EmployerDocument::query()->count())->toBe(2);
});

it('never lets one applicant open or remove another applicant\'s document', function (): void {
    $owner = employerApplicant();
    $other = employerApplicant(ApplicantRole::Payroll, '+260970000457', 'payroll.applicant@example.com');

    $this->actingAs($owner, 'employer')->post('/employer/application/documents', ['type' => 'sample_payroll', 'file' => employerPdf()]);
    $document = EmployerDocument::query()->sole();

    $signed = URL::temporarySignedRoute('employer.application.documents.show', now()->addMinutes(5), ['document' => $document->id]);
    $this->actingAs($other, 'employer')->get($signed)->assertForbidden();
    $this->actingAs($other, 'employer')->delete("/employer/application/documents/{$document->id}")->assertForbidden();

    // Nor an employer user from an approved partner.
    $this->actingAs(employerPortalUser(), 'employer')->get($signed)->assertForbidden();

    expect(EmployerDocument::query()->count())->toBe(1);
    Storage::disk('local')->assertExists($document->path);
});

it('removes a document while the application is still a draft', function (): void {
    $user = employerApplicant();
    $this->actingAs($user, 'employer')->post('/employer/application/documents', ['type' => 'sample_payroll', 'file' => employerPdf()]);
    $document = EmployerDocument::query()->sole();

    $this->actingAs($user, 'employer')->delete("/employer/application/documents/{$document->id}")
        ->assertSessionHas('status', 'The file has been removed.');

    expect(EmployerDocument::query()->count())->toBe(0);
    Storage::disk('local')->assertMissing($document->path);
});

it('lists what is missing and refuses to send an incomplete application', function (): void {
    $user = employerApplicant();

    $this->actingAs($user, 'employer')->get('/employer/application')
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('missing.answers', fn ($answers): bool => in_array('legal_name', $answers->all(), true)
                && in_array('average_gross_payroll', $answers->all(), true)
                && ! in_array('hr_phone', $answers->all(), true)
                && ! in_array('programme', $answers->all(), true))
            ->where('missing.documents', ['certificate_of_incorporation', 'tax_certificate', 'bank_statement', 'sample_payroll']));

    $this->actingAs($user, 'employer')->post('/employer/application/submit')
        ->assertSessionHasErrors(['application' => 'Some answers or documents are still missing. The list at the top of the page shows what to add.']);

    expect(applicationOf($user)->status)->toBe(ApplicationStatus::Draft);
});

it('refuses to send an application whose staff split does not add up', function (): void {
    $user = employerApplicant();
    $this->actingAs($user, 'employer')->put('/employer/application', completeAnswers(['casual_employees' => '3']));
    uploadEveryRequiredDocument($user);

    $this->actingAs($user, 'employer')->get('/employer/application')
        ->assertInertia(fn (AssertableInertia $page) => $page->where('missing.answers', [])->where('missing.documents', [])->where('missing.staffSplit', true));

    $this->actingAs($user, 'employer')->post('/employer/application/submit')->assertSessionHasErrors('application');
    expect(applicationOf($user)->status)->toBe(ApplicationStatus::Draft);
});

it('sends a complete application to Dynamik and then locks it', function (): void {
    $user = employerApplicant();
    $this->actingAs($user, 'employer')->put('/employer/application', completeAnswers())->assertSessionHasNoErrors();
    uploadEveryRequiredDocument($user);

    $this->actingAs($user, 'employer')->post('/employer/application/submit')
        ->assertSessionHasNoErrors()
        ->assertSessionHas('status', 'Your application has been sent to Dynamik. We will email you once it has been reviewed.');

    $application = applicationOf($user);
    expect($application->status)->toBe(ApplicationStatus::Submitted)
        ->and($application->submitted_at)->not->toBeNull();

    // Locked while Dynamik reviews it.
    $this->actingAs($user, 'employer')->put('/employer/application', completeAnswers(['legal_name' => 'Changed Name Limited']))
        ->assertSessionHasErrors(['application' => 'Your application is with Dynamik, so it cannot be changed now.']);
    $this->actingAs($user, 'employer')->post('/employer/application/documents', ['type' => 'company_profile', 'file' => employerPdf('late')])
        ->assertSessionHasErrors('file');
    $this->actingAs($user, 'employer')->post('/employer/application/submit')->assertSessionHasErrors('application');

    $document = EmployerDocument::query()->firstOrFail();
    $this->actingAs($user, 'employer')->delete("/employer/application/documents/{$document->id}")->assertSessionHasErrors('file');

    expect(applicationOf($user)->legal_name)->toBe('Test Company Limited')
        ->and(EmployerDocument::query()->count())->toBe(4);

    $this->actingAs($user, 'employer')->get('/employer/application')
        ->assertInertia(fn (AssertableInertia $page) => $page->where('applicationStatus', 'submitted')->where('canChange', false));
});

it('works for a payroll contact too, keeping their own number and email', function (): void {
    $user = employerApplicant(ApplicantRole::Payroll);

    $this->actingAs($user, 'employer')->put('/employer/application', completeAnswers([
        'hr_phone' => '0970000111',
        'hr_email' => 'hr@example.com',
        'payroll_phone' => '0970000999',
        'payroll_email' => 'changed@example.com',
    ]))->assertSessionHasNoErrors();

    $application = applicationOf($user);

    expect($application->hr_phone)->toBe('+260970000111')
        ->and($application->payroll_phone)->toBe(APPLICANT_PHONE)
        ->and($application->payroll_email)->toBe(APPLICANT_EMAIL);
});

it('refuses every application action for someone who does not own it, even when called directly', function (): void {
    $owner = employerApplicant();
    $other = employerApplicant(ApplicantRole::Payroll, '+260970000457', 'payroll.applicant@example.com');
    $application = applicationOf($owner);

    $this->actingAs($owner, 'employer')->post('/employer/application/documents', ['type' => 'sample_payroll', 'file' => employerPdf()]);
    $document = EmployerDocument::query()->sole();

    expect(fn () => app(SaveEmployerApplication::class)->handle($application, $other, ['legal_name' => 'Taken Over Limited']))->toThrow(AuthorizationException::class)
        ->and(fn () => app(UploadEmployerDocument::class)->handle($application, $other, EmployerDocumentType::TaxCertificate, employerPdf('other')))->toThrow(AuthorizationException::class)
        ->and(fn () => app(RemoveEmployerDocument::class)->handle($document, $other))->toThrow(AuthorizationException::class)
        ->and(fn () => app(SubmitEmployerApplication::class)->handle($application, $other))->toThrow(AuthorizationException::class);

    expect(applicationOf($owner)->legal_name)->toBeNull()
        ->and(EmployerDocument::query()->count())->toBe(1);
});
