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
];
