<?php

declare(strict_types=1);

namespace App\Domain\Notifications\Gateways;

use App\Domain\Notifications\Contracts\SmsGateway;
use RuntimeException;

/**
 * The default until a Zambian SMS provider is chosen and approved. It refuses to send,
 * so nothing goes out by accident.
 */
final class UnconfiguredSmsGateway implements SmsGateway
{
    public function send(#[\SensitiveParameter] string $phone, #[\SensitiveParameter] string $message): ?string
    {
        throw new RuntimeException('No SMS provider is configured. Set SMS_DRIVER once one is approved.');
    }
}
