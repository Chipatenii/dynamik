<?php

declare(strict_types=1);

namespace App\Domain\Notifications\Models;

use App\Domain\Notifications\Enums\NotificationChannel;
use App\Domain\Notifications\Enums\NotificationStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * One row per SMS or email sent (SYSTEM_DESIGN.md section 4, notifications table).
 * It never holds the message text, so no OTP code is stored (CLAUDE.md section 6, rule 13).
 *
 * @property int $id
 * @property NotificationChannel $channel
 * @property string $template
 * @property string $recipient
 * @property NotificationStatus $status
 * @property string|null $provider_reference
 * @property string|null $provider_status
 * @property CarbonImmutable|null $status_checked_at
 * @property CarbonImmutable|null $created_at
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
            'status_checked_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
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
