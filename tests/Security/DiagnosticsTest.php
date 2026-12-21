<?php

declare(strict_types=1);

namespace Alef\IdLogin\Tests\Security;

use Alef\IdLogin\Tests\Support\WordPressState;
use Alef\IdLogin\Tests\TestCase;
use Alef\IdLogin\WordPress\Diagnostics;
use Alef\IdLogin\WordPress\SecretStore;
use Alef\IdLogin\WordPress\Settings;

final class DiagnosticsTest extends TestCase
{
    public function testDiagnosticsAreOptInBoundedAndRedactSensitiveContext(): void
    {
        $secretStore = new SecretStore(fn (): string => $this->encryptionKey());
        $settings = new Settings($secretStore);
        $settings->install();
        $diagnostics = new Diagnostics($settings, $secretStore);

        $diagnostics->record('callback_rejected', [
            'code' => 'authorization-code',
            'access_token' => 'access-token-value',
            'id_token' => 'id-token-value',
            'client_secret' => 'client-secret-value',
            'email' => 'private@example.test',
        ]);
        self::assertSame([], $diagnostics->events());

        $all = $settings->all();
        $all['diagnostics_enabled'] = true;
        update_option('alef_id_login_settings', $all, false);
        $diagnostics->record('callback_rejected', [
            'code' => 'authorization-code',
            'access_token' => 'access-token-value',
            'id_token' => 'id-token-value',
            'client_secret' => 'client-secret-value',
            'email' => 'private@example.test',
        ]);

        $serialized = serialize($diagnostics->events());
        self::assertStringContainsString('callback_rejected', $serialized);
        foreach (['authorization-code', 'access-token-value', 'id-token-value', 'client-secret-value', 'private@example.test'] as $sensitive) {
            self::assertStringNotContainsString($sensitive, $serialized);
        }
        self::assertFalse(WordPressState::$optionAutoload['alef_id_login_diagnostics']);
    }

    public function testStatusNeverContainsEncryptedOrPlaintextSecret(): void
    {
        $secretStore = new SecretStore(fn (): string => $this->encryptionKey());
        $settings = new Settings($secretStore);
        $settings->install();
        $diagnostics = new Diagnostics($settings, $secretStore);
        $status = $diagnostics->status();

        self::assertArrayHasKey('external_key_configured', $status);
        self::assertArrayHasKey('client_secret_decryptable', $status);
        self::assertStringNotContainsString('encrypted', (string) json_encode(array_keys($status)));
    }
}
