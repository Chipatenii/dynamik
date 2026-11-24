<?php

declare(strict_types=1);

return [

    // The private local disk, outside the web root (CLAUDE.md section 6, rule 14).
    'disk' => 'local',
    'directory' => 'kyc',

    /*
    |--------------------------------------------------------------------------
    | Documents needed at registration
    |--------------------------------------------------------------------------
    |
    | Confirmed by Innocent on 24 November 2026: an NRC copy as one file or front
    | and back, payslips for the last 3 months, bank statements for the last
    | 3 months in one to three files, and one proof of residence.
    |
    */

    'documents' => [
        'nrc' => ['min' => 1, 'max' => 2],
        'payslip' => ['min' => 3, 'max' => 3],
        'bank_statement' => ['min' => 1, 'max' => 3],
        'proof_of_residence' => ['min' => 1, 'max' => 1],
    ],

    // Confirmed by Innocent on 24 November 2026.
    'max_file_kilobytes' => 10240,
    'image_max_edge_pixels' => 2500,

    // Awaiting confirmation. Larger images are refused before they are decoded, so a
    // small file cannot claim a huge size and use up the server's memory.
    'image_max_megapixels' => 40,

    // Awaiting confirmation. How long a link to view a document keeps working.
    'link_minutes' => 5,

    // Uploads per user per hour (SECURITY.md item 7).
    'uploads_per_hour' => 20,

];
