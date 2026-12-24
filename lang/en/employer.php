<?php

declare(strict_types=1);

// Messages for the employer portal and its emails (PHASES.md P1-X2 and P1-C1). Not in
// CONTENT.md. Approved by Innocent on 14 December 2026. They follow BRAND_UI.md section 4.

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

    // PHASES.md P2-17. Approved by Innocent on 24 December 2026.
    'employee_left' => 'You told us this employee has left. We told them and Dynamik.',
    'not_active' => 'This employee\'s account is not active, so it cannot be marked as left.',
    'mail_account_left_subject' => 'An employee was marked as left',
    'mail_account_left_text' => ':name, employee number :number, was marked as no longer working for you. They cannot apply for new advances. Any advance they have still has to be repaid.',

    // Deduction lists (PHASES.md P2-11 and P2-E1). Approved by Innocent on 25 December 2026.
    'mail_deduction_list_subject' => 'Your deduction list is ready',
    'mail_deduction_list_text' => 'The Dynamik deduction list for payday :date is ready in the employer portal. Deduct the amounts shown on that day, then tell us who was deducted.',
    // PHASES.md P2-E3 to P2-E5. Approved by Innocent on 25 December 2026.
    'remittance_proof_uploaded' => 'Your proof of payment was sent to Dynamik.',
    'remittance_nothing_owed' => 'You owe nothing for this payday, so no proof of payment is needed.',
    'mail_remittance_late_subject' => 'Your payment to Dynamik is late',
    'mail_remittance_late_text' => 'We have not received the full payment for the deductions on payday :date. Pay what is still owed, then upload the proof of payment in the employer portal.',
    'mail_remittance_final_subject' => 'Your company will soon be put on hold',
    'mail_remittance_final_text' => 'We have not received the full payment for the deductions on payday :date. If it is still owed on :hold_date, your staff will not be able to apply for new advances.',
    'mail_remittance_unanswered_subject' => 'Tell us who was deducted',
    'mail_remittance_unanswered_text' => 'You have not told us who was deducted on payday :date. Open the deduction list in the employer portal and answer for each person.',
    'mail_remittance_hold_subject' => 'Your company is on hold',
    'mail_remittance_hold_text' => 'The payment for the deductions on payday :date is still owed, so your staff cannot apply for new advances. Existing advances and deductions carry on. Pay what is owed, then call Dynamik on +260 962 663 638.',
    'mail_remittance_lifted_subject' => 'Your company is no longer on hold',
    'mail_remittance_lifted_text' => 'Dynamik lifted the hold on :company. Your staff can apply for new advances again.',
    'deduction_confirmed' => 'You marked this repayment as deducted.',
    'deduction_missed' => 'You marked this repayment as not deducted.',
    'deductions_confirmed' => 'You marked everyone still waiting as deducted.',
    'deductions_some_refused' => ':count person could not be marked as deducted. Call Dynamik on +260 962 663 638.|:count people could not be marked as deducted. Call Dynamik on +260 962 663 638.',
    'deduction_before_payday' => 'You can answer from payday.',
    'deduction_reason_required' => 'Enter why it was not deducted.',
    'deduction_answered' => 'You already answered this one. If the answer is wrong, call Dynamik on +260 962 663 638.',
    'deduction_already_paid' => 'This repayment was already paid another way. If you deducted it as well, call Dynamik on +260 962 663 638. If not, mark it as not deducted.',

    // Reviewing advances (PHASES.md P2-X1). Approved by Innocent on 24 December 2026.
    'review_approved' => 'You approved this request. Dynamik will take it from here.',
    'review_declined' => 'You declined this request. We told the employee.',
    'review_not_waiting' => 'This request is not waiting for your decision any more.',
    'review_not_open' => 'Requests cannot be approved yet. Contact Dynamik on +260 962 663 638.',
    'review_payroll_required' => 'Confirm that this person is on your payroll. If they are not, decline the request.',
    'review_net_pay_required' => 'Enter the employee\'s monthly net pay.',
    'review_contract_end_required' => 'Enter the date the contract ends.',
    'review_contract_end_past' => 'Enter a contract end date after today.',
    'review_undertaking_required' => 'Accept the undertaking to approve this request.',
    'review_undertaking_changed' => 'The undertaking has changed. Reload the page and read it again.',

    // Advance updates for the employer's portal users (PHASES.md P1-C6). Approved by Innocent on 14 December 2026.
    // PHASES.md P2-04. Approved by Innocent on 24 December 2026.
    'mail_advance_applied_subject' => 'An employee applied for an advance',
    'mail_advance_applied_text' => ':name, employee number :number, applied for a Dynamik advance. It is waiting for your review.',
    'mail_advance_withdrawn_subject' => 'An employee turned down their offer',
    'mail_advance_withdrawn_text' => ':name, employee number :number, turned down their Dynamik offer.',
    'mail_advance_paid_subject' => 'An employee\'s advance was paid out',
    'mail_advance_paid_text' => 'The Dynamik advance of :name, employee number :number, was paid out.',

    // Employer self-registration (DYN-CR-002, PHASES.md P1-D1 to P1-D5). Approved by Innocent on 14 December 2026.
    'applicant_name_required' => 'Enter your full name.',
    'applicant_role_required' => 'Choose whether you are the HR or the payroll contact.',
    'phone_required' => 'Enter your mobile number.',
    'phone_format' => 'Enter a Zambian mobile number that starts with 07 or 09 and has 10 digits.',
    'registration_conflict' => 'This email address or mobile number is already in use. Log in, or contact Dynamik on +260 962 663 638.',
    'registration_expired' => 'Your sign-up took too long. Start again.',
    'answer_too_long' => 'This answer is too long.',
    'reference_format' => 'Use only letters, numbers, spaces, hyphens and slashes.',
    'website_format' => 'Enter a web address such as www.example.com.',
    'whole_number' => 'Enter a whole number of 0 or more.',
    'pay_day_range' => 'Enter a day of the month from 1 to 31.',
    'amount_format' => 'Enter an amount in kwacha, such as 250000 or 250000.50.',
    'choose_option' => 'Choose one of the options.',
    'application_saved' => 'Your answers are saved.',
    'application_locked' => 'Your application is with Dynamik, so it cannot be changed now.',
    'application_incomplete' => 'Some answers or documents are still missing. The list at the top of the page shows what to add.',
    'application_submitted' => 'Your application has been sent to Dynamik. We will email you once it has been reviewed.',
    'document_uploaded' => 'Your file has been uploaded.',
    'document_removed' => 'The file has been removed.',
    'mail_applicant_subject' => 'Finish your Dynamik partner employer application',
    'mail_applicant_text' => 'Thank you for applying to become a Dynamik partner employer. Choose your password using the button below, then log in to complete your application. The link works once and expires in :minutes minutes.',
    'mail_applicant_button' => 'Set your password',
    'mail_application_button' => 'Open your application',
    'mail_application_changes_requested_subject' => 'Dynamik asked for changes to your application',
    'mail_application_changes_requested_text' => 'Dynamik reviewed the partner employer application for :company and asked for some changes. Log in to see what to change, then send the application again.',
    'mail_application_rejected_subject' => 'Your partner employer application was not approved',
    'mail_application_rejected_text' => 'Dynamik reviewed the partner employer application for :company and did not approve it. Log in to see the reason.',
    'mail_application_approved_subject' => 'Your partner employer application was approved',
    'mail_application_approved_text' => 'Dynamik approved the partner employer application for :company. We will contact you about the partnership agreement.',
    'mail_employer_ready_subject' => 'Your Dynamik employer account is ready',
    'mail_employer_ready_text' => 'Dynamik set up :company as a partner employer. Log in to the employer portal to confirm your employees when they register.',

];
