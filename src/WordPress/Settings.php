<?php

declare(strict_types=1);

namespace Alef\IdLogin\WordPress;

use RuntimeException;

final class Settings
{
    public const OPTION = 'alef_id_login_settings';

    public function __construct(private readonly SecretStore $secrets)
    {
    }

    public function install(): void
    {
        add_option(self::OPTION, $this->defaults(), '', false);
        add_option(Diagnostics::OPTION, [], '', false);
    }

    public function defaults(): array
    {
        return [
            'issuer' => '',
            'client_id' => '',
            'redirect_uri' => $this->redirectUri(),
            'client_secret_encrypted' => '',
            'scopes' => ['openid', 'profile', 'email'],
            'automatic_registration' => false,
            'registration_role' => 'subscriber',
            'sync_profile' => true,
            'rp_logout' => false,
            'login_redirect' => '',
            'show_on_login' => true,
            'diagnostics_enabled' => false,
        ];
    }

    public function all(): array
    {
        $stored = get_option(self::OPTION, []);
        return array_merge($this->defaults(), is_array($stored) ? $stored : []);
    }

    public function sanitize(array $input): array
    {
        if (!current_user_can('manage_options')) {
            throw new RuntimeException('Managing ALEF ID settings requires the manage_options capability.');
        }

        $current = $this->all();
        $output = $current;
        $output['issuer'] = sanitize_text_field((string) ($input['issuer'] ?? $current['issuer']));
        $output['client_id'] = sanitize_text_field((string) ($input['client_id'] ?? $current['client_id']));
        $redirect = sanitize_text_field((string) ($input['redirect_uri'] ?? $current['redirect_uri']));
        if (!hash_equals($this->redirectUri(), $redirect)) {
            add_settings_error(self::OPTION, 'redirect_mismatch', __('The redirect URI must exactly match the callback shown on this screen.', 'alef-id-login'));
            $redirect = hash_equals($this->redirectUri(), (string) $current['redirect_uri']) ? $current['redirect_uri'] : $this->redirectUri();
        }
        $output['redirect_uri'] = $redirect;
        $output['scopes'] = $this->sanitizeScopes($input['scopes'] ?? $current['scopes']);

        foreach (['automatic_registration', 'sync_profile', 'rp_logout', 'show_on_login', 'diagnostics_enabled'] as $flag) {
            $output[$flag] = !empty($input[$flag]);
        }

        $role = sanitize_key((string) ($input['registration_role'] ?? $current['registration_role']));
        $output['registration_role'] = $role !== 'administrator' && get_role($role) !== null ? $role : 'subscriber';
        $requestedRedirect = sanitize_text_field((string) ($input['login_redirect'] ?? ''));
        $output['login_redirect'] = $requestedRedirect === '' ? '' : wp_validate_redirect($requestedRedirect, '');

        $newSecret = $input['client_secret'] ?? '';
        if (is_string($newSecret) && $newSecret !== '') {
            try {
                $output['client_secret_encrypted'] = $this->secrets->encrypt($newSecret);
            } catch (RuntimeException) {
                add_settings_error(self::OPTION, 'secret_not_saved', __('The client secret was not saved. Configure a valid external encryption key first.', 'alef-id-login'));
            }
        }
        unset($output['client_secret']);

        return $output;
    }

    public function clientSecret(?array $settings = null): ?string
    {
        $settings ??= $this->all();
        $encrypted = $settings['client_secret_encrypted'] ?? '';
        return is_string($encrypted) && $encrypted !== '' ? $this->secrets->decrypt($encrypted) : null;
    }

    public function isConfigured(): bool
    {
        $settings = $this->all();
        return $settings['issuer'] !== ''
            && $settings['client_id'] !== ''
            && hash_equals($this->redirectUri(), (string) $settings['redirect_uri'])
            && $this->clientSecret($settings) !== null;
    }

    public function redirectUri(): string
    {
        return admin_url('admin-post.php?action=alef_id_callback');
    }

    public function postLogoutRedirectUri(): string
    {
        return admin_url('admin-post.php?action=alef_id_logout_callback');
    }

    private function sanitizeScopes(mixed $value): array
    {
        $scopes = is_string($value) ? preg_split('/\s+/', trim($value)) : $value;
        if (!is_array($scopes)) {
            $scopes = ['openid', 'profile', 'email'];
        }
        $valid = ['openid'];
        foreach ($scopes as $scope) {
            if (is_string($scope) && $scope !== 'openid' && preg_match('/^[\x21\x23-\x5B\x5D-\x7E]{1,100}$/D', $scope) === 1) {
                $valid[] = $scope;
            }
        }
        return array_values(array_unique($valid));
    }
}
