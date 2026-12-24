<?php

declare(strict_types=1);

namespace App\Http\Controllers\Employer;

use App\Domain\Identity\Actions\ConfirmEmployee;
use App\Domain\Identity\Actions\MarkAsLeft;
use App\Domain\Identity\Actions\RejectEmployee;
use App\Domain\Identity\Enums\AccountStatus;
use App\Domain\Identity\Exceptions\AccountTransitionRefused;
use App\Domain\Identity\Models\Borrower;
use App\Domain\Identity\Models\User;
use App\Http\Controllers\Controller;
use App\Http\Requests\Employer\RejectEmployeeRequest;
use App\Http\Support\EmployeeView;
use App\Support\Text;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use LogicException;

/**
 * The employer's staff who registered with Dynamik, and confirming new employees
 * (PHASES.md P1-X2 and P1-C1). The employer scope returns only this employer's staff, so
 * another employer's employee is simply not found. Only what the employer needs to
 * recognise someone is shown: name, employee number and dates. Never an NRC or document.
 */
final class EmployeeController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('use-employer-portal');

        $waitingOnly = $request->string('show')->toString() !== 'all';

        $employees = Borrower::query()
            ->with('user:id,name')
            ->when($waitingOnly, fn ($query) => $query->where('account_status', AccountStatus::PendingEmployer->value))
            ->orderBy('created_at')
            ->paginate(25)
            ->withQueryString();

        return Inertia::render('employer/employees', [
            'show' => $waitingOnly ? 'waiting' : 'all',
            'employees' => $employees->through(fn (Borrower $borrower): array => EmployeeView::row($borrower)),
        ]);
    }

    public function confirm(Request $request, Borrower $borrower, ConfirmEmployee $confirm): RedirectResponse
    {
        Gate::authorize('use-employer-portal');

        try {
            $confirm->handle($borrower, $this->employerUser($request));
        } catch (AccountTransitionRefused) {
            return back()->withErrors(['employee' => Text::get('employer.not_waiting')]);
        }

        return back()->with('status', Text::get('employer.employee_confirmed'));
    }

    public function reject(RejectEmployeeRequest $request, Borrower $borrower, RejectEmployee $reject): RedirectResponse
    {
        Gate::authorize('use-employer-portal');

        try {
            $reject->handle($borrower, $request->reason());
        } catch (AccountTransitionRefused) {
            return back()->withErrors(['employee' => Text::get('employer.not_waiting')]);
        }

        return back()->with('status', Text::get('employer.employee_rejected'));
    }

    public function markLeft(RejectEmployeeRequest $request, Borrower $borrower, MarkAsLeft $mark): RedirectResponse
    {
        Gate::authorize('use-employer-portal');

        try {
            $mark->handle($borrower, $this->employerUser($request), $request->reason());
        } catch (AccountTransitionRefused) {
            return back()->withErrors(['employee' => Text::get('employer.not_active')]);
        }

        return back()->with('status', Text::get('employer.employee_left'));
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
