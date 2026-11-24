<?php

declare(strict_types=1);

namespace App\Domain\Notifications\Models;

use App\Domain\Notifications\Enums\NotificationChannel;
use App\Domain\Notifications\Enums\NotificationStatus;
use Illuminate\Database\Eloquent\Model;

/**
 * One row per SMS or email sent (SYSTEM_DESIGN.md section 4, notifications table).
 * It never holds the message text, so no OTP code is stored (CLAUDE.md section 6, rule 13).
 */
final class NotificationLog extends Model
{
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
}
