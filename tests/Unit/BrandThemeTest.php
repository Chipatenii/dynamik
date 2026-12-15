<?php

declare(strict_types=1);

// BRAND_UI.md section 2: only brand and approved functional colours. The theme in
// resources/css/app.css removes Tailwind's default palette, so a class such as
// bg-blue-500 builds nothing. These checks catch such classes, and inline hex
// colours, before they reach a screen.

/**
 * @return list<string>
 */
function frontendSourceFiles(): array
{
    $root = dirname(__DIR__, 2).'/resources';
    $files = [];

    foreach (['js', 'views'] as $dir) {
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/'.$dir, FilesystemIterator::SKIP_DOTS));

        foreach ($iterator as $file) {
            if ($file instanceof SplFileInfo && preg_match('/\.(tsx?|blade\.php)$/', $file->getFilename()) === 1) {
                $files[] = $file->getPathname();
            }
        }
    }

    return $files;
}

it('finds the frontend source files to check', function (): void {
    expect(frontendSourceFiles())->not->toBeEmpty();
});

it('uses no Tailwind default palette classes', function (): void {
    $palette = 'slate|gray|zinc|neutral|stone|red|orange|amber|yellow|lime|green|emerald|teal|cyan|sky|blue|indigo|violet|purple|fuchsia|pink|rose|black|white';
    $pattern = '/\b[a-z-]+-(?:'.$palette.')-\d{2,3}\b/';

    foreach (frontendSourceFiles() as $file) {
        preg_match_all($pattern, (string) file_get_contents($file), $matches);

        expect($matches[0])->toBe([], "Default palette class in {$file}");
    }
});

it('writes no hex colours inline in components', function (): void {
    foreach (frontendSourceFiles() as $file) {
        // Emails need inline colours, as mail apps ignore stylesheets. They are checked below.
        if (str_contains($file, '/resources/views/mail/')) {
            continue;
        }

        preg_match_all('/#[0-9a-fA-F]{6}\b|#[0-9a-fA-F]{3}\b/', (string) file_get_contents($file), $matches);

        expect($matches[0])->toBe([], "Inline hex colour in {$file}");
    }
});

// BRAND_UI.md section 5. One table implementation keeps header associations,
// actions and totals together when a list switches to cards.
it('uses the shared responsive component for tables on app screens', function (): void {
    $tables = [];

    foreach (frontendSourceFiles() as $file) {
        if (! str_ends_with($file, '.tsx')) {
            continue;
        }

        $source = (string) file_get_contents($file);
        if (preg_match('/<table[\s>]/', $source) === 1) {
            $tables[] = $file;
        }

        if (str_contains($source, 'ResponsiveTable')) {
            expect($source)->not->toMatch('/\boverflow-x-(auto|scroll)\b/', "Sideways scrolling in {$file}");
        }
    }

    expect($tables)->toBe([dirname(__DIR__, 2).'/resources/js/components/responsive-table.tsx']);
});

// BRAND_UI.md section 7: emails use the brand colours only.
it('uses only brand colours in emails', function (): void {
    $palette = ['#00885a', '#00704a', '#e6f4ee', '#75d0ff', '#eaf7ff', '#ffffff', '#10271f', '#4a5f57', '#d5deda', '#f6f8f7', '#b42318', '#93370d'];
    $views = glob(dirname(__DIR__, 2).'/resources/views/mail/*.blade.php') ?: [];

    expect($views)->not->toBeEmpty();

    foreach ($views as $file) {
        preg_match_all('/#[0-9a-fA-F]{6}\b|#[0-9a-fA-F]{3}\b/', (string) file_get_contents($file), $matches);

        expect(array_values(array_diff(array_map('strtolower', $matches[0]), $palette)))->toBe([], "Colour outside the brand in {$file}");
    }
});

it('defines every brand and functional colour token from BRAND_UI.md', function (): void {
    $css = strtolower((string) file_get_contents(dirname(__DIR__, 2).'/resources/css/app.css'));

    $tokens = [
        'emerald' => '#00885a',
        'emerald-dark' => '#00704a',
        'emerald-tint' => '#e6f4ee',
        'sky' => '#75d0ff',
        'sky-tint' => '#eaf7ff',
        'white' => '#ffffff',
        'ink' => '#10271f',
        'ink-muted' => '#4a5f57',
        'border' => '#d5deda',
        'surface' => '#f6f8f7',
        'danger' => '#b42318',
        'warning' => '#93370d',
    ];

    expect($css)->toContain('--color-*: initial;');

    foreach ($tokens as $name => $hex) {
        expect($css)->toContain("--color-{$name}: {$hex};");
    }

    preg_match_all('/--color-([a-z-]+):\s*#/', $css, $defined);

    expect($defined[1])->toEqualCanonicalizing(array_keys($tokens));
});
