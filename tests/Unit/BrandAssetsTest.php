<?php

declare(strict_types=1);

// BRAND_UI.md section 1: the app loads logos only from public/brand/, and those
// copies must be identical to the master files in the project root.

const BRAND_LOGO_MASTERS = [
    'dynamik-logo-primary.png',
    'dynamik-logo-primary.svg',
    'dynamik-mark-colour.png',
    'dynamik-mark-white-on-emerald.png',
];

function projectPath(string $path): string
{
    return dirname(__DIR__, 2).'/'.$path;
}

it('serves an unchanged copy of each logo master', function (string $file): void {
    $master = projectPath($file);
    $copy = projectPath('public/brand/'.$file);

    expect($master)->toBeFile()
        ->and($copy)->toBeFile()
        ->and(hash_file('sha256', $copy))->toBe(hash_file('sha256', $master));
})->with(BRAND_LOGO_MASTERS);

it('keeps nothing but the logo masters in public/brand', function (): void {
    $files = array_values(array_diff(scandir(projectPath('public/brand')) ?: [], ['.', '..']));
    sort($files);

    $expected = BRAND_LOGO_MASTERS;
    sort($expected);

    expect($files)->toBe($expected);
});
