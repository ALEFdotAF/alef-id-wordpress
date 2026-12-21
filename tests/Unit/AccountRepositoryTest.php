<?php

declare(strict_types=1);

namespace Alef\IdLogin\Tests\Unit;

use Alef\IdLogin\Tests\Support\WordPressState;
use Alef\IdLogin\Tests\TestCase;
use Alef\IdLogin\WordPress\AccountRepository;
use DomainException;

final class AccountRepositoryTest extends TestCase
{
    public function testLookupRequiresBothIssuerAndSubject(): void
    {
        $user = WordPressState::addUser(['ID' => 1]);
        $accounts = new AccountRepository();
        $accounts->link($user->ID, 'https://id.example.test', 'subject-1');

        self::assertSame($user->ID, $accounts->findLinkedUserId('https://id.example.test', 'subject-1'));
        self::assertNull($accounts->findLinkedUserId('https://other.example.test', 'subject-1'));
        self::assertNull($accounts->findLinkedUserId('https://id.example.test', 'subject-2'));
    }

    public function testSubjectCannotBeLinkedToTwoAccounts(): void
    {
        WordPressState::addUser(['ID' => 1]);
        WordPressState::addUser(['ID' => 2]);
        $accounts = new AccountRepository();
        $accounts->link(1, 'https://id.example.test', 'subject-1');

        $this->expectException(DomainException::class);
        $accounts->link(2, 'https://id.example.test', 'subject-1');
    }

    public function testRegistrationRequiresVerifiedEmailAndNeverMergesExistingEmail(): void
    {
        WordPressState::addUser(['ID' => 1, 'user_email' => 'owner@example.test']);
        $accounts = new AccountRepository();

        $this->expectException(DomainException::class);
        $accounts->register([
            'sub' => 'new-subject',
            'email' => 'owner@example.test',
            'email_verified' => true,
            'preferred_username' => 'different-user',
        ], 'subscriber');
    }

    public function testRegistrationRejectsUnverifiedEmail(): void
    {
        $accounts = new AccountRepository();

        $this->expectException(DomainException::class);
        $accounts->register([
            'sub' => 'new-subject',
            'email' => 'new@example.test',
            'email_verified' => false,
        ], 'subscriber');
    }

    public function testInitialRegistrationDoesNotCopyProfileWithoutProfileScope(): void
    {
        $accounts = new AccountRepository();
        $userId = $accounts->register([
            'sub' => 'new-subject',
            'email' => 'new@example.test',
            'email_verified' => true,
            'preferred_username' => 'new-person',
            'name' => 'Must Not Be Copied',
        ], 'subscriber', ['openid', 'email']);

        self::assertNotSame('Must Not Be Copied', WordPressState::$users[$userId]->display_name);
    }

    public function testProfileAndEmailSyncOnlyApprovedClaims(): void
    {
        $user = WordPressState::addUser(['ID' => 1, 'user_email' => 'old@example.test']);
        $accounts = new AccountRepository();
        $claims = [
            'given_name' => 'New',
            'family_name' => 'Name',
            'name' => 'New Name',
            'email' => 'new@example.test',
            'email_verified' => true,
        ];

        $accounts->syncProfile($user->ID, $claims, ['openid', 'profile']);
        self::assertSame('New Name', WordPressState::$users[1]->display_name);
        self::assertSame('old@example.test', WordPressState::$users[1]->user_email);

        $accounts->syncProfile($user->ID, $claims, ['openid', 'email']);
        self::assertSame('New Name', WordPressState::$users[1]->display_name);
        self::assertSame('new@example.test', WordPressState::$users[1]->user_email);
    }

    public function testUnverifiedOrConflictingEmailIsNotCopied(): void
    {
        WordPressState::addUser(['ID' => 1, 'user_email' => 'one@example.test']);
        WordPressState::addUser(['ID' => 2, 'user_email' => 'two@example.test']);
        $accounts = new AccountRepository();

        $accounts->syncProfile(1, ['email' => 'two@example.test', 'email_verified' => true], ['openid', 'email']);
        self::assertSame('one@example.test', WordPressState::$users[1]->user_email);
        $accounts->syncProfile(1, ['email' => 'unverified@example.test', 'email_verified' => false], ['openid', 'email']);
        self::assertSame('one@example.test', WordPressState::$users[1]->user_email);
    }
}
