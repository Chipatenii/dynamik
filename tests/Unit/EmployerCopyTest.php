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
})->with(['employer', 'estimator', 'monitoring']);
