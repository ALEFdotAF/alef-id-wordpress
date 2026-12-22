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

        $_COOKIE['alef_id_login_transaction'] = WordPressState::$cookies['alef_id_login_transaction'][0];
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

    public function testStartingANewFlowInvalidatesThePreviousBrowserBinding(): void
    {
        $store = new StateStore();
        $store->begin(['mode' => 'login']);
        $first = $this->transaction('state-state-state-state-one');
        $store->save($first);
        $firstCookie = $_COOKIE['alef_id_login_transaction'];

        $store->begin(['mode' => 'login']);
        $second = $this->transaction('state-state-state-state-two');
        $store->save($second);

        $_COOKIE['alef_id_login_transaction'] = $firstCookie;
        self::assertNull($store->consume($first->state));

        $_COOKIE['alef_id_login_transaction'] = WordPressState::$cookies['alef_id_login_transaction'][0];
        self::assertInstanceOf(AuthorizationTransaction::class, $store->consume($second->state));
    }

    public function testExpiredTransactionIsDeletedAndRejected(): void
    {
        $store = new StateStore();
        $store->begin(['mode' => 'login']);
        $transaction = new AuthorizationTransaction(
            'state-state-state-state-state',
            'nonce-value',
            str_repeat('v', 43),
            'https://wordpress.example.test/wp-admin/admin-post.php?action=alef_id_callback',
            time() - 5,
        );
        $store->save($transaction);

        self::assertNull($store->consume($transaction->state));
        self::assertSame([], array_filter(array_keys(WordPressState::$options), static fn (string $key): bool => str_starts_with($key, 'alef_id_tx_')));
    }
}
