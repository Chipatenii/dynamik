<?php

declare(strict_types=1);

namespace App\Support;

use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\View;
use InvalidArgumentException;
use RuntimeException;

/**
 * Makes a PDF when someone asks for it and sends it as a download. No copy is stored
 * (PHASES.md P2-12, Innocent, 25 December 2026).
 */
final class PdfDocument
{
    /**
     * @param  view-string  $view
     * @param  array<string, mixed>  $data
     */
    public static function download(string $view, array $data, string $filename, bool $landscape = false): Response
    {
        File::ensureDirectoryExists(Config::string('dompdf.options.font_dir'), 0750);

        return new Response(Pdf::loadHTML(self::html($view, $data))->setPaper('a4', $landscape ? 'landscape' : 'portrait')->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * Without the blank space between tags, which the PDF library lays out as if it were text,
     * and with the quick copy of the logo in place of the master.
     *
     * @param  view-string  $view
     * @param  array<string, mixed>  $data
     */
    private static function html(string $view, array $data): string
    {
        $html = (string) preg_replace('/>\s+</', '><', View::make($view, $data)->render());

        return str_replace('src="'.e(self::logoPath()).'"', 'src="'.self::logo().'"', $html);
    }

    /**
     * A colour token from the app's own theme, so PDFs use only the brand's colours
     * (BRAND_UI.md section 2). Written into the styles as it is, because CSS variables double
     * the time a long table takes.
     */
    public static function colour(string $token): string
    {
        if (preg_match("/--color-{$token}: (#[0-9a-f]{6});/", File::get(resource_path('css/app.css')), $match) !== 1) {
            throw new InvalidArgumentException("The theme has no {$token} colour.");
        }

        return $match[1];
    }

    public static function logoPath(): string
    {
        return public_path('brand/dynamik-logo-primary.png');
    }

    /**
     * The master logo laid on white, as a data URI. The page is white, so it looks the same,
     * but the PDF library takes many seconds over a transparent image. Made once for each
     * version of the master and kept in the private cache.
     */
    private static function logo(): string
    {
        $master = File::get(self::logoPath());
        $copy = Config::string('dompdf.options.font_dir').'/logo-'.hash('sha256', $master).'.png';

        if (! File::exists($copy)) {
            File::ensureDirectoryExists(dirname($copy), 0750);
            File::replace($copy, self::onWhite($master));
        }

        return 'data:image/png;base64,'.base64_encode(File::get($copy));
    }

    private static function onWhite(string $png): string
    {
        $image = imagecreatefromstring($png);

        if ($image === false) {
            throw new RuntimeException('The logo could not be read.');
        }

        $page = imagecreatetruecolor(imagesx($image), imagesy($image));
        imagefill($page, 0, 0, (int) imagecolorallocate($page, 255, 255, 255));
        imagecopy($page, $image, 0, 0, 0, 0, imagesx($image), imagesy($image));
        ob_start();
        imagepng($page);

        return (string) ob_get_clean();
    }
}
