<?php

declare(strict_types=1);

namespace Alef\IdLogin\WordPress;

use RuntimeException;

final class RateLimiter
{
    public function assertAllowed(string $operation): void
    {
        $address = $_SERVER['REMOTE_ADDR'] ?? '';
        $address = is_string($address) && filter_var($address, FILTER_VALIDATE_IP) !== false ? $address : 'unknown';
        $key = 'alef_id_rl_' . hash('sha256', $operation . '|' . $address . '|' . wp_salt('auth'));
        $record = get_option($key, ['count' => 0, 'expires' => time() + 300]);
        if (!is_array($record) || !isset($record['count'], $record['expires']) || $record['expires'] <= time()) {
            $record = ['count' => 0, 'expires' => time() + 300];
        }
        if (!is_int($record['count']) || !is_int($record['expires']) || $record['count'] >= 10) {
            throw new RuntimeException('Too many ALEF ID attempts. Wait before trying again.');
        }

        $record['count']++;
        if (get_option($key, null) === null) {
            add_option($key, $record, '', false);
        } else {
            update_option($key, $record, false);
        }
    }
}
