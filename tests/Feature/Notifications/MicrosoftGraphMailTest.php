<?php

declare(strict_types=1);

use App\Domain\Notifications\Gateways\MicrosoftGraphMail;
use Illuminate\Contracts\View\Factory;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailer;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\Mailer\Bridge\MicrosoftGraph\Transport\MicrosoftGraphApiTransport;
use Symfony\Component\Mailer\Exception\HttpTransportException;

// PHASES.md P1-R5, SYSTEM_DESIGN.md section 8 (Email sending). Fake values only; nothing
// here reaches Microsoft.

const FAKE_GRAPH = ['tenant_id' => 'fake-tenant', 'client_id' => 'fake-client', 'client_secret' => 'fake-secret'];

/**
 * @param  list<MockResponse>  $responses
 */
function graphMailer(array $responses): Mailer
{
    $transport = MicrosoftGraphMail::transport(FAKE_GRAPH, new MockHttpClient($responses));
    $mailer = new Mailer('microsoft-graph', app(Factory::class), $transport);
    $mailer->alwaysFrom('noreply@dynamik.co.zm', 'Dynamik');

    return $mailer;
}

function graphToken(): MockResponse
{
    return new MockResponse('{"access_token":"fake-token","expires_in":3600}');
}

function plainMail(): Mailable
{
    return (new Mailable)->subject('Test subject')->html('<p>Test body</p>');
}

it('signs in as the app and sends from the no-reply mailbox without keeping a copy', function (): void {
    $token = graphToken();
    $sent = new MockResponse('', ['http_code' => 202]);

    graphMailer([$token, $sent])->to('borrower@example.com')->send(plainMail());

    expect($token->getRequestUrl())->toBe('https://login.microsoftonline.com/fake-tenant/oauth2/v2.0/token')
        ->and($token->getRequestOptions()['body'])->toContain('client_id=fake-client')
        ->toContain('client_secret=fake-secret')
        ->toContain('grant_type=client_credentials');

    $options = $sent->getRequestOptions();
    $body = json_decode((string) $options['body'], true, flags: JSON_THROW_ON_ERROR);

    expect($sent->getRequestUrl())->toBe('https://graph.microsoft.com/v1.0/users/noreply@dynamik.co.zm/sendMail')
        ->and($options['normalized_headers']['authorization'][0])->toBe('Authorization: Bearer fake-token')
        ->and($body['saveToSentItems'])->toBeFalse()
        ->and($body['message']['from']['emailAddress'])->toBe(['address' => 'noreply@dynamik.co.zm', 'name' => 'Dynamik'])
        ->and($body['message']['toRecipients'][0]['emailAddress']['address'])->toBe('borrower@example.com')
        ->and($body['message']['subject'])->toBe('Test subject')
        ->and($body['message']['body'])->toBe(['content' => '<p>Test body</p>', 'contentType' => 'html']);
});

it('signs in once for several emails', function (): void {
    $client = new MockHttpClient([graphToken(), new MockResponse('', ['http_code' => 202]), new MockResponse('', ['http_code' => 202])]);
    $mailer = new Mailer('microsoft-graph', app(Factory::class), MicrosoftGraphMail::transport(FAKE_GRAPH, $client));
    $mailer->alwaysFrom('noreply@dynamik.co.zm');

    $mailer->to('one@example.com')->send(plainMail());
    $mailer->to('two@example.com')->send(plainMail());

    expect($client->getRequestsCount())->toBe(3);
});

it('fails so the queue retries, and never shows the secret or the email', function (array $responses): void {
    try {
        graphMailer($responses)->to('borrower@example.com')->send(plainMail());
    } catch (HttpTransportException $exception) {
        expect($exception->getMessage())->not->toContain('fake-secret')
            ->not->toContain('fake-token')
            ->not->toContain('Test body');

        return;
    }

    $this->fail('The email was treated as sent.');
})->with([
    'an expired secret' => fn (): array => [new MockResponse('{"error":"invalid_client"}', ['http_code' => 401])],
    'a sender outside the limit' => fn (): array => [graphToken(), new MockResponse('{"error":{"code":"ErrorAccessDenied"}}', ['http_code' => 403])],
    'too many emails' => fn (): array => [graphToken(), new MockResponse('', ['http_code' => 429])],
]);

it('is the transport behind MAIL_MAILER=microsoft-graph', function (): void {
    config(['mail.default' => 'microsoft-graph', 'mail.mailers.microsoft-graph' => ['transport' => 'microsoft-graph', ...FAKE_GRAPH]]);

    expect(Mail::mailer()->getSymfonyTransport())->toBeInstanceOf(MicrosoftGraphApiTransport::class);
});

it('refuses to be built with a missing setting', function (string $missing): void {
    $config = [...FAKE_GRAPH, $missing => ''];

    expect(MicrosoftGraphMail::isConfigured($config))->toBeFalse()
        ->and(fn () => MicrosoftGraphMail::transport($config))->toThrow(RuntimeException::class);
})->with(['tenant_id', 'client_id', 'client_secret']);
