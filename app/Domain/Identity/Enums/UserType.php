<?php

declare(strict_types=1);

namespace App\Domain\Identity\Enums;

// The three kinds of login (SYSTEM_DESIGN.md section 4, users table).
enum UserType: string
{
    case Borrower = 'borrower';
    case Staff = 'staff';
    case Employer = 'employer';
}
