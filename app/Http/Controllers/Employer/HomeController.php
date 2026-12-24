<?php

declare(strict_types=1);

namespace App\Http\Controllers\Employer;

use App\Domain\Applications\Enums\AdvanceStatus;
use App\Domain\Applications\Models\Advance;
use App\Domain\Collections\Models\DeductionSchedule;
use App\Domain\Collections\Models\DeductionScheduleLine;
use App\Domain\Employers\Enums\EmployerStatus;
use App\Domain\Employers\Models\Employer;
use App\Domain\Employers\Models\EmployerApplication;
use App\Domain\Employers\Models\EmployerUser;
use App\Domain\Employers\Support\CurrentEmployer;
use App\Domain\Identity\Enums\AccountStatus;
use App\Domain\Identity\Models\Borrower;
use App\Http\Controllers\Controller;
use App\Http\Support\AccountCounts;
use App\Http\Support\EmployeeView;
use App\Support\LusakaTime;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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

    public function __invoke(Request $request): Response|RedirectResponse
    {
        // An applicant has no employer yet, only their application (DYN-CR-002).
        $userId = $request->user('employer')?->getAuthIdentifier();

        if (! EmployerUser::query()->where('user_id', $userId)->exists()
            && EmployerApplication::query()->where('user_id', $userId)->exists()) {
            return redirect()->route('employer.application.show');
        }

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
            'requestsWaiting' => Advance::query()->where('status', AdvanceStatus::EmployerReview->value)->count(),
            'deductionsWaiting' => DeductionScheduleLine::query()
                ->whereIn('deduction_schedule_id', DeductionSchedule::query()->select('id')->where('payday', '<=', LusakaTime::today()->toDateString()))
                ->whereDoesntHave('confirmation')
                ->count(),
            'onHold' => Employer::query()->whereKey(CurrentEmployer::id())->where('status', EmployerStatus::OnHold->value)->exists(),
            'employees' => array_sum($counts),
            'statusCounts' => $counts,
            'waitingList' => $waiting->map(fn (Borrower $borrower): array => EmployeeView::row($borrower))->all(),
        ]);
    }
}
