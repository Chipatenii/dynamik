<?php

declare(strict_types=1);

namespace App\Domain\Identity\Enums;

// When a borrower is sent an SMS code (SYSTEM_DESIGN.md section 8, Access).
enum OtpPurpose: string
{
    case Registration = 'registration';
    case PasswordReset = 'password_reset';
    case NewDevice = 'new_device';
}
