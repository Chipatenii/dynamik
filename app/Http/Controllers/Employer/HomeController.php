<?php

declare(strict_types=1);

namespace App\Http\Controllers\Employer;

use App\Domain\Identity\Enums\AccountStatus;
use App\Domain\Identity\Models\Borrower;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The employer portal home (PHASES.md P1-X2). The employer scope limits every count to
 * the employer's own staff.
 */
final class HomeController extends Controller
{
    public function __invoke(): Response
    {
        Gate::authorize('use-employer-portal');

        return Inertia::render('employer/home', [
            'waiting' => Borrower::query()->where('account_status', AccountStatus::PendingEmployer->value)->count(),
            'employees' => Borrower::query()->count(),
        ]);
    }
}
