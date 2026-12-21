<?php

declare(strict_types=1);

namespace Alef\IdLogin\Tests\Unit;

use Alef\IdLogin\Tests\Support\WordPressState;
use Alef\IdLogin\Tests\TestCase;
use Alef\IdLogin\WordPress\WordPressHttpClient;
use GuzzleHttp\Psr7\Request;
use RuntimeException;
use WP_Error;

final class WordPressHttpClientTest extends TestCase
{
    public function testUsesBoundedWordPressHttpWithoutRedirects(): void
    {
        WordPressState::$remoteResponses[] = [
            'response' => ['code' => 200],
            'headers' => ['Content-Type' => 'application/json'],
            'body' => '{"ok":true}',
        ];
        $client = new WordPressHttpClient();
        $response = $client->sendRequest(new Request('POST', 'https://id.example.test/token', ['X-Test' => 'yes'], 'a=b'));

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('{"ok":true}', (string) $response->getBody());
        [, $args] = WordPressState::$remoteRequests[0];
        self::assertSame(0, $args['redirection']);
        self::assertTrue($args['sslverify']);
        self::assertSame(10, $args['timeout']);
        self::assertSame(5, $args['connect_timeout']);
    }

    public function testTraversableWordPressHeadersAreNormalized(): void
    {
        WordPressState::$remoteResponses[] = [
            'response' => ['code' => 200],
            'headers' => new \ArrayIterator(['Content-Type' => 'application/json']),
            'body' => '{}',
        ];
        $client = new WordPressHttpClient();

        $response = $client->sendRequest(new Request('GET', 'https://id.example.test/jwks'));

        self::assertSame(['application/json'], $response->getHeader('Content-Type'));
    }

    public function testTransportErrorsDoNotExposeRequestBody(): void
    {
        WordPressState::$remoteResponses[] = new WP_Error('http_request_failed', 'Request contained a=b&client_secret=secret');
        $client = new WordPressHttpClient();

        try {
            $client->sendRequest(new Request('POST', 'https://id.example.test/token', [], 'code=secret-code'));
            self::fail('Expected a sanitized transport exception.');
        } catch (RuntimeException $exception) {
            self::assertStringNotContainsString('secret-code', $exception->getMessage());
            self::assertStringNotContainsString('client_secret', $exception->getMessage());
        }
    }
}
