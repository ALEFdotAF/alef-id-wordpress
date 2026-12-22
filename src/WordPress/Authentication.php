<?php

declare(strict_types=1);

namespace Alef\IdLogin\WordPress;

use Alef\AlefId\AuthorizationTransaction;
use Alef\AlefId\Exception\AlefIdException;
use Alef\AlefId\Pkce;
use DomainException;
use RuntimeException;

final class Authentication
{
    private readonly RateLimiter $rateLimiter;

    public function __construct(
        private readonly Settings $settings,
        private readonly AccountRepository $accounts,
        private readonly Diagnostics $diagnostics,
        private readonly GatewayFactory $gateways,
    ) {
        $this->rateLimiter = new RateLimiter();
    }

    public function login(): void
    {
        check_admin_referer('alef_id_login', '_alef_id_nonce');
        $redirect = isset($_POST['redirect_to']) && is_string($_POST['redirect_to'])
            ? wp_validate_redirect(wp_unslash($_POST['redirect_to']), '')
            : '';
        $this->start('login', ['mode' => 'login', 'redirect_to' => $redirect]);
    }

    public function link(): void
    {
        check_admin_referer('alef_id_link', '_alef_id_nonce');
        $user = wp_get_current_user();
        $confirmation = $_POST['alef_id_confirm_link'] ?? '';
        $password = $_POST['alef_id_current_password'] ?? '';
        if ($user->ID < 1 || $confirmation !== '1' || !is_string($password) || $password === '') {
            $this->fail(Language::translate('Sign in and explicitly confirm the ALEF ID account link.'));
        }

        $proof = wp_authenticate($user->user_login, $password);
        unset($password, $_POST['alef_id_current_password']);
        if ($proof instanceof \WP_Error || $proof->ID !== $user->ID) {
            $this->fail(Language::translate('WordPress re-authentication failed. The account was not linked.'));
        }

        $this->start('link', ['mode' => 'link', 'link_user_id' => $user->ID, 'redirect_to' => home_url('/')]);
    }

    public function callback(): void
    {
        $parameters = [];
        foreach (['code', 'state', 'error'] as $name) {
            if (isset($_GET[$name]) && is_string($_GET[$name])) {
                $parameters[$name] = wp_unslash($_GET[$name]);
            }
        }

        $store = new StateStore();
        try {
            $this->rateLimiter->assertAllowed('callback');
            $gateway = $this->gateways->create($store);
            $tokens = $gateway->handleCallback($parameters);
            $context = $store->context();
            $settings = $this->settings->all();
            $idClaims = $tokens->claims();
            $claims = $settings['sync_profile'] ? $gateway->userInfo($tokens) : $idClaims;
            $subject = $idClaims['sub'] ?? null;
            if (!is_string($subject) || $subject === '' || strlen($subject) > 255) {
                throw new RuntimeException('The provider response has no valid subject.');
            }

            $grantedScopes = $this->grantedScopes($tokens->scope(), $settings['scopes']);
            if (($context['mode'] ?? '') === 'link') {
                $userId = $this->completeLink($context, $settings['issuer'], $subject, $claims, $grantedScopes);
                $redirect = is_string($context['redirect_to'] ?? null) ? $context['redirect_to'] : home_url('/');
            } elseif (($context['mode'] ?? '') === 'login') {
                $userId = $this->completeLogin($settings, $subject, $claims, $grantedScopes);
                $redirect = $settings['login_redirect'] !== ''
                    ? $settings['login_redirect']
                    : (is_string($context['redirect_to'] ?? null) && $context['redirect_to'] !== '' ? $context['redirect_to'] : home_url('/'));
            } else {
                throw new RuntimeException('The authorization transaction has an invalid purpose.');
            }
        } catch (AlefIdException|DomainException|RuntimeException) {
            $this->diagnostics->record('callback_rejected');
            $this->fail(Language::translate('ALEF ID authentication could not be completed. Verify account state before retrying.'));
        }

        $redirect = wp_validate_redirect($redirect, home_url('/'));
        wp_safe_redirect($redirect, 302, 'ALEF ID Login');
        exit;
    }

    public function logout(): void
    {
        check_admin_referer('alef_id_logout', '_alef_id_nonce');
        $settings = $this->settings->all();
        $logoutUrl = home_url('/');
        if ($settings['rp_logout']) {
            $store = new StateStore();
            try {
                $state = Pkce::base64Url(random_bytes(32));
                $store->begin(['mode' => 'logout']);
                $store->save(new AuthorizationTransaction(
                    $state,
                    '',
                    '',
                    $this->settings->postLogoutRedirectUri(),
                    time() + 600,
                ));
                $logoutUrl = $this->gateways->create($store)->createLogoutUrl($this->settings->postLogoutRedirectUri(), $state);
            } catch (AlefIdException|RuntimeException) {
                $this->diagnostics->record('provider_error');
                $logoutUrl = home_url('/');
            }
        }

        wp_logout();
        $this->diagnostics->record('logout_succeeded');
        if ($logoutUrl === home_url('/')) {
            wp_safe_redirect($logoutUrl, 302, 'ALEF ID Login');
        } else {
            wp_redirect($logoutUrl, 302, 'ALEF ID Login');
        }
        exit;
    }

    public function logoutCallback(): void
    {
        $state = $_GET['state'] ?? '';
        $store = new StateStore();
        if (!is_string($state) || $store->consume($state) === null || ($store->context()['mode'] ?? '') !== 'logout') {
            $this->fail(Language::translate('The ALEF ID logout response is invalid or has expired.'));
        }
        wp_safe_redirect(home_url('/'), 302, 'ALEF ID Login');
        exit;
    }

    private function start(string $operation, array $context): void
    {
        if (!$this->settings->isConfigured()) {
            $this->diagnostics->record('configuration_error');
            $this->fail(Language::translate('ALEF ID sign-in is unavailable. Check the external encryption key and plugin settings.'));
        }

        try {
            $this->rateLimiter->assertAllowed($operation);
            $store = new StateStore();
            $store->begin($context);
            $scopes = apply_filters('alef_id_login_scopes', $this->settings->all()['scopes']);
            $request = $this->gateways->create($store)->createAuthorizationRequest($scopes);
            $this->diagnostics->record('login_started');
        } catch (AlefIdException|RuntimeException) {
            $this->diagnostics->record('provider_error');
            $this->fail(Language::translate('ALEF ID sign-in could not be started. Please try again later.'));
        }

        wp_redirect($request->authorizationUrl, 302, 'ALEF ID Login');
        exit;
    }

    private function completeLink(array $context, string $issuer, string $subject, array $claims, array $scopes): int
    {
        $userId = $context['link_user_id'] ?? 0;
        if (!is_int($userId) || $userId < 1 || !is_user_logged_in() || wp_get_current_user()->ID !== $userId) {
            throw new RuntimeException('The linking account is no longer authenticated.');
        }
        $this->accounts->link($userId, $issuer, $subject);
        $this->accounts->syncProfile($userId, $claims, $scopes);
        $this->diagnostics->record('link_succeeded');
        return $userId;
    }

    private function completeLogin(array $settings, string $subject, array $claims, array $scopes): int
    {
        if (is_user_logged_in()) {
            throw new RuntimeException('An existing session cannot be linked by the login flow.');
        }
        $userId = $this->accounts->findLinkedUserId($settings['issuer'], $subject);
        if ($userId === null) {
            if (!$settings['automatic_registration']) {
                throw new RuntimeException('Automatic registration is disabled.');
            }
            $userId = $this->accounts->register($claims, $settings['registration_role'], $scopes);
            $this->accounts->link($userId, $settings['issuer'], $subject);
            $this->diagnostics->record('registration_succeeded');
        }

        $this->accounts->syncProfile($userId, $claims, $scopes);
        wp_set_current_user($userId);
        wp_set_auth_cookie($userId, true, true);
        $this->diagnostics->record('login_succeeded');
        return $userId;
    }

    private function grantedScopes(?string $responseScope, array $requested): array
    {
        if ($responseScope === null) {
            return $requested;
        }
        $granted = preg_split('/\s+/', trim($responseScope)) ?: [];
        return array_values(array_intersect($requested, array_filter($granted, 'is_string')));
    }

    private function fail(string $message): never
    {
        wp_die(esc_html($message), esc_html(Language::translate('ALEF ID authentication failed')), ['response' => 403]);
        throw new RuntimeException('Unreachable.');
    }
}
