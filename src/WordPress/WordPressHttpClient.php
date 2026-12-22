<?php

declare(strict_types=1);

namespace Alef\IdLogin\WordPress;

use Alef\AlefId\Exception\HttpException;
use GuzzleHttp\Psr7\Response;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

final class WordPressHttpClient implements ClientInterface
{
    public function sendRequest(RequestInterface $request): ResponseInterface
    {
        $uri = $request->getUri()->__toString();
        $parts = parse_url($uri);
        if (!is_array($parts) || strtolower((string) ($parts['scheme'] ?? '')) !== 'https' || isset($parts['user']) || isset($parts['pass'])) {
            throw new HttpException('The identity provider request failed.');
        }

        $headers = [];
        foreach ($request->getHeaders() as $name => $values) {
            if (strtolower((string) $name) === 'host') {
                continue;
            }
            $headers[(string) $name] = implode(', ', $values);
        }

        $response = wp_remote_request($uri, [
            'method' => $request->getMethod(),
            'headers' => $headers,
            'body' => (string) $request->getBody(),
            'timeout' => 10,
            'connect_timeout' => 5,
            'redirection' => 0,
            'sslverify' => true,
            'reject_unsafe_urls' => true,
            'blocking' => true,
            'limit_response_size' => 1048576,
        ]);
        if (is_wp_error($response)) {
            throw new HttpException('The identity provider request failed.');
        }

        $headers = wp_remote_retrieve_headers($response);
        if ($headers instanceof \Traversable) {
            $headers = iterator_to_array($headers);
        }
        if (!is_array($headers)) {
            $headers = [];
        }

        return new Response(
            (int) wp_remote_retrieve_response_code($response),
            $headers,
            wp_remote_retrieve_body($response),
        );
    }
}
