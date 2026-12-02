<?php

declare(strict_types=1);

// The staff and employer login wording is not in CONTENT.md, so every string is listed here and was shown
// to Innocent (CLAUDE.md section 6A, rule 10).

it('uses only the listed wording', function (): void {
    expect(typescriptStrings('resources/js/content/portal.ts'))->toEqualCanonicalizing([
        'staff',
        'employer',
        'admin',
        'employer',
        'Staff login',
        'Staff accounts need a second step at every login. Scan this QR code with an authenticator app on your phone.',
        'Continue to the staff portal',
        'Enter your staff email address and we will send you a link.',
        'Back to staff login',
        'QR code to add your Dynamik staff account to an authenticator app',
        'Employer login',
        'Employer accounts need a second step at every login. Scan this QR code with an authenticator app on your phone.',
        'Continue to the employer portal',
        'Enter your work email address and we will send you a link.',
        'Back to employer login',
        'QR code to add your Dynamik employer account to an authenticator app',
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
        'If you cannot scan the code, enter this key in the app instead',
        'Turn on two-step login',
        'Save your recovery codes',
        'Keep these codes somewhere safe. If you lose your phone, each code lets you log in once. You will not see them again.',
        'Reset your password',
        'Send link',
        'Choose your password',
        'New password',
        'At least',
        'characters, with letters and numbers',
        'Confirm new password',
        'Save password',
    ]);
});

it('keeps headings, labels and buttons free of banned punctuation', function (): void {
    preg_match_all(
        '/(\\w*(?:heading|Heading|Label|label|button|Button|Link|Column|confirm|reject|cancel|logout|previous|next|show\\w*))\\s*:\\s*\'(.*?)\'/',
        (string) file_get_contents(siteRoot('resources/js/content/portal.ts')),
        $matches,
        PREG_SET_ORDER,
    );

    expect($matches)->not->toBeEmpty();

    foreach ($matches as [, $key, $text]) {
        expect($text)->not->toMatch('/[:;!|\\/\\\\]|\\x{2013}|\\x{2014}|\\x{2026}/u', "{$key}: {$text}")
            ->and($text)->not->toBe(mb_strtoupper($text));
    }
});
