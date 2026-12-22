<?php

declare(strict_types=1);

namespace Alef\IdLogin\WordPress;

final class Plugin
{
    public function __construct(
        private readonly Settings $settings,
        private readonly Button $button,
        private readonly Authentication $authentication,
    ) {
    }

    public function register(): void
    {
        add_action('init', Language::captureChoice(...), 0);
        add_action('init', $this->registerContent(...));
        add_filter('plugin_locale', Language::pluginLocale(...), 10, 2);
        add_action('login_enqueue_scripts', $this->enqueueLoginStyle(...));
        add_action('admin_post_nopriv_alef_id_login', $this->authentication->login(...));
        add_action('admin_post_alef_id_login', $this->authentication->login(...));
        add_action('admin_post_nopriv_alef_id_callback', $this->authentication->callback(...));
        add_action('admin_post_alef_id_callback', $this->authentication->callback(...));
        add_action('admin_post_alef_id_link', $this->authentication->link(...));
        add_action('admin_post_alef_id_logout', $this->authentication->logout(...));
        add_action('admin_post_nopriv_alef_id_logout_callback', $this->authentication->logoutCallback(...));
        add_action('admin_post_alef_id_logout_callback', $this->authentication->logoutCallback(...));
        add_action('login_form', $this->loginForm(...));
    }

    public function registerContent(): void
    {
        wp_register_style(
            'alef-id-login',
            plugin_dir_url(dirname(__DIR__, 2) . '/alef-id-login.php') . 'assets/alef-id-login.css',
            [],
            '0.1.0',
        );
        add_shortcode('alef_id_login', $this->button->render(...));
        add_shortcode('alef_id_link', fn (): string => $this->button->renderLink());
        add_shortcode('alef_id_logout', fn (): string => $this->button->renderLogout());
        register_block_type(dirname(__DIR__, 2) . '/assets/block.json', [
            'render_callback' => fn (array $attributes): string => $this->button->render($attributes),
        ]);
        if (function_exists('wp_set_script_translations')) {
            wp_set_script_translations('alef-id-login-editor', 'alef-id-login', dirname(__DIR__, 2) . '/languages');
        }
    }

    public function enqueueLoginStyle(): void
    {
        if ($this->settings->all()['show_on_login'] && $this->settings->isConfigured()) {
            wp_enqueue_style('alef-id-login');
        }
    }

    public function loginForm(): void
    {
        if ($this->settings->all()['show_on_login'] && $this->settings->isConfigured()) {
            echo $this->button->renderLoginPage();
        }
    }
}
