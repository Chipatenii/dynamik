<?php

declare(strict_types=1);

// PDFs for borrowers (PHASES.md P2-12 and P2-16). Locked down: no remote files, scripts or
// PHP, and only the fonts and the logo can be read from disk.

return [

    'show_warnings' => false,

    'public_path' => null,

    'convert_entities' => true,

    'options' => [
        // Font measurements dompdf works out once and reuses. App\Support\PdfDocument creates it.
        'font_dir' => storage_path('framework/cache/pdf-fonts'),
        'font_cache' => storage_path('framework/cache/pdf-fonts'),
        'temp_dir' => sys_get_temp_dir(),
        'chroot' => [resource_path('fonts'), public_path('brand')],
        'allowed_protocols' => [
            // The signature on closure letters, which is on the private disk.
            'data://' => ['rules' => []],
            'file://' => ['rules' => []],
        ],
        'artifactPathValidation' => null,
        'log_output_file' => null,
        'enable_font_subsetting' => true,
        'pdf_backend' => 'CPDF',
        'default_media_type' => 'print',
        'default_paper_size' => 'a4',
        'default_paper_orientation' => 'portrait',
        'default_font' => 'open sans',
        'dpi' => 96,
        'enable_php' => false,
        'enable_javascript' => false,
        'enable_remote' => false,
        'allowed_remote_hosts' => [],
        'font_height_ratio' => 1.1,
        'enable_html5_parser' => true,
    ],

];
