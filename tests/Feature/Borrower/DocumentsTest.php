<?php

declare(strict_types=1);

use App\Domain\Applications\Enums\AdvanceStatus;
use App\Domain\Applications\Models\Advance;
use App\Domain\Collections\Actions\RecordRepayment;
use App\Domain\Collections\Actions\ReverseRepayment;
use App\Domain\Collections\Enums\RepaymentChannel;
use App\Domain\Collections\Enums\RepaymentKind;
use App\Domain\Collections\Jobs\MarkOverdueAdvances;
use App\Domain\Collections\Models\Repayment;
use App\Domain\Employers\Models\Employer;
use App\Domain\Identity\Enums\StaffRole;
use App\Domain\Ledger\Enums\LedgerEntryType;
use App\Domain\Ledger\Support\Ledger;
use App\Domain\Payouts\Actions\DisburseAdvance;
use App\Domain\Reporting\Documents\AdvanceStatement;
use App\Domain\Reporting\Documents\ClosureLetter;
use App\Support\LusakaTime;
use Brick\Money\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

// PHASES.md P2-12 and P2-16. A direct advance of ZMW 1,000 paid out on 10 December and due on
// 30 December costs ZMW 100.

beforeEach(function (): void {
    Mail::fake();
    Storage::fake(Config::string('kyc.disk'));
    $this->withoutVite();
    deductionDay('2026-12-10');
});

function statementAdvance(): Advance
{
    $advance = askedToBePaid(readyBorrower(Employer::factory()->directSettlement()->create()), '2026-12-30');

    return app(DisburseAdvance::class)->handle($advance, staffMember(StaffRole::Accounts), 'MP-'.$advance->id, LusakaTime::today());
}

function settleWith(Advance $advance, string $amount, string $reference, RepaymentKind $kind = RepaymentKind::Standard): Repayment
{
    return app(RecordRepayment::class)->handle($advance, staffMember(StaffRole::Accounts), Money::of($amount, 'ZMW'), RepaymentChannel::MobileMoney, $reference, LusakaTime::today(), $kind);
}

/**
 * @return list<list<string>>
 */
function statementRows(Advance $advance): array
{
    /** @var list<array<string, string>> $lines */
    $lines = app(AdvanceStatement::class)->data($advance->refresh())['lines'];

    return array_map(array_values(...), $lines);
}

const STATEMENT_START = [
    ['10 Dec 2026', 'Paid to you', 'ZMW 950.00', '', 'ZMW 950.00'],
    ['10 Dec 2026', 'Application fee', 'ZMW 50.00', '', 'ZMW 1,000.00'],
];

it('lists every charge and repayment with the balance after each', function (): void {
    $advance = statementAdvance();
    // Four days late: one day's penalty.
    deductionDay('2027-01-03');
    MarkOverdueAdvances::dispatchSync();
    settleWith($advance, '1105', 'MM1');

    $rows = statementRows($advance);
    expect(array_slice($rows, 0, 2))->toBe(STATEMENT_START)
        ->and(array_column(array_slice($rows, 2), 1))->toBe(['Service fee', 'Interest', 'Late penalty', 'Repayment by mobile money'])
        ->and($rows[3][4])->toBe('ZMW 1,100.00')
        ->and($rows[4])->toBe(['03 Jan 2027', 'Late penalty', 'ZMW 5.00', '', 'ZMW 1,105.00'])
        ->and($rows[5])->toBe(['03 Jan 2027', 'Repayment by mobile money', '', 'ZMW 1,105.00', 'ZMW 0.00']);
});

it('shows charges taken off for early settlement', function (): void {
    $advance = statementAdvance();
    deductionDay('2026-12-20');
    settleWith($advance, '1050', 'MM1');

    expect(array_slice(statementRows($advance), 4))->toBe([
        ['20 Dec 2026', 'Repayment by mobile money', '', 'ZMW 1,050.00', 'ZMW 50.00'],
        ['20 Dec 2026', 'Charges taken off for early repayment', '', 'ZMW 50.00', 'ZMW 0.00'],
    ]);
});

it('leaves out reversed entries and still closes on the ledger balance', function (): void {
    $advance = statementAdvance();
    deductionDay('2026-12-20');
    app(ReverseRepayment::class)->handle(settleWith($advance, '1050', 'MM1'), staffMember(StaffRole::Accounts), 'Wrong advance');
    expect(statementRows($advance))->toHaveCount(4);

    settleWith($advance, '550', 'MM2');
    $rows = statementRows($advance);
    $closing = app(AdvanceStatement::class)->lines($advance)[count($rows) - 1]->balance;
    expect(array_column(array_slice($rows, 4), 1))->toBe(['Repayment by mobile money', 'Charges taken off for early repayment'])
        ->and($closing->isEqualTo(Ledger::balance($advance->id)))->toBeTrue()
        ->and($rows[5][4])->toBe('ZMW 525.00');
});

it('adds the new month after an interest-only payment', function (): void {
    $advance = statementAdvance();
    deductionDay('2026-12-30');
    settleWith($advance, '150', 'MM1', RepaymentKind::InterestOnly);

    $rows = statementRows($advance);
    expect(array_column(array_slice($rows, 4), 1))->toBe(['Repayment by mobile money', 'Application fee', 'Service fee', 'Interest'])
        ->and($rows[7][4])->toBe('ZMW 1,150.00');
});

it('names a deduction from pay', function (): void {
    $employer = Employer::factory()->create();
    $advance = deductedAdvance($employer);
    listFor($employer);
    deductionDay('2026-12-26');
    answerLine($advance, employerPortalUser($employer), true);

    expect(statementRows($advance)[4])->toBe(['25 Dec 2026', 'Repayment deducted from your pay', '', 'ZMW 612.50', 'ZMW 612.50']);
});

it('has words for every kind of ledger entry', function (LedgerEntryType $type): void {
    expect(trans()->has("documents.line_{$type->value}"))->toBeTrue();
})->with(array_filter(LedgerEntryType::cases(), fn (LedgerEntryType $type): bool => $type !== LedgerEntryType::Reversal));

it('sends the statement as a private PDF without the NRC, phone or payout number', function (): void {
    $advance = statementAdvance();
    $borrower = $advance->borrower;
    $response = $this->actingAs($borrower->user, 'borrower')->get("/app/advances/{$advance->id}/statement")->assertOk()
        ->assertHeader('Content-Type', 'application/pdf')
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('Content-Disposition', "attachment; filename=\"dynamik-statement-{$advance->id}.pdf\"");

    expect((string) $response->getContent())->toStartWith('%PDF-')->toContain('OpenSans')
        ->and((string) $response->headers->get('Cache-Control'))->toContain('no-store')
        ->and(Storage::disk(Config::string('kyc.disk'))->allFiles())->toBe([]);

    $html = view('pdf.statement', app(AdvanceStatement::class)->data($advance))->render();
    expect($html)->toContain($borrower->user->name, 'ZMW 1,100.00', 'Dynamik Credit Solutions Limited is a Digital Financial Services Provider.')
        ->not->toContain($borrower->nrc)
        ->not->toContain((string) $borrower->user->phone)
        ->not->toContain('+260960000');
});

it('escapes names in the PDF', function (): void {
    $advance = statementAdvance();
    $advance->borrower->user->name = '<script>alert(1)</script>';

    expect(view('pdf.statement', app(AdvanceStatement::class)->data($advance))->render())->not->toContain('<script>');
});

it('keeps both PDFs from everyone but the borrower', function (string $document): void {
    $advance = statementAdvance();
    deductionDay('2026-12-30');
    settleWith($advance, '1100', 'MM1');
    $url = "/app/advances/{$advance->id}/{$document}";

    $this->get($url)->assertRedirect('/app/login');
    $this->actingAs(readyBorrower()->user, 'borrower')->get($url)->assertForbidden();
    $this->flushSession();
    $this->actingAs($advance->borrower->user, 'borrower')->get($url)->assertOk();
})->with(['statement', 'closure-letter']);

it('has no statement before the money is sent', function (): void {
    $advance = askedToBePaid(readyBorrower(Employer::factory()->directSettlement()->create()), '2026-12-30');
    $this->actingAs($advance->borrower->user, 'borrower');

    $this->get("/app/advances/{$advance->id}/statement")->assertNotFound();
    $this->get("/app/advances/{$advance->id}")->assertInertia(fn ($page) => $page->where('statement', false)->where('closureLetter', false));
});

it('limits how many PDFs are made', function (): void {
    $advance = askedToBePaid(readyBorrower(Employer::factory()->directSettlement()->create()), '2026-12-30');
    $this->actingAs($advance->borrower->user, 'borrower');

    foreach (range(1, 10) as $ignored) {
        $this->get("/app/advances/{$advance->id}/statement")->assertNotFound();
    }

    $this->get("/app/advances/{$advance->id}/closure-letter")->assertTooManyRequests();
});

it('gives a closure letter once repaid, and takes it back when the repayment is reversed', function (): void {
    $advance = statementAdvance();
    $url = "/app/advances/{$advance->id}/closure-letter";
    $see = fn () => $this->actingAs($advance->borrower->user, 'borrower')->get($url);
    $see()->assertNotFound();

    deductionDay('2026-12-30');
    $this->flushSession();
    $repayment = settleWith($advance, '1100', 'MM1');
    $see()->assertOk()->assertHeader('Content-Type', 'application/pdf');
    $this->get("/app/advances/{$advance->id}")->assertInertia(fn ($page) => $page->where('statement', true)->where('closureLetter', true));

    $data = ClosureLetter::data($advance->refresh());
    expect($data['facts'])->toBe([
        'Advance number' => (string) $advance->id,
        'Amount you applied for' => 'ZMW 1,000.00',
        'Date we paid you' => '10 December 2026',
        'Date fully repaid' => '30 December 2026',
    ]);
    expect(view('pdf.closure-letter', $data)->render())->toContain('Dear '.$advance->borrower->user->name, 'You owe nothing more on it.', 'Ian Chitalu', 'Draft for review')
        ->not->toContain($advance->borrower->nrc);

    app(ReverseRepayment::class)->handle($repayment, staffMember(StaffRole::Accounts), 'Wrong advance');
    expect($advance->refresh()->status)->not->toBe(AdvanceStatus::Repaid);
    $see()->assertNotFound();
});

it('gives no closure letters in production before the client approves the wording and signature', function (bool $approved, bool $signed, bool $given): void {
    $advance = statementAdvance();
    deductionDay('2026-12-30');
    settleWith($advance, '1100', 'MM1');
    Config::set('advances.closure_letter_approved', $approved);

    if ($signed) {
        Storage::disk(Config::string('kyc.disk'))->put('company/ceo-signature.png', (string) file_get_contents(public_path('brand/dynamik-mark-colour.png')));
    }

    $this->app->detectEnvironment(fn (): string => 'production');
    expect(ClosureLetter::isAvailable($advance->refresh()))->toBe($given);
    $this->app->detectEnvironment(fn (): string => 'testing');

    $html = view('pdf.closure-letter', ClosureLetter::data($advance))->render();
    expect(str_contains($html, 'Draft for review'))->toBe(! $approved)
        ->and(str_contains($html, 'data:image/png;base64,'))->toBe($signed);
})->with([[false, false, false], [true, false, false], [false, true, false], [true, true, true]]);

it('writes the PDFs in plain text', function (): void {
    /** @var array<string, string> $texts */
    $texts = require lang_path('en/documents.php');

    foreach ($texts as $key => $text) {
        expect($text)->not->toMatch('/[;!|]|:(?![a-z])|\x{2013}|\x{2014}|\x{2026}/u', $key);
    }
});

it('keeps the locked-down PDF settings', function (): void {
    expect(Config::array('dompdf.options'))->toMatchArray(['enable_php' => false, 'enable_javascript' => false, 'enable_remote' => false])
        ->and(array_keys(Config::array('dompdf.options.allowed_protocols')))->toBe(['data://', 'file://'])
        ->and(Config::array('dompdf.options.chroot'))->toBe([resource_path('fonts'), public_path('brand')]);
});
