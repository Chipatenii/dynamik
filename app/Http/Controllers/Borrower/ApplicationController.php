<?php

declare(strict_types=1);

namespace App\Http\Controllers\Borrower;

use App\Domain\Applications\Actions\ApplyForAdvance;
use App\Domain\Applications\Enums\AdvanceDocumentType;
use App\Domain\Applications\Exceptions\ApplicationRefused;
use App\Domain\Applications\Exceptions\DocumentsMissing;
use App\Domain\Applications\Models\AdvanceDocument;
use App\Domain\Applications\Support\AdvanceQuoter;
use App\Domain\Applications\Support\ApplicationDocuments;
use App\Domain\Applications\Support\ApplicationTerms;
use App\Domain\Employers\Enums\RepaymentMethod;
use App\Domain\Employers\Models\Employer;
use App\Domain\Identity\Models\Borrower;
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
            ],
            'documents' => self::documents($borrower, $employer),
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
            $advance = $apply->handle($borrower, $request->advanceRequest(), $request->applicationKey());
        } catch (ApplicationRefused $exception) {
            throw $this->refused($exception);
        } catch (DocumentsMissing $exception) {
            $messages = [];

            foreach ($exception->types as $type) {
                $messages[$type->value] = Text::get("borrower.apply_{$type->value}_required");
            }

            throw ValidationException::withMessages($messages);
        }

        return redirect()->route('borrower.advances.show', $advance)->with('status', Text::get('borrower.apply_submitted'));
    }

    /**
     * The documents ticked for the employer and the files uploaded so far (SYSTEM_DESIGN.md
     * section 6.8).
     *
     * @return list<array{type: string, complete: bool, canUpload: bool, files: list<array{id: int, uploadedOn: string|null}>}>
     */
    private static function documents(Borrower $borrower, Employer $employer): array
    {
        $waiting = ApplicationDocuments::waiting($borrower)->get(['id', 'type', 'created_at']);

        return array_map(static function (AdvanceDocumentType $type) use ($waiting): array {
            $files = $waiting->filter(static fn (AdvanceDocument $document): bool => $document->type === $type)->values();

            return [
                'type' => $type->value,
                'complete' => $files->count() >= ApplicationDocuments::min($type),
                'canUpload' => $files->count() < ApplicationDocuments::max($type),
                'files' => array_values($files->map(static fn (AdvanceDocument $document): array => [
                    'id' => $document->id,
                    'uploadedOn' => $document->created_at === null ? null : LusakaTime::formatForText($document->created_at),
                ])->all()),
            ];
        }, ApplicationDocuments::requiredBy($employer));
    }

    private function refused(ApplicationRefused $exception): ValidationException
    {
        return ValidationException::withMessages([$exception->field => Text::get($exception->messageKey, $exception->replace)]);
    }
}
