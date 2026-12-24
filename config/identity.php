<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | NRC hash key
    |--------------------------------------------------------------------------
    |
    | Key for the keyed hash that lets duplicate NRC checks run without
    | decrypting (CLAUDE.md section 6, rule 12). Generate it once per
    | environment and never change it, or existing hashes stop matching.
    |
    */

    'nrc_hash_key' => env('NRC_HASH_KEY'),

    /*
    |--------------------------------------------------------------------------
    | SMS codes
    |--------------------------------------------------------------------------
    |
    | Codes for sign-up, password reset and login on a new device. Values
    | confirmed by Innocent on 24 November 2026.
    |
    */

    'otp' => [
        'digits' => 6,
        'expires_after_minutes' => 10,
        'max_wrong_tries' => 5,
        'resend_after_seconds' => 60,
        'max_codes_per_number' => 3,
        'max_codes_per_visitor' => 10,
        'limit_window_minutes' => 15,
    ],

    // PHASES.md P1-R5: borrowers give an email address, get every code by SMS and email, and
    // can log in with either. Off until Infratel confirms Zambian hosting and SMTP access
    // (SYSTEM_DESIGN.md section 10, question 5). Needs MAIL_MAILER=smtp on a server.
    'email_codes' => (bool) env('EMAIL_CODES_ENABLED', false),

    'trusted_device_days' => 90,

    // Confirmed by Innocent on 24 November 2026.
    'password_min_length' => 10,

    // SECURITY.md item 2: after 5 failed logins the account is locked for 15 minutes
    // and the account holder is told by SMS. Failures count within the lock window.
    'lockout' => [
        'max_failures' => 5,
        'minutes' => 15,
    ],

    // SECURITY.md item 2: a portal signs its user out after this many minutes without a
    // request to it. The page warns this many seconds before (PHASES.md P1-R3, Innocent,
    // 18 Dec 2026). SESSION_LIFETIME (60) still ends any session idle for longer.
    'idle_minutes' => [
        'staff' => 30,
        'employer' => 30,
        'borrower' => 60,
    ],
    'idle_warning_seconds' => 120,

];
