<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Domain\Collections\Models\DeductionSchedule;
use App\Domain\Identity\Enums\StaffPermission;
use App\Http\Controllers\Controller;
use App\Http\Support\DeductionView;
use App\Support\LusakaTime;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Each payroll employer's monthly deduction lists (PHASES.md P1-C5). Sending them to the
 * employer is P2-11; employer users already see their own in the employer portal.
 */
final class DeductionScheduleController extends Controller
{
    public function index(): Response
    {
        Gate::authorize(StaffPermission::ViewAdvances->value);

        $schedules = DeductionSchedule::query()
            ->with('employer:id,name')
            ->withCount('lines')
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
            ]),
        ]);
    }

    public function show(DeductionSchedule $schedule): Response
    {
        Gate::authorize(StaffPermission::ViewAdvances->value);

        $schedule->load('employer:id,name');

        return Inertia::render('admin/deductions/show', [
            'schedule' => DeductionView::schedule($schedule),
        ]);
    }
}
