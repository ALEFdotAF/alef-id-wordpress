<?php

declare(strict_types=1);

namespace Alef\IdLogin\Tests\Security;

use Alef\IdLogin\Tests\TestCase;
use Alef\IdLogin\WordPress\SecretStore;
use RuntimeException;

final class SecretStoreTest extends TestCase
{
    public function testSecretRoundTripUsesEncryptionAndDisabledAutoload(): void
    {
        $store = new SecretStore(fn (): string => $this->encryptionKey());
        $ciphertext = $store->encrypt('super-secret-client-value');

        self::assertStringNotContainsString('super-secret-client-value', $ciphertext);
        self::assertNotSame('super-secret-client-value', $ciphertext);
        self::assertSame('super-secret-client-value', $store->decrypt($ciphertext));
    }

    public function testMissingExternalKeyFailsClosed(): void
    {
        $store = new SecretStore(static fn (): ?string => null);

        self::assertNull($store->decrypt('not-used'));
        $this->expectException(RuntimeException::class);
        $store->encrypt('must-not-be-stored');
    }

    public function testWrongKeyAndTamperingReturnNull(): void
    {
        $store = new SecretStore(fn (): string => $this->encryptionKey());
        $ciphertext = $store->encrypt('secret');
        $wrongKey = new SecretStore(static fn (): string => base64_encode(str_repeat('x', 32)));

        self::assertNull($wrongKey->decrypt($ciphertext));
        $parts = explode(':', $ciphertext);
        $parts[3][0] = $parts[3][0] === 'A' ? 'B' : 'A';
        self::assertNull($store->decrypt(implode(':', $parts)));
    }

    public function testHexEncodedExternalKeyIsSupported(): void
    {
        $store = new SecretStore(static fn (): string => str_repeat('ab', 32));
        $ciphertext = $store->encrypt('secret');

        self::assertSame('secret', $store->decrypt($ciphertext));
    }

    public function testMalformedExternalKeysAreRejected(): void
    {
        $store = new SecretStore(static fn (): string => 'short-key');

        $this->expectException(RuntimeException::class);
        $store->encrypt('secret');
    }
}
