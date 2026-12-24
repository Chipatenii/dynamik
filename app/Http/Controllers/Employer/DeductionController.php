<?php

declare(strict_types=1);

namespace App\Http\Controllers\Employer;

use App\Domain\Applications\Enums\AdvanceStatus;
use App\Domain\Applications\Models\Advance;
use App\Domain\Collections\Exceptions\RepaymentRefused;
use App\Domain\Collections\Models\DeductionSchedule;
use App\Domain\Collections\Models\DeductionScheduleLine;
use App\Domain\Collections\Models\Instalment;
use App\Domain\EmployerPayments\Actions\ConfirmDeduction;
use App\Domain\EmployerPayments\Actions\ConfirmRemainingDeductions;
use App\Domain\EmployerPayments\Support\EmployerBalance;
use App\Domain\Employers\Enums\EmployerStatus;
use App\Domain\Employers\Enums\RepaymentMethod;
use App\Domain\Employers\Models\Employer;
use App\Domain\Employers\Support\CurrentEmployer;
use App\Domain\Identity\Models\User;
use App\Http\Controllers\Controller;
use App\Http\Requests\Employer\DeductionMissedRequest;
use App\Http\Support\DeductionView;
use App\Http\Support\EmployerPaymentView;
use App\Support\LusakaTime;
use App\Support\Text;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use LogicException;

/**
 * The employer's advance schedules (PHASES.md P1-X2 and P1-C5): each payday's deduction
 * list once its cut-off has passed, and the deductions coming up after that. From payday they
 * say who was deducted (P2-E1). Only their own staff, through the employer scope and the
 * employer checks below.
 */
final class DeductionController extends Controller
{
    public function index(): Response
    {
        Gate::authorize('use-employer-portal');
        $employerId = CurrentEmployer::id() ?? abort(403);

        $schedules = DeductionSchedule::query()
            ->with('employer:id,name,remittance_due_days')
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
            ...EmployerPaymentView::balance(EmployerBalance::owed($employerId)),
            'onHold' => Employer::query()->whereKey($employerId)->where('status', EmployerStatus::OnHold->value)->exists(),
            'maxFileMegabytes' => intdiv(Config::integer('kyc.max_file_kilobytes'), 1024),
            'schedules' => $schedules->map(fn (DeductionSchedule $schedule): array => [...DeductionView::schedule($schedule), 'payment' => EmployerPaymentView::forEmployer($schedule)])->all(),
            'upcoming' => $upcoming->map(fn (Instalment $instalment): array => DeductionView::upcoming($instalment))->all(),
        ]);
    }

    public function confirm(Request $request, DeductionScheduleLine $line, ConfirmDeduction $confirm): RedirectResponse
    {
        return $this->answer($request, $line, $confirm, true, null);
    }

    public function missed(DeductionMissedRequest $request, DeductionScheduleLine $line, ConfirmDeduction $confirm): RedirectResponse
    {
        return $this->answer($request, $line, $confirm, false, $request->reason());
    }

    public function confirmRemaining(Request $request, DeductionSchedule $schedule, ConfirmRemainingDeductions $confirm): RedirectResponse
    {
        Gate::authorize('use-employer-portal');
        abort_unless($schedule->employer_id === CurrentEmployer::id(), 404);
        $refused = $confirm->handle($schedule, $this->employerUser($request));

        return $refused === 0
            ? back()->with('status', Text::get('employer.deductions_confirmed'))
            : back()->withErrors(['deduction' => Text::choice('employer.deductions_some_refused', $refused, ['count' => $refused])]);
    }

    private function answer(Request $request, DeductionScheduleLine $line, ConfirmDeduction $confirm, bool $deducted, ?string $reason): RedirectResponse
    {
        Gate::authorize('use-employer-portal');
        // The scope hides another employer's list, so its lines are simply not found.
        $schedule = DeductionSchedule::query()->where('employer_id', CurrentEmployer::id())->findOrFail($line->deduction_schedule_id);
        $line->setRelation('schedule', $schedule);

        try {
            $confirm->handle($line, $this->employerUser($request), $deducted, $reason);
        } catch (RepaymentRefused $exception) {
            return back()->withErrors(['deduction' => Text::get("employer.{$exception->reason}")]);
        }

        return back()->with('status', Text::get($deducted ? 'employer.deduction_confirmed' : 'employer.deduction_missed'));
    }

    private function employerUser(Request $request): User
    {
        $user = $request->user('employer');

        return $user instanceof User ? $user : throw new LogicException('The auth:employer middleware should have stopped this request.');
    }
}
