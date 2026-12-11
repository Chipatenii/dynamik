<?php

declare(strict_types=1);

namespace App\Domain\Notifications\Enums;

enum NotificationStatus: string
{
    case Sent = 'sent';
    case Failed = 'failed';
    // The provider confirmed delivery (CheckSmsDelivery).
    case Delivered = 'delivered';
}
