<?php

declare(strict_types=1);

// CLAUDE.md section 6A, rule 5 and CONTENT.md: website text matches CONTENT.md word for
// word, with nothing added and nothing left out. All of it lives in
// resources/js/content/site.ts, so these checks read that file and CONTENT.md directly.
// siteRoot(), collapseSpaces() and typescriptStrings() are in tests/Helpers.php.

/**
 * Text from CONTENT.md sections 1 to 10 (the website, PHASES.md P1-03), split into the
 * pieces a page shows. Notes for developers, CONTENT.md's own labels such as
 * "Heading:" and table pointers such as "See list below" are left out.
 *
 * @return list<string>
 */
function websiteContent(): array
{
    $markdown = (string) file_get_contents(siteRoot('CONTENT.md'));
    $start = (int) strpos($markdown, "\n## 1. Home");
    $end = (int) strpos($markdown, "\n## 11.");
    $pieces = [];

    foreach (explode("\n", substr($markdown, $start, $end - $start)) as $line) {
        $line = trim($line);

        if ($line === '' || $line === '---' || str_starts_with($line, '>') || preg_match('/^\|[\s|:-]+\|$/', $line) === 1) {
            continue;
        }

        if (preg_match('/^#{2,3} (?:\d+\. )?(.+)$/', $line, $heading) === 1) {
            $pieces[] = $heading[1];

            continue;
        }

        if (str_starts_with($line, '|')) {
            array_push($pieces, ...array_map(trim(...), explode('|', trim($line, '|'))));

            continue;
        }

        if (str_starts_with($line, 'Links:')) {
            array_push($pieces, ...array_map(trim(...), explode(',', substr($line, strlen('Links:')))));

            continue;
        }

        $line = (string) preg_replace('/^(?:- |\d+\. )/', '', $line);

        if (preg_match('/^\*\*(.+?)\*\*\s*(.*)$/', $line, $bold) === 1) {
            $pieces[] = rtrim($bold[1], ':');
            $pieces[] = $bold[2];

            continue;
        }

        $pieces[] = $line;
    }

    $notShown = ['', 'Hero', 'Introduction', 'Heading', 'Text', 'Primary button', 'Secondary button', 'Button', 'Footer', 'See list below', 'Name', 'Role'];

    return array_values(array_filter($pieces, static fn (string $piece): bool => ! in_array($piece, $notShown, true)));
}

it('reads text from both files', function (): void {
    expect(typescriptStrings('resources/js/content/site.ts'))->not->toBeEmpty()
        ->and(websiteContent())->not->toBeEmpty();
});

it('takes every string in site.ts from CONTENT.md', function (): void {
    $content = collapseSpaces(str_replace('**', '', (string) file_get_contents(siteRoot('CONTENT.md'))));

    foreach (typescriptStrings('resources/js/content/site.ts') as $string) {
        expect(str_contains($content, collapseSpaces($string)))->toBeTrue("Not in CONTENT.md: {$string}");
    }
});

it('shows all of CONTENT.md sections 1 to 10', function (): void {
    $site = collapseSpaces(implode(' ', typescriptStrings('resources/js/content/site.ts')));

    foreach (websiteContent() as $piece) {
        expect(str_contains($site, collapseSpaces($piece)))->toBeTrue("Missing from site.ts: {$piece}");
    }
});

it('uses only the listed interface wording in ui.ts', function (): void {
    expect(typescriptStrings('resources/js/content/ui.ts'))->toEqualCanonicalizing([
        // Password field button, approved by Innocent on 29 December 2026.
        'Show password',
        'Hide password',
        // The wait for a new code, already approved in lang/en/borrower.php.
        'You can ask for a new code in {count} second.',
        'You can ask for a new code in {count} seconds.',
        'Too many codes were sent. Try again in {count} minute.',
        'Too many codes were sent. Try again in {count} minutes.',
        // Loan estimator wording approved by Innocent on 24 November 2026.
        'Loan estimator',
        'Amount',
        'Repayment date',
        'Calculate charges',
        'ZMW',
        // PHASES.md, note on P1-04.
        'Indicative only',
        // Approved by Innocent on 24 November 2026.
        'We could not work out the charges. Try again in a minute.',
        'Skip to main content',
        'Open menu',
        'Close menu',
        'Status',
        'Close filters',
        // The header's loans group and button, from Innocent on 2 December 2026.
        'Our loans',
        'Apply',
        'Main',
        'Footer',
        // P1-C3 estimator fields. Approved by Innocent on 14 December 2026.
        'Repayment period',
        'month',
        'months',
        'Your payday',
        'Choose a day',
        'The day of the month your salary is paid',
        'Estimate charges',
        'Payroll',
        'Direct settlement',
        'Individual',
        'Business',
        'View required documents',
        'Close list',
        'Employees',
        'Human resources',
        'How do you assess my application?',
        'How do you check my identity?',
        'How do you handle my information?',
        'How do you keep collections fair?',
        // PHASES.md P1-R2 and P1-R3. Approved by Innocent on 18 December 2026.
        'Are you sure?',
        'You are about to {action} for {name}.',
        'You are about to {action}.',
        'This cannot be undone.',
        'Go back',
        'You will be signed out soon',
        'For your security, you will be signed out in {minutes} minutes because there has been no activity.',
        'Stay signed in',
        'Sign out',
        'You were signed out after {minutes} minutes without activity. Sign in again to continue.',
        'Menu',
        'Estimate your repayment',
        'Employer login',
    ]);
});

it('keeps headings, labels and buttons free of banned punctuation', function (): void {
    foreach (['resources/js/content/site.ts', 'resources/js/content/ui.ts'] as $file) {
        preg_match_all(
            '/(\w*(?:heading|Heading|title|Title|label|Label|button|Button|Column))\s*:\s*([\'"])(.*?)\2/',
            (string) file_get_contents(siteRoot($file)),
            $matches,
            PREG_SET_ORDER,
        );

        expect($matches)->not->toBeEmpty();

        foreach ($matches as [, $key, , $text]) {
            expect($text)->not->toMatch('/[:;!|\/\\\\]|\x{2013}|\x{2014}|\x{2026}/u', "{$file} {$key}: {$text}")
                ->and($text)->not->toBe(mb_strtoupper($text), "{$file} {$key} is in capitals: {$text}");
        }
    }
});

it('has no exclamation marks in any text', function (): void {
    foreach (['resources/js/content/site.ts', 'resources/js/content/ui.ts'] as $file) {
        foreach (typescriptStrings($file) as $string) {
            expect($string)->not->toContain('!');
        }
    }
});

it('uses no dashes, ellipses, arrows, ticks, bullets or emoji in the interface', function (): void {
    $banned = '/[\x{2013}\x{2014}\x{2026}\x{2190}-\x{21FF}\x{2022}\x{00B7}\x{2600}-\x{27BF}\x{1F300}-\x{1FAFF}]/u';
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(siteRoot('resources'), FilesystemIterator::SKIP_DOTS));
    $checked = 0;

    foreach ($files as $file) {
        if ($file instanceof SplFileInfo && preg_match('/\.(tsx?|blade\.php)$/', $file->getFilename()) === 1) {
            $checked++;
            expect((string) file_get_contents($file->getPathname()))->not->toMatch($banned, $file->getPathname());
        }
    }

    expect($checked)->toBeGreaterThan(0);
});

it('counts down with the same sentences the server sends', function (): void {
    $lang = require dirname(__DIR__, 2).'/lang/en/borrower.php';
    $strings = typescriptStrings('resources/js/content/ui.ts');

    foreach (['code_too_soon' => ':seconds', 'code_too_many' => ':minutes'] as $key => $placeholder) {
        foreach (explode('|', $lang[$key]) as $sentence) {
            expect($strings)->toContain(str_replace($placeholder, '{count}', $sentence));
        }
    }
});
