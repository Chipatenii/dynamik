<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Domain\Employers\Enums\EmployerStatus;
use App\Domain\Employers\Models\Employer;
use App\Domain\Identity\Enums\AccountStatus;
use App\Domain\Identity\Enums\StaffPermission;
use App\Domain\Identity\Enums\UserType;
use App\Domain\Identity\Models\Borrower;
use App\Domain\Identity\Models\User;
use App\Domain\Kyc\Enums\KycStatus;
use App\Domain\Pricing\Support\PricingPlans;
use App\Http\Controllers\Controller;
use App\Http\Support\AccountCounts;
use App\Http\Support\ActivityView;
use App\Http\Support\CurrentStaff;
use App\Http\Support\PricingView;
use App\Support\LusakaTime;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Activitylog\Models\Activity;

/**
 * The staff home page (PHASES.md P1-08 and P1-09). Each panel is sent only when the staff
 * member's role has the permission for the page it summarises, so a role never sees
 * figures it could not open.
 */
final class DashboardController extends Controller
{
    private const ACTIVITY_SHOWN = 5;

    public function __invoke(Request $request): Response
    {
        Gate::authorize('use-staff-portal');
        $staff = CurrentStaff::user($request);
        $can = fn (StaffPermission $permission): bool => $staff->can($permission->value);

        return Inertia::render('admin/home', [
            'accounts' => $can(StaffPermission::ViewBorrowers) ? $this->accounts() : null,
            'employers' => $can(StaffPermission::ManageEmployers) ? $this->employers() : null,
            'staffWithoutTwoFactor' => $can(StaffPermission::ManageStaff) ? $this->withoutTwoFactor(UserType::Staff)->count() : null,
            'pricing' => $can(StaffPermission::ManagePricing) ? PricingView::version(PricingPlans::inForce(null, LusakaTime::today())) : null,
            'activity' => $can(StaffPermission::ViewActivityLog) ? $this->activity() : null,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function accounts(): array
    {
        return [
            // The same rule as the KYC review queue (SYSTEM_DESIGN.md section 6.1).
            'kycWaiting' => Borrower::query()
                ->where('kyc_status', KycStatus::Submitted->value)
                ->where('account_status', AccountStatus::PendingLender->value)
                ->count(),
            'byStatus' => AccountCounts::byStatus(),
        ];
    }

    /**
     * @return array<string, int>
     */
    private function employers(): array
    {
        $active = Employer::query()->where('status', EmployerStatus::Active->value);

        return [
            'active' => (clone $active)->count(),
            // No one there can confirm new staff, so their sign-ups wait.
            'withoutUsers' => (clone $active)
                ->whereDoesntHave('portalUsers', fn (Builder $query) => $query->whereHas('user', fn (Builder $user) => $user->where('is_active', true)))
                ->count(),
            'usersWithoutTwoFactor' => $this->withoutTwoFactor(UserType::Employer)->count(),
        ];
    }

    /**
     * Active users who have set a password but not their authenticator app yet.
     *
     * @return Builder<User>
     */
    private function withoutTwoFactor(UserType $type): Builder
    {
        return User::query()
            ->where('type', $type->value)
            ->where('is_active', true)
            ->whereNotNull('email_verified_at')
            ->whereNull('two_factor_confirmed_at');
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function activity(): array
    {
        return array_values(Activity::query()
            ->with('causer')
            ->latest('id')
            ->limit(self::ACTIVITY_SHOWN)
            ->get()
            ->map(fn (Activity $activity): array => ActivityView::summary($activity))
            ->all());
    }
}
