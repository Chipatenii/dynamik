<?php

declare(strict_types=1);

namespace App\Http\Controllers\Employer;

use App\Domain\Identity\Enums\AccountStatus;
use App\Domain\Identity\Models\Borrower;
use App\Http\Controllers\Controller;
use App\Http\Support\AccountCounts;
use App\Http\Support\EmployeeView;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The employer portal home (PHASES.md P1-X2). The employer scope limits every count and
 * list to the employer's own staff.
 */
final class HomeController extends Controller
{
    // The oldest few waiting employees, to confirm from the home page.
    private const WAITING_SHOWN = 5;

    public function __invoke(): Response
    {
        Gate::authorize('use-employer-portal');

        $counts = AccountCounts::byStatus();

        $waiting = Borrower::query()
            ->with('user:id,name')
            ->where('account_status', AccountStatus::PendingEmployer->value)
            ->orderBy('created_at')
            ->orderBy('id')
            ->limit(self::WAITING_SHOWN)
            ->get();

        return Inertia::render('employer/home', [
            'waiting' => $counts[AccountStatus::PendingEmployer->value],
            'employees' => array_sum($counts),
            'statusCounts' => $counts,
            'waitingList' => $waiting->map(fn (Borrower $borrower): array => EmployeeView::row($borrower))->all(),
        ]);
    }
}
