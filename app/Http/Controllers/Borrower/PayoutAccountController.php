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

        $advance = filter_var($request->query('advance'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

        return Inertia::render('borrower/payout-account', [
            'locked' => PayoutAccountView::locked($borrower->id),
            'advance' => $advance === false ? null : $advance,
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

        $eligible = Advance::query()
            ->where('borrower_id', $borrower->id)
            ->whereIn('status', [AdvanceStatus::Accepted->value, AdvanceStatus::PayoutFailed->value])
            ->select('id');

        // The optional return target is a hint only. Check ownership and status again after saving.
        $selected = $request->filled('advance');
        $ids = $eligible->when($selected, fn ($query) => $query->whereKey($request->integer('advance')))
            ->limit(2)->pluck('id');
        if ($ids->count() === 1) {
            return redirect()->route('borrower.advances.show', $ids->first())
                ->with('status', Text::get('borrower.payout_account_ready'));
        }
        if ($selected || $ids->isNotEmpty()) {
            return redirect()->route('borrower.dashboard')->with('status', Text::get('borrower.payout_account_saved'));
        }

        return redirect()->route('borrower.payout-account.edit')->with('status', Text::get('borrower.payout_account_saved'));
    }
}
