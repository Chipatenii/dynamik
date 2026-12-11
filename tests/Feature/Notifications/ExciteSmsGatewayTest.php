<?php

declare(strict_types=1);

use App\Domain\Notifications\Exceptions\SmsProviderError;
use App\Domain\Notifications\Gateways\ExciteSmsGateway;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

// PHASES.md P1-11: the ExciteSMS adapter, against the v3 API at https://excitesms.com/developer.
// No test reaches ExciteSMS. Fake key and numbers only (CLAUDE.md section 3, rule 8).

const EXCITESMS_TEST_KEY = 'tests-only-key-not-real';
const EXCITESMS_TEST_PHONE = '+260970000123';

beforeEach(function (): void {
    config(['sms.excitesms.api_key' => EXCITESMS_TEST_KEY, 'sms.sender_id' => 'DYNAMIK']);
    Http::preventStrayRequests();
});

function exciteSmsSent(string $uid = '61536aa9cab81'): array
{
    return ['status' => 'success', 'message' => 'Your message was successfully delivered', 'data' => ['uid' => $uid, 'to' => '260970000123', 'from' => 'DYNAMIK', 'message' => 'x', 'status' => 'Delivered', 'cost' => '1']];
}

it('sends in the documented shape and returns the message ID', function (): void {
    Http::fake(['https://gateway.excitesms.com/api/v3/sms/send' => Http::response(exciteSmsSent())]);

    $uid = app(ExciteSmsGateway::class)->send(EXCITESMS_TEST_PHONE, 'Your code is 123456');

    expect($uid)->toBe('61536aa9cab81');
    Http::assertSent(fn (Request $request): bool => $request->method() === 'POST'
        && $request->url() === 'https://gateway.excitesms.com/api/v3/sms/send'
        && $request->hasHeader('Authorization', 'Bearer '.EXCITESMS_TEST_KEY)
        && $request->hasHeader('Accept', 'application/json')
        && $request->isJson()
        // International format without the plus sign.
        && $request->data() === ['recipient' => '260970000123', 'sender_id' => 'DYNAMIK', 'type' => 'plain', 'message' => 'Your code is 123456']);
});

it('sends the temporary sender name when one is set', function (): void {
    config(['sms.sender_id' => 'TEMPNAME']);
    Http::fake(['*' => Http::response(exciteSmsSent())]);

    app(ExciteSmsGateway::class)->send(EXCITESMS_TEST_PHONE, 'Hello');

    Http::assertSent(fn (Request $request): bool => $request['sender_id'] === 'TEMPNAME');
});

it('leaves the sender name out while none is approved', function (?string $sender): void {
    config(['sms.sender_id' => $sender]);
    Http::fake(['*' => Http::response(exciteSmsSent())]);

    app(ExciteSmsGateway::class)->send(EXCITESMS_TEST_PHONE, 'Hello');

    Http::assertSent(fn (Request $request): bool => ! array_key_exists('sender_id', $request->data())
        && $request->data() === ['recipient' => '260970000123', 'type' => 'plain', 'message' => 'Hello']);
})->with([
    'an empty SMS_SENDER_ID' => [''],
    'no sender at all' => [null],
]);

it('sends plain text unless a character needs Unicode', function (string $message, string $type): void {
    Http::fake(['*' => Http::response(exciteSmsSent())]);

    app(ExciteSmsGateway::class)->send(EXCITESMS_TEST_PHONE, $message);

    Http::assertSent(fn (Request $request): bool => $request['type'] === $type);
})->with([
    'an app message' => ['You have been paid ZMW 950.00. You will repay ZMW 612.50 per month for 2 months.', 'plain'],
    'the plain extension characters' => ['Costs {about} [one] ~ | € ^ \\', 'plain'],
    'an accented letter outside plain SMS' => ['Café ôpen', 'unicode'],
    'a curly apostrophe' => ['It’s ready', 'unicode'],
]);

it('treats a reply without success as a failure, whatever the HTTP code', function (int $code, array $body): void {
    Http::fake(['*' => Http::response($body, $code)]);

    expect(fn () => app(ExciteSmsGateway::class)->send(EXCITESMS_TEST_PHONE, 'Your code is 123456'))
        ->toThrow(SmsProviderError::class);
})->with([
    'a wrong key, sent as HTTP 500' => [500, ['status' => 'error', 'message' => 'Unauthenticated.']],
    'a validation error' => [422, ['status' => 'error', 'message' => 'The recipient field is required.', 'errors' => ['recipient' => ['The recipient field is required.']]]],
    'success without a message ID' => [200, ['status' => 'success', 'data' => []]],
    'an empty reply' => [200, []],
]);

it('never puts the number, the text or the provider reply in the error', function (): void {
    Http::fake(['*' => Http::response(['status' => 'error', 'message' => 'Invalid recipient 260970000123'], 500)]);

    try {
        app(ExciteSmsGateway::class)->send(EXCITESMS_TEST_PHONE, 'Your code is 123456');
        $this->fail('The send should have failed.');
    } catch (SmsProviderError $error) {
        expect($error->getMessage())->toBe('ExciteSMS refused the send (HTTP 500).')
            ->not->toContain('970000123')
            ->not->toContain('123456')
            ->not->toContain('Invalid recipient');
    }
});

it('fails cleanly when ExciteSMS cannot be reached or the key is missing', function (): void {
    Http::fake(fn () => throw new ConnectionException('cURL error 28: timed out'));

    expect(fn () => app(ExciteSmsGateway::class)->send(EXCITESMS_TEST_PHONE, 'Hello'))
        ->toThrow(SmsProviderError::class, 'ExciteSMS could not be reached for the send.');

    config(['sms.excitesms.api_key' => null]);

    expect(fn () => app(ExciteSmsGateway::class)->send(EXCITESMS_TEST_PHONE, 'Hello'))
        ->toThrow(SmsProviderError::class, 'EXCITESMS_API_KEY is not set.');
});

it('looks up a message status by its ID', function (): void {
    Http::fake([
        'https://gateway.excitesms.com/api/v3/sms/RPTYZAAQ2C' => Http::response(['status' => 'success', 'message' => null, 'data' => ['uid' => 'RPTYZAAQ2C', 'status' => 'Delivered', 'sms_count' => 1]]),
        'https://gateway.excitesms.com/api/v3/sms/UNKNOWN1' => Http::response(['status' => 'error', 'message' => 'No query results for model [App\\Models\\Reports] UNKNOWN1'], 500),
    ]);

    expect(app(ExciteSmsGateway::class)->status('RPTYZAAQ2C'))->toBe('Delivered')
        ->and(fn () => app(ExciteSmsGateway::class)->status('UNKNOWN1'))->toThrow(SmsProviderError::class, 'ExciteSMS refused the status check (HTTP 500).');

    Http::assertSent(fn (Request $request): bool => $request->method() === 'GET' && $request->hasHeader('Authorization', 'Bearer '.EXCITESMS_TEST_KEY));
});
