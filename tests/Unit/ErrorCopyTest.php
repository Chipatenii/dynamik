<?php

declare(strict_types=1);

// The error page wording is not in CONTENT.md, so every string is listed here and was
// shown to Innocent (CLAUDE.md section 6A, rule 10; SECURITY.md item 12).

it('uses only the listed wording on the error pages', function (): void {
    expect(typescriptStrings('resources/js/content/errors.ts'))->toEqualCanonicalizing([
        'Reference',
        'Go to the home page',
        'Try again in',
        'minute.',
        'minutes.',
        'You cannot open this page',
        'Your account does not have access to this page.',
        'We cannot find this page',
        'Check the address, or start again from the home page.',
        'This page has expired',
        'Go back, refresh the page and try again.',
        'Too many attempts',
        'Wait a few minutes, then try again.',
        'Something went wrong',
        'We could not finish this request. Try again in a few minutes.',
        'Dynamik is briefly unavailable',
        'Try again in a few minutes.',
    ]);
});

it('keeps error headings and buttons free of banned punctuation', function (): void {
    preg_match_all(
        '/(heading|homeButton|reference)\s*:\s*\'(.*?)\'/',
        (string) file_get_contents(siteRoot('resources/js/content/errors.ts')),
        $matches,
        PREG_SET_ORDER,
    );

    expect($matches)->toHaveCount(8);

    foreach ($matches as [, $key, $text]) {
        expect($text)->not->toMatch('/[:;!|\/\\\\.]|\x{2013}|\x{2014}|\x{2026}/u', "{$key}: {$text}")
            ->and($text)->not->toBe(mb_strtoupper($text));
    }
});
