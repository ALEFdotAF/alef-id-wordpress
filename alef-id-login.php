<?php
/**
 * Plugin Name: ALEF ID Login
 * Plugin URI: https://alef.af/
 * Description: Secure OpenID Connect sign-in, explicit account linking, profile synchronization, and logout through ALEF ID.
 * Version: 0.1.0
 * Requires at least: 6.4
 * Requires PHP: 8.2
 * Author: ALEF contributors
 * License: MIT
 * License URI: https://opensource.org/licenses/MIT
 * Text Domain: alef-id-login
 * Domain Path: /languages
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

$alef_id_login_autoload = __DIR__ . '/vendor/autoload.php';
if (!is_readable($alef_id_login_autoload)) {
    add_action('admin_notices', static function (): void {
        if (current_user_can('manage_options')) {
            echo '<div class="notice notice-error"><p>' . esc_html__('ALEF ID Login is inactive because its Composer dependencies are missing. Install the release ZIP or run Composer before activation.', 'alef-id-login') . '</p></div>';
        }
    });
    return;
}
require $alef_id_login_autoload;

function alef_id_login_boot(): void
{
    static $plugin = null;
    if ($plugin instanceof Alef\IdLogin\WordPress\Plugin) {
        return;
    }

    $secrets = new Alef\IdLogin\WordPress\SecretStore();
    $settings = new Alef\IdLogin\WordPress\Settings($secrets);
    $diagnostics = new Alef\IdLogin\WordPress\Diagnostics($settings, $secrets);
    $accounts = new Alef\IdLogin\WordPress\AccountRepository();
    $gatewayFactory = new Alef\IdLogin\WordPress\ClientFactory($settings, $secrets);
    $authentication = new Alef\IdLogin\WordPress\Authentication($settings, $accounts, $diagnostics, $gatewayFactory);
    $button = new Alef\IdLogin\WordPress\Button($settings);
    $plugin = new Alef\IdLogin\WordPress\Plugin($settings, $button, $authentication);
    $plugin->register();

    if (is_admin()) {
        $admin = new Alef\IdLogin\WordPress\Admin($settings, $diagnostics);
        add_action('admin_init', $admin->registerSettings(...));
        add_action('admin_menu', $admin->menu(...));
        add_action('admin_post_alef_id_clear_diagnostics', $admin->clearDiagnostics(...));
    }
}

add_action('plugins_loaded', static function (): void {
    load_plugin_textdomain('alef-id-login', false, dirname(plugin_basename(__FILE__)) . '/languages');
    alef_id_login_boot();
});

register_activation_hook(__FILE__, static function (): void {
    (new Alef\IdLogin\WordPress\Settings(new Alef\IdLogin\WordPress\SecretStore()))->install();
});
