<?php

declare(strict_types=1);

namespace Alef\IdLogin\WordPress;

use Alef\AlefId\AuthorizationTransaction;
use Alef\AlefId\Pkce;
use Alef\AlefId\StateStoreInterface;
use RuntimeException;

final class StateStore implements StateStoreInterface
{
    public const COOKIE = 'alef_id_login_transaction';
    private const PREFIX = 'alef_id_tx_';
    private array $nextContext = [];
    private array $consumedContext = [];
    private ?string $generatedBinding = null;

    public function begin(array $context): void
    {
        $this->nextContext = $context;
        $this->consumedContext = [];
        $this->purgeExpired();
        $previous = $_COOKIE[self::COOKIE] ?? null;
        if (is_string($previous) && preg_match('/^[A-Za-z0-9._~-]{32,256}$/D', $previous) === 1) {
            $this->purgeBrowser($previous);
        }
        $binding = Pkce::base64Url(random_bytes(32));
        $this->generatedBinding = $binding;
        $this->setCookie($binding, time() + 600);
        $_COOKIE[self::COOKIE] = $binding;
    }

    public function save(AuthorizationTransaction $transaction): void
    {
        $binding = $this->browserBinding();
        if ($binding === null) {
            throw new RuntimeException('The browser transaction cookie is unavailable.');
        }

        $record = [
            'transaction' => $transaction,
            'browser_hash' => hash('sha256', $binding),
            'context' => $this->nextContext,
        ];
        if (!add_option($this->optionName($transaction->state), $record, '', false)) {
            throw new RuntimeException('The authorization transaction could not be created.');
        }
    }

    public function consume(string $state): ?AuthorizationTransaction
    {
        $this->consumedContext = [];
        if (preg_match('/^[A-Za-z0-9._~-]{16,512}$/D', $state) !== 1) {
            return null;
        }

        $optionName = $this->optionName($state);
        $record = get_option($optionName, null);
        $transaction = is_array($record) ? ($record['transaction'] ?? null) : null;
        $binding = $this->browserBinding();
        if (!$transaction instanceof AuthorizationTransaction
            || !is_array($record)
            || !isset($record['browser_hash'], $record['context'])
            || !is_string($record['browser_hash'])
            || !is_array($record['context'])
            || $binding === null
            || !hash_equals($record['browser_hash'], hash('sha256', $binding))) {
            return null;
        }

        if ($transaction->expiresAt <= time()) {
            $this->deleteOption($optionName);
            return null;
        }

        global $wpdb;
        $query = $wpdb->prepare("DELETE FROM {$wpdb->options} WHERE option_name = %s", $optionName);
        if ($wpdb->query($query) !== 1) {
            return null;
        }
        if (function_exists('wp_cache_delete')) {
            wp_cache_delete($optionName, 'options');
        }

        $this->consumedContext = $record['context'];
        $this->setCookie('', time() - 3600);
        unset($_COOKIE[self::COOKIE]);
        return $transaction;
    }

    public function context(): array
    {
        return $this->consumedContext;
    }

    private function optionName(string $state): string
    {
        return self::PREFIX . hash('sha256', $state);
    }

    private function browserBinding(): ?string
    {
        $binding = $_COOKIE[self::COOKIE] ?? $this->generatedBinding;
        return is_string($binding) && preg_match('/^[A-Za-z0-9._~-]{32,256}$/D', $binding) === 1 ? $binding : null;
    }

    private function setCookie(string $value, int $expires): void
    {
        setcookie(self::COOKIE, $value, [
            'expires' => $expires,
            'path' => '/',
            'secure' => true,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }

    private function deleteOption(string $optionName): void
    {
        global $wpdb;
        $query = $wpdb->prepare("DELETE FROM {$wpdb->options} WHERE option_name = %s", $optionName);
        $wpdb->query($query);
        if (function_exists('wp_cache_delete')) {
            wp_cache_delete($optionName, 'options');
        }
        delete_option($optionName);
    }

    private function purgeExpired(): void
    {
        $this->purgeMatching(static function (array $record): bool {
            $transaction = $record['transaction'] ?? null;
            return !$transaction instanceof AuthorizationTransaction || $transaction->expiresAt <= time();
        });
    }

    private function purgeBrowser(string $binding): void
    {
        $hash = hash('sha256', $binding);
        $this->purgeMatching(static function (array $record) use ($hash): bool {
            return isset($record['browser_hash']) && is_string($record['browser_hash']) && hash_equals($record['browser_hash'], $hash);
        });
    }

    /**
     * @param callable(array<string, mixed>): bool $match
     */
    private function purgeMatching(callable $match): void
    {
        global $wpdb;
        if (!isset($wpdb) || !method_exists($wpdb, 'get_col')) {
            return;
        }

        $names = $wpdb->get_col($wpdb->prepare(
            "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s",
            self::PREFIX . '%',
        ));
        if (!is_array($names)) {
            return;
        }

        foreach ($names as $name) {
            if (!is_string($name) || !str_starts_with($name, self::PREFIX)) {
                continue;
            }
            $record = get_option($name, null);
            if (!is_array($record) || $match($record)) {
                $this->deleteOption($name);
            }
        }
    }
}
