<?php

declare(strict_types=1);

namespace App\Domain\Identity\Support;

use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Support\Facades\Config;
use PragmaRX\Google2FA\Google2FA;
use RuntimeException;

/**
 * Authenticator-app codes for staff (SECURITY.md item 2). Everything runs on the server:
 * the QR code is drawn here and no outside service sees the secret.
 */
final readonly class TwoFactor
{
    private const ISSUER = 'Dynamik Credit Solutions';

    private const RECOVERY_CODE_COUNT = 8;

    public function __construct(private Google2FA $google2fa) {}

    public function newSecret(): string
    {
        return $this->google2fa->generateSecretKey(32);
    }

    /**
     * The QR code staff scan with their authenticator app, as an image address the page
     * can show without running any script.
     */
    public function qrCodeDataUri(string $email, #[\SensitiveParameter] string $secret): string
    {
        $url = $this->google2fa->getQRCodeUrl(self::ISSUER, $email, $secret);
        $svg = (new Writer(new ImageRenderer(new RendererStyle(192, 1), new SvgImageBackEnd)))->writeString($url);

        return 'data:image/svg+xml;base64,'.base64_encode($svg);
    }

    /**
     * The 30-second step a correct code belongs to, or null for a wrong code. A code is
     * accepted for up to 30 seconds either side of now, and only if it is newer than the
     * last code used, so each code works once.
     */
    public function verify(#[\SensitiveParameter] string $secret, #[\SensitiveParameter] string $code, ?int $lastTimestep): ?int
    {
        if (preg_match('/^\d{6}$/', $code) !== 1) {
            return null;
        }

        $timestep = $this->google2fa->verifyKeyNewer($secret, $code, $lastTimestep ?? 0, 1);

        return is_int($timestep) ? $timestep : null;
    }

    /**
     * New one-time recovery codes, shown to the staff member once.
     *
     * @return list<string>
     */
    public function newRecoveryCodes(): array
    {
        $codes = [];

        for ($i = 0; $i < self::RECOVERY_CODE_COUNT; $i++) {
            $code = bin2hex(random_bytes(5));
            $codes[] = substr($code, 0, 5).'-'.substr($code, 5);
        }

        return $codes;
    }

    /**
     * Recovery codes are stored only as keyed hashes (SECURITY.md item 11). They are long
     * and random, so a keyed hash is enough and keeps checking fast.
     */
    public function hashRecoveryCode(#[\SensitiveParameter] string $code): string
    {
        return hash_hmac('sha256', strtolower(trim($code)), $this->key());
    }

    private function key(): string
    {
        $key = Config::string('app.key');

        if ($key === '') {
            throw new RuntimeException('APP_KEY is not set.');
        }

        return str_starts_with($key, 'base64:') ? (string) base64_decode(substr($key, 7), true) : $key;
    }
}
