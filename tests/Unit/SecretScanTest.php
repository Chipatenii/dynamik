<?php

declare(strict_types=1);

use Symfony\Component\Process\Process;

// SECURITY.md item 3: no secret in any file Git tracks, or would pick up with `git add .`.
// Innocent chose this built-in scan over installing gitleaks on 26 November 2026. It runs
// with every test run and sends nothing anywhere.

/**
 * Tracked files plus new files Git does not ignore.
 *
 * @return list<string>
 */
function repositoryFiles(): array
{
    $process = new Process(['git', 'ls-files', '-z', '--cached', '--others', '--exclude-standard'], siteRoot(''));
    $process->mustRun();

    return array_values(array_filter(
        explode("\0", $process->getOutput()),
        static fn (string $path): bool => $path !== '' && is_file(siteRoot($path)),
    ));
}

/**
 * Readable text files to scan. Pictures, fonts and PDFs are skipped. The common-password
 * list is a public word list, not secrets.
 *
 * @return array<string, string>
 */
function scannableFiles(): array
{
    $files = [];

    foreach (repositoryFiles() as $path) {
        if (preg_match('/\.(png|jpe?g|gif|ico|webp|pdf|woff2?|ttf|eot)$/i', $path) === 1
            || $path === 'resources/security/common-passwords.txt'
            || $path === 'tests/Unit/SecretScanTest.php') {
            continue;
        }

        $content = (string) file_get_contents(siteRoot($path));

        if (! str_contains($content, "\0")) {
            $files[$path] = $content;
        }
    }

    return $files;
}

it('scans the files Git would commit', function (): void {
    expect(repositoryFiles())->toContain('composer.json')->toContain('.env.example');
});

it('keeps every environment file out of Git except the example', function (): void {
    $envFiles = array_filter(repositoryFiles(), static fn (string $path): bool => preg_match('#(^|/)\.env(\..+)?$#', $path) === 1);

    expect(array_values($envFiles))->toBe(['.env.example']);
});

it('commits no database dumps or key files', function (): void {
    $risky = array_filter(repositoryFiles(), static fn (string $path): bool => preg_match('/\.(sql|dump|sqlite|pem|key|p12|pfx)$/i', $path) === 1);

    expect(array_values($risky))->toBe([]);
});

it('leaves every secret in the environment example empty', function (): void {
    preg_match_all('/^[ \t]*([A-Z0-9_]*(?:PASSWORD|SECRET|TOKEN|KEY)[A-Z0-9_]*)[ \t]*=[ \t]*(.*)$/m', (string) file_get_contents(siteRoot('.env.example')), $matches, PREG_SET_ORDER);

    expect($matches)->not->toBeEmpty();

    foreach ($matches as [, $name, $value]) {
        expect(trim($value))->toBeIn(['', 'null'], "{$name} in .env.example must be empty");
    }
});

it('contains no Laravel-style key that looks real', function (): void {
    foreach (scannableFiles() as $path => $content) {
        preg_match_all('#base64:([A-Za-z0-9+/]{40,}={0,2})#', $content, $matches);

        foreach ($matches[1] as $encoded) {
            // Fake keys in tests decode to readable words. A real key is random bytes.
            $decoded = (string) base64_decode($encoded, true);

            expect(ctype_print($decoded))->toBeTrue("{$path} holds a key that looks real");
        }
    }
});

it('contains no private keys or known token formats', function (): void {
    $patterns = [
        'private key' => '/-----BEGIN (?:RSA |EC |DSA |OPENSSH |PGP |ENCRYPTED )?PRIVATE KEY-----/',
        'AWS access key' => '/\bAKIA[0-9A-Z]{16}\b/',
        'GitHub token' => '/\bgh[pousr]_[A-Za-z0-9]{36,}\b/',
        'Slack token' => '/\bxox[abprs]-[A-Za-z0-9-]{10,}/',
        'Google API key' => '/\bAIza[0-9A-Za-z_-]{35}\b/',
        'Stripe live key' => '/\b[rs]k_live_[0-9A-Za-z]{16,}/',
        'JSON web token' => '/\beyJ[A-Za-z0-9_-]{10,}\.eyJ[A-Za-z0-9_-]{10,}\.[A-Za-z0-9_-]{10,}/',
        'password in a URL' => '#[a-z][a-z0-9+.-]*://[^/\s:@\'"]+:[^/\s:@\'"]+@#i',
    ];

    foreach (scannableFiles() as $path => $content) {
        foreach ($patterns as $name => $pattern) {
            expect(preg_match($pattern, $content))->toBe(0, "{$path} contains what looks like a {$name}");
        }
    }
});

/**
 * Every NAME=value where the name looks like a secret, so a second assignment on the same
 * line, or one in front of a command, is checked too. The value is read as the shell reads
 * it: up to its closing quote, or up to the next space.
 *
 * @return list<array{0: string, 1: string}> The name and the value without its quotes.
 */
function secretAssignments(string $content): array
{
    $name = '([A-Z0-9_]*(?:PASSWORD|SECRET|TOKEN|API_KEY)[A-Z0-9_]*)';
    $value = '("(?:[^"\\\\]|\\\\.)*"|\'[^\']*\'|\S*)';
    // At the start of a line, as before: NAME=value, NAME = value or export NAME=value. After
    // a space, semicolon, bracket or && only the shell's own form, with no spaces around the
    // equals sign, so a PHP constant such as const NAME = '...' is not mistaken for one.
    preg_match_all('/(?:^[ \t]*(?:export[ \t]+)?'.$name.'[ \t]*=[ \t]*|(?<=[\s;(&|])'.$name.'=)'.$value.'/m', $content, $matches, PREG_SET_ORDER);

    return array_map(static fn (array $match): array => [$match[1] !== '' ? $match[1] : $match[2], trim($match[3], "\"'")], $matches);
}

/**
 * Empty, null, or only a shell variable such as $app_pw or ${DB_APP_PASSWORD}: the server
 * scripts pass secrets along this way, and the secret itself is never in the file. Anything
 * else, a default such as ${X:-value} included, counts as a secret.
 */
function isSafeSecretValue(string $value): bool
{
    return in_array($value, ['', 'null'], true)
        || preg_match('/^\$(?:[A-Za-z_][A-Za-z0-9_]*|\{[A-Za-z_][A-Za-z0-9_]*\})$/', $value) === 1;
}

it('sets no secret value in an environment-style line', function (): void {
    foreach (scannableFiles() as $path => $content) {
        foreach (secretAssignments($content) as [$name, $value]) {
            expect(isSafeSecretValue($value))->toBeTrue("{$path} sets {$name}");
        }
    }
});

it('catches the secrets it is meant to catch', function (): void {
    // Built at run time, so this file itself never holds a matching value.
    $realKey = 'base64:'.base64_encode(random_bytes(32));
    $fakeKey = 'base64:'.base64_encode('tests-only-key-that-is-not-real-0000');
    $privateKey = '-----BEGIN '.'PRIVATE KEY-----';

    expect(ctype_print((string) base64_decode(substr($realKey, 7), true)))->toBeFalse()
        ->and(ctype_print((string) base64_decode(substr($fakeKey, 7), true)))->toBeTrue()
        ->and(preg_match('/-----BEGIN (?:RSA |EC |DSA |OPENSSH |PGP |ENCRYPTED )?PRIVATE KEY-----/', $privateKey))->toBe(1)
        ->and(preg_match('/^[ \t]*(?:export[ \t]+)?([A-Z0-9_]*(?:PASSWORD|SECRET|TOKEN|API_KEY)[A-Z0-9_]*)[ \t]*=[ \t]*(.*)$/m', 'SMS_API_KEY=abc123'))->toBe(1);
});

// The environment-line check: a value written into a file is caught wherever it sits on the
// line, and only a bare variable reference or an empty value passes.
it('catches a secret value written into an environment-style line', function (string $line, bool $safe): void {
    $assignments = secretAssignments($line);

    expect($assignments)->not->toBeEmpty()
        ->and(array_reduce($assignments, static fn (bool $carry, array $pair): bool => $carry && isSafeSecretValue($pair[1]), true))->toBe($safe);
})->with([
    'a plain value' => ['SMS_API_KEY=abc123', false],
    'an exported value' => ['export DB_PASSWORD=hunter2', false],
    'a quoted value before a command' => ['PGPASSWORD="hunter2" psql -h 127.0.0.1', false],
    'a value after another command' => ['cd /srv && APP_TOKEN=abc123', false],
    'a second value on the line' => ['A_PASSWORD="" B_PASSWORD=hunter2', false],
    'a default value' => ['DB_PASSWORD=${DB_PASSWORD:-hunter2}', false],
    'a single-quoted value' => ["MAIL_PASSWORD='hunter2'", false],
    'an empty value' => ['DB_PASSWORD=', true],
    'null' => ['DB_PASSWORD=null', true],
    'a variable' => ['DB_PASSWORD=$DB_APP_PASSWORD', true],
    'a quoted variable before a command' => ['PGPASSWORD="$MIGRATE_DB_PASSWORD" psql -h 127.0.0.1', true],
    'a braced variable' => ['MIGRATE_DB_PASSWORD="${DB_MIGRATE_PASSWORD}"', true],
    'two empty values' => ['DB_APP_PASSWORD="" DB_MIGRATE_PASSWORD=""', true],
]);
