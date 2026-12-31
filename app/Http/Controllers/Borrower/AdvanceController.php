<?php

declare(strict_types=1);

namespace App\Http\Controllers\Borrower;

use App\Domain\Applications\Enums\AdvanceStatus;
use App\Domain\Applications\Models\Advance;
use App\Domain\Identity\Enums\AccountStatus;
use App\Domain\Payouts\Models\PayoutAccount;
use App\Domain\Reporting\Documents\AdvanceStatement;
use App\Domain\Reporting\Documents\ClosureLetter;
use App\Http\Controllers\Controller;
use App\Http\Support\AdvanceView;
use App\Http\Support\CurrentBorrower;
use App\Http\Support\OtpMessages;
use App\Http\Support\PayoutAccountView;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * One of the borrower's advances: the offer to accept with an SMS code, "Get paid" and,
 * once paid, the repayment schedule (PHASES.md P1-C6, SYSTEM_DESIGN.md section 6.2).
 */
final class AdvanceController extends Controller
{
    public function show(Request $request, Advance $advance): Response
    {
        Gate::authorize('view', $advance);

        $user = CurrentBorrower::user($request);
        $advance->load(['offer', 'instalments' => fn ($query) => $query->orderBy('number')]);
        $account = PayoutAccount::query()->where('borrower_id', $advance->borrower_id)->whereNull('replaced_at')->first();
        $codeSent = $request->session()->has(OfferController::sessionKey($advance));
        $paid = in_array($advance->status, [AdvanceStatus::Active, AdvanceStatus::Overdue, AdvanceStatus::Repaid], true);
        $repaid = $advance->status === AdvanceStatus::Repaid;

        return Inertia::render('borrower/advance', [
            'advance' => AdvanceView::summary($advance) + [
                'reason' => $advance->status === AdvanceStatus::Declined ? $advance->status_reason : null,
            ],
            'offer' => $advance->offer === null ? null : AdvanceView::offer($advance->offer, $advance),
            'figures' => $paid ? AdvanceView::figures($advance) : null,
            // Once repaid, the first schedule may no longer match what was paid, so what was
            // paid is shown instead.
            'instalments' => $repaid ? [] : AdvanceView::instalments($advance->instalments),
            'repaid' => $repaid ? AdvanceView::repaid($advance) : null,
            'canChangeNumber' => in_array($advance->status, [AdvanceStatus::Accepted, AdvanceStatus::PayoutFailed], true)
                && ! PayoutAccountView::locked($advance->borrower_id),
            'canBorrow' => CurrentBorrower::profile($request)->account_status === AccountStatus::Active,
            'payoutAccount' => $account === null ? null : PayoutAccountView::forBorrower($account),
            // The PDFs to download (PHASES.md P2-12 and P2-16).
            'statement' => AdvanceStatement::isAvailable($advance),
            'closureLetter' => ClosureLetter::isAvailable($advance),
            'codeSent' => $codeSent,
            'localCode' => $codeSent && $user->phone !== null ? OtpMessages::localCode($user->phone) : null,
        ]);
    }
}
