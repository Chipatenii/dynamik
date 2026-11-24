<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia;

beforeEach(function (): void {
    $this->withoutVite();
});

it('renders each public page', function (string $uri, string $component): void {
    $this->get($uri)
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->component($component));
})->with([
    ['/', 'public/home'],
    ['/about', 'public/about'],
    ['/salary-advances', 'public/salary-advances'],
    ['/collateral-backed-loans', 'public/collateral-backed-loans'],
    ['/how-to-apply', 'public/how-to-apply'],
    ['/employers', 'public/employers'],
    ['/responsible-lending', 'public/responsible-lending'],
    ['/contact', 'public/contact'],
    ['/terms-and-conditions', 'public/terms-and-conditions'],
    ['/privacy-notice', 'public/privacy-notice'],
]);

it('gives the estimator the repayment dates allowed today in Lusaka', function (): void {
    // 22:30 UTC on 20 March 2027 is 00:30 on 21 March in Lusaka.
    $this->travelTo(CarbonImmutable::parse('2027-03-20 22:30:00', 'UTC'));

    $this->get('/salary-advances')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('public/salary-advances')
            ->where('estimator.earliestDate', '2027-03-22')
            ->where('estimator.latestDate', '2027-04-30'));
});

it('uses the brand mark as the favicon and the app name as the title', function (): void {
    $this->get('/')
        ->assertOk()
        ->assertSee('<link rel="icon" type="image/png" href="/brand/dynamik-mark-colour.png">', escape: false)
        ->assertSee('<title inertia>'.e(config('app.name')).'</title>', escape: false);
});

it('does not load fonts from Google', function (): void {
    $this->get('/')
        ->assertOk()
        ->assertDontSee('fonts.googleapis.com')
        ->assertDontSee('fonts.gstatic.com');
});
