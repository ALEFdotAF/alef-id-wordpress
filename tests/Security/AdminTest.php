<?php

declare(strict_types=1);

namespace Alef\IdLogin\Tests\Security;

use Alef\IdLogin\Tests\Support\DieException;
use Alef\IdLogin\Tests\TestCase;
use Alef\IdLogin\WordPress\Admin;
use Alef\IdLogin\WordPress\Diagnostics;
use Alef\IdLogin\WordPress\SecretStore;
use Alef\IdLogin\WordPress\Settings;

final class AdminTest extends TestCase
{
    public function testSettingsPageRequiresManageOptions(): void
    {
        $secrets = new SecretStore(fn (): string => $this->encryptionKey());
        $settings = new Settings($secrets);
        $admin = new Admin($settings, new Diagnostics($settings, $secrets));
        \Alef\IdLogin\Tests\Support\WordPressState::$canManageOptions = false;

        $this->expectException(DieException::class);
        $admin->render();
    }

    public function testDiagnosticsPageDoesNotRenderSecretCiphertext(): void
    {
        $secrets = new SecretStore(fn (): string => $this->encryptionKey());
        $settings = new Settings($secrets);
        $settings->install();
        $values = $settings->sanitize([
            'issuer' => 'https://id.example.test',
            'client_id' => 'client-id',
            'redirect_uri' => $settings->redirectUri(),
            'client_secret' => 'very-private-secret',
        ]);
        update_option(Settings::OPTION, $values, false);
        $admin = new Admin($settings, new Diagnostics($settings, $secrets));

        ob_start();
        $admin->render();
        $html = (string) ob_get_clean();

        self::assertStringNotContainsString('very-private-secret', $html);
        self::assertStringNotContainsString((string) $values['client_secret_encrypted'], $html);
        self::assertStringContainsString('autocomplete="new-password"', $html);
        self::assertStringContainsString('ALEF_ID_LOGIN_ENCRYPTION_KEY', $html);
    }
}
