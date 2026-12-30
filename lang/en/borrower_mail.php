<?php

declare(strict_types=1);

// Subjects and the button of the emails borrowers get besides an SMS (PHASES.md P2-13). The
// text is the SMS itself, from lang/en/borrower.php. Approved by Innocent on 25 December 2026.

return [

    'offer_subject' => 'Your offer is ready',
    'paid_subject' => 'You have been paid',
    'reminder_subject' => 'Your next repayment',
    // The messages that went by SMS only until 30 December 2026. Approved by Innocent that day.
    'update_subject' => 'Update on your salary advance',
    'account_button' => 'Open your account',

    // Account updates (PHASES.md P1-R5). Approved by Innocent on 29 December 2026.
    'account_pending_lender_subject' => 'Your employer confirmed you',
    'account_active_subject' => 'Your account is active',
    'account_rejected_subject' => 'We could not open your account',
    'account_suspended_subject' => 'Your account is paused',
    'account_left_subject' => 'Your account has changed',
    // Added to the text for an active account when the borrower can apply.
    'account_active_apply' => 'You can log in and apply for a salary advance.',

];
