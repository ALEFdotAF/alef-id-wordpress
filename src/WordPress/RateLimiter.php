<?php

declare(strict_types=1);

namespace Alef\IdLogin\WordPress;

use RuntimeException;

final class RateLimiter
{
    public const OPTION = 'alef_id_login_rate_limits';
    private const WINDOW_SECONDS = 300;
    private const MAX_ATTEMPTS = 10;

    public function assertAllowed(string $operation): void
    {
        $address = $_SERVER['REMOTE_ADDR'] ?? '';
        $address = is_string($address) && filter_var($address, FILTER_VALIDATE_IP) !== false ? $address : 'unknown';
        $key = hash('sha256', $operation . '|' . $address . '|' . wp_salt('auth'));
        $now = time();
        $records = get_option(self::OPTION, []);
        if (!is_array($records)) {
            $records = [];
        }

        foreach ($records as $storedKey => $record) {
            if (!is_string($storedKey) || !is_array($record) || !isset($record['expires']) || !is_int($record['expires']) || $record['expires'] <= $now) {
                unset($records[$storedKey]);
            }
        }

        $record = $records[$key] ?? ['count' => 0, 'expires' => $now + self::WINDOW_SECONDS];
        if (!is_int($record['count'] ?? null) || !is_int($record['expires'] ?? null) || $record['count'] >= self::MAX_ATTEMPTS) {
            $this->store($records);
            throw new RuntimeException('Too many ALEF ID attempts. Wait before trying again.');
        }

        $record['count']++;
        $records[$key] = $record;
        $this->store($records);
    }

    /**
     * @param array<string, array{count: int, expires: int}> $records
     */
    private function store(array $records): void
    {
        if (get_option(self::OPTION, null) === null) {
            add_option(self::OPTION, $records, '', false);
            return;
        }

        update_option(self::OPTION, $records, false);
    }
}
