<?php

declare(strict_types=1);

use App\Domain\Applications\Enums\AdvanceStatus;
use App\Domain\Applications\Models\Advance;
use App\Domain\Collections\Actions\BuildDeductionSchedule;
use App\Domain\Decisioning\Actions\RunAdvanceRules;
use App\Domain\Employers\Models\Employer;
use App\Domain\Identity\Enums\StaffRole;
use App\Domain\Identity\Models\Borrower;
use App\Domain\Notifications\Gateways\FakeSmsGateway;
use App\Domain\Payouts\Actions\DisburseAdvance;
use App\Domain\Payouts\Models\PayoutAccount;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia;

uses(RefreshDatabase::class);

// PHASES.md P1-C5 and P1-C6 through the portals: every page authorises, borrowers see only
// their own advances, employers only their own staff (CLAUDE.md section 10, rule 4).

beforeEach(function (): void {
    $this->withoutVite();
    Mail::fake();
    $this->travelTo(CarbonImmutable::parse('2026-12-10 09:00', 'Africa/Lusaka'));
});

function offeredFor(Borrower $borrower): Advance
{
    return app(RunAdvanceRules::class)->handle(advanceInAutoCheck($borrower));
}

/**
 * The borrower accepts the offer and taps Get paid, through the borrower portal.
 */
function acceptAndAskToBePaid(Advance $advance, Borrower $borrower): void
{
    test()->actingAs($borrower->user, 'borrower')->post("/app/advances/{$advance->id}/offer/code")->assertSessionHas('status', 'We sent a 6-digit code to your mobile number.');
    $code = (string) app(FakeSmsGateway::class)->lastMessageTo((string) $borrower->user->phone);
    test()->post("/app/advances/{$advance->id}/offer/accept", ['code' => $code])->assertRedirect("/app/advances/{$advance->id}");
    test()->post("/app/advances/{$advance->id}/payout")->assertSessionHas('status', 'Dynamik has received your payout request.');
}

it('takes a borrower from the offer to being paid through the portal', function (): void {
    $borrower = readyBorrower();
    $advance = offeredFor($borrower);

    $this->actingAs($borrower->user, 'borrower')
        ->get('/app')
        ->assertInertia(fn (AssertableInertia $page) => $page->where('advances.0.id', $advance->id)->where('advances.0.status', 'offered'));

    $this->get("/app/advances/{$advance->id}")
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('borrower/advance')
            ->where('offer.youReceive', 'ZMW 950.00')
            ->where('offer.monthlyRepayment', 'ZMW 612.50')
            ->where('offer.totalRepayment', 'ZMW 1,225.00')
            ->where('offer.charges', 'ZMW 225.00')
            ->where('payoutAccount.state', 'matches'));

    acceptAndAskToBePaid($advance, $borrower);

    expect($advance->refresh()->status)->toBe(AdvanceStatus::PayingOut);

    $this->get('/app')->assertInertia(fn (AssertableInertia $page) => $page
        ->where('payouts.0.id', $advance->id)
        ->where('payouts.0.status', 'paying_out')
        ->where('payouts.0.offer.youReceive', 'ZMW 950.00')
        ->where('payouts.0.offer.totalRepayment', 'ZMW 1,225.00')
        ->where('payoutAccount.state', 'matches')
        ->missing('payoutAccount.number'));

    $this->get('/app/payout-account')->assertInertia(fn (AssertableInertia $page) => $page
        ->where('locked', true)->missing('account.number'));
    $this->get("/app/advances/{$advance->id}")->assertInertia(fn (AssertableInertia $page) => $page
        ->where('canChangeNumber', false));

    // A second tap shows the same message and pays nothing more.
    $this->post("/app/advances/{$advance->id}/payout")->assertSessionHas('status', 'Dynamik has received your payout request.');
    expect(DB::table('payouts')->where('advance_id', $advance->id)->count())->toBe(1);
});

it('keeps each borrower to their own advances', function (): void {
    $advance = offeredFor(readyBorrower());
    $other = readyBorrower(name: 'Other Borrower');

    $this->actingAs($other->user, 'borrower');

    $this->get("/app/advances/{$advance->id}")->assertForbidden();
    $this->post("/app/advances/{$advance->id}/offer/code")->assertForbidden();
    $this->post("/app/advances/{$advance->id}/offer/accept", ['code' => '123456'])->assertForbidden();
    $this->post("/app/advances/{$advance->id}/offer/reject")->assertForbidden();
    $this->post("/app/advances/{$advance->id}/payout")->assertForbidden();

    expect($advance->refresh()->status)->toBe(AdvanceStatus::Offered);
});

it('checks a new payout number before saving it, and shows only its last digits', function (): void {
    $borrower = readyBorrower();
    $this->actingAs($borrower->user, 'borrower');

    $this->post('/app/payout-account', ['provider' => 'paypal', 'number' => '12345'])
        ->assertSessionHasErrors(['provider' => 'Choose MTN, Airtel or Zamtel.', 'number' => 'Enter a Zambian mobile number that starts with 07 or 09 and has 10 digits.']);

    $this->post('/app/payout-account', ['provider' => 'airtel', 'number' => '0970 000 456'])
        ->assertRedirect('/app/payout-account')
        ->assertSessionHas('status', 'Your number was saved.');

    $this->get('/app/payout-account')
        ->assertInertia(fn (AssertableInertia $page) => $page->where('account', ['provider' => 'airtel', 'ending' => '456', 'state' => 'waiting']))
        ->assertDontSee('970000456');
});

it('accepts a Zamtel payout number', function (): void {
    $borrower = readyBorrower();

    $this->actingAs($borrower->user, 'borrower')
        ->post('/app/payout-account', ['provider' => 'zamtel', 'number' => '0950 000 123'])
        ->assertRedirect('/app/payout-account')
        ->assertSessionHasNoErrors();

    expect(PayoutAccount::query()->where('borrower_id', $borrower->id)->whereNull('replaced_at')->sole()->provider->value)->toBe('zamtel');
});

it('tells the borrower they can get paid on a new number when an accepted offer is waiting', function (): void {
    $borrower = readyBorrower();
    PayoutAccount::query()->where('borrower_id', $borrower->id)->update(['name_matches' => false]);
    $advance = advanceInAutoCheck($borrower);
    Advance::query()->withoutGlobalScopes()->whereKey($advance->id)->update(['status' => AdvanceStatus::Accepted->value, 'payout_amount_ngwee' => 95000]);
    $this->actingAs($borrower->user, 'borrower');

    $this->post("/app/advances/{$advance->id}/payout")
        ->assertSessionHasErrors(['payout' => 'This number is not registered in your name. Add a number in your own name to get paid.']);

    PayoutAccount::query()->where('borrower_id', $borrower->id)->delete();
    $this->post("/app/advances/{$advance->id}/payout")
        ->assertSessionHasErrors(['payout' => 'Add your mobile money number so we can pay you.']);

    $this->post('/app/payout-account', ['provider' => 'airtel', 'number' => '0970 000 456'])
        ->assertRedirect("/app/advances/{$advance->id}")
        ->assertSessionHas('status', 'Your number was saved. You can now get paid on it.');
    $this->post("/app/advances/{$advance->id}/payout")
        ->assertSessionHas('status', 'Dynamik has received your payout request.');
});

it('returns to the chosen payout without exposing another borrower’s request', function (): void {
    $borrower = readyBorrower();
    $mine = offeredFor($borrower);
    $other = offeredFor(readyBorrower(Employer::factory()->create(), 'Test Other'));
    Advance::query()->withoutGlobalScopes()->whereKey([$mine->id, $other->id])->update(['status' => AdvanceStatus::Accepted->value]);
    $this->actingAs($borrower->user, 'borrower')->get('/app')->assertInertia(fn (AssertableInertia $page) => $page
        ->has('payouts', 1)->where('payouts.0.id', $mine->id));
    $this->get("/app/payout-account?advance={$mine->id}")->assertInertia(fn (AssertableInertia $page) => $page
        ->where('locked', false)->where('advance', $mine->id));
    $this->post('/app/payout-account', ['advance' => $other->id, 'provider' => 'airtel', 'number' => '0970 000 456'])
        ->assertRedirect('/app');
    $this->post('/app/payout-account', ['advance' => $mine->id, 'provider' => 'airtel', 'number' => '0970 000 457'])
        ->assertRedirect("/app/advances/{$mine->id}");
});

it('tells Accounts the payout was stopped when the number is in another name', function (): void {
    $borrower = readyBorrower();
    $advance = offeredFor($borrower);
    acceptAndAskToBePaid($advance, $borrower);
    $account = PayoutAccount::query()->where('borrower_id', $borrower->id)->sole();
    PayoutAccount::query()->update(['verified_at' => null, 'name_matches' => null, 'registered_name' => null]);

    $this->actingAs(staffMember(StaffRole::LoanOfficer), 'staff')
        ->post("/admin/payout-accounts/{$account->id}/verify", ['registered_name' => 'Another Person'])
        ->assertForbidden();

    $this->actingAs(staffMember(StaffRole::Accounts), 'staff')
        ->post("/admin/payout-accounts/{$account->id}/verify", ['registered_name' => 'Another Person'])
        ->assertSessionHas('status', 'The payout was marked as failed. The borrower was told.');

    $this->get('/admin/payouts')->assertInertia(fn (AssertableInertia $page) => $page->where('payouts', []));
});

it('gives each staff role only its own advance pages', function (StaffRole $role, array $expected): void {
    $borrower = readyBorrower();
    $review = app(RunAdvanceRules::class)->handle(advanceInAutoCheck($borrower, netPayNgwee: null));
    $this->actingAs(staffMember($role), 'staff');

    $this->get('/admin')->assertInertia(fn (AssertableInertia $page) => $page
        ->where('advancesWaiting', $role === StaffRole::LoanOfficer ? 1 : null)
        ->where('payoutsWaiting', $role === StaffRole::Accounts ? 0 : null)
        ->where('applicationsWaiting', $role === StaffRole::Admin ? 0 : null)
        ->where('reviews', fn ($rows): bool => $role === StaffRole::LoanOfficer
            ? count($rows) === 1 && $rows[0]['id'] === $review->id && count($rows[0]['failed']) > 0 && ! isset($rows[0]['checked'])
            : $rows === null));

    $statuses = [
        'list' => $this->get('/admin/advances')->status(),
        'advance' => $this->get("/admin/advances/{$review->id}")->status(),
        'payouts' => $this->get('/admin/payouts')->status(),
        'deductions' => $this->get('/admin/deductions')->status(),
        'approve' => $this->post("/admin/advances/{$review->id}/approve")->status(),
    ];

    expect($statuses)->toBe($expected);
})->with([
    'admin' => [StaffRole::Admin, ['list' => 200, 'advance' => 200, 'payouts' => 403, 'deductions' => 200, 'approve' => 403]],
    'loan officer' => [StaffRole::LoanOfficer, ['list' => 200, 'advance' => 200, 'payouts' => 403, 'deductions' => 200, 'approve' => 302]],
    'accounts' => [StaffRole::Accounts, ['list' => 200, 'advance' => 200, 'payouts' => 200, 'deductions' => 200, 'approve' => 403]],
    'viewer' => [StaffRole::Viewer, ['list' => 403, 'advance' => 403, 'payouts' => 403, 'deductions' => 403, 'approve' => 403]],
]);

it('shows net pay only to loan officers', function (): void {
    $advance = offeredFor(readyBorrower());
    $keys = fn (StaffRole $role): array => collect($this->actingAs(staffMember($role), 'staff')->get("/admin/advances/{$advance->id}")->viewData('page')['props']['rules'])
        ->flatMap(fn (array $rule): array => array_column($rule['checked'], 'key'))->all();

    expect($keys(StaffRole::LoanOfficer))->toContain('confirmed_net_pay_ngwee')
        ->and($keys(StaffRole::Admin))->not->toContain('confirmed_net_pay_ngwee')
        ->and($keys(StaffRole::Accounts))->not->toContain('confirmed_net_pay_ngwee');
});

it('lets Accounts check a number and record a payout from the queue', function (): void {
    $borrower = readyBorrower();
    $advance = offeredFor($borrower);
    acceptAndAskToBePaid($advance, $borrower);
    $waiting = PayoutAccount::query()->where('borrower_id', $borrower->id)->sole();
    PayoutAccount::query()->update(['verified_at' => null, 'name_matches' => null, 'registered_name' => null]);

    $this->actingAs(staffMember(StaffRole::Accounts), 'staff')
        ->get('/admin/payouts')
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('payouts.0.advanceId', $advance->id)
            ->where('payouts.0.amount', 'ZMW 950.00')
            ->where('payouts.0.approvedByYou', false)
            ->where('payouts.0.account.id', $waiting->id)
            ->where('payouts.0.account.state', 'waiting'));

    $this->get('/admin')->assertInertia(fn (AssertableInertia $page) => $page
        ->where('payoutsWaiting', 1)->missing('payouts'));

    // The payout cannot be recorded until the registered name is checked.
    $this->post("/admin/advances/{$advance->id}/payout/confirm", ['reference' => 'MP261210.0900.A00009', 'paid_on' => '2026-12-10'])->assertSessionHasErrors(["payout.{$advance->id}" => 'Check the registered name before you send the money.']);
    $this->post("/admin/payout-accounts/{$waiting->id}/verify", ['registered_name' => 'Test Borrower'])->assertSessionHas('status', 'The registered name was saved.');
    $this->post("/admin/advances/{$advance->id}/payout/confirm", ['reference' => '', 'paid_on' => '2026-12-10'])->assertSessionHasErrors(['reference' => 'Enter the reference from the mobile money provider.']);
    $this->post("/admin/advances/{$advance->id}/payout/confirm", ['reference' => 'MP261210.0900.A00009', 'paid_on' => '2026-12-11'])->assertSessionHasErrors(["payout.{$advance->id}" => 'The payout date cannot be in the future.']);
    $this->post("/admin/advances/{$advance->id}/payout/confirm", ['reference' => 'MP261210.0900.A00009', 'paid_on' => '2026-12-10'])->assertSessionHas('status', 'The payout was recorded. The borrower was told.');

    $this->get('/admin')->assertInertia(fn (AssertableInertia $page) => $page->where('payoutsWaiting', 0));
    expect($advance->refresh()->status)->toBe(AdvanceStatus::Active)
        ->and($waiting->refresh()->isUsable())->toBeTrue();
});

it('shows an employer only their own staff\'s deductions, with no NRC or phone number', function (): void {
    $employer = Employer::factory()->create();
    $mine = readyBorrower($employer, 'Test Mine');
    $theirs = readyBorrower(Employer::factory()->create(), 'Test Theirs');

    foreach ([$mine, $theirs] as $borrower) {
        $advance = offeredFor($borrower);
        acceptAndAskToBePaid($advance, $borrower);
        app(DisburseAdvance::class)->handle($advance, staffMember(StaffRole::Accounts), 'MP-'.$advance->id, CarbonImmutable::parse('2026-12-10'));
        app(BuildDeductionSchedule::class)->handle(Employer::query()->findOrFail($borrower->employer_id), CarbonImmutable::parse('2026-12-25'));
    }

    $response = $this->actingAs(employerPortalUser($employer), 'employer')->get('/employer/deductions');

    $response->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('employer/deductions')
            ->has('schedules', 1)
            ->where('schedules.0.lines.0.name', 'Test Mine')
            ->where('schedules.0.lines.0.amount', 'ZMW 612.50')
            ->where('schedules.0.lines.0.of', 2)
            ->has('upcoming', 1)
            ->where('upcoming.0.dueDate', '25 January 2027'))
        ->assertDontSee('Test Theirs')
        ->assertDontSee((string) $mine->user->phone)
        ->assertDontSee('000000');
});

it('loads the advance list in the same number of queries however many advances there are', function (): void {
    $this->actingAs(staffMember(StaffRole::LoanOfficer), 'staff');
    offeredFor(readyBorrower());

    $count = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get('/admin/advances')->assertOk();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };

    $count();
    $before = $count();
    offeredFor(readyBorrower(name: 'Test Two'));
    offeredFor(readyBorrower(name: 'Test Three'));

    expect($count())->toBe($before);
});

it('makes demo advances in local development only', function (): void {
    $borrower = readyBorrower();

    $this->artisan('app:demo-advance', ['phone' => (string) $borrower->user->phone])->assertFailed();
    expect(Advance::query()->count())->toBe(0);

    $this->app['env'] = 'local';
    $this->artisan('app:demo-advance', ['phone' => (string) $borrower->user->phone, 'amount' => '1000'])->assertSuccessful();

    expect(Advance::query()->sole()->status)->toBe(AdvanceStatus::Offered);

    // The employer's answers can be faked, to see the probation and contract rules fail.
    $this->artisan('app:demo-advance', ['phone' => (string) $borrower->user->phone, '--probation' => 'no', '--contract' => '2026-12-20'])->assertSuccessful();
    $this->artisan('app:demo-advance', ['phone' => (string) $borrower->user->phone, '--contract' => 'soon'])->assertFailed();

    expect(Advance::query()->latest('id')->first()?->status)->toBe(AdvanceStatus::OfficerReview);
});

it('keeps the shared message on the advance list, with the filter under its own name', function (): void {
    $this->actingAs(staffMember(StaffRole::LoanOfficer), 'staff');

    // "status" is the shared flash message prop, so the filter must not use that name.
    $this->get('/admin/advances?status=offered')
        ->assertInertia(fn (AssertableInertia $page) => $page->where('filter', 'offered')->where('status', null));
    $this->withSession(['status' => 'Test saved message.'])->get('/admin/advances?status=offered')
        ->assertInertia(fn (AssertableInertia $page) => $page->where('filter', 'offered')->where('status', 'Test saved message.'));
    $this->get('/admin/advances')
        ->assertInertia(fn (AssertableInertia $page) => $page->where('filter', null));
});
