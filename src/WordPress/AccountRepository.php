<?php

declare(strict_types=1);

namespace Alef\IdLogin\WordPress;

use DomainException;
use RuntimeException;
use WP_Error;

final class AccountRepository
{
    public const ISSUER_META = '_alef_id_login_issuer';
    public const SUBJECT_META = '_alef_id_login_subject';

    public function findLinkedUserId(string $issuer, string $subject): ?int
    {
        $ids = get_users([
            'fields' => 'ID',
            'number' => 1,
            'meta_query' => [
                'relation' => 'AND',
                ['key' => self::ISSUER_META, 'value' => $issuer, 'compare' => '='],
                ['key' => self::SUBJECT_META, 'value' => $subject, 'compare' => '='],
            ],
        ]);
        $id = $ids[0] ?? null;
        return is_numeric($id) ? (int) $id : null;
    }

    public function link(int $userId, string $issuer, string $subject): void
    {
        if ($userId < 1 || get_userdata($userId) === false || $issuer === '' || $subject === '' || strlen($subject) > 255) {
            throw new DomainException('The ALEF ID account link is invalid.');
        }
        $existing = $this->findLinkedUserId($issuer, $subject);
        if ($existing !== null && $existing !== $userId) {
            throw new DomainException('This ALEF ID account is already linked to another WordPress account.');
        }

        update_user_meta($userId, self::ISSUER_META, $issuer);
        update_user_meta($userId, self::SUBJECT_META, $subject);
    }

    public function register(array $claims, string $role, array $grantedScopes = ['openid', 'profile', 'email']): int
    {
        $email = $claims['email'] ?? null;
        if (!in_array('email', $grantedScopes, true) || !is_string($email) || is_email($email) === false || ($claims['email_verified'] ?? null) !== true) {
            throw new DomainException('Automatic registration requires a verified email address from ALEF ID.');
        }
        if (email_exists($email) !== false) {
            throw new DomainException('An account with this email already exists. Sign in and explicitly link ALEF ID instead.');
        }
        if ($role === 'administrator' || get_role($role) === null) {
            throw new DomainException('The configured registration role is not allowed.');
        }

        $userId = wp_insert_user([
            'user_login' => $this->uniqueUsername($claims),
            'user_email' => $email,
            'display_name' => in_array('profile', $grantedScopes, true) && isset($claims['name']) && is_string($claims['name']) ? sanitize_text_field($claims['name']) : '',
            'first_name' => in_array('profile', $grantedScopes, true) && isset($claims['given_name']) && is_string($claims['given_name']) ? sanitize_text_field($claims['given_name']) : '',
            'last_name' => in_array('profile', $grantedScopes, true) && isset($claims['family_name']) && is_string($claims['family_name']) ? sanitize_text_field($claims['family_name']) : '',
            'role' => $role,
        ]);
        if ($userId instanceof WP_Error) {
            throw new DomainException('WordPress could not create the ALEF ID user.');
        }

        return $userId;
    }

    public function syncProfile(int $userId, array $claims, array $grantedScopes): void
    {
        $data = ['ID' => $userId];
        if (in_array('profile', $grantedScopes, true)) {
            $map = [
                'given_name' => 'first_name',
                'family_name' => 'last_name',
                'name' => 'display_name',
            ];
            foreach ($map as $claim => $field) {
                if (isset($claims[$claim]) && is_string($claims[$claim])) {
                    $data[$field] = sanitize_text_field($claims[$claim]);
                }
            }
            if (isset($claims['website']) && is_string($claims['website'])) {
                $data['user_url'] = esc_url_raw($claims['website']);
            }
        }

        if (in_array('email', $grantedScopes, true)
            && ($claims['email_verified'] ?? null) === true
            && isset($claims['email'])
            && is_string($claims['email'])
            && is_email($claims['email']) !== false) {
            $existing = email_exists($claims['email']);
            if ($existing === false || $existing === $userId) {
                $data['user_email'] = $claims['email'];
            }
        }

        if (count($data) > 1) {
            $result = wp_update_user($data);
            if ($result instanceof WP_Error) {
                throw new RuntimeException('The WordPress profile could not be synchronized.');
            }
        }
        update_user_meta($userId, '_alef_id_login_last_sync', time());
    }

    private function uniqueUsername(array $claims): string
    {
        $preferred = $claims['preferred_username'] ?? null;
        $source = is_string($preferred) && $preferred !== '' ? $preferred : 'alef-' . hash('sha256', (string) ($claims['sub'] ?? random_bytes(16)));
        $base = substr(sanitize_user($source, true), 0, 50);
        if ($base === '') {
            $base = 'alef-user';
        }
        $candidate = $base;
        $suffix = 1;
        while (username_exists($candidate) !== false) {
            $candidate = $base . '-' . $suffix++;
        }
        return $candidate;
    }
}
