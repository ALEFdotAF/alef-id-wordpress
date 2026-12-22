<?php

declare(strict_types=1);

namespace Alef\IdLogin\Tests\Unit;

use Alef\IdLogin\Tests\Support\WordPressState;
use Alef\IdLogin\Tests\TestCase;
use Alef\IdLogin\WordPress\SecretStore;
use Alef\IdLogin\WordPress\Settings;
use RuntimeException;

final class SettingsTest extends TestCase
{
    public function testDefaultsAreSecureAndOptionDoesNotAutoload(): void
    {
        $settings = new Settings(new SecretStore(fn (): string => $this->encryptionKey()));
        $settings->install();
        $defaults = $settings->all();

        self::assertFalse($defaults['automatic_registration']);
        self::assertFalse($defaults['diagnostics_enabled']);
        self::assertSame(['openid', 'profile', 'email'], $defaults['scopes']);
        self::assertFalse(WordPressState::$optionAutoload['alef_id_login_settings']);
    }

    public function testSanitizeRequiresManageOptions(): void
    {
        WordPressState::$canManageOptions = false;
        $settings = new Settings(new SecretStore(fn (): string => $this->encryptionKey()));

        $this->expectException(RuntimeException::class);
        $settings->sanitize([]);
    }

    public function testRedirectMustExactlyMatchFixedCallback(): void
    {
        $settings = new Settings(new SecretStore(fn (): string => $this->encryptionKey()));
        $settings->install();
        $input = $settings->all();
        $input['redirect_uri'] = 'https://attacker.example.test/callback';

        $result = $settings->sanitize($input);

        self::assertSame($settings->redirectUri(), $result['redirect_uri']);
        self::assertNotSame([], WordPressState::$settingsErrors);
    }

    public function testNewSecretIsEncryptedAndNeverReturnedInSettings(): void
    {
        $settings = new Settings(new SecretStore(fn (): string => $this->encryptionKey()));
        $settings->install();
        $input = $settings->all();
        $input['client_secret'] = 'plain-client-secret';

        $result = $settings->sanitize($input);

        self::assertArrayNotHasKey('client_secret', $result);
        self::assertStringNotContainsString('plain-client-secret', serialize($result));
        self::assertSame('plain-client-secret', $settings->clientSecret($result));
    }

    public function testPostLogoutRedirectUsesFixedStateVerifyingCallback(): void
    {
        $settings = new Settings(new SecretStore(fn (): string => $this->encryptionKey()));

        self::assertSame(admin_url('admin-post.php?action=alef_id_logout_callback'), $settings->postLogoutRedirectUri());
    }

    public function testScopeInputIsNormalizedAndAlwaysIncludesOpenId(): void
    {
        $settings = new Settings(new SecretStore(fn (): string => $this->encryptionKey()));
        $result = $settings->sanitize(['scopes' => 'profile email profile']);

        self::assertSame(['openid', 'profile', 'email'], $result['scopes']);
    }

    public function testIssuerMustBeHttpsWithoutQueryOrCredentials(): void
    {
        $settings = new Settings(new SecretStore(fn (): string => $this->encryptionKey()));
        $settings->install();
        $input = $settings->all();
        $input['issuer'] = 'http://id.example.test';

        $result = $settings->sanitize($input);

        self::assertSame('', $result['issuer']);
        self::assertNotSame([], WordPressState::$settingsErrors);
        self::assertFalse($settings->isHttpsIssuer('https://user:pass@id.example.test'));
        self::assertFalse($settings->isHttpsIssuer('https://id.example.test/?x=1'));
        self::assertTrue($settings->isHttpsIssuer('https://id.example.test'));
    }

    public function testDisplayLanguageAcceptsSupportedCodesAndFallsBackToAuto(): void
    {
        $settings = new Settings(new SecretStore(fn (): string => $this->encryptionKey()));
        $settings->install();

        self::assertSame('ps', $settings->sanitize(['display_language' => 'ps'])['display_language']);
        self::assertSame('zh-CN', $settings->sanitize(['display_language' => 'zh_CN'])['display_language']);
        self::assertSame('auto', $settings->sanitize(['display_language' => 'de_DE'])['display_language']);
    }
}
