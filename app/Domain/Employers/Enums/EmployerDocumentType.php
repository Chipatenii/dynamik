<?php

declare(strict_types=1);

namespace App\Domain\Employers\Enums;

/**
 * The company documents an application needs (SYSTEM_DESIGN.md section 6.6). How many
 * files of each are in config/employers.php.
 */
enum EmployerDocumentType: string
{
    case CertificateOfIncorporation = 'certificate_of_incorporation';
    // A tax clearance or a TPIN certificate.
    case TaxCertificate = 'tax_certificate';
    // The last 3 months.
    case BankStatement = 'bank_statement';
    // With employees' names removed.
    case SamplePayroll = 'sample_payroll';
    // A company profile or a board resolution. Optional.
    case CompanyProfile = 'company_profile';
}
