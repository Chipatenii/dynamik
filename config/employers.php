<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Company documents for an employer application
    |--------------------------------------------------------------------------
    |
    | SYSTEM_DESIGN.md section 6.6. The file counts were suggested and agreed on 12 December
    | 2026: one file for each certificate and the sample payroll, one to three for the last
    | 3 months' bank statements, and up to two optional files for a company profile or board
    | resolution. Uploads use the borrower KYC limits in config/kyc.php.
    |
    */

    'documents' => [
        'certificate_of_incorporation' => ['min' => 1, 'max' => 1],
        'tax_certificate' => ['min' => 1, 'max' => 1],
        'bank_statement' => ['min' => 1, 'max' => 3],
        'sample_payroll' => ['min' => 1, 'max' => 1],
        'company_profile' => ['min' => 0, 'max' => 2],
    ],

    'directory' => 'employer-documents',

];
