<?php

declare(strict_types=1);

namespace Alef\IdLogin\Tests;

use Alef\IdLogin\Tests\Support\TestWpdb;
use Alef\IdLogin\Tests\Support\WordPressState;
use PHPUnit\Framework\TestCase as PHPUnitTestCase;

abstract class TestCase extends PHPUnitTestCase
{
    protected TestWpdb $wpdb;

    protected function setUp(): void
    {
        parent::setUp();
        WordPressState::reset();
        \Alef\IdLogin\WordPress\Language::reset();
        $this->wpdb = new TestWpdb();
        $GLOBALS['wpdb'] = $this->wpdb;
        unset($_COOKIE['alef_id_login_transaction'], $_COOKIE['alef_id_login_lang'], $_GET['alef_lang'], $_POST['alef_lang']);
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['wpdb'], $GLOBALS['ALEF_ID_LOGIN_ENCRYPTION_KEY']);
        putenv('ALEF_ID_LOGIN_ENCRYPTION_KEY');
        parent::tearDown();
    }

    protected function encryptionKey(): string
    {
        return base64_encode(str_repeat('k', 32));
    }

    protected function transaction(string $state = 'state-state-state-state-state'): \Alef\AlefId\AuthorizationTransaction
    {
        return new \Alef\AlefId\AuthorizationTransaction(
            $state,
            'nonce-value',
            str_repeat('v', 43),
            'https://wordpress.example.test/wp-admin/admin-post.php?action=alef_id_callback',
            time() + 600,
        );
    }
}
