<?php

declare(strict_types=1);

use App\Domain\Applications\Models\Advance;
use App\Domain\Collections\Actions\RecordRepayment;
use App\Domain\Collections\Actions\ReverseRepayment;
use App\Domain\Collections\Enums\RepaymentChannel;
use App\Domain\Collections\Jobs\MarkOverdueAdvances;
use App\Domain\Collections\Models\Repayment;
use App\Domain\Collections\Support\NextRepayments;
use App\Domain\EmployerPayments\Actions\CorrectDeduction;
use App\Domain\EmployerPayments\Actions\RecordRemittance;
use App\Domain\EmployerPayments\Actions\ReverseRemittance;
use App\Domain\Employers\Models\Employer;
use App\Domain\Identity\Enums\StaffRole;
use App\Domain\Ledger\Support\Ledger;
use App\Domain\Payouts\Actions\DisburseAdvance;
use App\Domain\Reporting\Data\Report;
use App\Domain\Reporting\Data\ReportFilters;
use App\Domain\Reporting\Enums\ReportType;
use App\Domain\Reporting\Support\Reports;
use App\Http\Support\ReportView;
use App\Support\LusakaTime;
use Brick\Money\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Mail;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

// PHASES.md P2-14. A direct advance of ZMW 1,000 paid out on 10 December is ZMW 1,100 due on
// 30 December. A payroll one is 2 x ZMW 612.50 on 25 December and 25 January.

beforeEach(function (): void {
    Mail::fake();
    $this->withoutVite();
    deductionDay('2026-12-10');
    $this->direct = Employer::factory()->directSettlement()->create(['name' => 'Test Direct Employer']);
    $this->payroll = Employer::factory()->create(['name' => 'Test Payroll Employer']);
    $this->accounts = staffMember(StaffRole::Accounts);
});

function directReportAdvance(string $name = 'Test Borrower'): Advance
{
    $advance = askedToBePaid(readyBorrower(test()->direct, $name), '2026-12-30');

    return app(DisburseAdvance::class)->handle($advance, test()->accounts, 'MP-'.$advance->id, LusakaTime::today());
}

function bankIn(Advance $advance, string $amount, string $reference): Repayment
{
    return app(RecordRepayment::class)->handle($advance, test()->accounts, Money::of($amount, 'ZMW'), RepaymentChannel::BankTransfer, $reference, LusakaTime::today());
}

function reportOf(ReportType $type, ?string $from = null, ?string $to = null, ?int $employerId = null): Report
{
    return Reports::build(new ReportFilters($type, $from === null ? null : LusakaTime::parseDate($from), $to === null ? null : LusakaTime::parseDate($to), $employerId));
}

/**
 * @return list<list<string>>
 */
function reportRows(Report $report): array
{
    return array_values($report->rows->get()->map(fn (stdClass $row): array => array_values(ReportView::row($report, $row)))->all());
}

/**
 * @return array<string, string>
 */
function reportTotals(Report $report): array
{
    return array_column(ReportView::totals($report), 'value', 'label');
}

/**
 * @param  array<string, string>  $query
 */
function openWorkbook(string $report, array $query = []): Spreadsheet
{
    $file = tempnam(sys_get_temp_dir(), 'report').'.xlsx';
    file_put_contents($file, (string) test()->actingAs(test()->accounts, 'staff')->get("/admin/reports/{$report}/download/excel?".http_build_query($query))->assertOk()->getContent());
    $book = IOFactory::load($file);
    unlink($file);

    return $book;
}

it('lists the advances paid out in the period', function (): void {
    $first = directReportAdvance('Test One');
    deductionDay('2026-12-31');
    $second = deductedAdvance($this->payroll, 'Test Two');
    $this->travel(1)->days();
    deductedAdvance($this->payroll, 'Test Three');

    $report = reportOf(ReportType::Disbursements, '2026-12-10', '2026-12-31');
    expect(reportRows($report))->toBe([
        ['10 Dec 2026', 'Test One', (string) $first->borrower->employee_number, 'Test Direct Employer', (string) $first->id, 'ZMW 1,000.00', 'ZMW 50.00', 'ZMW 950.00'],
        ['31 Dec 2026', 'Test Two', (string) $second->borrower->employee_number, 'Test Payroll Employer', (string) $second->id, 'ZMW 1,000.00', 'ZMW 50.00', 'ZMW 950.00'],
    ])->and(reportTotals($report))->toBe([
        'Number of advances' => '2',
        'Total applied for' => 'ZMW 2,000.00',
        'Total application fees' => 'ZMW 100.00',
        'Total paid out' => 'ZMW 1,900.00',
    ])->and(reportOf(ReportType::Disbursements, '2026-12-10', '2026-12-31', $this->payroll->id)->count)->toBe(1)
        ->and(reportOf(ReportType::Disbursements, '2026-12-11', '2026-12-30')->count)->toBe(0);
});

it('counts money when it comes in, and keeps unpaid deductions apart', function (): void {
    $direct = directReportAdvance('Test One');
    $payroll = deductedAdvance($this->payroll, 'Test Two');
    $schedule = listFor($this->payroll);
    deductionDay('2026-12-26');
    answerLine($payroll, employerPortalUser($this->payroll), true);

    // The deduction alone is not money received.
    $before = reportTotals(reportOf(ReportType::Collections, '2026-12-01', '2026-12-31'));
    expect($before['Total received'])->toBe('ZMW 0.00')->and($before['Deducted but not yet paid over'])->toBe('ZMW 612.50');

    app(RecordRemittance::class)->handle($schedule, $this->accounts, Money::of('600', 'ZMW'), 'EMP 1', LusakaTime::today());
    deductionDay('2026-12-30');
    app(ReverseRepayment::class)->handle(bankIn($direct, '1100', 'WRONG'), $this->accounts, 'Wrong advance');
    bankIn($direct, '1100', 'BANK1');

    $report = reportOf(ReportType::Collections, '2026-12-01', '2026-12-31');
    expect(reportRows($report))->toBe([
        ['26 Dec 2026', 'Paid over by employer', '', '', 'Test Payroll Employer', '', 'EMP1', 'ZMW 600.00'],
        ['30 Dec 2026', 'Bank transfer', 'Test One', (string) $direct->borrower->employee_number, 'Test Direct Employer', (string) $direct->id, 'BANK1', 'ZMW 1,100.00'],
    ])->and(reportTotals($report))->toBe([
        'Number of payments' => '2',
        'Received from borrowers' => 'ZMW 1,100.00',
        'Received from employers' => 'ZMW 600.00',
        'Total received' => 'ZMW 1,700.00',
        'Deducted but not yet paid over' => 'ZMW 12.50',
    ]);
});

it('leaves out an employer payment that was reversed', function (): void {
    $advance = deductedAdvance($this->payroll);
    $schedule = listFor($this->payroll);
    deductionDay('2026-12-26');
    answerLine($advance, employerPortalUser($this->payroll), true);
    $payment = app(RecordRemittance::class)->handle($schedule, $this->accounts, Money::of('612.50', 'ZMW'), 'EMP1', LusakaTime::today());
    app(ReverseRemittance::class)->handle($payment, $this->accounts, 'Wrong employer');

    $totals = reportTotals(reportOf(ReportType::Collections, '2026-12-01', '2026-12-31'));
    expect($totals['Number of payments'])->toBe('0')->and($totals['Deducted but not yet paid over'])->toBe('ZMW 612.50');
    $summary = reportTotals(reportOf(ReportType::Employers, '2026-12-01', '2026-12-31'));
    expect($summary['Total paid over by employers'])->toBe('ZMW 0.00')->and($summary['Deducted but not yet paid over'])->toBe('ZMW 612.50');
});

it('shows what is late exactly as the borrower sees it', function (): void {
    $late = directReportAdvance('Test One');
    $missed = deductedAdvance($this->payroll, 'Test Two');
    $waiting = deductedAdvance($this->payroll, 'Test Three');
    listFor($this->payroll);
    deductionDay('2026-12-26');
    answerLine($missed, employerPortalUser($this->payroll), false);
    // Day 4 after the direct due date: one day's penalty of K5.
    deductionDay('2027-01-03');
    MarkOverdueAdvances::dispatchSync();

    $report = reportOf(ReportType::Arrears);
    expect(reportRows($report))->toBe([
        ['Test Two', (string) $missed->borrower->employee_number, 'Test Payroll Employer', (string) $missed->id, '25 Dec 2026', '9', 'ZMW 612.50', 'ZMW 1,225.00'],
        ['Test One', (string) $late->borrower->employee_number, 'Test Direct Employer', (string) $late->id, '30 Dec 2026', '4', 'ZMW 1,105.00', 'ZMW 1,105.00'],
    ])->and(reportTotals($report))->toBe([
        'Number of advances' => '2',
        'Total overdue now' => 'ZMW 1,717.50',
        'Total outstanding balance' => 'ZMW 2,330.00',
    ]);

    foreach ($report->rows->get() as $row) {
        $advance = Advance::query()->findOrFail($row->advance);
        $next = app(NextRepayments::class)->for($advance, LusakaTime::today());
        expect($next?->late)->toBeTrue()
            ->and($next?->amount->isEqualTo(Money::ofMinor($row->overdue, 'ZMW')))->toBeTrue()
            ->and($next?->dueOn->toDateString())->toBe($row->due_on)
            ->and(Ledger::balance($advance->id)->isEqualTo(Money::ofMinor($row->balance, 'ZMW')))->toBeTrue();
    }

    expect(app(NextRepayments::class)->for($waiting->refresh(), LusakaTime::today())?->late)->toBeFalse()
        ->and(reportOf(ReportType::Arrears, '2026-12-26')->count)->toBe(1)
        ->and(reportOf(ReportType::Arrears, null, null, $this->payroll->id)->count)->toBe(1);
});

it('adds up each employer', function (): void {
    $direct = directReportAdvance();
    $payroll = deductedAdvance($this->payroll);
    $schedule = listFor($this->payroll);
    deductionDay('2026-12-26');
    answerLine($payroll, employerPortalUser($this->payroll), true);
    app(RecordRemittance::class)->handle($schedule, $this->accounts, Money::of('600', 'ZMW'), 'EMP1', LusakaTime::today());
    bankIn($direct, '200', 'BANK1');
    Employer::factory()->create();

    $report = reportOf(ReportType::Employers, '2026-12-01', '2026-12-31');
    // Paid out, repaid, deducted, paid over, still owed, overpaid, overdue.
    expect(reportRows($report))->toBe([
        ['Test Direct Employer', 'ZMW 950.00', 'ZMW 200.00', 'ZMW 0.00', 'ZMW 0.00', 'ZMW 0.00', 'ZMW 0.00', 'ZMW 0.00'],
        ['Test Payroll Employer', 'ZMW 950.00', 'ZMW 0.00', 'ZMW 612.50', 'ZMW 600.00', 'ZMW 12.50', 'ZMW 0.00', 'ZMW 0.00'],
    ])->and(reportTotals($report)['Total paid out'])->toBe('ZMW 1,900.00')
        ->and(reportRows(reportOf(ReportType::Employers, '2027-01-01', '2027-01-31', $this->payroll->id)))
        ->toBe([['Test Payroll Employer', ...array_fill(0, 7, 'ZMW 0.00')]]);
});

it('never sets one payday paid too much against another still owed', function (): void {
    $advance = deductedAdvance($this->payroll);
    $hr = employerPortalUser($this->payroll);
    $december = listFor($this->payroll);
    deductionDay('2026-12-26');
    answerLine($advance, $hr, true);
    app(RecordRemittance::class)->handle($december, $this->accounts, Money::of('612.50', 'ZMW'), 'EMP1', LusakaTime::today());
    // It was not deducted after all, so the employer paid too much for December.
    app(CorrectDeduction::class)->handle(lineOf($advance), $this->accounts, false, 'Payroll error');
    deductionDay('2027-01-20');
    listFor($this->payroll, '2027-01-25');
    deductionDay('2027-01-26');
    answerLine($advance, $hr, true, 2);

    $totals = reportTotals(reportOf(ReportType::Employers, '2026-12-01', '2027-01-31'));
    expect($totals['Total deducted from pay'])->toBe('ZMW 612.50')
        ->and($totals['Total paid over by employers'])->toBe('ZMW 612.50')
        ->and($totals['Deducted but not yet paid over'])->toBe('ZMW 612.50')
        ->and($totals['Total overpaid by employers'])->toBe('ZMW 612.50')
        ->and(employerOwes($this->payroll))->toBe(0);
});

it('lets only Admin, Accounts and Viewer in', function (StaffRole $role, bool $allowed): void {
    $this->actingAs(staffMember($role), 'staff');

    foreach (['', '/collections', '/arrears', '/employers', '/disbursements/download/excel', '/disbursements/download/pdf'] as $path) {
        $this->get("/admin/reports{$path}")->assertStatus($allowed ? 200 : 403);
    }
})->with([
    'admin' => [StaffRole::Admin, true],
    'accounts' => [StaffRole::Accounts, true],
    'viewer' => [StaffRole::Viewer, true],
    'loan officer' => [StaffRole::LoanOfficer, false],
]);

it('keeps reports from borrowers and employer users', function (): void {
    $this->actingAs(readyBorrower()->user, 'borrower')->get('/admin/reports')->assertRedirect('/admin/login');
    $this->actingAs(employerPortalUser($this->payroll), 'employer')->get('/admin/reports')->assertRedirect('/admin/login');
});

it('starts on this month so far, and arrears on every date', function (): void {
    $this->actingAs($this->accounts, 'staff');
    $this->get('/admin/reports')->assertInertia(fn ($page) => $page->component('admin/reports')
        ->where('report', 'disbursements')
        ->where('filters', ['from' => '2026-12-01', 'to' => '2026-12-10', 'employer' => '']));
    $this->get('/admin/reports/arrears')->assertInertia(fn ($page) => $page->where('filters', ['from' => '', 'to' => '', 'employer' => '']));
    $this->get('/admin/reports/unknown')->assertNotFound();
    $this->get('/admin/reports/arrears/download/csv')->assertNotFound();
});

it('refuses filters that are not dates or an employer', function (array $query, string $field): void {
    $this->actingAs($this->accounts, 'staff')->get('/admin/reports/collections?'.http_build_query($query))
        ->assertRedirect('/admin/reports/collections')->assertSessionHasErrors($field);
})->with([
    [['from' => "2026-12-01' OR 1=1"], 'from'],
    [['from' => '2026-12-10', 'to' => '2026-12-09'], 'to'],
    [['employer' => '999999'], 'employer'],
    [['employer' => 'abc'], 'employer'],
]);

it('pages long reports and keeps the filters, with totals over every page', function (): void {
    Config::set('reports.per_page', 1);
    directReportAdvance();
    directReportAdvance();

    $this->actingAs($this->accounts, 'staff')->get("/admin/reports/disbursements?from=2026-12-01&employer={$this->direct->id}")->assertInertia(fn ($page) => $page
        ->has('rows.data', 1)
        ->where('totals.3', ['label' => 'Total paid out', 'value' => 'ZMW 1,900.00'])
        ->where('rows.next_page_url', fn (string $url): bool => str_contains($url, 'from=2026-12-01') && str_contains($url, "employer={$this->direct->id}")));
});

it('uses the same number of queries however many rows there are', function (): void {
    $count = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($this->accounts, 'staff')->get('/admin/reports')->assertOk();

        return count(DB::getQueryLog());
    };
    directReportAdvance();
    $count();
    $one = $count();
    directReportAdvance();
    directReportAdvance();

    expect($count())->toBe($one);
});

it('makes an Excel file with real numbers and dates, and names that cannot run as formulas', function (): void {
    $name = '=HYPERLINK("http://example.com","Open")';
    $advance = directReportAdvance($name);
    $book = openWorkbook('disbursements');
    $sheet = $book->getSheet(0);

    expect($sheet->getTitle())->toBe('Disbursements report')
        ->and($sheet->getCell('A1')->getValue())->toBe('Paid out on')
        ->and($sheet->getCell('A2')->getFormattedValue())->toBe('10 Dec 2026')
        ->and($sheet->getCell('B2')->getDataType())->toBe(DataType::TYPE_STRING)
        ->and($sheet->getCell('B2')->getValue())->toBe($name)
        ->and($sheet->getCell('E2')->getValue())->toBe($advance->id)
        ->and($sheet->getCell('H2')->getDataType())->toBe(DataType::TYPE_NUMERIC)
        ->and($sheet->getCell('H2')->getFormattedValue())->toBe('ZMW 950.00');

    $summary = $book->getSheet(1)->toArray();
    expect($summary)->toBe([
        ['Period', '1 December 2026 to 10 December 2026'],
        ['Employer', 'All employers'],
        ['Number of advances', '1'],
        ['Total applied for', 'ZMW 1,000.00'],
        ['Total application fees', 'ZMW 50.00'],
        ['Total paid out', 'ZMW 950.00'],
    ]);
});

it('sends private files, stores no copy and logs each download', function (string $format, string $type, string $start): void {
    directReportAdvance('Test One');
    $response = $this->actingAs($this->accounts, 'staff')->get("/admin/reports/disbursements/download/{$format}?employer={$this->direct->id}")->assertOk()
        ->assertHeader('Content-Type', $type)->assertHeader('X-Content-Type-Options', 'nosniff');

    expect((string) $response->headers->get('Cache-Control'))->toContain('no-store')
        ->and((string) $response->headers->get('Content-Disposition'))->toContain('dynamik-disbursements-2026-12-10.')
        ->and((string) $response->getContent())->toStartWith($start);

    $folder = Config::string('excel.temporary_files.local_path');
    expect(File::isDirectory($folder) ? File::files($folder) : [])->toBe([]);

    $logged = Activity::query()->where('event', 'report_downloaded')->sole();
    expect($logged->causer?->is($this->accounts))->toBeTrue()
        ->and($logged->getExtraProperty('attributes'))->toEqual(['report' => 'disbursements', 'format' => $format, 'from' => '2026-12-01', 'to' => '2026-12-10', 'employer_id' => $this->direct->id, 'rows' => 1]);
})->with([
    'excel' => ['excel', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'PK'],
    'pdf' => ['pdf', 'application/pdf', '%PDF-'],
]);

it('puts no NRC, phone, payout number or salary in any report', function (): void {
    $direct = directReportAdvance();
    deductionDay('2027-01-03');
    MarkOverdueAdvances::dispatchSync();
    bankIn($direct, '100', 'BANK1');
    $borrower = $direct->borrower;

    foreach (ReportType::cases() as $type) {
        $page = (string) $this->actingAs($this->accounts, 'staff')->get("/admin/reports/{$type->value}?from=2026-12-01")->assertOk()->getContent();
        expect($page)->toContain('Test Direct Employer')
            ->not->toContain($borrower->nrc)
            ->not->toContain((string) $borrower->user->phone)
            ->not->toContain('+260960000')
            ->not->toContain('10,000.00');
    }
});

it('offers no download with too many rows', function (): void {
    Config::set('reports.max_rows.pdf', 1);
    directReportAdvance();
    directReportAdvance();
    $this->actingAs($this->accounts, 'staff');

    $this->get('/admin/reports')->assertInertia(fn ($page) => $page->where('downloads.pdf', null)->where('downloads.excel', fn (string $url): bool => str_contains($url, '/download/excel')));
    $this->get('/admin/reports/disbursements/download/pdf')->assertUnprocessable();
    expect(Activity::query()->where('event', 'report_downloaded')->exists())->toBeFalse();
});

it('limits how many files are made', function (): void {
    Config::set('reports.max_rows.pdf', -1);
    $this->actingAs($this->accounts, 'staff');

    foreach (range(1, 10) as $ignored) {
        $this->get('/admin/reports/arrears/download/pdf')->assertUnprocessable();
    }

    $this->get('/admin/reports/arrears/download/pdf')->assertTooManyRequests();
});

it('words every column and total in plain text', function (): void {
    foreach (ReportType::cases() as $type) {
        $report = reportOf($type, '2026-12-01', '2026-12-31');
        expect([...$report->headings(), ...array_keys(reportTotals($report))])->each->not->toStartWith('reports.');
        expect(reportTotals($report))->toHaveCount(count($report->totals));
    }

    /** @var array<string, string> $texts */
    $texts = require lang_path('en/reports.php');

    foreach ($texts as $key => $text) {
        expect($text)->not->toMatch('/[;!|]|:(?![a-z])|\x{2013}|\x{2014}|\x{2026}/u', $key);
    }
});
