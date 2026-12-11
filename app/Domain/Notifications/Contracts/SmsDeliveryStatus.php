<?php

declare(strict_types=1);

namespace App\Domain\Notifications\Contracts;

/**
 * A gateway that can say what became of a sent message, by the reference it returned
 * (SYSTEM_DESIGN.md section 7, CheckSmsDelivery). Kept apart from SmsGateway, as not every
 * provider can.
 */
interface SmsDeliveryStatus
{
    /**
     * The provider's own status word for the message, such as Delivered.
     */
    public function status(string $reference): string;
}
