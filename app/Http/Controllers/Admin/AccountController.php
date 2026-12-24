<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Domain\Identity\Actions\MarkAsLeft;
use App\Domain\Identity\Actions\ReinstateAccount;
use App\Domain\Identity\Actions\RejectAccount;
use App\Domain\Identity\Actions\SuspendAccount;
use App\Domain\Identity\Actions\UndoLeft;
use App\Domain\Identity\Enums\AccountStatus;
use App\Domain\Identity\Enums\StaffPermission;
use App\Domain\Identity\Exceptions\AccountTransitionRefused;
use App\Domain\Identity\Models\Borrower;
use App\Domain\Identity\Support\ZambianMobile;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ReasonRequest;
use App\Http\Support\CurrentStaff;
use App\Support\LusakaTime;
use App\Support\Text;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Borrower accounts for staff (SYSTEM_DESIGN.md section 6.1, PHASES.md P1-08): the list
 * of every account, a loan officer rejecting an account, and an admin suspending or
 * reinstating one. Activating an account happens by approving its documents.
 */
final class AccountController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize(StaffPermission::ViewBorrowers->value);

        $status = $request->string('status')->toString();
        $status = AccountStatus::tryFrom($status);

        $borrowers = Borrower::query()
            ->with(['user:id,name,phone', 'employer:id,name'])
            ->when($status !== null, fn ($query) => $query->where('account_status', $status?->value))
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString();

        // Named "filter", not "status": "status" is the shared flash message prop.
        return Inertia::render('admin/accounts', [
            'filter' => $status?->value,
            'borrowers' => $borrowers->through(fn (Borrower $borrower): array => [
                'id' => $borrower->id,
                'name' => $borrower->user->name,
                'phone' => $borrower->user->phone === null ? null : ZambianMobile::format($borrower->user->phone),
                'employer' => $borrower->employer?->name,
                'employeeNumber' => $borrower->employee_number,
                'accountStatus' => $borrower->account_status->value,
                'kycStatus' => $borrower->kyc_status->value,
                'registeredOn' => $borrower->created_at === null ? null : LusakaTime::formatForTable($borrower->created_at),
            ]),
        ]);
    }

    public function reject(ReasonRequest $request, Borrower $borrower, RejectAccount $reject): RedirectResponse
    {
        Gate::authorize(StaffPermission::ReviewKyc->value);

        try {
            $reject->handle($borrower, CurrentStaff::user($request), $request->reason());
        } catch (AccountTransitionRefused) {
            return back()->withErrors(['review' => Text::get('admin.account_move_refused')]);
        }

        return redirect()->route('admin.kyc.index')->with('status', Text::get('admin.account_rejected'));
    }

    public function suspend(ReasonRequest $request, Borrower $borrower, SuspendAccount $suspend): RedirectResponse
    {
        Gate::authorize(StaffPermission::SuspendAccounts->value);

        try {
            $suspend->handle($borrower, $request->reason());
        } catch (AccountTransitionRefused) {
            return back()->withErrors(['review' => Text::get('admin.account_move_refused')]);
        }

        return back()->with('status', Text::get('admin.account_suspended'));
    }

    public function markLeft(ReasonRequest $request, Borrower $borrower, MarkAsLeft $mark): RedirectResponse
    {
        Gate::authorize(StaffPermission::SuspendAccounts->value);

        try {
            $mark->handle($borrower, CurrentStaff::user($request), $request->reason());
        } catch (AccountTransitionRefused) {
            return back()->withErrors(['review' => Text::get('admin.account_move_refused')]);
        }

        return back()->with('status', Text::get('admin.account_left'));
    }

    public function undoLeft(ReasonRequest $request, Borrower $borrower, UndoLeft $undo): RedirectResponse
    {
        Gate::authorize(StaffPermission::SuspendAccounts->value);

        try {
            $undo->handle($borrower, CurrentStaff::user($request), $request->reason());
        } catch (AccountTransitionRefused) {
            return back()->withErrors(['review' => Text::get('admin.account_move_refused')]);
        }

        return back()->with('status', Text::get('admin.account_left_undone'));
    }

    public function reinstate(Borrower $borrower, ReinstateAccount $reinstate): RedirectResponse
    {
        Gate::authorize(StaffPermission::SuspendAccounts->value);

        try {
            $reinstate->handle($borrower);
        } catch (AccountTransitionRefused) {
            return back()->withErrors(['review' => Text::get('admin.account_move_refused')]);
        }

        return back()->with('status', Text::get('admin.account_reinstated'));
    }
}
