<?php

declare(strict_types=1);

namespace App\Domain\Notifications\Gateways;

use App\Domain\Notifications\Contracts\SmsDeliveryStatus;
use App\Domain\Notifications\Contracts\SmsGateway;
use App\Domain\Notifications\Exceptions\SmsProviderError;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;

/**
 * ExciteSMS (Palnet Solutions, Lusaka), the SMS provider chosen on 4 December 2026, through
 * its v3 REST API (https://excitesms.com/developer, PHASES.md P1-11). It receives only the
 * number and the text (SYSTEM_DESIGN.md section 8).
 */
final class ExciteSmsGateway implements SmsDeliveryStatus, SmsGateway
{
    /**
     * The GSM 03.38 characters a plain SMS can carry, including the extension set. Any other
     * character makes the whole message Unicode (ExciteSMS, message length and encoding).
     */
    private const GSM_7 = "@£\$¥èéùìòÇ\nØø\rÅåΔ_ΦΓΛΩΠΨΣΘΞÆæßÉ !\"#¤%&'()*+,-./0123456789:;<=>?¡ABCDEFGHIJKLMNOPQRSTUVWXYZÄÖÑÜ§¿abcdefghijklmnopqrstuvwxyzäöñüà^{}\\[~]|€";

    public function send(#[\SensitiveParameter] string $phone, #[\SensitiveParameter] string $message): string
    {
        // Left out while no sender name is approved, so ExciteSMS uses the account's default.
        $sender = Config::get('sms.sender_id');

        // In the order the docs list them. International format without + or spaces:
        // +260971234567 becomes 260971234567.
        $payload = ['recipient' => ltrim($phone, '+')]
            + (is_string($sender) && $sender !== '' ? ['sender_id' => $sender] : [])
            + ['type' => self::isGsm7($message) ? 'plain' : 'unicode', 'message' => $message];

        $response = $this->request('send', fn (PendingRequest $http): Response => $http->post($this->url('/sms/send'), $payload));

        $uid = $response->json('data.uid');

        if (! is_string($uid) || $uid === '') {
            throw new SmsProviderError('ExciteSMS accepted the message without a message ID.');
        }

        return $uid;
    }

    public function status(string $reference): string
    {
        $response = $this->request('status check', fn (PendingRequest $http): Response => $http->get($this->url('/sms/'.rawurlencode($reference))));
        $status = $response->json('data.status');

        if (! is_string($status) || $status === '') {
            throw new SmsProviderError('ExciteSMS returned no status for the message.');
        }

        return $status;
    }

    public static function isGsm7(string $message): bool
    {
        foreach (mb_str_split($message) as $character) {
            if (! str_contains(self::GSM_7, $character)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Some ExciteSMS errors come back as HTTP 500, so a request counts only when the reply's
     * own status says success.
     *
     * @param  callable(PendingRequest): Response  $call
     */
    private function request(string $what, callable $call): Response
    {
        $key = Config::get('sms.excitesms.api_key');

        if (! is_string($key) || $key === '') {
            throw new SmsProviderError('EXCITESMS_API_KEY is not set.');
        }

        $http = Http::withToken($key)
            ->acceptJson()
            ->asJson()
            ->timeout(Config::integer('sms.excitesms.timeout_seconds'));

        try {
            $response = $call($http);
        } catch (ConnectionException) {
            throw new SmsProviderError("ExciteSMS could not be reached for the {$what}.");
        }

        if ($response->json('status') !== 'success') {
            throw new SmsProviderError("ExciteSMS refused the {$what} (HTTP {$response->status()}).");
        }

        return $response;
    }

    private function url(string $path): string
    {
        return rtrim(Config::string('sms.excitesms.base_url'), '/').$path;
    }
}
