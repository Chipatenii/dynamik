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

    // Borrower email and login by email (PHASES.md P1-R5, December 2026). Waiting for
    // Innocent's approval of the wording. A key that ends in _any replaces the one without it
    // once email codes are switched on.
    'email_required' => 'Enter your email address.',
    'email_format' => 'Enter an email address in the format name@example.com.',
    'email_taken' => 'This email address is already registered. Use a different one, or log in with your account.',
    'email_confirmed' => 'Your email address is confirmed.',
    // The number's own code, and while SMS is not working. Approved by Innocent on 29 December 2026.
    'phone_confirmed' => 'Your mobile number is confirmed.',
    'sms_unavailable_later' => 'We cannot send SMS right now. You can confirm your mobile number later.',
    'code_emailed_only' => 'We cannot send SMS right now. We sent your code to your email address.',
    'apply_phone_unconfirmed' => 'Confirm your mobile number before you apply for an advance.',
    'login_name_required' => 'Enter your mobile number.',
    'login_name_required_any' => 'Enter your mobile number or email address.',
    'login_name_format' => 'Enter a Zambian mobile number that starts with 07 or 09 and has 10 digits.',
    'login_name_format_any' => 'Enter a Zambian mobile number that starts with 07 or 09, or an email address.',
    'login_failed_any' => 'These login details are not right. Check them and try again.',
    'code_required_any' => 'Enter the :digits-digit code we sent you.',
    'code_format_any' => 'Enter the :digits digits of the code we sent you.',
    'code_wrong_any' => 'This code is not right. Check the code we sent you and try again.',
    'registration_conflict_any' => 'This mobile number, email address or NRC number is already registered. Log in or reset your password.',
    'offer_code_sent_any' => 'We sent a 6-digit code to your mobile number and email address.',

    'password_required' => 'Enter a password.',
    'password_too_short' => 'Use at least :min characters for your password.',
    'password_too_long' => 'Use at most 255 characters for your password.',
    'password_mismatch' => 'The two passwords are different. Enter the same password twice.',
    // SECURITY.md item 2, added on 24 November 2026. Approved by Innocent on 14 December 2026.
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
    // SECURITY.md item 2, added on 24 November 2026. Approved by Innocent on 14 December 2026. The same message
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

    // Advance offers and payouts (PHASES.md P1-C6). The offer, updated payout and decline
    // messages are from CONTENT.md section 11. The rest was approved by Innocent on 14 December 2026.
    'sms_advance_offer_payroll' => 'Your offer is ready. You will receive :receive and repay :monthly per month for :months month. Accept by :time tomorrow.|Your offer is ready. You will receive :receive and repay :monthly per month for :months months. Accept by :time tomorrow.',
    'sms_advance_offer_direct' => 'Your offer is ready. You will receive :receive and repay :total on :date. Accept by :time tomorrow.',
    'sms_advance_paid_payroll' => 'You have been paid :receive. You will repay :monthly per month for :months month.|You have been paid :receive. You will repay :monthly per month for :months months.',
    'sms_advance_paid_direct' => 'You have been paid :receive. You will repay :total on :date.',
    'sms_advance_paid_updated_payroll' => 'You have been paid :receive. Your charges were updated for your payout date. You will repay :monthly per month for :months month.|You have been paid :receive. Your charges were updated for your payout date. You will repay :monthly per month for :months months.',
    'sms_advance_paid_updated_direct' => 'You have been paid :receive. Your charges were updated for your payout date. You will repay :total on :date.',
    'sms_advance_expired' => 'Your Dynamik offer has expired. Call us on +260 962 663 638 if you need help.',
    'sms_advance_declined' => 'We could not approve this application. Contact us on +260 962 663 638 for more information.',
    'sms_advance_payout_failed' => 'We could not send your advance to your mobile money number. Log in to check your number, or call us on +260 962 663 638.',
    // Repayments (PHASES.md P2-10). Approved by Innocent on 24 December 2026.
    'sms_repayment_received' => 'We received your repayment of :amount. You still owe :balance.',
    'sms_repayment_settled' => 'We received your repayment of :amount. Your advance is fully repaid.',
    'sms_repayment_reversed' => 'We corrected a repayment of :amount that was recorded by mistake. You owe :balance. Call us on +260 962 663 638 if you need help.',
    'sms_advance_overdue' => 'Your repayment of :amount was due on :date. A daily penalty applies from :start. Call us on +260 962 663 638 if you need help.',
    // Repay loan (PHASES.md P2-X2 and P2-17). Approved by Innocent on 24 December 2026.
    'sms_repayment_interest_only' => 'We received your interest-only payment of :amount. You now owe :balance, due on :date.',
    'sms_repayment_rescheduled' => 'We received your early repayment of :amount. Your monthly repayment is now :monthly. Your last repayment is on :date.',
    'sms_account_left' => 'Your account shows that you left your employer. You can still log in and repay, but you cannot borrow. Call us on +260 962 663 638 for help.',
    // PHASES.md P2-E1. Approved by Innocent on 25 December 2026.
    'sms_deduction_missed' => 'Your employer told us that your repayment of :amount was not deducted on :date. You still owe it. Call us on +260 962 663 638 to pay.',
    // Repayment reminders (PHASES.md P2-13). Approved by Innocent on 25 December 2026.
    'sms_reminder_payroll' => 'Your Dynamik repayment of :amount will be deducted from your pay on :date.',
    'sms_reminder_payroll_today' => 'Your Dynamik repayment of :amount will be deducted from your pay today, :date.',
    'sms_reminder_direct' => 'Your Dynamik repayment of :amount is due on :date. Log in at dynamik.co.zm to repay.',
    'sms_reminder_direct_today' => 'Your Dynamik repayment of :amount is due today, :date. Log in at dynamik.co.zm to repay.',
    'repayment_deduction_waiting' => 'We are waiting for your employer to tell us if your last repayment was deducted. You can repay early again after that.',
    'repayment_requested' => 'We have your choice. Pay the amount shown, then we will update your advance.',
    'repayment_type_required' => 'Choose how you want to repay.',
    'repayment_amount_required' => 'Enter the amount you want to repay.',
    'repayment_amount_positive' => 'Enter an amount above zero.',
    'repayment_tenure_required' => 'Choose whether to keep or shorten your repayment period.',
    'repayment_tenure_payroll_only' => 'This choice is only for advances repaid through payroll.',
    'repayment_closed' => 'Your employer is preparing this month\'s deduction. You can repay early again from the day after payday.',
    'repayment_after_payday' => 'Your employer is preparing this month\'s deduction. You can repay early again from the day after payday.',
    'repayment_due_first' => 'Your last payday repayment is not recorded yet. Try again once it is.',
    'repayment_part_minimum' => 'Enter at least one monthly repayment, which is :amount.',
    'repayment_part_is_full' => 'This is enough to repay in full. Choose the full amount of :amount instead.',
    'repayment_interest_only_direct' => 'Interest-only is only for advances you repay directly.',
    'repayment_interest_only_late' => 'Interest-only is available on or before your due date only.',
    'repayment_interest_only_contract' => 'Interest-only is not available, because the new due date would not fall within your employment contract.',
    'offer_code_sent' => 'We sent a 6-digit code to your mobile number.',
    'offer_accepted' => 'You accepted the offer. Tap Get paid when you are ready.',
    'offer_rejected' => 'You turned down the offer.',
    'offer_expired' => 'This offer has expired.',
    'advance_move_refused' => 'This advance cannot make that change from its current status.',
    'payout_requested' => 'We are sending your money. We will send you a message when it is paid.',
    // The number is checked when the money is sent. Approved by Innocent on 31 December 2026.
    'payout_account_missing' => 'Add your mobile money number so we can pay you.',
    'payout_account_not_yours' => 'This number is not registered in your name. Add a number in your own name to get paid.',
    'payout_account_locked' => 'You cannot change your number while a payout is on its way.',
    'payout_account_saved' => 'Your number was saved.',
    'payout_account_ready' => 'Your number was saved. You can now get paid on it.',
    // Applying for an advance (PHASES.md P2-04). Approved by Innocent on 24 December 2026.
    // The employer message is from SYSTEM_DESIGN.md section 6.7.
    'apply_account_not_active' => 'You can apply once your account is active.',
    'apply_employer_unavailable' => 'New applications are not available at the moment. Please contact your HR.',
    'apply_net_pay_required' => 'Enter your monthly net pay.',
    'apply_other_loans_required' => 'Enter what you repay each month on other loans. Enter 0 if you have none.',
    'apply_tenure_range' => 'Choose a repayment period from the list.',
    'apply_over_limit_payroll' => 'The monthly repayment is more than you can take on. Enter a smaller amount or choose a longer repayment period.',
    'apply_over_limit_direct' => 'The repayment is more than you can take on. Enter a smaller amount.',
    // The documents ticked for the employer (PHASES.md P2-19). Approved by Innocent on 29 December 2026.
    'apply_payslip_required' => 'Upload your payslips for the last 2 months.',
    'apply_bank_statement_required' => 'Upload your bank statements for the last 2 months.',
    'apply_pre_approval_form_required' => 'Upload your signed employment confirmation letter or pre-approval form.',
    'apply_reload' => 'We could not submit this form. Open the application page again and apply from there.',
    'apply_submitted' => 'Your application was sent. Your employer will review it first.',
    'payout_provider_required' => 'Choose MTN, Airtel or Zamtel.',

];
