<?php

declare(strict_types=1);

use App\Http\Controllers\Borrower\DashboardController;
use App\Http\Controllers\Borrower\KycDocumentController;
use App\Http\Controllers\Borrower\LoginController;
use App\Http\Controllers\Borrower\PasswordResetController;
use App\Http\Controllers\Borrower\RegistrationController;
use App\Http\Controllers\PublicSite\EstimateChargesController;
use App\Http\Controllers\PublicSite\SalaryAdvancesController;
use Illuminate\Support\Facades\Route;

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

    Route::middleware('auth:borrower')->group(function (): void {
        Route::get('/', DashboardController::class)->name('dashboard');
        Route::post('logout', [LoginController::class, 'destroy'])->name('logout');

        // KYC documents (PHASES.md P1-06). Files are served only through the signed show route.
        Route::get('documents', [KycDocumentController::class, 'index'])->name('documents.index');
        Route::post('documents', [KycDocumentController::class, 'store'])->middleware('throttle:uploads')->name('documents.store');
        Route::get('documents/{document}', [KycDocumentController::class, 'show'])->middleware('signed')->name('documents.show');
        Route::delete('documents/{document}', [KycDocumentController::class, 'destroy'])->name('documents.destroy');
    });
});
