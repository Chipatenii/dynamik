<?php

declare(strict_types=1);

return [
    // Confirmed by the client (CLAUDE.md section 7, offer expiry). Read by MakeOffer.
    'offer_expiry_hours' => 24,

    // Files uploaded with an application, on the private disk (SYSTEM_DESIGN.md section 8).
    'documents_directory' => 'advance-documents',

    // How many files each document takes, when it is ticked for the employer (client,
    // 21 December 2026, SYSTEM_DESIGN.md section 6.8): payslips for the last 2 months, one
    // file a month, bank statements for the last 2 months, and one letter or form.
    'documents' => [
        'payslip' => ['min' => 2, 'max' => 2],
        'bank_statement' => ['min' => 1, 'max' => 2],
        'pre_approval_form' => ['min' => 1, 'max' => 1],
    ],

    // Files never submitted with an application are deleted after this many hours (Innocent,
    // 29 December 2026). The application page says so. Read by DeleteUnsentDocuments.
    'unsent_documents_hours' => 24,

    // May the final repayment fall on the contract end date itself? No, it falls before it
    // (client, 24 December 2026). Read by ContractEnd.
    'final_repayment_may_fall_on_contract_end' => false,

    // Late penalties start the day after this many days (SYSTEM_DESIGN.md section 5.8).
    'penalty_grace_days' => 3,

    // Staff are alerted after this many interest-only payments in a row (SYSTEM_DESIGN.md section 5.9).
    'interest_only_alert_after' => 3,

    // Employers are warned this many days before an unpaid balance puts them on hold
    // (SYSTEM_DESIGN.md section 6.7). The other days are on each employer.
    'hold_warning_days' => 3,

    // Proofs of payment from employers, on the private disk (PHASES.md P2-E3).
    'remittance_directory' => 'employer-payments',

    // Days before each repayment date that borrowers are reminded, longest first, 0
    // being the day itself (CLAUDE.md section 7). Read by SendRepaymentReminders and the dashboard.
    'reminder_days_before' => [7, 3, 1, 0],

    // Accounts are alerted about a payout still not recorded after this many hours
    // (SYSTEM_DESIGN.md section 7).
    'disbursement_sla_hours' => 24,

    // The loan closure letter in lang/en/documents.php (PHASES.md P2-16). While approved is
    // false, or the signature is not on the private disk, production gives no letters.
    'closure_letter_approved' => false,
    'signature_path' => 'company/ceo-signature.png',

    // The employer undertaking in lang/en/undertaking.php (PHASES.md P2-X1). A new wording
    // gets a new version. While approved is false, production refuses employer approvals.
    'undertaking_version' => 'draft-2026-12-24',
    'undertaking_approved' => false,
];
