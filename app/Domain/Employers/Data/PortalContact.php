<?php

declare(strict_types=1);

namespace App\Domain\Employers\Data;

/**
 * The second contact of a self-registered employer, who gets a portal login when the
 * employer is set up (PHASES.md P1-D5). Staff may correct the details from the application.
 */
final readonly class PortalContact
{
    public function __construct(
        public string $name,
        // Lower case.
        public string $email,
        // E.164, or null when not given.
        public ?string $phone,
    ) {}
}
