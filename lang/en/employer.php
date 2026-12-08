<?php

declare(strict_types=1);

// Messages for the employer portal and its emails (PHASES.md P1-X2 and P1-C1). Not in
// CONTENT.md, so they await Innocent's approval. They follow BRAND_UI.md section 4.

return [

    'email_required' => 'Enter your email address.',
    'email_format' => 'Enter an email address in the format name@example.com.',
    'password_required' => 'Enter your password.',
    'login_failed' => 'The email address or password is not right. Check them and try again.',
    'login_locked' => 'Too many failed logins. Try again in :minutes minute.|Too many failed logins. Try again in :minutes minutes.',
    'flow_expired' => 'Your login took too long. Log in again.',
    'code_required' => 'Enter the code from your authenticator app.',
    'code_wrong' => 'This code is not right. Check your authenticator app and try again.',
    'two_factor_required' => 'Log in again to set up your authenticator app.',
    'account_disabled' => 'Your account is disabled. Contact Dynamik on +260 962 663 638.',

    'reset_link_sent' => 'If this email address belongs to an employer account, we sent a link to set a new password.',
    'link_invalid' => 'This link has expired or was already used. Ask for a new one.',
    'password_changed' => 'Your password has been saved. Log in with your new password.',

    'employee_confirmed' => 'You confirmed this employee. Dynamik will now check their documents.',
    'employee_rejected' => 'You told us this person is not your employee.',
    'reason_required' => 'Enter the reason Dynamik and the borrower will see.',
    'reason_too_long' => 'Use at most 500 characters for the reason.',
    'not_waiting' => 'This employee is not waiting for your confirmation any more.',

    'mail_greeting' => 'Hello :name,',
    'mail_invite_subject' => 'Set up your Dynamik employer account',
    'mail_invite_text' => 'Dynamik created an employer portal account for you. Choose your password using the button below. The link works once and expires in :minutes minutes.',
    'mail_invite_button' => 'Set your password',
    'mail_reset_subject' => 'Reset your Dynamik employer password',
    'mail_reset_text' => 'We received a request to reset your password. Choose a new password using the button below. The link works once and expires in :minutes minutes.',
    'mail_reset_button' => 'Reset your password',
    'mail_ignore' => 'If you did not expect this email, you can ignore it. Your account stays as it is.',
    'mail_locked_subject' => 'Logins to your Dynamik employer account are paused',
    'mail_locked_text' => 'There were :attempts failed attempts to log in to your Dynamik employer account, so logins are paused for :minutes minutes. If this was not you, contact Dynamik on +260 962 663 638.',

    // Account updates for the employer's portal users (SYSTEM_DESIGN.md section 6.1).
    'sms_new_employee' => 'A new employee is waiting for your confirmation on the Dynamik employer portal.',
    'mail_account_button' => 'Open the employer portal',
    'mail_account_registered_subject' => 'A new employee is waiting for your confirmation',
    'mail_account_registered_text' => ':name, employee number :number, registered with Dynamik. Confirm in the employer portal whether they work for you.',
    'mail_account_activated_subject' => 'Your employee\'s Dynamik account is active',
    'mail_account_activated_text' => 'The Dynamik account of :name, employee number :number, is now active.',

    // Advance updates for the employer's portal users (PHASES.md P1-C6). Awaiting Innocent's approval.
    'mail_advance_withdrawn_subject' => 'An employee turned down their offer',
    'mail_advance_withdrawn_text' => ':name, employee number :number, turned down their Dynamik offer.',
    'mail_advance_paid_subject' => 'An employee\'s advance was paid out',
    'mail_advance_paid_text' => 'The Dynamik advance of :name, employee number :number, was paid out.',

];
