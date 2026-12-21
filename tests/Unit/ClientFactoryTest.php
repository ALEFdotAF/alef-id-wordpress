<?php

declare(strict_types=1);

namespace Alef\IdLogin\Tests\Unit;

use Alef\AlefId\Exception\ConfigurationException;
use Alef\IdLogin\Tests\TestCase;
use Alef\IdLogin\WordPress\ClientFactory;
use Alef\IdLogin\WordPress\SecretStore;
use Alef\IdLogin\WordPress\Settings;
use Alef\IdLogin\WordPress\StateStore;

final class ClientFactoryTest extends TestCase
{
    public function testMissingEncryptionKeyFailsClosed(): void
    {
        $secretStore = new SecretStore(static fn (): ?string => null);
        $settings = new Settings($secretStore);
        $settings->install();
        $all = $settings->all();
        $all['issuer'] = 'https://id.example.test';
        $all['client_id'] = 'client-id';
        $all['redirect_uri'] = $settings->redirectUri();
        $all['client_secret_encrypted'] = 'ciphertext';
        update_option('alef_id_login_settings', $all, false);
        $factory = new ClientFactory($settings, $secretStore);

        $this->expectException(ConfigurationException::class);
        $factory->create(new StateStore());
    }
}
