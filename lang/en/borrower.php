<?php

declare(strict_types=1);

// Messages for the borrower sign-up and login screens (PHASES.md P1-05). Not in
// CONTENT.md. Approved by Innocent on 24 November 2026. They follow BRAND_UI.md section 4:
// plain sentences that say what to do, with no colons, semicolons, dashes or
// exclamation marks.

return [

    'name_required' => 'Enter your full name.',
    'name_too_long' => 'Enter a name of up to 255 characters.',

    'nrc_required' => 'Enter your NRC number.',
    'nrc_format' => 'Enter a 9-digit NRC number in the format 123456/78/9.',
    'nrc_taken' => 'This NRC number is already registered. Log in or reset your password.',

    'phone_required' => 'Enter your mobile number.',
    'phone_format' => 'Enter a Zambian mobile number that starts with 07 or 09 and has 10 digits.',
    'phone_taken' => 'This mobile number is already registered. Log in or reset your password.',

    'password_required' => 'Enter a password.',
    'password_too_short' => 'Use at least :min characters for your password.',
    'password_too_long' => 'Use at most 255 characters for your password.',
    'password_mismatch' => 'The two passwords are different. Enter the same password twice.',
    // SECURITY.md item 2, added on 24 November 2026. Awaiting approval.
    'password_letters' => 'Use at least one letter in your password.',
    'password_numbers' => 'Use at least one number in your password.',
    'password_common' => 'This password is too easy to guess. Choose a different one.',

    'code_required' => 'Enter the :digits-digit code from the SMS.',
    'code_format' => 'Enter the :digits digits from the SMS.',
    'code_wrong' => 'This code is not right. Check the SMS and try again.',
    'code_expired' => 'This code has expired. Ask for a new code.',
    'code_cancelled' => 'This code was cancelled after :tries wrong tries. Ask for a new code.',
    'code_too_soon' => 'You can ask for a new code in :seconds second.|You can ask for a new code in :seconds seconds.',
    'code_too_many' => 'Too many codes were sent. Try again in :minutes minute.|Too many codes were sent. Try again in :minutes minutes.',
    'code_sent' => 'We sent a new code.',

    'login_failed' => 'The mobile number or password is not right. Check them and try again.',
    // SECURITY.md item 2, added on 24 November 2026. Awaiting approval. The same message
    // shows for numbers with and without an account.
    'employer_required' => 'Choose your employer from the list.',
    'employee_number_required' => 'Enter your employee number.',
    'employee_number_too_long' => 'Use at most 50 characters for your employee number.',
    'employee_number_taken' => 'This employee number is already registered with your employer. Log in or call us on +260 962 663 638.',
    'sms_account_pending_lender' => 'Your employer confirmed you. Dynamik is now checking your documents.',
    'sms_account_active' => 'Your Dynamik account is now active.',
    'sms_account_rejected' => 'We could not open your Dynamik account. Log in to see why, or call us on +260 962 663 638.',
    'sms_account_suspended' => 'Your Dynamik account is paused. Call us on +260 962 663 638 for help.',
    'account_disabled' => 'This account cannot be used. Call us on +260 962 663 638 for help.',
    'login_locked' => 'Too many failed logins. Try again in :minutes minute.|Too many failed logins. Try again in :minutes minutes.',
    // The SMS to the account holder. Plain sentences, no links (BRAND_UI.md section 7).
    'sms_login_locked' => 'There were :attempts failed attempts to log in to your Dynamik account, so logins are paused for :minutes minutes. If this was not you, call us on +260 962 663 638.',

    'registration_conflict' => 'This mobile number or NRC number is already registered. Log in or reset your password.',
    'flow_expired' => 'This page has expired. Start again.',
    'password_changed' => 'Your password has been changed. Log in with your new password.',

];
