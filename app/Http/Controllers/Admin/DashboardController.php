<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Domain\Identity\Enums\StaffPermission;
use App\Domain\Identity\Models\Borrower;
use App\Domain\Kyc\Enums\KycStatus;
use App\Http\Controllers\Controller;
use App\Http\Support\CurrentStaff;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The staff home page, showing only what the staff member's role allows.
 */
final class DashboardController extends Controller
{
    public function __invoke(Request $request): Response
    {
        Gate::authorize('use-staff-portal');
        $staff = CurrentStaff::user($request);

        return Inertia::render('admin/home', [
            'kycWaiting' => $staff->can(StaffPermission::ViewBorrowers->value)
                ? Borrower::query()->where('kyc_status', KycStatus::Submitted->value)->count()
                : null,
        ]);
    }
}
