<?php

declare(strict_types=1);

namespace App\Http\Controllers\Borrower;

use App\Domain\Applications\Enums\AdvanceStatus;
use App\Domain\Applications\Exceptions\AdvanceTransitionRefused;
use App\Domain\Applications\Models\Advance;
use App\Domain\Collections\Actions\RequestRepayment;
use App\Domain\Collections\Enums\RepaymentKind;
use App\Domain\Collections\Enums\RepaymentRequestType;
use App\Domain\Collections\Exceptions\RepaymentRefused;
use App\Domain\Collections\Models\RepaymentRequest;
use App\Domain\Collections\Support\AdvanceAccount;
use App\Domain\Collections\Support\RepaymentChoices;
use App\Http\Controllers\Controller;
use App\Http\Requests\Borrower\RepaymentChoiceRequest;
use App\Http\Support\AdvanceView;
use App\Http\Support\CurrentBorrower;
use App\Http\Support\RepaymentChoiceView;
use App\Support\LusakaTime;
use App\Support\Text;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * "Repay loan" (PHASES.md P2-X2): the borrower sees the exact amounts for each way to repay,
 * then confirms one. Nothing on the advance changes until Accounts record the money.
 */
final class RepaymentController extends Controller
{
    public function create(Advance $advance, RepaymentChoices $choices, AdvanceAccount $account): Response|RedirectResponse
    {
        Gate::authorize('view', $advance);

        if (! $this->isOpen($advance)) {
            return redirect()->route('borrower.advances.show', $advance);
        }

        $full = $this->offer($choices, $advance, RepaymentRequestType::Full);
        $request = RepaymentRequest::openFor($advance->id);

        return Inertia::render('borrower/repay', [
            'advance' => AdvanceView::summary($advance),
            'today' => LusakaTime::formatForText(LusakaTime::today()),
            // Empty while payroll is making a deduction.
            'full' => $full,
            // After payday the employer still has to say whether it was deducted.
            'waitingForEmployer' => $full === null && $advance->isPayroll() && ! $account->closedForEarlyRepayment($advance, LusakaTime::today()),
            'interestOnly' => $this->offer($choices, $advance, RepaymentRequestType::InterestOnly),
            'request' => $request === null ? null : [
                'type' => $request->type->value,
                'tenure' => $request->tenure_choice?->value,
                'amount' => AdvanceView::money($request->amount_ngwee),
                'requestedOn' => $request->created_at === null ? null : LusakaTime::formatForText($request->created_at),
            ],
            'preview' => session('repayment_preview'),
        ]);
    }

    /**
     * What a part repayment of this amount would do, before anything is confirmed.
     */
    public function preview(RepaymentChoiceRequest $request, Advance $advance, RepaymentChoices $choices): RedirectResponse
    {
        Gate::authorize('view', $advance);

        if (! $this->isOpen($advance)) {
            return redirect()->route('borrower.advances.show', $advance);
        }

        $amount = $request->amount();
        $rows = [];

        try {
            foreach ($advance->isPayroll() ? [RepaymentKind::KeepTenure, RepaymentKind::ShortenTenure] : [null] as $tenure) {
                $rows[] = RepaymentChoiceView::row($choices->choose($advance, RepaymentRequestType::Part, $amount, $tenure, LusakaTime::today()));
            }
        } catch (RepaymentRefused $exception) {
            return back()->withErrors(['amount' => $this->refusal($exception)]);
        }

        return back()->with('repayment_preview', $rows);
    }

    public function store(RepaymentChoiceRequest $request, Advance $advance, RequestRepayment $ask): RedirectResponse
    {
        Gate::authorize('view', $advance);

        try {
            $ask->handle($advance, CurrentBorrower::user($request), $request->type(), $request->amount(), $request->tenure());
        } catch (RepaymentRefused $exception) {
            return back()->withErrors(['repayment' => $this->refusal($exception)]);
        } catch (AdvanceTransitionRefused) {
            return back()->withErrors(['repayment' => Text::get('borrower.advance_move_refused')]);
        }

        return redirect()->route('borrower.advances.repay', $advance)->with('status', Text::get('borrower.repayment_requested'));
    }

    private function isOpen(Advance $advance): bool
    {
        return in_array($advance->status, [AdvanceStatus::Active, AdvanceStatus::Overdue], true);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function offer(RepaymentChoices $choices, Advance $advance, RepaymentRequestType $type): ?array
    {
        try {
            return RepaymentChoiceView::row($choices->choose($advance, $type, null, null, LusakaTime::today()));
        } catch (RepaymentRefused) {
            return null;
        }
    }

    private function refusal(RepaymentRefused $exception): string
    {
        return Text::get("borrower.{$exception->reason}", $exception->replace);
    }
}
