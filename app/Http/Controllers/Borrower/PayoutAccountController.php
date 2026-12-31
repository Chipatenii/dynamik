<?php

declare(strict_types=1);

namespace App\Http\Controllers\Borrower;

use App\Domain\Applications\Enums\AdvanceStatus;
use App\Domain\Applications\Models\Advance;
use App\Domain\Payouts\Actions\AddPayoutAccount;
use App\Domain\Payouts\Exceptions\PayoutRefused;
use App\Domain\Payouts\Models\PayoutAccount;
use App\Http\Controllers\Controller;
use App\Http\Requests\Borrower\PayoutAccountRequest;
use App\Http\Support\CurrentBorrower;
use App\Http\Support\PayoutAccountView;
use App\Support\Text;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The mobile money number the borrower is paid on (PHASES.md P1-C6). Accounts check it is
 * registered in the borrower's own name before they send the money (Innocent, 31 December 2026).
 */
final class PayoutAccountController extends Controller
{
    public function edit(Request $request): Response
    {
        $borrower = CurrentBorrower::profile($request);
        Gate::authorize('view', $borrower);

        $account = PayoutAccount::query()->where('borrower_id', $borrower->id)->whereNull('replaced_at')->first();

        return Inertia::render('borrower/payout-account', [
            'account' => $account === null ? null : PayoutAccountView::forBorrower($account),
        ]);
    }

    public function store(PayoutAccountRequest $request, AddPayoutAccount $add): RedirectResponse
    {
        $borrower = CurrentBorrower::profile($request);
        Gate::authorize('update', $borrower);

        try {
            $add->handle($borrower, $request->provider(), $request->number());
        } catch (PayoutRefused $exception) {
            return back()->withErrors(['number' => Text::get("borrower.{$exception->reason}")]);
        }

        $canGetPaid = Advance::query()
            ->where('borrower_id', $borrower->id)
            ->whereIn('status', [AdvanceStatus::Accepted->value, AdvanceStatus::PayoutFailed->value])
            ->exists();

        return redirect()->route('borrower.payout-account.edit')
            ->with('status', Text::get($canGetPaid ? 'borrower.payout_account_ready' : 'borrower.payout_account_saved'));
    }
}
