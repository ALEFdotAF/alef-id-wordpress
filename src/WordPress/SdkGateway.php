<?php

declare(strict_types=1);

namespace Alef\IdLogin\WordPress;

use Alef\AlefId\AlefIdClient;
use Alef\AlefId\AuthorizationRequest;
use Alef\AlefId\TokenSet;

final class SdkGateway implements IdentityGateway
{
    public function __construct(private readonly AlefIdClient $client)
    {
    }

    public function createAuthorizationRequest(array $scopes): AuthorizationRequest
    {
        return $this->client->createAuthorizationRequest(scopes: $scopes);
    }

    public function handleCallback(#[\SensitiveParameter] array $parameters): TokenSet
    {
        return $this->client->handleCallback($parameters);
    }

    public function userInfo(TokenSet $tokens): array
    {
        $claims = $tokens->claims();
        $subject = $claims['sub'] ?? null;
        $userInfo = $this->client->userInfo($tokens->accessToken(), is_string($subject) ? $subject : null);
        return array_merge($claims, $userInfo->claims());
    }

    public function createLogoutUrl(string $postLogoutRedirectUri, string $state): string
    {
        return $this->client->createLogoutUrl($postLogoutRedirectUri, $state);
    }
}
