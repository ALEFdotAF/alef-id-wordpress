<?php

declare(strict_types=1);

namespace Alef\IdLogin\WordPress;

use Alef\AlefId\AlefIdClient;
use Alef\AlefId\ClientConfig;
use Alef\AlefId\Exception\ConfigurationException;
use GuzzleHttp\Psr7\HttpFactory;

final class ClientFactory implements GatewayFactory
{
    public function __construct(
        private readonly Settings $settings,
        private readonly SecretStore $secrets,
    ) {
    }

    public function create(StateStore $stateStore): IdentityGateway
    {
        $values = $this->settings->all();
        $secret = $this->secrets->decrypt((string) $values['client_secret_encrypted']);
        if ($secret === null || $values['issuer'] === '' || $values['client_id'] === '') {
            throw new ConfigurationException('ALEF ID is not configured or its encrypted secret cannot be decrypted.');
        }
        if (!hash_equals($this->settings->redirectUri(), (string) $values['redirect_uri'])) {
            throw new ConfigurationException('The ALEF ID redirect URI does not exactly match the fixed callback.');
        }

        $config = new ClientConfig(
            issuer: $values['issuer'],
            clientId: $values['client_id'],
            redirectUris: [$values['redirect_uri']],
            clientSecret: $secret,
            postLogoutRedirectUris: [$this->settings->postLogoutRedirectUri()],
            stateTtlSeconds: 600,
        );
        $factory = new HttpFactory();

        return new SdkGateway(new AlefIdClient(
            $config,
            $stateStore,
            new WordPressHttpClient(),
            $factory,
            $factory,
        ));
    }
}
