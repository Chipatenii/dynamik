<?php

declare(strict_types=1);

use App\Http\Controllers\Admin;
use App\Http\Controllers\Borrower\AdvanceController as BorrowerAdvanceController;
use App\Http\Controllers\Borrower\ApplicationController;
use App\Http\Controllers\Borrower\ApplicationDocumentController;
use App\Http\Controllers\Borrower\DashboardController;
use App\Http\Controllers\Borrower\DocumentController as BorrowerDocumentController;
use App\Http\Controllers\Borrower\EmailController;
use App\Http\Controllers\Borrower\KycDocumentController;
use App\Http\Controllers\Borrower\LoginController;
use App\Http\Controllers\Borrower\OfferController;
use App\Http\Controllers\Borrower\PasswordResetController;
use App\Http\Controllers\Borrower\PayoutAccountController;
use App\Http\Controllers\Borrower\PayoutController as BorrowerPayoutController;
use App\Http\Controllers\Borrower\PhoneController;
use App\Http\Controllers\Borrower\RegistrationController;
use App\Http\Controllers\Borrower\RepaymentController as BorrowerRepaymentController;
use App\Http\Controllers\Employer as EmployerPortal;
use App\Http\Controllers\Portal;
use App\Http\Controllers\PublicSite\EstimateChargesController;
use App\Http\Controllers\PublicSite\SalaryAdvancesController;
use App\Http\Middleware\NoIndex;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Middleware\PermissionMiddleware;

// Public website (PHASES.md P1-03). All text comes from CONTENT.md.
Route::inertia('/', 'public/home')->name('home');
Route::inertia('/about', 'public/about')->name('about');
Route::get('/salary-advances', SalaryAdvancesController::class)->name('salary-advances');
Route::inertia('/collateral-backed-loans', 'public/collateral-backed-loans')->name('collateral-backed-loans');
Route::inertia('/how-to-apply', 'public/how-to-apply')->name('how-to-apply');
Route::inertia('/employers', 'public/employers')->name('employers');
Route::inertia('/responsible-lending', 'public/responsible-lending')->name('responsible-lending');
Route::inertia('/contact', 'public/contact')->name('contact');
Route::inertia('/terms-and-conditions', 'public/terms-and-conditions')->name('terms-and-conditions');
Route::inertia('/privacy-notice', 'public/privacy-notice')->name('privacy-notice');

// Loan estimator (PHASES.md P1-04). Display only, nothing is stored.
Route::post('/salary-advances/estimate', EstimateChargesController::class)
    ->middleware('throttle:loan-estimator')
    ->name('salary-advances.estimate');

// Borrower portal (PHASES.md P1-05). Every route names the borrower guard.
Route::prefix('app')->name('borrower.')->group(function (): void {
    Route::middleware('guest:borrower')->group(function (): void {
        Route::get('register', [RegistrationController::class, 'create'])->name('register');
        Route::post('register', [RegistrationController::class, 'store'])->middleware('throttle:borrower-register')->name('register.store');
        Route::get('register/verify', [RegistrationController::class, 'verification'])->name('register.verify');
        Route::post('register/verify', [RegistrationController::class, 'verify'])->middleware('throttle:otp-verify')->name('register.verify.store');
        // With email codes on, the email address comes first (PHASES.md P1-R5).
        Route::get('register/email', [RegistrationController::class, 'emailVerification'])->name('register.email');
        Route::post('register/email', [RegistrationController::class, 'verifyEmail'])->middleware('throttle:otp-verify')->name('register.email.store');
        Route::post('register/resend', [RegistrationController::class, 'resend'])->name('register.resend');

        Route::get('login', [LoginController::class, 'create'])->name('login');
        Route::post('login', [LoginController::class, 'store'])->middleware('throttle:login')->name('login.store');
        Route::get('login/verify', [LoginController::class, 'verification'])->name('login.verify');
        Route::post('login/verify', [LoginController::class, 'verify'])->middleware('throttle:otp-verify')->name('login.verify.store');
        Route::post('login/resend', [LoginController::class, 'resend'])->name('login.resend');

        Route::get('forgot-password', [PasswordResetController::class, 'create'])->name('password.request');
        Route::post('forgot-password', [PasswordResetController::class, 'store'])->middleware('throttle:password-reset')->name('password.email');
        Route::get('reset-password', [PasswordResetController::class, 'edit'])->name('password.reset');
        Route::post('reset-password', [PasswordResetController::class, 'update'])->middleware('throttle:otp-verify')->name('password.update');
        Route::post('reset-password/resend', [PasswordResetController::class, 'resend'])->middleware('throttle:password-reset')->name('password.resend');
    });

    Route::middleware(['auth:borrower', 'active:borrower'])->group(function (): void {
        Route::post('logout', [LoginController::class, 'destroy'])->name('logout');

        // Accounts made before sign-up asked for an email address add one here (PHASES.md P1-R5).
        Route::get('email', [EmailController::class, 'edit'])->name('email.edit');
        Route::post('email', [EmailController::class, 'store'])->middleware('throttle:otp-verify')->name('email.store');
        Route::get('email/verify', [EmailController::class, 'verification'])->name('email.verify');
        Route::post('email/verify', [EmailController::class, 'verify'])->middleware('throttle:otp-verify')->name('email.verify.store');
        Route::post('email/resend', [EmailController::class, 'resend'])->name('email.resend');
    });

    Route::middleware(['auth:borrower', 'active:borrower', 'borrower.email'])->group(function (): void {
        // The number's own code, straight after sign-up or later (PHASES.md P1-R5).
        Route::get('phone', [PhoneController::class, 'edit'])->name('phone.edit');
        Route::post('phone', [PhoneController::class, 'store'])->middleware('throttle:otp-verify')->name('phone.store');
        Route::get('phone/verify', [PhoneController::class, 'verification'])->name('phone.verify');
        Route::post('phone/verify', [PhoneController::class, 'verify'])->middleware('throttle:otp-verify')->name('phone.verify.store');
        Route::post('phone/resend', [PhoneController::class, 'resend'])->name('phone.resend');
    });

    Route::middleware(['auth:borrower', 'active:borrower', 'borrower.email'])->group(function (): void {
        Route::get('/', DashboardController::class)->name('dashboard');

        // KYC documents (PHASES.md P1-06). Files are served only through the signed show route.
        Route::get('documents', [KycDocumentController::class, 'index'])->name('documents.index');
        Route::post('documents', [KycDocumentController::class, 'store'])->middleware('throttle:uploads')->name('documents.store');
        Route::get('documents/{document}', [KycDocumentController::class, 'show'])->middleware('signed')->name('documents.show');
        Route::delete('documents/{document}', [KycDocumentController::class, 'destroy'])->name('documents.destroy');

        // Applying for an advance (PHASES.md P2-04). Before the advance page, whose address
        // would otherwise match "apply".
        Route::get('advances/apply', [ApplicationController::class, 'create'])->name('advances.apply');
        Route::post('advances/quote', [ApplicationController::class, 'quote'])->middleware('throttle:application-quote')->name('advances.quote');
        Route::post('advances', [ApplicationController::class, 'store'])->middleware('throttle:application-submit')->name('advances.store');
        // Its files, uploaded one at a time before it is submitted (PHASES.md P2-19).
        Route::post('advances/documents', [ApplicationDocumentController::class, 'store'])->middleware('throttle:uploads')->name('advances.documents.store');
        Route::delete('advances/documents/{document}', [ApplicationDocumentController::class, 'destroy'])->whereNumber('document')->name('advances.documents.destroy');

        // Offers, "Get paid" and the payout number (PHASES.md P1-C6).
        Route::get('advances/{advance}', [BorrowerAdvanceController::class, 'show'])->name('advances.show');
        Route::post('advances/{advance}/offer/code', [OfferController::class, 'sendCode'])->middleware('throttle:otp-verify')->name('advances.offer.code');
        Route::post('advances/{advance}/offer/accept', [OfferController::class, 'accept'])->middleware('throttle:otp-verify')->name('advances.offer.accept');
        Route::post('advances/{advance}/offer/reject', [OfferController::class, 'reject'])->name('advances.offer.reject');
        Route::post('advances/{advance}/payout', [BorrowerPayoutController::class, 'store'])->name('advances.payout');
        // PDFs made on demand (PHASES.md P2-12 and P2-16).
        Route::middleware('throttle:borrower-documents')->group(function (): void {
            Route::get('advances/{advance}/statement', [BorrowerDocumentController::class, 'statement'])->name('advances.statement');
            Route::get('advances/{advance}/closure-letter', [BorrowerDocumentController::class, 'closureLetter'])->name('advances.closure-letter');
        });
        Route::get('advances/{advance}/repay', [BorrowerRepaymentController::class, 'create'])->name('advances.repay');
        Route::post('advances/{advance}/repay/preview', [BorrowerRepaymentController::class, 'preview'])->middleware('throttle:application-quote')->name('advances.repay.preview');
        Route::post('advances/{advance}/repay', [BorrowerRepaymentController::class, 'store'])->middleware('throttle:application-quote')->name('advances.repay.store');
        Route::get('payout-account', [PayoutAccountController::class, 'edit'])->name('payout-account.edit');
        Route::post('payout-account', [PayoutAccountController::class, 'store'])->middleware('throttle:uploads')->name('payout-account.store');
    });
});

// Staff portal (PHASES.md P1-08 and P1-09). Every page is kept out of search engines,
// and every page after login needs the staff guard, an active account and 2FA, plus a
// permission where the page holds borrower data or changes anything (SECURITY.md item 13).
Route::prefix('admin')->name('admin.')->middleware(NoIndex::class)->group(function (): void {
    Route::middleware('guest:staff')->group(function (): void {
        Route::get('login', [Portal\LoginController::class, 'create'])->name('login');
        Route::post('login', [Portal\LoginController::class, 'store'])->middleware('throttle:staff-login')->name('login.store');
        Route::get('two-factor', [Portal\TwoFactorController::class, 'challenge'])->name('two-factor.challenge');
        Route::post('two-factor', [Portal\TwoFactorController::class, 'verify'])->middleware('throttle:staff-two-factor')->name('two-factor.verify');
        Route::get('two-factor/setup', [Portal\TwoFactorController::class, 'setup'])->name('two-factor.setup');
        Route::post('two-factor/setup', [Portal\TwoFactorController::class, 'confirm'])->middleware('throttle:staff-two-factor')->name('two-factor.confirm');
        Route::get('forgot-password', [Portal\PasswordResetController::class, 'create'])->name('password.request');
        Route::post('forgot-password', [Portal\PasswordResetController::class, 'store'])->middleware('throttle:staff-password-reset')->name('password.email');
        Route::get('reset-password/{token}', [Portal\PasswordResetController::class, 'edit'])->name('password.reset');
        Route::post('reset-password', [Portal\PasswordResetController::class, 'update'])->middleware('throttle:staff-reset-submit')->name('password.update');
    });

    Route::middleware(['auth:staff', 'active:staff', 'portal.2fa:staff'])->group(function (): void {
        Route::get('/', Admin\DashboardController::class)->name('home');
        Route::post('logout', [Portal\LoginController::class, 'destroy'])->name('logout');
        Route::get('two-factor/recovery-codes', [Portal\TwoFactorController::class, 'recoveryCodes'])->name('two-factor.recovery-codes');
        Route::get('sessions', [Admin\SessionController::class, 'index'])->name('sessions.index');
        Route::delete('sessions/{session}', [Admin\SessionController::class, 'destroy'])->name('sessions.destroy');

        Route::middleware(PermissionMiddleware::using('view borrowers', 'staff'))->group(function (): void {
            Route::get('kyc', [Admin\KycReviewController::class, 'index'])->name('kyc.index');
            Route::get('kyc/{borrower}', [Admin\KycReviewController::class, 'show'])->name('kyc.show');
            Route::get('kyc/documents/{document}', [Admin\KycReviewController::class, 'document'])->middleware('signed')->name('kyc.documents.show');
        });

        Route::middleware(PermissionMiddleware::using('review kyc', 'staff'))->group(function (): void {
            Route::post('kyc/documents/{document}/review', [Admin\KycReviewController::class, 'review'])->name('kyc.documents.review');
            Route::post('kyc/{borrower}/approve', [Admin\KycReviewController::class, 'approve'])->name('kyc.approve');
            Route::post('kyc/{borrower}/return', [Admin\KycReviewController::class, 'returnDocuments'])->name('kyc.return');
        });

        Route::middleware(PermissionMiddleware::using('manage staff', 'staff'))->group(function (): void {
            Route::get('staff', [Admin\StaffController::class, 'index'])->name('staff.index');
            Route::get('staff/create', [Admin\StaffController::class, 'create'])->name('staff.create');
            Route::post('staff', [Admin\StaffController::class, 'store'])->name('staff.store');
            Route::get('staff/{member}/edit', [Admin\StaffController::class, 'edit'])->name('staff.edit');
            Route::put('staff/{member}', [Admin\StaffController::class, 'update'])->name('staff.update');
            Route::post('staff/{member}/link', [Admin\StaffController::class, 'sendLink'])->name('staff.link');
            Route::post('staff/{member}/reset-two-factor', [Admin\StaffController::class, 'resetTwoFactor'])->name('staff.reset-two-factor');
        });

        Route::middleware(PermissionMiddleware::using('view borrowers', 'staff'))->get('accounts', [Admin\AccountController::class, 'index'])->name('accounts.index');
        Route::middleware(PermissionMiddleware::using('review kyc', 'staff'))->post('accounts/{borrower}/reject', [Admin\AccountController::class, 'reject'])->name('accounts.reject');

        Route::middleware(PermissionMiddleware::using('suspend accounts', 'staff'))->group(function (): void {
            Route::post('accounts/{borrower}/suspend', [Admin\AccountController::class, 'suspend'])->name('accounts.suspend');
            Route::post('accounts/{borrower}/left', [Admin\AccountController::class, 'markLeft'])->name('accounts.left');
            Route::post('accounts/{borrower}/undo-left', [Admin\AccountController::class, 'undoLeft'])->name('accounts.undo-left');
            Route::post('accounts/{borrower}/reinstate', [Admin\AccountController::class, 'reinstate'])->name('accounts.reinstate');
        });

        Route::middleware(PermissionMiddleware::using('manage employers', 'staff'))->group(function (): void {
            Route::get('employers', [Admin\EmployerController::class, 'index'])->name('employers.index');
            Route::get('employers/create', [Admin\EmployerController::class, 'create'])->name('employers.create');
            Route::post('employers', [Admin\EmployerController::class, 'store'])->name('employers.store');
            Route::get('employers/{employer}', [Admin\EmployerController::class, 'show'])->name('employers.show');
            Route::get('employers/{employer}/edit', [Admin\EmployerController::class, 'edit'])->name('employers.edit');
            Route::put('employers/{employer}', [Admin\EmployerController::class, 'update'])->name('employers.update');
            Route::post('employers/{employer}/users', [Admin\EmployerUserController::class, 'store'])->name('employers.users.store');
            Route::post('employers/{employer}/mou', [Admin\EmployerMouController::class, 'store'])->middleware('throttle:uploads')->name('employers.mou.store');
            Route::get('employers/{employer}/mou', [Admin\EmployerMouController::class, 'show'])->middleware('signed')->name('employers.mou.show');
            Route::get('employer-applications/{application}/set-up', [Admin\EmployerSetUpController::class, 'create'])->name('employer-applications.set-up');
            Route::post('employer-applications/{application}/set-up', [Admin\EmployerSetUpController::class, 'store'])->middleware('throttle:uploads')->name('employer-applications.set-up.store');
            Route::put('employer-users/{employerUser}', [Admin\EmployerUserController::class, 'update'])->name('employer-users.update');
            Route::post('employer-users/{employerUser}/link', [Admin\EmployerUserController::class, 'sendLink'])->name('employer-users.link');
            Route::post('employer-users/{employerUser}/reset-two-factor', [Admin\EmployerUserController::class, 'resetTwoFactor'])->name('employer-users.reset-two-factor');
        });

        // Employer applications (DYN-CR-002, PHASES.md P1-D4). Staff who approve or manage
        // employers see them; only the approve employers permission reviews and decides.
        Route::middleware(PermissionMiddleware::using('approve employers|manage employers', 'staff'))->group(function (): void {
            Route::get('employer-applications', [Admin\EmployerApplicationController::class, 'index'])->name('employer-applications.index');
            Route::get('employer-applications/{application}', [Admin\EmployerApplicationController::class, 'show'])->name('employer-applications.show');
            Route::get('employer-applications/documents/{document}', [Admin\EmployerApplicationController::class, 'document'])->middleware('signed')->name('employer-applications.documents.show');
        });

        Route::middleware(PermissionMiddleware::using('approve employers', 'staff'))->group(function (): void {
            Route::post('employer-applications/documents/{document}/review', [Admin\EmployerApplicationController::class, 'reviewDocument'])->name('employer-applications.documents.review');
            Route::post('employer-applications/{application}/approve', [Admin\EmployerApplicationController::class, 'approve'])->name('employer-applications.approve');
            Route::post('employer-applications/{application}/request-changes', [Admin\EmployerApplicationController::class, 'requestChanges'])->name('employer-applications.request-changes');
            Route::post('employer-applications/{application}/reject', [Admin\EmployerApplicationController::class, 'reject'])->name('employer-applications.reject');
        });

        // Employers on hold (PHASES.md P2-E5). Only the approve employers permission lifts a hold.
        Route::get('employer-holds', [Admin\EmployerHoldController::class, 'index'])->middleware(PermissionMiddleware::using('approve employers|manage employers|record repayments', 'staff'))->name('employer-holds.index');
        Route::post('employer-holds/{employer}/lift', [Admin\EmployerHoldController::class, 'lift'])->middleware(PermissionMiddleware::using('approve employers', 'staff'))->name('employer-holds.lift');

        Route::middleware(PermissionMiddleware::using('manage pricing', 'staff'))->group(function (): void {
            Route::get('pricing', [Admin\PricingController::class, 'index'])->name('pricing.index');
            Route::post('pricing', [Admin\PricingController::class, 'storeDefault'])->name('pricing.store');
            Route::post('employers/{employer}/pricing', [Admin\PricingController::class, 'storeForEmployer'])->name('employers.pricing.store');
        });

        // Advances, payouts and deduction lists (PHASES.md P1-C5 and P1-C6). Approving and
        // paying out are separate permissions (SYSTEM_DESIGN.md section 8).
        Route::middleware(PermissionMiddleware::using('view advances', 'staff'))->group(function (): void {
            Route::get('advances', [Admin\AdvanceController::class, 'index'])->name('advances.index');
            Route::get('advances/{advance}', [Admin\AdvanceController::class, 'show'])->name('advances.show');
            // Payslips and bank statements need review advances as well (AdvancePolicy::viewDocument).
            Route::get('advances/{advance}/documents/{document}', Admin\AdvanceDocumentController::class)->middleware('signed')->whereNumber('document')->scopeBindings()->name('advances.documents.show');
            Route::get('deductions', [Admin\DeductionScheduleController::class, 'index'])->name('deductions.index');
            Route::get('deductions/{schedule}', [Admin\DeductionScheduleController::class, 'show'])->name('deductions.show');
        });

        Route::middleware(PermissionMiddleware::using('review advances', 'staff'))->group(function (): void {
            Route::post('advances/{advance}/approve', [Admin\AdvanceController::class, 'approve'])->name('advances.approve');
            Route::post('advances/{advance}/decline', [Admin\AdvanceController::class, 'decline'])->name('advances.decline');
        });

        Route::middleware(PermissionMiddleware::using('record repayments', 'staff'))->group(function (): void {
            Route::post('advances/{advance}/repayments', [Admin\RepaymentController::class, 'store'])->name('advances.repayments.store');
            Route::post('repayments/{repayment}/reverse', [Admin\RepaymentController::class, 'reverse'])->name('repayments.reverse');
            // A wrong answer on a deduction list (PHASES.md P2-E1).
            Route::post('deduction-lines/{line}/correct/{answer}', [Admin\DeductionScheduleController::class, 'correct'])->name('deductions.correct');
            // What the employer paid for a payday (PHASES.md P2-E3).
            Route::post('deductions/{schedule}/remittances', [Admin\RemittanceController::class, 'store'])->name('remittances.store');
            Route::post('remittances/{remittance}/reverse', [Admin\RemittanceController::class, 'reverse'])->name('remittances.reverse');
            Route::get('remittances/{remittance}/proof', [Admin\RemittanceController::class, 'proof'])->middleware('signed')->name('remittances.proof');
        });

        Route::middleware(PermissionMiddleware::using('record payouts', 'staff'))->group(function (): void {
            Route::get('payouts', [Admin\PayoutController::class, 'index'])->name('payouts.index');
            Route::post('advances/{advance}/payout/confirm', [Admin\PayoutController::class, 'confirm'])->name('payouts.confirm');
            Route::post('advances/{advance}/payout/fail', [Admin\PayoutController::class, 'fail'])->name('payouts.fail');
            Route::post('payout-accounts/{payoutAccount}/verify', [Admin\PayoutController::class, 'verifyAccount'])->name('payout-accounts.verify');
        });

        // Reports (PHASES.md P2-14).
        Route::middleware(PermissionMiddleware::using('view reports', 'staff'))->group(function (): void {
            Route::get('reports/{report?}', [Admin\ReportController::class, 'index'])->name('reports.index');
            Route::get('reports/{report}/download/{format}', [Admin\ReportController::class, 'download'])->middleware('throttle:report-downloads')->name('reports.download');
        });

        Route::get('activity', [Admin\ActivityController::class, 'index'])
            ->middleware(PermissionMiddleware::using('view activity log', 'staff'))
            ->name('activity.index');
    });
});

// Employer portal (PHASES.md P1-X2). The same protections as the staff portal: kept out
// of search engines, and after login the employer guard, an active account and 2FA
// (SECURITY.md item 13). The employer scope limits every query to the employer's own staff.
Route::prefix('employer')->name('employer.')->middleware(NoIndex::class)->group(function (): void {
    Route::middleware('guest:employer')->group(function (): void {
        Route::get('login', [Portal\LoginController::class, 'create'])->name('login');
        Route::post('login', [Portal\LoginController::class, 'store'])->middleware('throttle:employer-login')->name('login.store');
        Route::get('two-factor', [Portal\TwoFactorController::class, 'challenge'])->name('two-factor.challenge');
        Route::post('two-factor', [Portal\TwoFactorController::class, 'verify'])->middleware('throttle:employer-two-factor')->name('two-factor.verify');
        Route::get('two-factor/setup', [Portal\TwoFactorController::class, 'setup'])->name('two-factor.setup');
        Route::post('two-factor/setup', [Portal\TwoFactorController::class, 'confirm'])->middleware('throttle:employer-two-factor')->name('two-factor.confirm');
        Route::get('forgot-password', [Portal\PasswordResetController::class, 'create'])->name('password.request');
        Route::post('forgot-password', [Portal\PasswordResetController::class, 'store'])->middleware('throttle:employer-password-reset')->name('password.email');
        Route::get('reset-password/{token}', [Portal\PasswordResetController::class, 'edit'])->name('password.reset');
        Route::post('reset-password', [Portal\PasswordResetController::class, 'update'])->middleware('throttle:employer-reset-submit')->name('password.update');

        // Employer self-registration (DYN-CR-002, PHASES.md P1-D1). The account is created only
        // after the mobile number is confirmed with an SMS code.
        Route::get('register', [EmployerPortal\ApplicantRegistrationController::class, 'create'])->name('register');
        Route::post('register', [EmployerPortal\ApplicantRegistrationController::class, 'store'])->middleware('throttle:employer-register')->name('register.store');
        Route::get('register/verify', [EmployerPortal\ApplicantRegistrationController::class, 'verification'])->name('register.verify');
        Route::post('register/verify', [EmployerPortal\ApplicantRegistrationController::class, 'verify'])->middleware('throttle:otp-verify')->name('register.verify.store');
        Route::post('register/resend', [EmployerPortal\ApplicantRegistrationController::class, 'resend'])->middleware('throttle:employer-register')->name('register.resend');
        Route::get('register/sent', [EmployerPortal\ApplicantRegistrationController::class, 'sent'])->name('register.sent');
    });

    Route::middleware(['auth:employer', 'active:employer', 'portal.2fa:employer'])->group(function (): void {
        Route::get('/', EmployerPortal\HomeController::class)->name('home');

        // The partnership application and its documents (PHASES.md P1-D2 and P1-D3). Files
        // are served only through the signed show route.
        Route::get('application', [EmployerPortal\ApplicationController::class, 'show'])->name('application.show');
        Route::put('application', [EmployerPortal\ApplicationController::class, 'update'])->name('application.update');
        Route::post('application/submit', [EmployerPortal\ApplicationController::class, 'submit'])->name('application.submit');
        Route::post('application/documents', [EmployerPortal\ApplicationDocumentController::class, 'store'])->middleware('throttle:uploads')->name('application.documents.store');
        Route::get('application/documents/{document}', [EmployerPortal\ApplicationDocumentController::class, 'show'])->middleware('signed')->name('application.documents.show');
        Route::delete('application/documents/{document}', [EmployerPortal\ApplicationDocumentController::class, 'destroy'])->name('application.documents.destroy');

        Route::post('logout', [Portal\LoginController::class, 'destroy'])->name('logout');
        Route::get('two-factor/recovery-codes', [Portal\TwoFactorController::class, 'recoveryCodes'])->name('two-factor.recovery-codes');
        Route::get('employees', [EmployerPortal\EmployeeController::class, 'index'])->name('employees.index');
        Route::post('employees/{borrower}/confirm', [EmployerPortal\EmployeeController::class, 'confirm'])->name('employees.confirm');
        Route::post('employees/{borrower}/left', [EmployerPortal\EmployeeController::class, 'markLeft'])->name('employees.left');
        Route::post('employees/{borrower}/reject', [EmployerPortal\EmployeeController::class, 'reject'])->name('employees.reject');
        // Reviewing the staff's advances (PHASES.md P2-X1).
        Route::get('advances', [EmployerPortal\AdvanceController::class, 'index'])->name('advances.index');
        Route::get('advances/{advance}', [EmployerPortal\AdvanceController::class, 'show'])->name('advances.show');
        Route::post('advances/{advance}/approve', [EmployerPortal\AdvanceController::class, 'approve'])->name('advances.approve');
        Route::post('advances/{advance}/decline', [EmployerPortal\AdvanceController::class, 'decline'])->name('advances.decline');
        Route::get('advances/{advance}/documents/{document}', [EmployerPortal\AdvanceController::class, 'document'])->middleware('signed')->whereNumber('document')->scopeBindings()->name('advances.documents.show');
        Route::get('deductions', [EmployerPortal\DeductionController::class, 'index'])->name('deductions.index');
        // Who was deducted on a payday (PHASES.md P2-E1).
        Route::post('deductions/{schedule}/confirm-remaining', [EmployerPortal\DeductionController::class, 'confirmRemaining'])->name('deductions.confirm-remaining');
        Route::post('deduction-lines/{line}/confirm', [EmployerPortal\DeductionController::class, 'confirm'])->name('deductions.confirm');
        Route::post('deduction-lines/{line}/missed', [EmployerPortal\DeductionController::class, 'missed'])->name('deductions.missed');
        // Proof of the employer's payment for a payday (PHASES.md P2-E3).
        Route::post('deductions/{schedule}/proof', [EmployerPortal\RemittanceProofController::class, 'store'])->middleware('throttle:uploads')->name('deductions.proof');
    });
});
