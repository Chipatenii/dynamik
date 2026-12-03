<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Domain\Identity\Enums\StaffPermission;
use App\Http\Controllers\Controller;
use App\Http\Support\ActivityView;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Activitylog\Models\Activity;

/**
 * The activity log for admins (PHASES.md P1-09): who changed what, before and after,
 * and from which IP address. The models choose which fields are ever recorded.
 */
final class ActivityController extends Controller
{
    public function index(): Response
    {
        Gate::authorize(StaffPermission::ViewActivityLog->value);

        $activities = Activity::query()->with('causer')->latest('id')->paginate(50);

        return Inertia::render('admin/activity', [
            'activities' => $activities->through(fn (Activity $activity): array => [
                ...ActivityView::summary($activity),
                'old' => $activity->getExtraProperty('old'),
                'new' => $activity->getExtraProperty('attributes'),
                'ipAddress' => $activity->getExtraProperty('ip'),
            ]),
        ]);
    }
}
