<?php

declare(strict_types=1);

// Messages for the staff portal and staff emails (PHASES.md P1-08 and P1-09). Not in
// CONTENT.md, so they await Innocent's approval. They follow BRAND_UI.md section 4.

return [

    'email_required' => 'Enter your email address.',
    'email_format' => 'Enter an email address in the format name@example.com.',
    'email_taken' => 'A staff account already uses this email address.',
    'password_required' => 'Enter your password.',
    'login_failed' => 'The email address or password is not right. Check them and try again.',
    'login_locked' => 'Too many failed logins. Try again in :minutes minute.|Too many failed logins. Try again in :minutes minutes.',
    'flow_expired' => 'Your login took too long. Log in again.',
    'code_required' => 'Enter the code from your authenticator app.',
    'code_wrong' => 'This code is not right. Check your authenticator app and try again.',
    'two_factor_required' => 'Log in again to set up your authenticator app.',
    'account_disabled' => 'Your account is disabled. Ask an admin for help.',

    'reset_link_sent' => 'If this email address belongs to a staff account, we sent a link to set a new password.',
    'link_invalid' => 'This link has expired or was already used. Ask for a new one.',
    'password_changed' => 'Your password has been saved. Log in with your new password.',

    'name_required' => 'Enter the staff member\'s full name.',
    'name_too_long' => 'Use at most 255 characters for the name.',
    'role_required' => 'Choose a role.',
    'staff_created' => 'The staff account was created. We emailed them a link to set their password.',
    'staff_created_no_email' => 'The staff account was created, but we could not send the email. Use Send a new link.',
    'staff_updated' => 'The staff account was saved.',
    'cannot_change_self' => 'You cannot disable your own account, change your own role or reset your own 2FA. Ask another admin.',
    'member_disabled' => 'This account is disabled. Turn it on before sending a link.',
    'email_failed' => 'We could not send the email. Try again in a few minutes.',
    'link_sent' => 'We emailed a new link.',
    'two_factor_reset' => 'Their 2FA was reset. They will set up their authenticator app again at their next login.',

    'decision_required' => 'Choose whether to accept this file.',
    'reason_required' => 'Enter the reason the borrower will see.',
    'reason_too_long' => 'Use at most 500 characters for the reason.',
    'review_closed' => 'These documents are not waiting for review any more.',
    'document_accepted' => 'The file was accepted.',
    'document_rejected' => 'The file was marked not accepted.',
    'cannot_approve' => 'Review every file first. Each document type needs enough accepted files.',
    'cannot_return' => 'Review every file first, and mark at least one as not accepted.',
    'kyc_approved' => 'The documents were approved.',
    'kyc_returned' => 'The documents were sent back to the borrower.',

    'session_not_found' => 'We could not find that session.',
    'session_ended' => 'The session was ended.',

    'mail_greeting' => 'Hello :name,',
    'mail_invite_subject' => 'Set up your Dynamik staff account',
    'mail_invite_text' => 'A Dynamik staff account was created for you. Choose your password using the button below. The link works once and expires in :minutes minutes.',
    'mail_invite_button' => 'Set your password',
    'mail_reset_subject' => 'Reset your Dynamik staff password',
    'mail_reset_text' => 'We received a request to reset your password. Choose a new password using the button below. The link works once and expires in :minutes minutes.',
    'mail_reset_button' => 'Reset your password',
    'mail_ignore' => 'If you did not expect this email, you can ignore it. Your account stays as it is.',
    'mail_locked_subject' => 'Logins to your Dynamik staff account are paused',
    'mail_locked_text' => 'There were :attempts failed attempts to log in to your Dynamik staff account, so logins are paused for :minutes minutes. If this was not you, tell an admin straight away.',

    // Account updates for loan officers (SYSTEM_DESIGN.md section 6.1).
    'mail_account_button' => 'Open the staff portal',
    'mail_account_registered_subject' => 'A new borrower registered',
    'mail_account_registered_text' => ':name registered as an employee of :employer. Their employer has been asked to confirm them.',
    'mail_account_employer_confirmed_subject' => 'An account is waiting for your review',
    'mail_account_employer_confirmed_text' => ':employer confirmed that :name is their employee. Their documents are waiting for your review.',
    'mail_account_employer_rejected_subject' => 'An employer did not confirm a borrower',
    'mail_account_employer_rejected_text' => ':employer said :name is not their employee. The account was closed.',
    'mail_account_lender_rejected_subject' => 'A borrower account was rejected',
    'mail_account_lender_rejected_text' => 'The account of :name, an employee of :employer, was rejected.',

    // Employers, employer users and pricing (PHASES.md P1-X1 to P1-X3 and P1-C4).
    'employer_name_required' => 'Enter the employer\'s name.',
    'mou_reference_required' => 'Enter the MOU reference.',
    'mou_reference_too_long' => 'Use at most 64 characters for the MOU reference.',
    'mou_reference_taken' => 'Another employer already uses this MOU reference.',
    'mou_start_required' => 'Enter the date the MOU starts.',
    'date_format' => 'Enter a date from the calendar.',
    'mou_end_before_start' => 'The MOU end date cannot be before its start date.',
    'payday_range' => 'Enter the payday as a day of the month from 1 to 31.',
    'repayment_method_required' => 'Choose how this employer\'s staff repay.',
    'max_tenure_range' => 'Enter a maximum tenure of 1 to 12 months.',
    'cutoff_range' => 'Enter a payroll cut-off of 1 to 30 days.',
    'contract_rule_required' => 'Choose whether contract end dates apply.',
    'employer_status_required' => 'Choose whether the employer is active.',
    'employer_created' => 'The employer was added. It uses the default pricing until you add its own.',
    'employer_updated' => 'The employer was saved.',
    'employer_user_added' => 'The employer user was added. We emailed them a link to set their password.',
    'employer_user_added_no_email' => 'The employer user was added, but we could not send the email. Use Send a new link.',
    'phone_taken' => 'Another Dynamik account already uses this mobile number. Leave it empty or use another number.',
    'employer_user_limit' => 'An employer can have at most two active users. Turn one off first.',
    'employer_user_updated' => 'The employer user was saved.',
    'percent_format' => 'Enter a percentage from 0 to 100 with at most two decimals, for example 11 or 0.5.',
    'amount_format' => 'Enter an amount in kwacha using digits and one decimal point, for example 500.00.',
    'pricing_added' => 'The new pricing was saved.',
    'pricing_refused' => 'Choose a start date from today on, after any pricing already scheduled.',

    // Borrower accounts (SYSTEM_DESIGN.md section 6.1).
    'account_rejected' => 'The account was rejected. The borrower was told.',
    'account_suspended' => 'The account was paused. The borrower was told.',
    'account_reinstated' => 'The account is active again. The borrower was told.',
    'account_move_refused' => 'This account cannot make that change from its current status.',

];
