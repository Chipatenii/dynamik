<?php

declare(strict_types=1);

namespace App\Domain\Notifications\Gateways;

use App\Domain\Notifications\Contracts\SmsGateway;
use Illuminate\Contracts\Cache\Repository as Cache;

/**
 * Local development only. Instead of sending, it keeps the latest message for a number
 * for 10 minutes so the page can show it. Nothing is logged. AppServiceProvider refuses
 * to start with this driver unless APP_ENV is local.
 */
final class LocalScreenSmsGateway implements SmsGateway
{
    public function __construct(private readonly Cache $cache) {}

    public function send(#[\SensitiveParameter] string $phone, #[\SensitiveParameter] string $message): string
    {
        $this->cache->put($this->key($phone), $message, now()->addMinutes(10));

        return 'local-screen';
    }

    public function latestFor(string $phone): ?string
    {
        $message = $this->cache->get($this->key($phone));

        return is_string($message) ? $message : null;
    }

    private function key(string $phone): string
    {
        return 'local-screen-sms:'.hash('sha256', $phone);
    }
}
