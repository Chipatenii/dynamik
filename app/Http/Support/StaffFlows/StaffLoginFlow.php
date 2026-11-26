<?php

declare(strict_types=1);

namespace App\Http\Support\StaffFlows;

use Carbon\CarbonImmutable;

/**
 * A correct staff password, waiting for the 2FA step. During first-time setup it also
 * holds the new secret, so nothing is saved to the account until a code proves the app
 * works. Kept encrypted in the session by FlowState.
 */
final readonly class StaffLoginFlow
{
    public const KEY = 'staff.login';

    // The 2FA step must be finished within this time.
    public const MINUTES = 10;

    public function __construct(
        public int $userId,
        public int $startedAt,
        #[\SensitiveParameter]
        public ?string $newSecret = null,
    ) {}

    public function expired(): bool
    {
        return CarbonImmutable::createFromTimestamp($this->startedAt)->addMinutes(self::MINUTES)->isPast();
    }
}
