<?php

declare(strict_types=1);

namespace App\Domain\Identity\Enums;

// When someone is sent a code (SYSTEM_DESIGN.md section 8, Access).
enum OtpPurpose: string
{
    case Registration = 'registration';
    // Confirming a borrower's email address, at sign-up or on an older account (PHASES.md P1-R5).
    case EmailConfirmation = 'email_confirmation';
    // Confirming a borrower's mobile number after the account exists (PHASES.md P1-R5).
    case PhoneConfirmation = 'phone_confirmation';
    case PasswordReset = 'password_reset';
    case NewDevice = 'new_device';
    // Accepting an advance offer (SYSTEM_DESIGN.md section 6.4).
    case OfferAcceptance = 'offer_acceptance';
    // Confirming an employer applicant's mobile number or email address (DYN-CR-002).
    case EmployerRegistration = 'employer_registration';
}
