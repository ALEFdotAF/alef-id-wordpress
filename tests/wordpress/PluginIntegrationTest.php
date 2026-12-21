<?php

declare(strict_types=1);

namespace Alef\IdLogin\Tests\WordPress;

use Alef\IdLogin\WordPress\SecretStore;
use Alef\IdLogin\WordPress\Settings;
use WP_UnitTestCase;

final class PluginIntegrationTest extends WP_UnitTestCase
{
    public function testActivationSettingsAndShortcodeUseRealWordPressApis(): void
    {
        $settings = new Settings(new SecretStore());
        $settings->install();
        self::assertIsArray(get_option(Settings::OPTION));
        self::assertArrayHasKey('alef_id_login', $GLOBALS['shortcode_tags']);
        self::assertTrue(\WP_Block_Type_Registry::get_instance()->is_registered('alef/id-login'));

        global $wpdb;
        $autoload = $wpdb->get_var($wpdb->prepare("SELECT autoload FROM {$wpdb->options} WHERE option_name = %s", Settings::OPTION));
        self::assertSame('off', $autoload);
    }

    public function testSettingsApiEncryptsSecretAndRejectsExactRedirectMismatch(): void
    {
        $administrator = self::factory()->user->create(['role' => 'administrator']);
        wp_set_current_user($administrator);
        $settings = new Settings(new SecretStore());
        $settings->install();
        $saved = $settings->sanitize([
            'issuer' => 'https://id.example.test',
            'client_id' => 'test-client',
            'redirect_uri' => 'https://attacker.example.test/callback',
            'client_secret' => 'integration-only-secret',
        ]);

        self::assertSame($settings->redirectUri(), $saved['redirect_uri']);
        self::assertSame('integration-only-secret', $settings->clientSecret($saved));
        self::assertStringNotContainsString('integration-only-secret', serialize($saved));
    }
}
