<?php

declare(strict_types=1);

namespace Alef\IdLogin\WordPress;

use Closure;
use RuntimeException;

final class SecretStore
{
    private const CIPHER = 'aes-256-gcm';
    private Closure $keyProvider;

    public function __construct(?callable $keyProvider = null)
    {
        $this->keyProvider = $keyProvider === null ? self::externalKey(...): Closure::fromCallable($keyProvider);
    }

    public function hasKey(): bool
    {
        try {
            $this->key();
            return true;
        } catch (RuntimeException) {
            return false;
        }
    }

    public function encrypt(#[\SensitiveParameter] string $plaintext): string
    {
        if ($plaintext === '') {
            throw new RuntimeException('A non-empty client secret is required.');
        }

        $iv = random_bytes(12);
        $tag = '';
        $ciphertext = openssl_encrypt($plaintext, self::CIPHER, $this->key(), OPENSSL_RAW_DATA, $iv, $tag);
        if ($ciphertext === false || strlen($tag) !== 16) {
            throw new RuntimeException('The client secret could not be encrypted.');
        }

        return 'v1:' . base64_encode($iv) . ':' . base64_encode($tag) . ':' . base64_encode($ciphertext);
    }

    public function decrypt(string $encoded): ?string
    {
        if (!$this->hasKey()) {
            return null;
        }

        $parts = explode(':', $encoded);
        if (count($parts) !== 4 || $parts[0] !== 'v1') {
            return null;
        }

        $iv = base64_decode($parts[1], true);
        $tag = base64_decode($parts[2], true);
        $ciphertext = base64_decode($parts[3], true);
        if ($iv === false || $tag === false || $ciphertext === false || strlen($iv) !== 12 || strlen($tag) !== 16) {
            return null;
        }

        $plaintext = openssl_decrypt($ciphertext, self::CIPHER, $this->key(), OPENSSL_RAW_DATA, $iv, $tag);
        return is_string($plaintext) && $plaintext !== '' ? $plaintext : null;
    }

    private function key(): string
    {
        $encoded = ($this->keyProvider)();
        if (!is_string($encoded) || $encoded === '') {
            throw new RuntimeException('The external ALEF ID encryption key is not configured.');
        }

        if (strlen($encoded) === 64 && ctype_xdigit($encoded)) {
            $binary = hex2bin($encoded);
        } else {
            $binary = base64_decode($encoded, true);
        }
        if (!is_string($binary) || strlen($binary) !== 32) {
            throw new RuntimeException('The external ALEF ID encryption key must contain 32 bytes.');
        }

        return $binary;
    }

    private static function externalKey(): ?string
    {
        if (defined('ALEF_ID_LOGIN_ENCRYPTION_KEY')) {
            $value = constant('ALEF_ID_LOGIN_ENCRYPTION_KEY');
            return is_string($value) ? $value : null;
        }

        $value = getenv('ALEF_ID_LOGIN_ENCRYPTION_KEY');
        return is_string($value) && $value !== '' ? $value : null;
    }
}
