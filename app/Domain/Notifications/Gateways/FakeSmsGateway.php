<?php

declare(strict_types=1);

namespace App\Domain\Notifications\Gateways;

use App\Domain\Notifications\Contracts\SmsGateway;
use RuntimeException;

/**
 * Tests only. Keeps sent messages in memory. AppServiceProvider refuses to start with
 * this driver unless APP_ENV is testing.
 */
final class FakeSmsGateway implements SmsGateway
{
    /**
     * @var list<array{phone: string, message: string}>
     */
    public array $sent = [];

    public bool $failNext = false;

    public function send(#[\SensitiveParameter] string $phone, #[\SensitiveParameter] string $message): string
    {
        if ($this->failNext) {
            $this->failNext = false;

            throw new RuntimeException('The fake SMS provider is down.');
        }

        $this->sent[] = ['phone' => $phone, 'message' => $message];

        return 'fake-'.count($this->sent);
    }

    public function lastMessageTo(string $phone): ?string
    {
        foreach (array_reverse($this->sent) as $sms) {
            if ($sms['phone'] === $phone) {
                return $sms['message'];
            }
        }

        return null;
    }
}
