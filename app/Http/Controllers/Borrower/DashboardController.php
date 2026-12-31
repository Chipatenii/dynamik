<?php

declare(strict_types=1);

namespace App\Http\Controllers\Borrower;

use App\Domain\Applications\Enums\AdvanceStatus;
use App\Domain\Applications\Exceptions\ApplicationRefused;
use App\Domain\Applications\Models\Advance;
use App\Domain\Applications\Support\ApplicationTerms;
use App\Domain\Identity\Models\Borrower;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Support\ZambianMobile;
use App\Domain\Kyc\Support\DocumentRequirements;
use App\Domain\Payouts\Models\PayoutAccount;
use App\Http\Controllers\Controller;
use App\Http\Support\AdvanceView;
use App\Http\Support\BorrowerLoansView;
use App\Http\Support\PayoutAccountView;
use App\Support\LusakaTime;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use LogicException;

/**
 * Where a borrower lands after logging in, with their account and KYC status (PHASES.md P1-07).
 */
final class DashboardController extends Controller
{
    public function __invoke(Request $request, ApplicationTerms $terms, BorrowerLoansView $loans): Response
    {
        $user = $request->user('borrower');

        if (! $user instanceof User) {
            throw new LogicException('The auth:borrower middleware should have stopped this request.');
        }

        $borrower = $user->borrower()->firstOrFail();
        Gate::authorize('view', $borrower);

        // Keep actionable payouts visible even if newer, closed requests fill the history.
        $payouts = Advance::query()->where('borrower_id', $borrower->id)
            ->whereIn('status', [AdvanceStatus::Accepted->value, AdvanceStatus::PayoutFailed->value, AdvanceStatus::PayingOut->value])
            ->with('offer')->orderByDesc('id')->limit(20)->get();
        $account = $payouts->isEmpty() ? null : PayoutAccount::query()
            ->where('borrower_id', $borrower->id)->whereNull('replaced_at')->first();

        // Only what the borrower needs to recognise their account. The NRC is never sent.
        return Inertia::render('borrower/dashboard', [
            'account' => [
                'name' => $user->name,
                'phone' => $user->phone === null ? null : ZambianMobile::format($user->phone),
                'phoneConfirmed' => $user->phone_verified_at !== null,
                'email' => $user->email,
                'employer' => $borrower->employer?->name,
                'employeeNumber' => $borrower->employee_number,
                // SYSTEM_DESIGN.md section 6.1. The reason is shown when an account is not approved or paused.
                'status' => $borrower->account_status->value,
                'reason' => $borrower->account_status_reason,
            ],
            'payoutAccount' => $account === null ? null : PayoutAccountView::forBorrower($account),
            'canChangeNumber' => $payouts->isNotEmpty() && ! PayoutAccountView::locked($borrower->id),
            'payouts' => $payouts->map(fn (Advance $advance): array => [
                'id' => $advance->id,
                'status' => $advance->status->value,
                'offer' => $advance->offer === null ? null : AdvanceView::offer($advance->offer, $advance),
            ])->all(),
            'kycStatus' => $borrower->kyc_status->value,
            // The dates of each step to open the account (SYSTEM_DESIGN.md section 6.1).
            'setup' => [
                'registeredOn' => $borrower->created_at === null ? null : LusakaTime::formatForText($borrower->created_at),
                'employerConfirmedOn' => $borrower->employer_confirmed_at === null ? null : LusakaTime::formatForText($borrower->employer_confirmed_at),
                'lenderConfirmedOn' => $borrower->lender_confirmed_at === null ? null : LusakaTime::formatForText($borrower->lender_confirmed_at),
            ],
            'documents' => DocumentRequirements::checklist($borrower),
            'canApply' => self::canApply($terms, $borrower),
            // PHASES.md P2-12.
            'owed' => $loans->owed($borrower),
            'history' => $loans->history($borrower),
            // PHASES.md P1-C6: the borrower's advances, newest first.
            'advances' => Advance::query()->where('borrower_id', $borrower->id)->orderByDesc('id')->limit(20)->get()
                ->map(fn (Advance $advance): array => AdvanceView::summary($advance))->all(),
        ]);
    }

    private static function canApply(ApplicationTerms $terms, Borrower $borrower): bool
    {
        try {
            $terms->employer($borrower, LusakaTime::today());
        } catch (ApplicationRefused) {
            return false;
        }

        return true;
    }
}
