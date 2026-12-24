<?php

declare(strict_types=1);

namespace App\Http\Controllers\Borrower;

use App\Domain\Applications\Actions\ApplyForAdvance;
use App\Domain\Applications\Exceptions\ApplicationFileUnreadable;
use App\Domain\Applications\Exceptions\ApplicationRefused;
use App\Domain\Applications\Support\AdvanceQuoter;
use App\Domain\Applications\Support\ApplicationTerms;
use App\Domain\Employers\Enums\RepaymentMethod;
use App\Domain\LoanEngine\LoanCalculator;
use App\Http\Controllers\Controller;
use App\Http\Requests\Borrower\ApplyForAdvanceRequest;
use App\Http\Requests\Borrower\QuoteAdvanceRequest;
use App\Http\Support\AdvanceView;
use App\Http\Support\CurrentBorrower;
use App\Support\LusakaTime;
use App\Support\Text;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Applying for an advance (PHASES.md P2-04): the form, its charges, and submitting it.
 */
final class ApplicationController extends Controller
{
    public function create(Request $request, ApplicationTerms $terms, LoanCalculator $calculator): Response|RedirectResponse
    {
        $borrower = CurrentBorrower::profile($request);
        Gate::authorize('view', $borrower);
        $today = LusakaTime::today();

        try {
            $employer = $terms->employer($borrower, $today);
        } catch (ApplicationRefused) {
            // The dashboard says why.
            return redirect()->route('borrower.dashboard');
        }

        $window = $calculator->repaymentWindow($today);

        return Inertia::render('borrower/apply', [
            'employer' => [
                'name' => $employer->name,
                'payroll' => $employer->repayment_method === RepaymentMethod::PayrollDeduction,
                'paydayDay' => $employer->payday_day,
                'maxTenureMonths' => $employer->max_tenure_months,
                'preApprovalFormRequired' => $employer->pre_approval_form_required,
            ],
            'earliestDate' => $window->earliest->toDateString(),
            'latestDate' => $window->latest->toDateString(),
            'maxFileMegabytes' => intdiv(Config::integer('kyc.max_file_kilobytes'), 1024),
            'applicationKey' => (string) Str::uuid(),
        ]);
    }

    /**
     * Shows the charges and stores nothing. The page never works out an amount itself
     * (CLAUDE.md section 4, rule 6).
     */
    public function quote(QuoteAdvanceRequest $request, ApplicationTerms $terms): JsonResponse
    {
        $borrower = CurrentBorrower::profile($request);
        Gate::authorize('view', $borrower);
        $today = LusakaTime::today();
        $asked = $request->advanceRequest();

        try {
            $employer = $terms->employer($borrower, $today);
            $draft = $terms->draft($borrower, $employer, $asked, $today);
            AdvanceQuoter::fill($draft, $terms->figures($draft, $employer, $asked, $today));
        } catch (ApplicationRefused $exception) {
            throw $this->refused($exception);
        }

        return response()->json(AdvanceView::figures($draft));
    }

    public function store(ApplyForAdvanceRequest $request, ApplyForAdvance $apply): RedirectResponse
    {
        $borrower = CurrentBorrower::profile($request);
        Gate::authorize('update', $borrower);

        try {
            $advance = $apply->handle($borrower, $request->advanceRequest(), $request->applicationKey(), $request->payslip(), $request->preApprovalForm());
        } catch (ApplicationRefused $exception) {
            throw $this->refused($exception);
        } catch (ApplicationFileUnreadable $exception) {
            throw ValidationException::withMessages([$exception->document->value => $exception->tooLarge
                ? Text::get('kyc.image_too_large', ['megapixels' => Config::integer('kyc.image_max_megapixels')])
                : Text::get('kyc.file_unreadable')]);
        }

        return redirect()->route('borrower.advances.show', $advance)->with('status', Text::get('borrower.apply_submitted'));
    }

    private function refused(ApplicationRefused $exception): ValidationException
    {
        return ValidationException::withMessages([$exception->field => Text::get($exception->messageKey, $exception->replace)]);
    }
}
