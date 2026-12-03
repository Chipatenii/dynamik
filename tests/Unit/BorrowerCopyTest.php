<?php

declare(strict_types=1);

// The borrower screens' wording is not in CONTENT.md, so every string is listed here.
// New wording has to be added on purpose and shown to Innocent (CLAUDE.md section 6A, rule 10).

it('uses only the listed wording on the borrower screens', function (): void {
    expect(typescriptStrings('resources/js/content/borrower.ts'))->toEqualCanonicalizing([
        'Create your account',
        'Full name',
        'NRC number',
        'In the format 123456/78/9',
        'Mobile number',
        'We send a code to this number to confirm it',
        'Password',
        'At least',
        'characters, with letters and numbers',
        'Confirm password',
        'Create your account',
        'Already registered?',
        'Log in',
        'Confirm your mobile number',
        "Confirm it's you",
        'This device is new to us.',
        'We sent a 6-digit code to',
        'Code',
        'Confirm mobile number',
        'Log in',
        'Send a new code',
        'Local development. No SMS was sent. The code is',
        'Log in',
        'Mobile number',
        'Password',
        'Log in',
        'Reset your password',
        'New to Dynamik?',
        'Create your account',
        'Reset your password',
        'Enter your mobile number and we will send you a code.',
        'Send code',
        'Choose a new password',
        'If this number is registered, we sent a 6-digit code to',
        'Code',
        'New password',
        'Confirm new password',
        'Change password',
        // CONTENT.md section 11.
        'Your loans',
        'You have no active advances.',
        'Log out',
        'Your account',
        'Name',
        'Mobile number',
        'Your account pages',
        // CONTENT.md section 11.
        'Your loans',
        'Your documents',
        // P1-C1 and P1-07. Awaiting Innocent's approval.
        'Employer',
        'Choose your employer',
        'Your employer confirms that you work for them before we open your account',
        'Employee number',
        'Your staff number at work',
        'Employer',
        'Employee number',
        'Reason',
        'Waiting for your employer',
        'Being checked',
        'Active',
        'Not approved',
        'Paused',
        'We are waiting for your employer to confirm that you work there.',
        'Your employer confirmed you. We are checking your documents.',
        'Your account is active.',
        'We could not open your account.',
        'Your account is paused. Call us on +260 962 663 638 for help.',
        'Opening your account',
        'Create your account',
        'Upload your documents',
        'Your employer confirms you',
        'Dynamik checks your documents',
        'Done',
        'To do',
        'Waiting',
        'Not started',
        'Done on',
        'Need help',
        'Call or email us.',
    ]);
});

it('keeps borrower headings, labels and buttons free of banned punctuation', function (): void {
    preg_match_all(
        '/(\w*(?:heading|Heading|Label|button|Button|Link|login|logout))\s*:\s*([\'"])(.*?)\2/',
        (string) file_get_contents(siteRoot('resources/js/content/borrower.ts')),
        $matches,
        PREG_SET_ORDER,
    );

    expect($matches)->not->toBeEmpty();

    foreach ($matches as [, $key, , $text]) {
        expect($text)->not->toMatch('/[:;!|\/\\\\]|\x{2013}|\x{2014}|\x{2026}/u', "{$key}: {$text}");
    }
});

it('writes every server message as a plain sentence', function (): void {
    /** @var array<string, string> $messages */
    $messages = require siteRoot('lang/en/borrower.php');

    expect($messages)->not->toBeEmpty();

    foreach ($messages as $key => $message) {
        // A message with a count has a singular and a plural form, split by the pipe.
        foreach (explode('|', $message) as $form) {
            // A colon is allowed only as a placeholder such as :seconds.
            expect($form)->not->toMatch('/[;!|]|:(?![a-z])|\x{2013}|\x{2014}|\x{2026}/u', $key)
                ->and($form)->toEndWith('.')
                ->and($form)->not->toBe(mb_strtoupper($form));
        }
    }
});
