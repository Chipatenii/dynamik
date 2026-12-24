<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Domain\EmployerPayments\Actions\LiftEmployerHold;
use App\Domain\EmployerPayments\Exceptions\RemittanceRefused;
use App\Domain\EmployerPayments\Support\EmployerBalance;
use App\Domain\Employers\Enums\EmployerStatus;
use App\Domain\Employers\Models\Employer;
use App\Domain\Identity\Enums\StaffPermission;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ReasonRequest;
use App\Http\Support\CurrentStaff;
use App\Http\Support\EmployerPaymentView;
use App\Support\Text;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Employers on hold for an unpaid balance (PHASES.md P2-E5). Only the approve employers
 * permission, given to the CEO and the COO, lifts a hold.
 */
final class EmployerHoldController extends Controller
{
    public function index(): Response
    {
        abort_unless(Gate::any([StaffPermission::ApproveEmployers->value, StaffPermission::ManageEmployers->value, StaffPermission::RecordRepayments->value]), 403);

        $employers = Employer::query()
            ->select('id', 'name', 'hold_reason')
            ->where('status', EmployerStatus::OnHold->value)
            ->orderBy('name')
            ->orderBy('id')
            ->paginate(25);

        return Inertia::render('admin/employer-holds', [
            'employers' => $employers->through(static fn (Employer $employer): array => [
                'id' => $employer->id,
                'name' => $employer->name,
                'reason' => $employer->hold_reason,
                'owed' => EmployerPaymentView::balance(EmployerBalance::owed($employer->id))['owed'],
            ]),
            'canLift' => Gate::allows(StaffPermission::ApproveEmployers->value),
        ]);
    }

    public function lift(ReasonRequest $request, Employer $employer, LiftEmployerHold $lift): RedirectResponse
    {
        Gate::authorize(StaffPermission::ApproveEmployers->value);

        try {
            $lift->handle($employer, CurrentStaff::user($request), $request->reason());
        } catch (RemittanceRefused $exception) {
            return back()->withErrors(['hold' => Text::get("admin.{$exception->reason}")]);
        }

        return back()->with('status', Text::get('admin.hold_lifted'));
    }
}
