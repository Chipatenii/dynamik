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
        // P1-C1 and P1-07. Approved by Innocent on 14 December 2026.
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
        // PHASES.md P1-C5 and P1-C6 (8 December 2026). Approved by Innocent on 14 December 2026.
        'Your payout number',
        'Your advance',
        'Your loans',
        'Your advances',
        'View advance',
        'Waiting for your employer',
        'Being checked',
        'Being checked',
        'Offer ready',
        'Offer accepted',
        'Offer turned down',
        'Offer expired',
        'Not approved',
        'Being paid',
        'Payout failed',
        'Paid',
        'Overdue',
        'Repaid',
        'month',
        'months',
        'Repay on',
        'Amount you applied for',
        'Application fee',
        'You receive',
        'Service fee and interest',
        'Monthly repayment',
        'Total repayment',
        'First repayment date',
        'Figures are final on the day you are paid. If you are paid on a later day, your charges are updated and we will send you the new amounts.',
        'Your offer',
        'Repayment date',
        'Accept by',
        'To accept, we send you a 6-digit code.',
        'Send code',
        'Send a new code',
        'Code',
        'Accept offer',
        'Turn down offer',
        'Get paid',
        'We send the money to your mobile money number.',
        'Get paid',
        'Number ending in',
        'Dynamik must check that your mobile money number is registered in your own name before we can pay you.',
        'Check your payout number',
        'We are sending your money. We will send you an SMS when it is paid.',
        'We could not send your money. Check your payout number, then tap Get paid again.',
        'We could not approve this application. Contact us on +260 962 663 638 for more information.',
        'Reason',
        'Your repayments',
        'Paid on',
        'Repayment',
        'Your payout number',
        'We pay your advances to this mobile money number. It must be registered in your own name.',
        'Your number',
        'You have not added a number yet.',
        'Being checked',
        'Checked',
        'Not in your name',
        'This number is registered in another name. Add a number in your own name.',
        'Add a number',
        'Use a different number',
        'Mobile money provider',
        'Choose a provider',
        'MTN',
        'Airtel',
        'Zamtel',
        'Mobile money number',
        'A Zambian number that starts with 07 or 09',
        'Save number',
        // Borrower email and login by email, PHASES.md P1-R5. Waiting for Innocent's approval.
        'Email address',
        'We send a code to this address to confirm it',
        'Confirm your email address',
        'Confirm email address',
        'We sent the same code to your email address. You can use either one.',
        'Add your email address',
        'We now send your codes by SMS and by email. Add an email address to continue. You can also use it to log in.',
        'Send code',
        'Mobile number or email address',
        'Enter your mobile number or email address and we will send you a code.',
        'If this account is registered, we sent a 6-digit code to its mobile number and confirmed email address. You entered',
        'Email address',
        // "Are you sure?" sentence, PHASES.md P1-R2. Approved by Innocent on 18 December 2026.
        'reject this offer',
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
