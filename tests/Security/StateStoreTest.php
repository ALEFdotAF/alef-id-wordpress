<?php

declare(strict_types=1);

namespace Alef\IdLogin\Tests\Security;

use Alef\AlefId\AuthorizationTransaction;
use Alef\IdLogin\Tests\Support\WordPressState;
use Alef\IdLogin\Tests\TestCase;
use Alef\IdLogin\WordPress\StateStore;

final class StateStoreTest extends TestCase
{
    public function testStateIsBrowserBoundAutoloadDisabledAndConsumedOnce(): void
    {
        $_COOKIE['alef_id_login_transaction'] = 'browser-binding-browser-binding-browser-binding';
        $store = new StateStore();
        $store->begin(['mode' => 'login', 'redirect_to' => '/account']);
        $transaction = $this->transaction();
        $store->save($transaction);

        $optionName = array_key_first(WordPressState::$options);
        self::assertFalse(WordPressState::$optionAutoload[$optionName]);
        self::assertStringNotContainsString('browser-binding-browser-binding-browser-binding', serialize(WordPressState::$options));

        $consumed = $store->consume($transaction->state);
        self::assertInstanceOf(AuthorizationTransaction::class, $consumed);
        self::assertSame(['mode' => 'login', 'redirect_to' => '/account'], $store->context());
        self::assertNull($store->consume($transaction->state));
    }

    public function testWrongBrowserBindingDoesNotConsumeLegitimateTransaction(): void
    {
        $_COOKIE['alef_id_login_transaction'] = 'original-browser-original-browser-original-browser';
        $store = new StateStore();
        $store->begin(['mode' => 'login']);
        $transaction = $this->transaction();
        $store->save($transaction);

        $_COOKIE['alef_id_login_transaction'] = 'attacker-browser-attacker-browser-attacker-browser';
        self::assertNull($store->consume($transaction->state));
        self::assertCount(1, WordPressState::$options);

        $_COOKIE['alef_id_login_transaction'] = 'original-browser-original-browser-original-browser';
        self::assertInstanceOf(AuthorizationTransaction::class, $store->consume($transaction->state));
    }

    public function testAtomicDeleteFailureRejectsConcurrentReplay(): void
    {
        $_COOKIE['alef_id_login_transaction'] = 'browser-binding-browser-binding-browser-binding';
        $store = new StateStore();
        $store->begin(['mode' => 'login']);
        $transaction = $this->transaction();
        $store->save($transaction);
        $this->wpdb->rowsDeleted = 0;

        self::assertNull($store->consume($transaction->state));
    }

    public function testInvalidStateNeverQueriesOrReturnsSecrets(): void
    {
        $store = new StateStore();

        self::assertNull($store->consume('../../invalid'));
        self::assertSame([], $this->wpdb->queries);
    }
}
