<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | SMS driver
    |--------------------------------------------------------------------------
    |
    | One SmsGateway interface with a driver behind it (SYSTEM_DESIGN.md
    | section 1). The provider is ExciteSMS, hosted in Zambia (4 December 2026).
    |
    | "excitesms"     Sends through ExciteSMS. Needs EXCITESMS_API_KEY in the server .env.
    | "unconfigured"  Refuses to send. The default, so nothing goes out by accident.
    | "local-screen"  Local development only. Codes are shown on screen, never sent
    |                 or logged. The app refuses to start with it outside APP_ENV=local.
    | "fake"          Tests only. Keeps messages in memory.
    |
    */

    'driver' => env('SMS_DRIVER', 'unconfigured'),

    // BRAND_UI.md section 7. ExciteSMS sends only an approved sender name, and DYNAMIK is not
    // approved yet, with no temporary name (Innocent, 11 December 2026). An empty
    // SMS_SENDER_ID= in .env leaves the name out, so ExciteSMS uses the account's default.
    // Without the line, DYNAMIK is sent.
    'sender_id' => env('SMS_SENDER_ID', 'DYNAMIK'),

    // OTP codes use their own queue so reminders never delay a login (SYSTEM_DESIGN.md section 7).
    'otp_queue' => 'high',

    // After this many failed sends in a row, borrower codes go by email only for this many
    // minutes, then SMS is tried again (Innocent, 29 December 2026).
    'pause_codes' => [
        'after_failures' => 3,
        'minutes' => 10,
    ],

    // ExciteSMS v3 REST API (https://excitesms.com/developer). The key lives only in the
    // server .env (SECURITY.md item 3).
    'excitesms' => [
        'base_url' => 'https://gateway.excitesms.com/api/v3',
        'api_key' => env('EXCITESMS_API_KEY'),
        'timeout_seconds' => 15,
    ],

    // ExciteSMS has no delivery callbacks, so CheckSmsDelivery asks after each SMS, at these
    // minutes after sending, until it is delivered (SYSTEM_DESIGN.md section 7).
    'delivery_checks_after_minutes' => [5, 30],

];
