<?php

declare(strict_types=1);

// The employer portal's wording is not in CONTENT.md, so every string is listed here and was shown
// to Innocent (CLAUDE.md section 6A, rule 10).

it('uses only the listed wording', function (): void {
    expect(typescriptStrings('resources/js/content/employer.ts'))->toEqualCanonicalizing([
        'Employer pages',
        'Home',
        'Employees',
        'Log out',
        'Employer portal',
        'New employees waiting for you',
        'Confirm new employees',
        'Your staff registered with Dynamik',
        'See all waiting employees',
        'Total',
        'Contact Dynamik',
        'For help with the portal, call or email us.',
        'Employees',
        'Staff who registered with Dynamik and named you as their employer. Confirm only people who work for you.',
        'Waiting for you',
        'All employees',
        'Nobody is waiting for your confirmation.',
        'None of your staff have registered yet.',
        'Name',
        'Employee number',
        'Registered on',
        'Status',
        'Action',
        'Confirm employee',
        'Reject employee',
        'Reason Dynamik and the borrower will see',
        'For example, no one with this name or employee number works here.',
        'Save reason',
        'Cancel',
        'Previous page',
        'Next page',
        'Waiting for you',
        'Confirmed by you',
        'Active',
        'Not confirmed',
        'Paused',
        // PHASES.md P1-C5 and P1-C6 (8 December 2026). Approved by Innocent on 14 December 2026.
        'Deductions',
        'Deductions',
        "What to deduct from your staff's pay for their Dynamik advances.",
        'Deduction lists',
        "A payday's list is ready once its cut-off has passed. Deduct these amounts on that payday.",
        'No deduction lists yet.',
        'Payday',
        'Total',
        'Coming up',
        'Deductions on later paydays. They join the list for their payday once its cut-off has passed.',
        'No deductions are coming up.',
        'Name',
        'Employee number',
        'Instalment',
        'Payday',
        'Amount',
        'of',
        // Employer self-registration (DYN-CR-002, 12 December 2026). Approved by Innocent on 14 December 2026.
        'Your application',
        // "Are you sure?" sentences, PHASES.md P1-R2. Approved by Innocent on 18 December 2026.
        'confirm employment',
        'reject the registration',
        // Reviewing advances, PHASES.md P2-X1. Approved by Innocent on 24 December 2026.
        'Advance requests',
        'Advance requests waiting for you',
        'See advance requests',
        'Advance requests',
        'Staff who applied for a Dynamik advance. Check each request, then approve or decline it.',
        'Waiting for you',
        'All requests',
        'No requests are waiting for you.',
        'None of your staff have applied yet.',
        'Review request',
        'View request',
        'Back to advance requests',
        'Previous page',
        'Next page',
        'Employee number',
        'Amount applied for',
        'Applied on',
        'Repayment period',
        'month',
        'months',
        'Repayment date',
        'How it is repaid',
        'Payroll deduction',
        'Paid directly by the employee',
        'Waiting for you',
        'Approved by you',
        'Declined by you',
        'Reason given',
        'Request',
        'Documents',
        // PHASES.md P2-19. Approved by Innocent on 29 December 2026.
        'There are no documents for you to check.',
        'Download payslip',
        'Download letter or form',
        'Net pay the employee declared',
        'Confirm the details',
        'Dynamik uses your answers to check the request, so compare them with your payroll records.',
        'This person is on our payroll',
        'If they are not, decline the request',
        'Monthly net pay',
        'Pay after tax and other deductions. Correct it if the employee entered the wrong amount',
        'Has the employee finished probation?',
        'Yes',
        'No',
        'Type of contract',
        'Permanent',
        'Fixed term',
        'Contract end date',
        'Choose an answer',
        'Your undertaking',
        'I accept this undertaking',
        'Your name and the date are kept with your approval',
        'Requests cannot be approved yet. Contact Dynamik if you need help.',
        'Approve request',
        'Decline this request',
        'The employee will see the reason you give. This cannot be undone.',
        'Decline request',
        'Reason Dynamik and the borrower will see',
        'Cancel',
        'approve the advance request',
        'decline the advance request',
        // PHASES.md P2-X2 and P2-17. Approved by Innocent on 24 December 2026.
        'Mark as left',
        'Why this employee left',
        'Left',
        'mark this person as having left your company',
        // PHASES.md P2-E1 and P2-E2. Approved by Innocent on 25 December 2026.
        'You owe Dynamik',
        'What you told us you deducted and have not paid to Dynamik yet.',
        'Tell us who was deducted. Only Dynamik can change an answer after you give it.',
        'Deducted from pay',
        'Waiting for you',
        'Deducted',
        'Not deducted',
        'Mark as deducted',
        'Mark as not deducted',
        'Why it was not deducted',
        'Mark everyone waiting as deducted',
        'Cancel',
        'Deductions to answer',
        'See deductions',
        'mark the repayment as deducted',
        'mark the repayment as not deducted',
        'mark everyone still waiting as deducted',
        // PHASES.md P2-E3 and P2-E5. Approved by Innocent on 25 December 2026.
        'Payment to Dynamik',
        'Still owed for this payday',
        'Paid above what you owe',
        'Received on',
        'Pay the full amount in one payment by {date}, then upload the proof of payment.',
        'You uploaded a proof of payment on {date}. Dynamik is checking it.',
        'Proof of payment',
        'Upload proof of payment',
        'Replace proof of payment',
        'Your company is on hold because a payment to Dynamik is late. Your staff cannot apply for new advances. Existing advances and deductions carry on.',
        'Needs your attention',
        'Review request',
        'There are no requests, employees or deductions waiting for you.',
        'Check the payroll list and confirm what was deducted for each employee.',
        'There is nothing waiting in this list.',
    ]);
});

it('keeps headings, labels and buttons free of banned punctuation', function (): void {
    preg_match_all(
        '/(\\w*(?:heading|Heading|Label|label|button|Button|Link|Column|confirm|reject|cancel|logout|previous|next|show\\w*))\\s*:\\s*\'(.*?)\'/',
        (string) file_get_contents(siteRoot('resources/js/content/employer.ts')),
        $matches,
        PREG_SET_ORDER,
    );

    expect($matches)->not->toBeEmpty();

    foreach ($matches as [, $key, $text]) {
        expect($text)->not->toMatch('/[:;!|\\/\\\\]|\\x{2013}|\\x{2014}|\\x{2026}/u', "{$key}: {$text}")
            ->and($text)->not->toBe(mb_strtoupper($text));
    }
});

it('writes every server message as plain text', function (string $file): void {
    /** @var array<string, string> $messages */
    $messages = require siteRoot("lang/en/{$file}.php");

    expect($messages)->not->toBeEmpty();

    foreach ($messages as $key => $message) {
        foreach (explode('|', $message) as $form) {
            expect($form)->not->toMatch('/[;!]|:(?![a-z])|\x{2013}|\x{2014}|\x{2026}/u', $key);

            // Email subjects, button labels and the greeting are not sentences.
            if (preg_match('/(_subject|_button|_greeting)$/', $key) !== 1) {
                expect($form)->toEndWith('.', $key);
            }
        }
    }
})->with(['borrower_mail', 'employer', 'estimator', 'monitoring', 'undertaking']);
