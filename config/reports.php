<?php

declare(strict_types=1);

// The staff reports (PHASES.md P2-14).

return [

    'per_page' => 50,

    // The most rows one download may hold, so a file is always made well inside the server's
    // memory and time limits. Staff choose a shorter period or one employer for the rest.
    'max_rows' => [
        // About 10 seconds on a busy four-core machine.
        'excel' => 3000,
        // Laying out a PDF table is slow work on a busy server, so this is far lower.
        'pdf' => 100,
    ],

];
