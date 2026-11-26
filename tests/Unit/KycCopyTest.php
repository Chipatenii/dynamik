<?php

declare(strict_types=1);

// The documents screen's wording is not in CONTENT.md, so every string is listed here and
// was shown to Innocent (CLAUDE.md section 6A, rule 10).

it('uses only the listed wording on the documents screens', function (): void {
    expect(typescriptStrings('resources/js/content/kyc.ts'))->toEqualCanonicalizing([
        'Your documents',
        'Upload clear copies of these documents so we can confirm who you are. This is our Know Your Customer (KYC) check.',
        'You can leave this page and finish later. Your files are saved.',
        'Complete',
        'Still needed',
        'Choose a file',
        'PDF, JPEG or PNG, up to',
        'MB.',
        'File',
        'Uploaded on',
        'Reason',
        'Download file',
        'Remove file',
        'National Registration Card (NRC)',
        'A copy of your NRC as one file, or the front and back as two files.',
        'Upload NRC',
        'Payslips',
        'Your payslips for the last 3 months, one file for each month.',
        'Upload payslip',
        'Bank statements',
        'Your bank statements for the last 3 months, in 1 to 3 files.',
        'Upload bank statement',
        'Proof of residence',
        'One document that shows where you live.',
        'Upload proof of residence',
        'Waiting for review',
        'Accepted',
        'Not accepted',
        'Not submitted',
        'Under review',
        'Approved',
        'Not accepted',
        'Upload every document below. We review them once they are all here.',
        'We have all your documents and are reviewing them.',
        'Your documents are approved.',
        'Some of your files were not accepted. Replace the files marked Not accepted.',
        'Your documents',
        'Upload your documents so we can confirm who you are.',
        'We are reviewing your documents.',
        'Your documents are approved.',
        'Some of your files were not accepted. Replace them so we can finish our check.',
        'Upload your documents',
        'View your documents',
        'View your documents',
        'Replace files',
    ]);
});

it('keeps document headings, labels and buttons free of banned punctuation', function (): void {
    preg_match_all(
        '/(heading|button|Label|label|download|remove|complete|needed|not_submitted|submitted|approved|rejected|pending|accepted)\s*:\s*\'(.*?)\'/',
        (string) file_get_contents(siteRoot('resources/js/content/kyc.ts')),
        $matches,
        PREG_SET_ORDER,
    );

    expect($matches)->not->toBeEmpty();

    foreach ($matches as [, $key, $text]) {
        expect($text)->not->toMatch('/[:;!|\/\\\\]|\x{2013}|\x{2014}|\x{2026}/u', "{$key}: {$text}")
            ->and($text)->not->toBe(mb_strtoupper($text));
    }
});

it('writes every KYC server message as a plain sentence', function (): void {
    /** @var array<string, string> $messages */
    $messages = require siteRoot('lang/en/kyc.php');

    foreach ($messages as $key => $message) {
        expect($message)->not->toMatch('/[;!|]|:(?![a-z])|\x{2013}|\x{2014}|\x{2026}/u', $key)
            ->and($message)->toEndWith('.');
    }
});
