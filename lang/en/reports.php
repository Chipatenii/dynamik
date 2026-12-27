<?php

declare(strict_types=1);

// The staff reports, on screen, in Excel and as PDFs (PHASES.md P2-14). Approved by
// Innocent on 27 December 2026.

return [

    'disbursements_tab' => 'Disbursements',
    'collections_tab' => 'Collections',
    'arrears_tab' => 'Arrears',
    'employers_tab' => 'Employer summary',

    'disbursements_heading' => 'Disbursements report',
    'disbursements_intro' => 'Advances paid out in the period.',
    'collections_heading' => 'Collections report',
    'collections_intro' => 'Money Dynamik received in the period, from borrowers and from employers. Deductions employers still owe for paydays in the period are shown only as a total, as that money has not come in yet.',
    'arrears_heading' => 'Arrears report',
    'arrears_intro' => 'Overdue advances as they are now. The dates are for the first repayment missed. Leave them empty to see every overdue advance.',
    'employers_heading' => 'Employer summary report',
    'employers_intro' => 'Deductions, money paid over and money still owed are for paydays in the period. The overdue amount is as it is now.',

    // The filters in words.
    'period_label' => 'Period',
    'period_between' => ':from to :to',
    'period_from' => 'From :from',
    'period_to' => 'Up to :to',
    'period_all' => 'All dates',
    'employer_label' => 'Employer',
    'employer_all' => 'All employers',
    'dates_order' => 'The last date must be on or after the first date.',
    'employer_unknown' => 'Choose an employer from the list.',

    'column_paid_on' => 'Paid out on',
    'column_received_on' => 'Received on',
    'column_due_on' => 'First missed on',
    'column_name' => 'Name',
    'column_employee_number' => 'Employee number',
    'column_employer' => 'Employer',
    'column_advance' => 'Advance number',
    'column_applied' => 'Amount applied for',
    'column_fee' => 'Application fee',
    'column_paid_out' => 'Paid out',
    'column_source' => 'How it was paid',
    'column_reference' => 'Reference',
    'column_received' => 'Amount received',
    'column_days_late' => 'Days late',
    'column_overdue' => 'Overdue now',
    'column_balance' => 'Outstanding balance',
    'column_repaid' => 'Repaid by borrowers',
    'column_deducted' => 'Deducted from pay',
    'column_paid_over' => 'Paid over by employer',
    'column_still_owed' => 'Still owed by employer',
    'column_overpaid' => 'Overpaid by employer',

    'value_mobile_money' => 'Mobile money',
    'value_bank_transfer' => 'Bank transfer',
    'value_employer' => 'Paid over by employer',

    'summary_heading' => 'Summary',
    'total_count_advances' => 'Number of advances',
    'total_count_payments' => 'Number of payments',
    'total_count_employers' => 'Number of employers',
    'total_applied' => 'Total applied for',
    'total_fee' => 'Total application fees',
    'total_paid_out' => 'Total paid out',
    'total_from_borrowers' => 'Received from borrowers',
    'total_from_employers' => 'Received from employers',
    'total_received' => 'Total received',
    'total_still_owed' => 'Deducted but not yet paid over',
    'total_overdue' => 'Total overdue now',
    'total_balance' => 'Total outstanding balance',
    'total_repaid' => 'Total repaid by borrowers',
    'total_deducted' => 'Total deducted from pay',
    'total_paid_over' => 'Total paid over by employers',
    'total_overpaid' => 'Total overpaid by employers',

];
