<?php

declare(strict_types=1);

// CONTENT.md section 0 and PHASES.md P1-R4: under the new Bank of Zambia Act, Dynamik is "a
// Digital Financial Services Provider" (client, 19 December 2026). No text users see calls it
// a money lender or a lender. Internal names such as the pending_lender status may stay, as
// long as their labels never say it.

/**
 * Every string a person can see: the website, portal and email text files.
 *
 * @return list<string>
 */
function userFacingStrings(): array
{
    $strings = [];

    foreach (glob(siteRoot('resources/js/content/*.ts')) ?: [] as $file) {
        array_push($strings, ...typescriptStrings(substr($file, strlen(siteRoot('')))));
    }

    foreach (glob(siteRoot('lang/en/*.php')) ?: [] as $file) {
        $values = require $file;
        array_walk_recursive($values, static function (mixed $value) use (&$strings): void {
            if (is_string($value)) {
                $strings[] = $value;
            }
        });
    }

    return $strings;
}

it('reads the text users see', function (): void {
    expect(count(userFacingStrings()))->toBeGreaterThan(500);
});

it('never calls Dynamik a money lender or a lender', function (): void {
    foreach (userFacingStrings() as $string) {
        expect($string)->not->toMatch('/money[\s-]*lend|\blenders?\b/i', "Uses a word the client replaced: {$string}");
    }
});

it('describes Dynamik in the words the client gave', function (): void {
    $sentence = 'Dynamik Credit Solutions Limited is a Digital Financial Services Provider';

    /** @var array<string, string> $company */
    $company = require siteRoot('lang/en/company.php');

    expect((string) file_get_contents(siteRoot('resources/js/content/site.ts')))->toContain($sentence)
        ->and($company['description'])->toBe("{$sentence}.");
});
