<?php

declare(strict_types=1);

namespace Alef\IdLogin\WordPress;

use Alef\AlefId\AuthorizationRequest;
use Alef\AlefId\TokenSet;

interface IdentityGateway
{
    public function createAuthorizationRequest(array $scopes): AuthorizationRequest;

    public function handleCallback(#[\SensitiveParameter] array $parameters): TokenSet;

    public function userInfo(TokenSet $tokens): array;

    public function createLogoutUrl(string $postLogoutRedirectUri, string $state): string;
}
