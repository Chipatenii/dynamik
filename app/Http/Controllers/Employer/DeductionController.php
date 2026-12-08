<?php

declare(strict_types=1);

namespace App\Http\Controllers\Employer;

use App\Domain\Applications\Enums\AdvanceStatus;
use App\Domain\Applications\Models\Advance;
use App\Domain\Collections\Models\DeductionSchedule;
use App\Domain\Collections\Models\Instalment;
use App\Domain\Employers\Enums\RepaymentMethod;
use App\Domain\Employers\Support\CurrentEmployer;
use App\Http\Controllers\Controller;
use App\Http\Support\DeductionView;
use App\Support\LusakaTime;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The employer's advance schedules (PHASES.md P1-X2 and P1-C5): each payday's deduction
 * list once its cut-off has passed, and the deductions coming up after that. Only their own
 * staff, through the employer scope and the employer check below.
 */
final class DeductionController extends Controller
{
    public function index(): Response
    {
        Gate::authorize('use-employer-portal');
        $employerId = CurrentEmployer::id() ?? abort(403);

        $schedules = DeductionSchedule::query()
            ->with('employer:id,name')
            ->where('employer_id', $employerId)
            ->orderByDesc('payday')
            ->limit(6)
            ->get();

        $upcoming = Instalment::query()
            ->with(['advance.borrower.user:id,name'])
            ->whereDoesntHave('deductionLine')
            ->where('due_date', '>=', LusakaTime::today()->toDateString())
            ->whereIn('advance_id', Advance::query()
                ->select('id')
                ->where('employer_id', $employerId)
                ->where('repayment_method', RepaymentMethod::PayrollDeduction->value)
                ->whereIn('status', [AdvanceStatus::Active->value, AdvanceStatus::Overdue->value]))
            ->orderBy('due_date')
            ->orderBy('id')
            ->limit(200)
            ->get();

        return Inertia::render('employer/deductions', [
            'schedules' => $schedules->map(fn (DeductionSchedule $schedule): array => DeductionView::schedule($schedule))->all(),
            'upcoming' => $upcoming->map(fn (Instalment $instalment): array => DeductionView::upcoming($instalment))->all(),
        ]);
    }
}
