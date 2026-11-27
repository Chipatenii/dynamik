<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Domain\Identity\Enums\StaffPermission;
use App\Domain\Identity\Models\User;
use App\Http\Controllers\Controller;
use App\Support\LusakaTime;
use Carbon\CarbonImmutable;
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
                'id' => $activity->id,
                'when' => $activity->created_at === null ? null : LusakaTime::formatDateTimeForTable(CarbonImmutable::instance($activity->created_at)),
                'who' => $activity->causer instanceof User ? $activity->causer->name : null,
                'event' => $activity->event ?? $activity->description,
                'subject' => $activity->subject_type === null ? null : class_basename($activity->subject_type).' '.(string) $activity->subject_id,
                'old' => $activity->getExtraProperty('old'),
                'new' => $activity->getExtraProperty('attributes'),
                'ipAddress' => $activity->getExtraProperty('ip'),
            ]),
        ]);
    }
}
