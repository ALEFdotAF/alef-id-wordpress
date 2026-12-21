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
        $response = wp_remote_request($request->getUri()->__toString(), [
            'method' => $request->getMethod(),
            'headers' => $request->getHeaders(),
            'body' => (string) $request->getBody(),
            'timeout' => 10,
            'connect_timeout' => 5,
            'redirection' => 0,
            'sslverify' => true,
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
