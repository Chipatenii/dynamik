<?php

declare(strict_types=1);

namespace App\Http\Support;

use App\Domain\Identity\Models\User;
use App\Support\LusakaTime;
use Carbon\CarbonImmutable;
use Spatie\Activitylog\Models\Activity;

/**
 * One activity log entry for staff (SYSTEM_DESIGN.md section 8, Audit): when, who, what
 * and which record. The activity page adds the values before and after.
 */
final class ActivityView
{
    /**
     * @return array<string, mixed>
     */
    public static function summary(Activity $activity): array
    {
        return [
            'id' => $activity->id,
            'when' => $activity->created_at === null ? null : LusakaTime::formatDateTimeForTable(CarbonImmutable::instance($activity->created_at)),
            'who' => $activity->causer instanceof User ? $activity->causer->name : null,
            'event' => $activity->event ?? $activity->description,
            'subject' => $activity->subject_type === null ? null : class_basename($activity->subject_type).' '.(string) $activity->subject_id,
        ];
    }
}
