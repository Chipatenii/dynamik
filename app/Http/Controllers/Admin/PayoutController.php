<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Domain\Applications\Exceptions\AdvanceTransitionRefused;
use App\Domain\Applications\Models\Advance;
use App\Domain\Identity\Enums\AccountStatus;
use App\Domain\Identity\Enums\StaffPermission;
use App\Domain\Payouts\Actions\DisburseAdvance;
use App\Domain\Payouts\Actions\FailPayout;
use App\Domain\Payouts\Actions\VerifyPayoutAccount;
use App\Domain\Payouts\Enums\PayoutStatus;
use App\Domain\Payouts\Exceptions\PayoutRefused;
use App\Domain\Payouts\Models\Payout;
use App\Domain\Payouts\Models\PayoutAccount;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ReasonRequest;
use App\Http\Requests\Admin\RecordPayoutRequest;
use App\Http\Requests\Admin\RegisteredNameRequest;
use App\Http\Support\AdvanceView;
use App\Http\Support\CurrentStaff;
use App\Http\Support\PayoutAccountView;
use App\Support\LusakaTime;
use App\Support\Text;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The accounts queue (SYSTEM_DESIGN.md section 6.5, PHASES.md P1-C6): payouts to send by
 * mobile money and record, and new mobile money numbers to check. Accounts see the whole
 * number, as they send the money to it.
 */
final class PayoutController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize(StaffPermission::RecordPayouts->value);

        $staff = CurrentStaff::user($request);

        $payouts = Payout::query()
            ->with(['advance.borrower.user:id,name', 'advance.employer:id,name', 'payoutAccount'])
            ->where('status', PayoutStatus::Requested->value)
            ->orderBy('requested_at')
            ->get();

        $accounts = PayoutAccount::query()
            ->with('borrower.user:id,name')
            ->whereNull('replaced_at')
            ->whereNull('verified_at')
            ->orderBy('id')
            ->get();

        return Inertia::render('admin/payouts', [
            'today' => LusakaTime::today()->toDateString(),
            'payouts' => $payouts->map(fn (Payout $payout): array => [
                'advanceId' => $payout->advance_id,
                'name' => $payout->advance->borrower->user->name,
                'employer' => $payout->advance->employer->name,
                'amount' => AdvanceView::money($payout->amount_ngwee),
                'requestedAt' => LusakaTime::formatDateTimeForTable($payout->requested_at),
                'account' => PayoutAccountView::forAccounts($payout->payoutAccount),
                // CLAUDE.md section 5, rule 6: the approving officer cannot record the payout.
                // Suspended or left since asking to be paid.
                'stopped' => $payout->advance->borrower->account_status !== AccountStatus::Active,
                'approvedByYou' => $payout->advance->approved_by === $staff->id,
            ])->all(),
            'accounts' => $accounts->map(fn (PayoutAccount $account): array => PayoutAccountView::forAccounts($account) + [
                'name' => $account->borrower->user->name,
                'addedOn' => $account->created_at === null ? null : LusakaTime::formatForTable($account->created_at),
            ])->all(),
        ]);
    }

    public function confirm(RecordPayoutRequest $request, Advance $advance, DisburseAdvance $disburse): RedirectResponse
    {
        Gate::authorize(StaffPermission::RecordPayouts->value);

        try {
            $disburse->handle($advance, CurrentStaff::user($request), $request->reference(), $request->paidOn());
        } catch (PayoutRefused $exception) {
            return back()->withErrors(["payout.{$advance->id}" => Text::get("admin.{$exception->reason}")]);
        } catch (AuthorizationException) {
            return back()->withErrors(["payout.{$advance->id}" => Text::get('admin.payout_not_your_approval')]);
        } catch (AdvanceTransitionRefused) {
            return back()->withErrors(["payout.{$advance->id}" => Text::get('admin.advance_move_refused')]);
        }

        return back()->with('status', Text::get('admin.payout_recorded'));
    }

    public function fail(ReasonRequest $request, Advance $advance, FailPayout $fail): RedirectResponse
    {
        Gate::authorize(StaffPermission::RecordPayouts->value);

        try {
            $fail->handle($advance, CurrentStaff::user($request), $request->reason());
        } catch (PayoutRefused $exception) {
            return back()->withErrors(["payout.{$advance->id}" => Text::get("admin.{$exception->reason}")]);
        } catch (AdvanceTransitionRefused) {
            return back()->withErrors(["payout.{$advance->id}" => Text::get('admin.advance_move_refused')]);
        }

        return back()->with('status', Text::get('admin.payout_failed_recorded'));
    }

    public function verifyAccount(RegisteredNameRequest $request, PayoutAccount $payoutAccount, VerifyPayoutAccount $verify): RedirectResponse
    {
        Gate::authorize(StaffPermission::RecordPayouts->value);

        try {
            $verify->handle($payoutAccount, CurrentStaff::user($request), $request->registeredName());
        } catch (PayoutRefused $exception) {
            return back()->withErrors(["account.{$payoutAccount->id}" => Text::get("admin.{$exception->reason}")]);
        }

        return back()->with('status', Text::get('admin.payout_account_checked'));
    }
}
