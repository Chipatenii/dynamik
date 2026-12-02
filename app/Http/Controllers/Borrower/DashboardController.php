<?php

declare(strict_types=1);

namespace App\Http\Controllers\Borrower;

use App\Domain\Identity\Models\User;
use App\Domain\Identity\Support\ZambianMobile;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use LogicException;

/**
 * Where a borrower lands after logging in, with their account and KYC status (PHASES.md P1-07).
 */
final class DashboardController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $user = $request->user('borrower');

        if (! $user instanceof User) {
            throw new LogicException('The auth:borrower middleware should have stopped this request.');
        }

        $borrower = $user->borrower()->firstOrFail();
        Gate::authorize('view', $borrower);

        // Only what the borrower needs to recognise their account. The NRC is never sent.
        return Inertia::render('borrower/dashboard', [
            'account' => [
                'name' => $user->name,
                'phone' => $user->phone === null ? null : ZambianMobile::format($user->phone),
                'employer' => $borrower->employer?->name,
                'employeeNumber' => $borrower->employee_number,
                // SYSTEM_DESIGN.md section 6.1. The reason is shown when an account is not approved or paused.
                'status' => $borrower->account_status->value,
                'reason' => $borrower->account_status_reason,
            ],
            'kycStatus' => $borrower->kyc_status->value,
        ]);
    }
}
