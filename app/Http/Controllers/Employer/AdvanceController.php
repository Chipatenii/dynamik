<?php

declare(strict_types=1);

namespace App\Http\Controllers\Employer;

use App\Domain\Applications\Actions\ApproveAsEmployer;
use App\Domain\Applications\Actions\DeclineAsEmployer;
use App\Domain\Applications\Enums\AdvanceDocument;
use App\Domain\Applications\Enums\AdvanceStatus;
use App\Domain\Applications\Exceptions\AdvanceTransitionRefused;
use App\Domain\Applications\Exceptions\UndertakingNotApproved;
use App\Domain\Applications\Models\Advance;
use App\Domain\Applications\Support\AdvanceDocuments;
use App\Domain\Applications\Support\EmployerUndertaking;
use App\Domain\Identity\Models\User;
use App\Http\Controllers\Controller;
use App\Http\Requests\Employer\ApproveAdvanceRequest;
use App\Http\Requests\Employer\RejectEmployeeRequest;
use App\Http\Support\AdvanceView;
use App\Support\LusakaTime;
use App\Support\Text;
use Brick\Money\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\URL;
use Inertia\Inertia;
use Inertia\Response;
use LogicException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The employer's review of its staff's advances (PHASES.md P2-X1, SYSTEM_DESIGN.md section
 * 6.2). The employer scope returns only this employer's advances, so another employer's is
 * simply not found. Net pay and documents are shown only while the review is open, and the
 * employer never sees the other loans a borrower declared or a loan officer's decision.
 */
final class AdvanceController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('use-employer-portal');

        $waitingOnly = $request->string('show')->toString() !== 'all';

        $advances = Advance::query()
            ->with(['borrower.user:id,name', 'affordability:id,advance_id,confirmed_at'])
            ->when($waitingOnly,
                fn ($query) => $query->where('status', AdvanceStatus::EmployerReview->value)->orderBy('id'),
                fn ($query) => $query->orderByDesc('id'))
            ->paginate(25)
            ->withQueryString();

        return Inertia::render('employer/advances/index', [
            'show' => $waitingOnly ? 'waiting' : 'all',
            'advances' => $advances->through(fn (Advance $advance): array => self::row($advance)),
        ]);
    }

    public function show(Request $request, Advance $advance): Response
    {
        Gate::authorize('reviewAsEmployer', $advance);

        $advance->load(['borrower.user:id,name', 'affordability']);
        $row = self::row($advance);

        return Inertia::render('employer/advances/show', [
            'advance' => $row + ['reason' => $row['outcome'] === 'declined' ? $advance->status_reason : null],
            'review' => $row['outcome'] === 'waiting' ? $this->review($advance, $this->employerUser($request)) : null,
        ]);
    }

    public function approve(ApproveAdvanceRequest $request, Advance $advance, ApproveAsEmployer $approve): RedirectResponse
    {
        Gate::authorize('reviewAsEmployer', $advance);

        try {
            $approve->handle($advance, $this->employerUser($request), $request->review());
        } catch (AdvanceTransitionRefused) {
            return back()->withErrors(['decision' => Text::get('employer.review_not_waiting')]);
        } catch (UndertakingNotApproved) {
            return back()->withErrors(['decision' => Text::get('employer.review_not_open')]);
        }

        return redirect()->route('employer.advances.index')->with('status', Text::get('employer.review_approved'));
    }

    public function decline(RejectEmployeeRequest $request, Advance $advance, DeclineAsEmployer $decline): RedirectResponse
    {
        Gate::authorize('reviewAsEmployer', $advance);

        try {
            $decline->handle($advance, $this->employerUser($request), $request->reason());
        } catch (AdvanceTransitionRefused) {
            return back()->withErrors(['decision' => Text::get('employer.review_not_waiting')]);
        }

        return redirect()->route('employer.advances.index')->with('status', Text::get('employer.review_declined'));
    }

    public function document(Advance $advance, AdvanceDocument $document): StreamedResponse
    {
        Gate::authorize('viewDocument', [$advance, $document]);

        return AdvanceDocuments::download($advance, $document);
    }

    /**
     * @return array<string, string|int|bool|null>
     */
    private static function row(Advance $advance): array
    {
        $summary = AdvanceView::summary($advance);
        // The employer sees its own decision, not what Dynamik or the borrower did next.
        unset($summary['status']);

        return $summary + [
            'name' => $advance->borrower->user->name,
            'employeeNumber' => $advance->borrower->employee_number,
            'outcome' => match (true) {
                $advance->status === AdvanceStatus::EmployerReview => 'waiting',
                $advance->affordability?->confirmed_at !== null => 'approved',
                default => 'declined',
            },
        ];
    }

    /**
     * What the employer checks before deciding. Each link is signed and lasts a few minutes
     * (CLAUDE.md section 6, rule 14).
     *
     * @return array<string, mixed>
     */
    private function review(Advance $advance, User $user): array
    {
        $assessment = $advance->affordability ?? throw new LogicException('Every application has an affordability assessment.');
        $expires = now()->addMinutes(Config::integer('kyc.link_minutes'));
        $documents = [];

        foreach (AdvanceDocument::cases() as $document) {
            if ($assessment->documentPath($document) !== null && $user->can('viewDocument', [$advance, $document])) {
                $documents[] = [
                    'type' => $document->value,
                    'url' => URL::temporarySignedRoute('employer.advances.documents.show', $expires, ['advance' => $advance->id, 'document' => $document->value]),
                ];
            }
        }

        return [
            'declaredNetPay' => AdvanceView::money($assessment->declared_net_pay_ngwee),
            // As typed in the net pay field, such as 10000.50.
            'netPay' => (string) Money::ofMinor($assessment->declared_net_pay_ngwee, 'ZMW')->getAmount(),
            'documents' => $documents,
            'earliestContractEnd' => LusakaTime::today()->addDay()->toDateString(),
            'undertaking' => EmployerUndertaking::paragraphs($advance),
            'undertakingVersion' => EmployerUndertaking::version(),
            'canApprove' => EmployerUndertaking::canBeAccepted(),
        ];
    }

    private function employerUser(Request $request): User
    {
        $user = $request->user('employer');

        if (! $user instanceof User) {
            throw new LogicException('The auth:employer middleware should have stopped this request.');
        }

        return $user;
    }
}
