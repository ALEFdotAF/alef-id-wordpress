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
        self::assertTrue($args['reject_unsafe_urls']);
        self::assertSame(10, $args['timeout']);
        self::assertSame(5, $args['connect_timeout']);
        self::assertSame('yes', $args['headers']['X-Test']);
        self::assertSame('a=b', $args['body'] ?? null);
    }

    public function testFlattensPsr7HeaderArraysForWordPressHttp(): void
    {
        WordPressState::$remoteResponses[] = [
            'response' => ['code' => 200],
            'headers' => ['Content-Type' => 'application/json'],
            'body' => '{}',
        ];
        $client = new WordPressHttpClient();
        $client->sendRequest(new Request('POST', 'https://id.example.test/token', [
            'Accept' => 'application/json',
            'Authorization' => 'Basic abc',
            'Content-Type' => 'application/x-www-form-urlencoded',
        ], 'grant_type=authorization_code'));

        [, $args] = WordPressState::$remoteRequests[0];
        self::assertSame('application/json', $args['headers']['Accept']);
        self::assertSame('Basic abc', $args['headers']['Authorization']);
        self::assertSame('application/x-www-form-urlencoded', $args['headers']['Content-Type']);
        self::assertIsString($args['headers']['Authorization']);
    }

    public function testRejectsNonHttpsProviderUrls(): void
    {
        $client = new WordPressHttpClient();
        $this->expectException(RuntimeException::class);
        $client->sendRequest(new Request('GET', 'http://id.example.test/jwks'));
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
