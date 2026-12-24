<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Domain\Collections\Exceptions\RepaymentRefused;
use App\Domain\Collections\Models\DeductionSchedule;
use App\Domain\Collections\Models\DeductionScheduleLine;
use App\Domain\EmployerPayments\Actions\CorrectDeduction;
use App\Domain\EmployerPayments\Models\EmployerBalanceEntry;
use App\Domain\EmployerPayments\Support\EmployerBalance;
use App\Domain\Identity\Enums\StaffPermission;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ReasonRequest;
use App\Http\Support\CurrentStaff;
use App\Http\Support\DeductionView;
use App\Http\Support\EmployerPaymentView;
use App\Support\LusakaTime;
use App\Support\Text;
use Brick\Money\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Each payroll employer's monthly deduction lists (PHASES.md P1-C5), what the employer
 * answered and what they owe. Accounts correct a wrong answer (P2-E1 and P2-E2).
 */
final class DeductionScheduleController extends Controller
{
    public function index(): Response
    {
        Gate::authorize(StaffPermission::ViewAdvances->value);

        $schedules = DeductionSchedule::query()
            ->with('employer:id,name')
            ->withCount('lines')
            // Summed as text by PostgreSQL. Fixed SQL with no input, so no bindings are needed.
            ->addSelect(['owed_total' => EmployerBalanceEntry::query()->selectRaw('COALESCE(SUM(amount_ngwee), 0)::text')
                ->whereColumn('employer_id', 'deduction_schedules.employer_id')->whereColumn('payday', 'deduction_schedules.payday')])
            ->orderByDesc('payday')
            ->orderBy('employer_id')
            ->paginate(25);

        return Inertia::render('admin/deductions/index', [
            'schedules' => $schedules->through(fn (DeductionSchedule $schedule): array => [
                'id' => $schedule->id,
                'employer' => $schedule->employer->name,
                'payday' => LusakaTime::formatForTable($schedule->payday),
                'lines' => $schedule->lines_count,
                'total' => DeductionView::money($schedule->total_ngwee),
                'owed' => EmployerPaymentView::balance(Money::ofMinor($schedule->getAttribute('owed_total'), 'ZMW'))['owed'],
            ]),
        ]);
    }

    public function show(DeductionSchedule $schedule): Response
    {
        Gate::authorize(StaffPermission::ViewAdvances->value);

        $schedule->load('employer:id,name');
        $accounts = Gate::allows(StaffPermission::RecordRepayments->value);

        return Inertia::render('admin/deductions/show', [
            'schedule' => DeductionView::schedule($schedule),
            ...EmployerPaymentView::balance(EmployerBalance::owed($schedule->employer_id)),
            'canCorrect' => $accounts,
            'payment' => EmployerPaymentView::forStaff($schedule, $accounts),
        ]);
    }

    public function correct(ReasonRequest $request, DeductionScheduleLine $line, string $answer, CorrectDeduction $correct): RedirectResponse
    {
        Gate::authorize(StaffPermission::RecordRepayments->value);
        abort_unless(in_array($answer, ['deducted', 'missed'], true), 404);

        try {
            $correct->handle($line, CurrentStaff::user($request), $answer === 'deducted', $request->reason());
        } catch (RepaymentRefused $exception) {
            return back()->withErrors(['deduction' => Text::get("admin.{$exception->reason}")]);
        }

        return back()->with('status', Text::get('admin.deduction_corrected'));
    }
}
