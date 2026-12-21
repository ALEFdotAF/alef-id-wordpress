<?php

declare(strict_types=1);

namespace Alef\IdLogin\Tests\Security;

use Alef\AlefId\AuthorizationRequest;
use Alef\AlefId\AuthorizationTransaction;
use Alef\AlefId\Exception\StateMismatchException;
use Alef\AlefId\TokenSet;
use Alef\IdLogin\Tests\Support\DieException;
use Alef\IdLogin\Tests\Support\RedirectException;
use Alef\IdLogin\Tests\Support\WordPressState;
use Alef\IdLogin\Tests\TestCase;
use Alef\IdLogin\WordPress\AccountRepository;
use Alef\IdLogin\WordPress\Authentication;
use Alef\IdLogin\WordPress\Diagnostics;
use Alef\IdLogin\WordPress\GatewayFactory;
use Alef\IdLogin\WordPress\IdentityGateway;
use Alef\IdLogin\WordPress\SecretStore;
use Alef\IdLogin\WordPress\Settings;
use Alef\IdLogin\WordPress\StateStore;

final class AuthenticationTest extends TestCase
{
    private Settings $settings;
    private FakeGatewayFactory $factory;
    private FakeIdentityGateway $gateway;

    protected function setUp(): void
    {
        parent::setUp();
        $secrets = new SecretStore(fn (): string => $this->encryptionKey());
        $this->settings = new Settings($secrets);
        $this->settings->install();
        $values = $this->settings->sanitize([
            'issuer' => 'https://id.example.test',
            'client_id' => 'client-id',
            'redirect_uri' => $this->settings->redirectUri(),
            'client_secret' => 'client-secret',
            'scopes' => 'openid profile email',
            'sync_profile' => true,
            'registration_role' => 'subscriber',
        ]);
        update_option(Settings::OPTION, $values, false);
        $this->gateway = new FakeIdentityGateway();
        $this->factory = new FakeGatewayFactory($this->gateway);
    }

    public function testLoginStartsServerSidePkceTransactionAndRedirects(): void
    {
        $_POST = ['redirect_to' => '/account'];
        $authentication = $this->authentication();

        try {
            $authentication->login();
            self::fail('Expected redirect.');
        } catch (RedirectException $redirect) {
            self::assertStringStartsWith('https://id.example.test/authorize', $redirect->url);
        }

        self::assertTrue($this->factory->created);
        self::assertCount(1, array_filter(array_keys(WordPressState::$options), static fn (string $key): bool => str_starts_with($key, 'alef_id_tx_')));
        self::assertSame(['openid', 'profile', 'email'], $this->gateway->scopes);
        [, $cookie] = WordPressState::$cookies[StateStore::COOKIE];
        self::assertTrue($cookie['secure']);
        self::assertTrue($cookie['httponly']);
        self::assertSame('Lax', $cookie['samesite']);
    }

    public function testLinkStartFailsWithoutFreshWordPressPasswordProof(): void
    {
        WordPressState::addUser(['ID' => 1]);
        WordPressState::$currentUserId = 1;
        WordPressState::$passwordValid = false;
        $_POST = [
            'alef_id_current_password' => 'wrong-password',
            'alef_id_confirm_link' => '1',
        ];

        $this->expectException(DieException::class);
        try {
            $this->authentication()->link();
        } finally {
            self::assertFalse($this->factory->created);
            self::assertSame([], array_filter(array_keys(WordPressState::$options), static fn (string $key): bool => str_starts_with($key, 'alef_id_tx_')));
        }
    }

    public function testCallbackNeverMergesByVerifiedEmailAlone(): void
    {
        WordPressState::addUser(['ID' => 1, 'user_email' => 'owner@example.test']);
        $values = $this->settings->all();
        $values['automatic_registration'] = true;
        update_option(Settings::OPTION, $values, false);
        $this->gateway->claims = [
            'sub' => 'new-subject',
            'email' => 'owner@example.test',
            'email_verified' => true,
            'preferred_username' => 'new-person',
        ];
        $this->prepareCallback(['mode' => 'login']);

        $this->expectException(DieException::class);
        try {
            $this->authentication()->callback();
        } finally {
            self::assertCount(1, WordPressState::$users);
            self::assertSame(0, WordPressState::$currentUserId);
            self::assertNull(WordPressState::$authCookieUser);
        }
    }

    public function testConfiguredAutomaticRegistrationCreatesNewSubjectOnly(): void
    {
        $values = $this->settings->all();
        $values['automatic_registration'] = true;
        update_option(Settings::OPTION, $values, false);
        $this->gateway->claims = [
            'sub' => 'new-subject',
            'email' => 'new@example.test',
            'email_verified' => true,
            'preferred_username' => 'new-person',
            'name' => 'New Person',
        ];
        $this->prepareCallback(['mode' => 'login', 'redirect_to' => '/account']);

        try {
            $this->authentication()->callback();
            self::fail('Expected redirect.');
        } catch (RedirectException $redirect) {
            self::assertSame('/account', $redirect->url);
        }

        $accounts = new AccountRepository();
        $userId = $accounts->findLinkedUserId('https://id.example.test', 'new-subject');
        self::assertNotNull($userId);
        self::assertSame($userId, WordPressState::$authCookieUser);
        $serialized = serialize([WordPressState::$options, WordPressState::$userMeta]);
        self::assertStringNotContainsString('test-access-token', $serialized);
        self::assertStringNotContainsString('test-refresh-token', $serialized);
        self::assertStringNotContainsString('test-id-token', $serialized);
    }

    public function testExplicitLinkCallbackRequiresSameAuthenticatedAccount(): void
    {
        WordPressState::addUser(['ID' => 1]);
        WordPressState::addUser(['ID' => 2]);
        WordPressState::$currentUserId = 2;
        $this->gateway->claims = ['sub' => 'subject-1', 'email' => 'one@example.test', 'email_verified' => true];
        $this->prepareCallback(['mode' => 'link', 'link_user_id' => 1]);

        $this->expectException(DieException::class);
        try {
            $this->authentication()->callback();
        } finally {
            self::assertSame([], WordPressState::$userMeta);
            self::assertNull(WordPressState::$authCookieUser);
        }
    }

    public function testExplicitLinkCallbackLinksAndSyncsWithoutChangingSession(): void
    {
        WordPressState::addUser(['ID' => 1, 'user_email' => 'old@example.test']);
        WordPressState::$currentUserId = 1;
        $this->gateway->claims = [
            'sub' => 'subject-1',
            'email' => 'new@example.test',
            'email_verified' => true,
            'name' => 'Linked User',
        ];
        $this->prepareCallback(['mode' => 'link', 'link_user_id' => 1]);

        try {
            $this->authentication()->callback();
            self::fail('Expected redirect.');
        } catch (RedirectException) {
        }

        self::assertSame(1, (new AccountRepository())->findLinkedUserId('https://id.example.test', 'subject-1'));
        self::assertSame('Linked User', WordPressState::$users[1]->display_name);
        self::assertSame('new@example.test', WordPressState::$users[1]->user_email);
        self::assertNull(WordPressState::$authCookieUser);
    }

    public function testDisabledRegistrationFailsClosed(): void
    {
        $this->gateway->claims = ['sub' => 'new-subject', 'email' => 'new@example.test', 'email_verified' => true];
        $this->prepareCallback(['mode' => 'login']);

        $this->expectException(DieException::class);
        $this->authentication()->callback();
    }

    public function testRpInitiatedLogoutUsesOneTimeState(): void
    {
        WordPressState::addUser(['ID' => 1]);
        WordPressState::$currentUserId = 1;
        $values = $this->settings->all();
        $values['rp_logout'] = true;
        update_option(Settings::OPTION, $values, false);
        $authentication = $this->authentication();

        try {
            $authentication->logout();
            self::fail('Expected provider logout redirect.');
        } catch (RedirectException $redirect) {
            self::assertStringStartsWith('https://id.example.test/logout?state=', $redirect->url);
            $state = substr($redirect->url, strlen('https://id.example.test/logout?state='));
        }
        self::assertTrue(WordPressState::$loggedOut);
        $_COOKIE[StateStore::COOKIE] = WordPressState::$cookies[StateStore::COOKIE][0];
        $_GET = ['state' => $state];

        try {
            $authentication->logoutCallback();
            self::fail('Expected local logout redirect.');
        } catch (RedirectException $redirect) {
            self::assertSame(home_url('/'), $redirect->url);
        }
        $this->expectException(DieException::class);
        $authentication->logoutCallback();
    }

    private function authentication(): Authentication
    {
        return new Authentication(
            $this->settings,
            new AccountRepository(),
            new Diagnostics($this->settings, new SecretStore(fn (): string => $this->encryptionKey())),
            $this->factory,
        );
    }

    private function prepareCallback(array $context): void
    {
        $state = str_repeat('s', 43);
        $_COOKIE[StateStore::COOKIE] = str_repeat('b', 43);
        $store = new StateStore();
        $store->begin($context);
        $store->save(new AuthorizationTransaction(
            $state,
            'nonce',
            str_repeat('v', 43),
            $this->settings->redirectUri(),
            time() + 600,
        ));
        $_GET = ['state' => $state, 'code' => 'authorization-code'];
    }
}

final class FakeGatewayFactory implements GatewayFactory
{
    public bool $created = false;

    public function __construct(private readonly FakeIdentityGateway $gateway)
    {
    }

    public function create(StateStore $stateStore): IdentityGateway
    {
        $this->created = true;
        $this->gateway->store = $stateStore;
        return $this->gateway;
    }
}

final class FakeIdentityGateway implements IdentityGateway
{
    public StateStore $store;
    public array $claims = ['sub' => 'subject-1'];
    public array $scopes = [];

    public function createAuthorizationRequest(array $scopes): AuthorizationRequest
    {
        $this->scopes = $scopes;
        $state = str_repeat('s', 43);
        $this->store->save(new AuthorizationTransaction(
            $state,
            'nonce',
            str_repeat('v', 43),
            admin_url('admin-post.php?action=alef_id_callback'),
            time() + 600,
        ));
        return new AuthorizationRequest('https://id.example.test/authorize?state=' . $state, $state);
    }

    public function handleCallback(array $parameters): TokenSet
    {
        if ($this->store->consume((string) $parameters['state']) === null) {
            throw new StateMismatchException('Invalid state.');
        }
        return TokenSet::fromArray([
            'access_token' => 'test-access-token',
            'refresh_token' => 'test-refresh-token',
            'id_token' => 'test-id-token',
            'token_type' => 'Bearer',
            'scope' => 'openid profile email',
        ], $this->claims);
    }

    public function userInfo(TokenSet $tokens): array
    {
        return $this->claims;
    }

    public function createLogoutUrl(string $postLogoutRedirectUri, string $state): string
    {
        return 'https://id.example.test/logout?state=' . $state;
    }
}
