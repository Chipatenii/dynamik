<?php

declare(strict_types=1);

namespace App\Domain\Notifications\Models;

use App\Domain\Notifications\Enums\NotificationChannel;
use App\Domain\Notifications\Enums\NotificationStatus;
use Illuminate\Database\Eloquent\Model;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * One row per SMS or email sent (SYSTEM_DESIGN.md section 4, notifications table).
 * It never holds the message text, so no OTP code is stored (CLAUDE.md section 6, rule 13).
 */
final class NotificationLog extends Model
{
    use LogsActivity;

    protected $table = 'notifications';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'channel',
        'template',
        'recipient',
        'status',
        'provider_reference',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'channel' => NotificationChannel::class,
            'status' => NotificationStatus::class,
        ];
    }

    /**
     * SYSTEM_DESIGN.md section 8, Audit. The recipient's number is never recorded
     * (CLAUDE.md section 6, rule 13).
     */
    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['channel', 'template', 'status'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }
}
