<?php

declare(strict_types=1);

namespace App\Domain\Notifications\Contracts;

/**
 * The one way the app sends SMS (SYSTEM_DESIGN.md section 1). A provider adapter
 * sits behind it, so changing provider never touches loan or login code. The SMS
 * provider receives only a phone number and the message text (SYSTEM_DESIGN.md section 8).
 */
interface SmsGateway
{
    /**
     * Sends one SMS and returns the provider's reference, if it gives one.
     */
    public function send(#[\SensitiveParameter] string $phone, #[\SensitiveParameter] string $message): ?string;
}
