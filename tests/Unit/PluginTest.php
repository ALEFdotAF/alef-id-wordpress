<?php

declare(strict_types=1);

namespace Alef\IdLogin\Tests\Unit;

use Alef\IdLogin\Tests\Support\WordPressState;
use Alef\IdLogin\Tests\TestCase;
use Alef\IdLogin\WordPress\AccountRepository;
use Alef\IdLogin\WordPress\Authentication;
use Alef\IdLogin\WordPress\Button;
use Alef\IdLogin\WordPress\ClientFactory;
use Alef\IdLogin\WordPress\Diagnostics;
use Alef\IdLogin\WordPress\Plugin;
use Alef\IdLogin\WordPress\SecretStore;
use Alef\IdLogin\WordPress\Settings;

final class PluginTest extends TestCase
{
    public function testRegistersBrandedShortcodesAndDynamicGutenbergBlock(): void
    {
        $secrets = new SecretStore(fn (): string => $this->encryptionKey());
        $settings = new Settings($secrets);
        $diagnostics = new Diagnostics($settings, $secrets);
        $authentication = new Authentication($settings, new AccountRepository(), $diagnostics, new ClientFactory($settings, $secrets));
        $plugin = new Plugin($settings, new Button($settings), $authentication);
        $plugin->register();
        self::assertSame([], WordPressState::$blocks);
        self::assertArrayHasKey('init', WordPressState::$actions);
        foreach (WordPressState::$actions['init'] as $callback) {
            $callback();
        }

        self::assertArrayHasKey('alef_id_login', WordPressState::$shortcodes);
        self::assertArrayHasKey('alef_id_link', WordPressState::$shortcodes);
        self::assertArrayHasKey('alef_id_logout', WordPressState::$shortcodes);
        self::assertCount(1, WordPressState::$blocks);
        self::assertArrayHasKey('alef-id-login', WordPressState::$styles);
    }
}
