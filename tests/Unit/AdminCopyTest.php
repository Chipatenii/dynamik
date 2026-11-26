<?php

declare(strict_types=1);

// The staff portal's wording is not in CONTENT.md, so every string is listed here and was
// shown to Innocent (CLAUDE.md section 6A, rule 10).

it('uses only the listed wording in the staff portal', function (): void {
    expect(typescriptStrings('resources/js/content/admin.ts'))->toEqualCanonicalizing([
        'Staff pages',
        'Home',
        'KYC review',
        'Staff accounts',
        'Activity log',
        'Your sessions',
        'Log out',
        'Staff login',
        'Email address',
        'Password',
        'Log in',
        'Reset your password',
        'Enter your code',
        'Open your authenticator app and enter the 6-digit code it shows for Dynamik.',
        'Code',
        'Recovery code',
        'Enter one of the recovery codes you saved when you set up your app. Each code works once.',
        'Use a recovery code',
        'Use your authenticator app',
        'Continue',
        'Set up your authenticator app',
        'Staff accounts need a second step at every login. Scan this QR code with an authenticator app on your phone.',
        'QR code to add your Dynamik staff account to an authenticator app',
        'If you cannot scan the code, enter this key in the app instead',
        'Turn on two-step login',
        'Save your recovery codes',
        'Keep these codes somewhere safe. If you lose your phone, each code lets you log in once. You will not see them again.',
        'Continue to the staff portal',
        'Reset your password',
        'Enter your staff email address and we will send you a link.',
        'Send link',
        'Choose your password',
        'New password',
        'At least',
        'characters, with letters and numbers',
        'Confirm new password',
        'Save password',
        'Back to staff login',
        'Staff portal',
        'Logged in as',
        'Documents waiting for review',
        'Review documents',
        'Your role has no pages here yet.',
        'KYC review',
        'Borrowers whose documents are waiting for review, oldest first.',
        'No documents are waiting for review.',
        'Name',
        'Mobile number',
        'Waiting since',
        'Files to review',
        'Action',
        'Review documents',
        'Previous page',
        'Next page',
        'NRC number',
        'Shown to loan officers only',
        'Mobile number',
        'KYC status',
        'Uploaded on',
        'Download file',
        'Reason given to the borrower',
        'Accept file',
        'Do not accept file',
        'Reason the borrower will see',
        'Say what is wrong and what to upload instead.',
        'Save reason',
        'Cancel',
        'Approve documents',
        'Send back to borrower',
        'When every file is reviewed, approve the documents or send them back so the borrower can replace the files not accepted.',
        'No files uploaded.',
        'Back to KYC review',
        'Staff accounts',
        'Add staff member',
        'Name',
        'Email address',
        'Role',
        'Status',
        'Action',
        'Edit',
        'Active',
        'Disabled',
        'Password not set',
        '2FA not set up',
        'Admin',
        'Loan officer',
        'Accounts',
        'Viewer',
        'Add staff member',
        'Edit staff member',
        'Full name',
        'Email address',
        'We email a link to set their password. Nobody else ever sees it.',
        'Role',
        'Account is active',
        'A disabled account is logged out at once and cannot log in.',
        'Add staff member',
        'Save changes',
        'Send a new link',
        'Reset 2FA',
        'For a staff member who lost their phone. They set up their app again at their next login.',
        'Back to staff accounts',
        'Your sessions',
        'Every browser where you are logged in. End any session you do not recognise.',
        'This browser',
        'Last active',
        'IP address',
        'End session',
        'No sessions found.',
        'Activity log',
        'Who changed what, with the values before and after.',
        'When',
        'Who',
        'What changed',
        'Record',
        'IP address',
        'System',
        'Before',
        'After',
        'none',
        'Nothing has been recorded yet.',
    ]);
});

it('keeps staff headings, labels and buttons free of banned punctuation', function (): void {
    preg_match_all(
        '/(\w*(?:heading|Heading|Label|label|button|Button|Link|Column|accept|reject|approve|cancel|logout|previous|next))\s*:\s*\'(.*?)\'/',
        (string) file_get_contents(siteRoot('resources/js/content/admin.ts')),
        $matches,
        PREG_SET_ORDER,
    );

    expect($matches)->not->toBeEmpty();

    foreach ($matches as [, $key, $text]) {
        expect($text)->not->toMatch('/[:;!|\/\\\\]|\x{2013}|\x{2014}|\x{2026}/u', "{$key}: {$text}")
            ->and($text)->not->toBe(mb_strtoupper($text));
    }
});

it('writes every staff server message as a plain sentence', function (): void {
    /** @var array<string, string> $messages */
    $messages = require siteRoot('lang/en/admin.php');

    foreach ($messages as $key => $message) {
        foreach (explode('|', $message) as $form) {
            expect($form)->not->toMatch('/[;!]|:(?![a-z])|\x{2013}|\x{2014}|\x{2026}/u', $key);
        }
    }
});

// CONTENT.md section 10, used in staff emails.
it('takes the company details in emails from CONTENT.md', function (): void {
    /** @var array<string, string> $company */
    $company = require siteRoot('lang/en/company.php');
    $content = (string) file_get_contents(siteRoot('CONTENT.md'));

    foreach ($company as $key => $value) {
        expect($content)->toContain($value);
    }
});
