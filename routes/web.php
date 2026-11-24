<?php

declare(strict_types=1);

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
