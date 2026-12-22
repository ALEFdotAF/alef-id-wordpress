<?php

declare(strict_types=1);

use Alef\IdLogin\Tests\Support\WordPressState;
use Alef\IdLogin\WordPress\SecretStore;

$plugin = $argv[1] ?? '';
if (!is_string($plugin) || !is_readable($plugin . '/alef-id-login.php')) {
    throw new RuntimeException('Extracted plugin path is missing.');
}
require dirname(__DIR__) . '/Support/WordPress.php';
WordPressState::reset();
if (!defined('ABSPATH')) {
    define('ABSPATH', $plugin);
}
require $plugin . '/alef-id-login.php';

if (!class_exists(Alef\AlefId\AlefIdClient::class) || !class_exists(SecretStore::class)) {
    throw new RuntimeException('Production Composer autoload failed.');
}
$activation = array_values(WordPressState::$activationHooks)[0] ?? null;
if (!is_callable($activation)) {
    throw new RuntimeException('Activation hook was not registered.');
}
$activation();
if ((WordPressState::$optionAutoload['alef_id_login_settings'] ?? null) !== false) {
    throw new RuntimeException('Settings autoload is not disabled.');
}
$boot = WordPressState::$actions['plugins_loaded'][0] ?? null;
if (!is_callable($boot)) {
    throw new RuntimeException('Plugin boot hook was not registered.');
}
$boot();
$initializers = WordPressState::$actions['init'] ?? [];
if ($initializers === []) {
    throw new RuntimeException('Plugin init hook was not registered.');
}
foreach ($initializers as $initialize) {
    if (!is_callable($initialize)) {
        throw new RuntimeException('Plugin init hook was not registered.');
    }
    $initialize();
}
if (!isset(WordPressState::$shortcodes['alef_id_login'], WordPressState::$shortcodes['alef_id_link'], WordPressState::$shortcodes['alef_id_logout'])) {
    throw new RuntimeException('Plugin shortcodes were not registered.');
}
$key = base64_encode(str_repeat('p', 32));
$secrets = new SecretStore(static fn (): string => $key);
$encrypted = $secrets->encrypt('package-test-secret');
if ($secrets->decrypt($encrypted) !== 'package-test-secret' || str_contains($encrypted, 'package-test-secret')) {
    throw new RuntimeException('Packaged encryption round trip failed.');
}

echo 'PASS: release artifact booted with isolated WordPress API test doubles.' . PHP_EOL;
