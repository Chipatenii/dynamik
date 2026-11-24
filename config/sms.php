<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | SMS driver
    |--------------------------------------------------------------------------
    |
    | One SmsGateway interface with a driver behind it (SYSTEM_DESIGN.md
    | section 1). No provider is chosen yet.
    |
    | "unconfigured"  Refuses to send. The default, so nothing goes out by accident.
    | "local-screen"  Local development only. Codes are shown on screen, never sent
    |                 or logged. The app refuses to start with it outside APP_ENV=local.
    | "fake"          Tests only. Keeps messages in memory.
    |
    */

    'driver' => env('SMS_DRIVER', 'unconfigured'),

    // BRAND_UI.md section 7.
    'sender_id' => 'DYNAMIK',

    // OTP codes use their own queue so reminders never delay a login (SYSTEM_DESIGN.md section 7).
    'otp_queue' => 'high',

];
