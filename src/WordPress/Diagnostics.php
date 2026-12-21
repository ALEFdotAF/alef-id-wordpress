<?php

declare(strict_types=1);

namespace Alef\IdLogin\WordPress;

use Composer\InstalledVersions;

final class Diagnostics
{
    public const OPTION = 'alef_id_login_diagnostics';
    private const EVENTS = [
        'login_started', 'login_succeeded', 'registration_succeeded', 'link_succeeded',
        'callback_rejected', 'provider_error', 'configuration_error', 'logout_succeeded',
    ];

    public function __construct(
        private readonly Settings $settings,
        private readonly SecretStore $secrets,
    ) {
    }

    public function record(string $event, array $ignoredContext = []): void
    {
        if (!$this->settings->all()['diagnostics_enabled'] || !in_array($event, self::EVENTS, true)) {
            return;
        }

        $events = $this->events();
        $events[] = ['event' => $event, 'recorded_at' => gmdate('c')];
        $events = array_slice($events, -20);
        if (get_option(self::OPTION, null) === null) {
            add_option(self::OPTION, $events, '', false);
        } else {
            update_option(self::OPTION, $events, false);
        }
    }

    public function events(): array
    {
        $events = get_option(self::OPTION, []);
        return is_array($events) ? $events : [];
    }

    public function status(): array
    {
        $settings = $this->settings->all();
        $encrypted = $settings['client_secret_encrypted'] ?? '';
        return [
            'php_version' => PHP_VERSION,
            'wordpress_version' => $GLOBALS['wp_version'] ?? 'unknown',
            'sdk_version' => class_exists(InstalledVersions::class) ? InstalledVersions::getPrettyVersion('alef/alef-id-php') : 'unavailable',
            'external_key_configured' => $this->secrets->hasKey(),
            'client_secret_present' => is_string($encrypted) && $encrypted !== '',
            'client_secret_decryptable' => $this->settings->clientSecret($settings) !== null,
            'redirect_uri_exact' => hash_equals($this->settings->redirectUri(), (string) $settings['redirect_uri']),
            'https_callback' => str_starts_with($this->settings->redirectUri(), 'https://'),
        ];
    }
}
