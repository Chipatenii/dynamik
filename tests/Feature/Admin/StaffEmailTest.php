<?php

declare(strict_types=1);

use App\Domain\Identity\Mail\PortalAccountLocked;
use App\Domain\Identity\Mail\PortalPasswordLink;

// BRAND_UI.md section 7: staff emails carry the company footer from CONTENT.md section 10.

it('writes the password link email with its button and the company footer', function (): void {
    $html = (new PortalPasswordLink('Test Officer', 'https://dynamik.co.zm/admin/reset-password/fake-token?email=officer%40example.com', true))->render();

    expect($html)->toContain('Hello Test Officer,')
        ->toContain('href="https://dynamik.co.zm/admin/reset-password/fake-token?email=officer%40example.com"')
        ->toContain('Set your password')
        ->toContain('expires in 30 minutes')
        ->toContain('Dynamik Credit Solutions Limited')
        // PHASES.md P1-R4: the footer says what the company is (client, 19 December 2026).
        ->toContain('Dynamik Credit Solutions Limited is a Digital Financial Services Provider.')
        ->toContain('Plot 14956, Sesheke Road, Minsundu, Ndola, Zambia')
        ->toContain('+260 962 663 638 and +260 977 183 840')
        ->toContain('info@dynamik.co.zm');
});

it('writes the lockout email with no link to follow', function (): void {
    $html = (new PortalAccountLocked('Test Officer', 5, 15))->render();

    expect($html)->toContain('There were 5 failed attempts')
        ->toContain('paused for 15 minutes')
        ->not->toContain('<a ');
});

it('gives staff emails plain subjects', function (): void {
    foreach ([(new PortalPasswordLink('A', 'https://x', true))->envelope()->subject, (new PortalPasswordLink('A', 'https://x', false))->envelope()->subject, (new PortalAccountLocked('A', 5, 15))->envelope()->subject] as $subject) {
        expect($subject)->not->toMatch('/[:;!|]|\x{2013}|\x{2014}/u');
    }
});
