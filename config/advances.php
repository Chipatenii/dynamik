<?php

declare(strict_types=1);

return [
    // Confirmed by the client (CLAUDE.md section 7, offer expiry). Read by MakeOffer.
    'offer_expiry_hours' => 24,

    // Payslips and pre-approval forms, on the private disk (SYSTEM_DESIGN.md section 8).
    'documents_directory' => 'advance-documents',

    // Open rule (CLAUDE.md section 8, SYSTEM_DESIGN.md section 10): may the final repayment
    // fall on the contract end date itself? false = strictly before, the reading Innocent
    // chose on 11 December 2026 until the client answers. Read by RunAdvanceRules.
    'final_repayment_may_fall_on_contract_end' => false,

    // Late penalties start the day after this many days (SYSTEM_DESIGN.md section 5.8).
    'penalty_grace_days' => 3,

    // Days after payday for the employer to pay Dynamik (client, 10 and 11 December 2026).
    // Becomes employers.remittance_due_days with DYN-CR-003 (SYSTEM_DESIGN.md section 4).
    'remittance_due_days' => 3,

    // The employer undertaking in lang/en/undertaking.php (PHASES.md P2-X1). A new wording
    // gets a new version. While approved is false, production refuses employer approvals.
    'undertaking_version' => 'draft-2026-12-24',
    'undertaking_approved' => false,
];
