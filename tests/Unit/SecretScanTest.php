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

it('sets no secret value in an environment-style line', function (): void {
    foreach (scannableFiles() as $path => $content) {
        preg_match_all('/^[ \t]*(?:export[ \t]+)?([A-Z0-9_]*(?:PASSWORD|SECRET|TOKEN|API_KEY)[A-Z0-9_]*)[ \t]*=[ \t]*(.*)$/m', $content, $matches, PREG_SET_ORDER);

        foreach ($matches as [, $name, $value]) {
            expect(trim($value, " \t\"'"))->toBeIn(['', 'null'], "{$path} sets {$name}");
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
