<?php

declare(strict_types=1);

// The PDFs borrowers download. Approved by Innocent on 25 December 2026. The closure letter also
// needs the client's approval: production gives none until advances.closure_letter_approved is true.
// Any change to its wording after that needs the client's approval again.

return [

    'name_label' => 'Name',
    'employer_label' => 'Employer',
    'advance_label' => 'Advance number',
    // CONTENT.md section 11.
    'applied_label' => 'Amount you applied for',
    'balance_label' => 'Outstanding balance',

    // The statement (PHASES.md P2-12).
    'statement_heading' => 'Your advance statement',
    'date_column' => 'Date',
    'details_column' => 'Details',
    'added_column' => 'Added',
    'taken_column' => 'Taken off',
    'balance_column' => 'Balance',
    'line_principal_disbursed' => 'Paid to you',
    'line_application_fee_charged' => 'Application fee',
    'line_service_fee_charged' => 'Service fee',
    'line_interest_charged' => 'Interest',
    'line_penalty_charged' => 'Late penalty',
    'line_repayment_received' => 'Repayment',
    'line_repayment_received_mobile_money' => 'Repayment by mobile money',
    'line_repayment_received_bank_transfer' => 'Repayment by bank transfer',
    'line_repayment_received_employer_deduction' => 'Repayment deducted from your pay',
    'line_settlement_adjustment' => 'Charges taken off for early repayment',
    'line_waiver' => 'Amount waived',
    'statement_charges_note' => 'The service fee and interest are added for the full term. If you repay early, the charges for the days left are taken off.',
    'statement_help_note' => 'If anything looks wrong, call us on +260 962 663 638.',

    // The closure letter (PHASES.md P2-16). DRAFT until the client approves it.
    'closure_heading' => 'Your advance is fully repaid',
    'closure_draft_note' => 'Draft for review. Not a valid letter.',
    'closure_greeting' => 'Dear :name',
    'closure_text' => 'We confirm that you have repaid the advance below in full. You owe nothing more on it.',
    'paid_out_label' => 'Date we paid you',
    'repaid_label' => 'Date fully repaid',
    'closure_scope' => 'This letter is for this advance only. It does not cover any other advance you have with us.',
    'closure_ending' => 'Yours sincerely',
    // CONTENT.md, leadership.
    'closure_signatory_name' => 'Ian Chitalu',
    'closure_signatory_title' => 'Chief Executive and Financial Officer',

];
