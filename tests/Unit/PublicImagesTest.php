<?php

declare(strict_types=1);

it('provides smaller WebP candidates at the advertised widths for each public introduction', function (): void {
    $pages = glob(siteRoot('resources/js/pages/public/*.tsx')) ?: [];
    $photos = [];

    foreach ($pages as $page) {
        preg_match_all('~image="/images/([^/"]+\.webp)"~', (string) file_get_contents($page), $matches);
        $photos = array_merge($photos, $matches[1]);
    }

    expect($photos)->not->toBeEmpty();

    foreach (array_unique($photos) as $name) {
        $original = siteRoot('public/images/'.$name);
        expect($original)->toBeFile();

        foreach ([480, 768, 1200] as $width) {
            $file = $width === 1200 ? $original : siteRoot("public/images/{$width}/{$name}");
            expect($file)->toBeFile();
            $size = getimagesize($file);
            expect($size)->toBeArray()
                ->and($size[0])->toBe($width)
                ->and($size[1])->toBe(intdiv($width * 2, 3))
                ->and($size[2])->toBe(IMAGETYPE_WEBP);

            if ($width !== 1200) {
                expect(filesize($file))->toBeLessThan(filesize($original));
            }
        }
    }
});
