<?php

declare(strict_types=1);

namespace App\Domain\Identity\Enums;

// When a borrower is sent an SMS code (SYSTEM_DESIGN.md section 8, Access).
enum OtpPurpose: string
{
    case Registration = 'registration';
    case PasswordReset = 'password_reset';
    case NewDevice = 'new_device';
    // Accepting an advance offer (SYSTEM_DESIGN.md section 6.4).
    case OfferAcceptance = 'offer_acceptance';
    // Confirming an employer applicant's mobile number (DYN-CR-002).
    case EmployerRegistration = 'employer_registration';
}
