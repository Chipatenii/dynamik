<?php

declare(strict_types=1);

namespace App\Domain\Employers\Enums;

// Only active employers appear at registration.
enum EmployerStatus: string
{
    case Active = 'active';
    case Inactive = 'inactive';
}
