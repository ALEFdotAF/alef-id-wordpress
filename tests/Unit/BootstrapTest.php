<?php

declare(strict_types=1);

namespace Alef\IdLogin\Tests\Unit;

use Alef\IdLogin\Tests\Support\WordPressState;
use Alef\IdLogin\Tests\TestCase;

final class BootstrapTest extends TestCase
{
    public function testMainPluginFileBootsAndRegistersHooks(): void
    {
        if (!defined('ABSPATH')) {
            define('ABSPATH', __DIR__);
        }

        require dirname(__DIR__, 2) . '/alef-id-login.php';
        self::assertArrayHasKey('plugins_loaded', WordPressState::$actions);
        (WordPressState::$actions['plugins_loaded'][0])();
        foreach (WordPressState::$actions['init'] as $callback) {
            $callback();
        }

        self::assertArrayHasKey('alef_id_login', WordPressState::$shortcodes);
        self::assertArrayHasKey('alef-id-login', WordPressState::$styles);
    }
}
