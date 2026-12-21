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
        if (!$this->browserBinding()) {
            $binding = Pkce::base64Url(random_bytes(32));
            $this->generatedBinding = $binding;
            $this->setCookie($binding, time() + 600);
        }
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
            || !hash_equals($record['browser_hash'], hash('sha256', $binding))
            || $transaction->expiresAt <= time()) {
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
}
