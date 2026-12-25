<?php

declare(strict_types=1);

namespace App\Support;

use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\File;

/**
 * Makes a PDF when someone asks for it and sends it as a download. No copy is stored
 * (PHASES.md P2-12, Innocent, 25 December 2026).
 */
final class PdfDocument
{
    /**
     * @param  array<string, mixed>  $data
     */
    public static function download(string $view, array $data, string $filename): Response
    {
        File::ensureDirectoryExists(Config::string('dompdf.options.font_dir'), 0750);

        return new Response(Pdf::loadView($view, $data)->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * The colour tokens from the app's own theme, so PDFs use only the brand's colours
     * (BRAND_UI.md section 2).
     */
    public static function brandColours(): string
    {
        preg_match_all('/--color-[a-z-]+: #[0-9a-f]{6};/', File::get(resource_path('css/app.css')), $matches);

        return implode(' ', $matches[0]);
    }
}
