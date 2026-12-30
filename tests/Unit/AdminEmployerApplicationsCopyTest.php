<?php

declare(strict_types=1);

// The staff side of employer applications and their set-up (DYN-CR-002, PHASES.md P1-D4 and
// P1-D5) is not in CONTENT.md, so every string is listed here as Innocent approved it on
// 14 December 2026 (CLAUDE.md section 6A, rule 10).

it('uses only the listed wording', function (): void {
    expect(typescriptStrings('resources/js/content/admin-employer-applications.ts'))->toEqualCanonicalizing([
        'Employer applications',
        'Companies that applied to become partner employers, oldest first. The CEO and the COO decide on them.',
        'Waiting for a decision',
        'Sent back for changes',
        'Approved',
        'Rejected',
        'No applications here.',
        'Company',
        'PACRA number',
        'Employees',
        'Sent on',
        'Decided on',
        'Action',
        'Open application',
        'Previous page',
        'Next page',
        'Back to employer applications',
        'Status',
        'Sent on',
        'Decided on',
        'Decided by',
        'Reason given to the applicant',
        'Incorporation date',
        'Applied as',
        'The HR contact',
        'The payroll contact',
        'The staff numbers do not add up to the total number of employees.',
        'Not given',
        // Approved by Innocent on 30 December 2026.
        'Not confirmed',
        'No files uploaded.',
        'Reason the applicant will see',
        'Say what is wrong and what to upload instead.',
        'Decision',
        'Accept or do not accept every file first. You can approve once every file is accepted and nothing is missing.',
        'Incorporation date from the certificate',
        'Approve application',
        'Send the application back so the applicant can change their answers or replace files.',
        'Request changes',
        'Send back for changes',
        'Turn the application down. This cannot be undone.',
        'Reject application',
        'Only the CEO and the COO can review files and decide.',
        'Set up the employer to give its contacts the employer portal.',
        'Set up employer',
        'Open employer',
        'Set up employer',
        'Enter the MOU and payroll settings and upload the signed MOU. When you save, the employer is active and the HR and payroll contacts become its portal users.',
        'Back to the application',
        'MOU details',
        'Payroll settings',
        'Portal users',
        "The applicant already has a login. We email the other contact a link to set their password. If one person is both contacts, enter the applicant's email address and they keep one login.",
        'Applicant',
        'HR contact',
        'Payroll contact',
        'Set up employer',
    ]);
});

it('keeps every string free of banned punctuation and capitals', function (): void {
    foreach (typescriptStrings('resources/js/content/admin-employer-applications.ts') as $text) {
        expect($text)->not->toMatch('/[:;!|\\/\\\\]|\\x{2013}|\\x{2014}|\\x{2026}/u', $text)
            ->and($text)->not->toBe(mb_strtoupper($text));
    }
});
