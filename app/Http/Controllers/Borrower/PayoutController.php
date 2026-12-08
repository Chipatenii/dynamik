<?php

declare(strict_types=1);

namespace App\Http\Controllers\Borrower;

use App\Domain\Applications\Enums\AdvanceStatus;
use App\Domain\Applications\Exceptions\AdvanceTransitionRefused;
use App\Domain\Applications\Models\Advance;
use App\Domain\Payouts\Actions\RequestPayout;
use App\Domain\Payouts\Exceptions\PayoutRefused;
use App\Http\Controllers\Controller;
use App\Http\Support\CurrentBorrower;
use App\Support\Text;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * "Get paid" (SYSTEM_DESIGN.md sections 6.2 and 6.5). A second tap while the payout is on
 * its way shows the same message and pays nothing more.
 */
final class PayoutController extends Controller
{
    public function store(Request $request, Advance $advance, RequestPayout $requestPayout): RedirectResponse
    {
        Gate::authorize('view', $advance);

        try {
            $requestPayout->handle($advance, CurrentBorrower::user($request));
        } catch (PayoutRefused $exception) {
            return back()->withErrors(['payout' => Text::get("borrower.{$exception->reason}")]);
        } catch (AdvanceTransitionRefused) {
            if ($advance->refresh()->status === AdvanceStatus::PayingOut) {
                return back()->with('status', Text::get('borrower.payout_requested'));
            }

            return back()->withErrors(['payout' => Text::get('borrower.advance_move_refused')]);
        }

        return back()->with('status', Text::get('borrower.payout_requested'));
    }
}
