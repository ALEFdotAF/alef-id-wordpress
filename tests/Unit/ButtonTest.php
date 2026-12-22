<?php

declare(strict_types=1);

namespace Alef\IdLogin\Tests\Unit;

use Alef\IdLogin\Tests\Support\WordPressState;
use Alef\IdLogin\Tests\TestCase;
use Alef\IdLogin\WordPress\AccountRepository;
use Alef\IdLogin\WordPress\Button;
use Alef\IdLogin\WordPress\SecretStore;
use Alef\IdLogin\WordPress\Settings;

final class ButtonTest extends TestCase
{
    public function testShortcodeBuildsEscapedNonceProtectedPostForm(): void
    {
        $settings = new Settings(new SecretStore(fn (): string => $this->encryptionKey()));
        $button = new Button($settings);
        $html = $button->render(['label' => 'Continue <script>alert(1)</script>', 'class' => 'custom-class']);

        self::assertStringContainsString('method="post"', $html);
        self::assertStringContainsString('name="action" value="alef_id_login"', $html);
        self::assertStringContainsString('name="_alef_id_nonce"', $html);
        self::assertStringNotContainsString('<script>', $html);
        self::assertStringContainsString('custom-class', $html);
        self::assertArrayHasKey('alef-id-login', \Alef\IdLogin\Tests\Support\WordPressState::$styles);
    }

    public function testStandardLoginFormUsesLinkInsteadOfNestedForm(): void
    {
        $settings = new Settings(new SecretStore(fn (): string => $this->encryptionKey()));
        $button = new Button($settings);

        $html = $button->renderLoginPage();

        self::assertStringNotContainsString('<form', $html);
        self::assertStringContainsString('<a ', $html);
        self::assertStringContainsString('alef_id_login', $html);
        self::assertStringContainsString('_alef_id_nonce', $html);
    }

    public function testLinkFormRequiresPasswordAndExplicitConfirmation(): void
    {
        $settings = new Settings(new SecretStore(fn (): string => $this->encryptionKey()));
        $button = new Button($settings);
        \Alef\IdLogin\Tests\Support\WordPressState::addUser(['ID' => 1]);
        \Alef\IdLogin\Tests\Support\WordPressState::$currentUserId = 1;

        $html = $button->renderLink();

        self::assertStringContainsString('type="password"', $html);
        self::assertStringContainsString('name="alef_id_current_password"', $html);
        self::assertStringContainsString('name="alef_id_confirm_link"', $html);
        self::assertStringContainsString('required', $html);
    }

    public function testLoginButtonRendersTheAlefLogoMark(): void
    {
        $settings = new Settings(new SecretStore(fn (): string => $this->encryptionKey()));
        $button = new Button($settings);

        $html = $button->render();

        self::assertStringContainsString('alef-id-login-mark-svg', $html);
        self::assertStringContainsString('viewBox="0 0 512 512"', $html);
        self::assertStringContainsString('fill="#4CA36C"', $html);
        self::assertStringContainsString('fill="#E3AB41"', $html);
    }

    public function testLinkedSignedInUserSeesProfileAndContinueLink(): void
    {
        $settings = new Settings(new SecretStore(fn (): string => $this->encryptionKey()));
        $button = new Button($settings);
        \Alef\IdLogin\Tests\Support\WordPressState::addUser([
            'ID' => 7,
            'display_name' => 'Alef User',
            'user_email' => 'user@example.test',
        ]);
        \Alef\IdLogin\Tests\Support\WordPressState::$currentUserId = 7;
        \Alef\IdLogin\Tests\Support\WordPressState::$userMeta[7][AccountRepository::SUBJECT_META] = ['subject-123'];

        $html = $button->render(['redirect' => 'https://wordpress.example.test/dashboard']);

        self::assertStringContainsString('role="group" aria-label="ALEF ID profile"', $html);
        self::assertStringContainsString('Alef User', $html);
        self::assertStringContainsString('AU', $html);
        self::assertStringContainsString('Signed in with ALEF ID', $html);
        self::assertStringContainsString('Continue as Alef User', $html);
        self::assertStringContainsString('https://wordpress.example.test/dashboard', $html);
        self::assertStringNotContainsString('value="alef_id_login"', $html);
    }

    public function testUnlinkedSignedInUserStillSeesTheLoginButton(): void
    {
        $settings = new Settings(new SecretStore(fn (): string => $this->encryptionKey()));
        $button = new Button($settings);
        \Alef\IdLogin\Tests\Support\WordPressState::addUser(['ID' => 8, 'display_name' => 'Plain User']);
        \Alef\IdLogin\Tests\Support\WordPressState::$currentUserId = 8;

        $html = $button->render();

        self::assertStringContainsString('value="alef_id_login"', $html);
        self::assertStringContainsString('Continue with ALEF', $html);
        self::assertStringNotContainsString('ALEF ID profile', $html);
    }

    public function testPashtoLoginButtonIsRtlAndTranslated(): void
    {
        \Alef\IdLogin\Tests\Support\WordPressState::$locale = 'ps';
        $settings = new Settings(new SecretStore(fn (): string => $this->encryptionKey()));
        $html = (new Button($settings))->render();

        self::assertStringContainsString('dir="rtl"', $html);
        self::assertStringContainsString('lang="ps"', $html);
        self::assertStringContainsString('د ALEF سره دوام ورکړئ', $html);
        self::assertStringContainsString('alef_lang=ps', $html);
        self::assertStringContainsString('简体中文', $html);
    }

    public function testUtf8InitialsAreNotSplitMidCharacter(): void
    {
        $settings = new Settings(new SecretStore(fn (): string => $this->encryptionKey()));
        WordPressState::addUser(['ID' => 9, 'display_name' => 'علی احمد']);
        WordPressState::$currentUserId = 9;
        WordPressState::$userMeta[9][AccountRepository::SUBJECT_META] = ['subject-utf8'];

        $html = (new Button($settings))->render();

        self::assertStringContainsString('>عا</span>', $html);
        self::assertTrue(mb_check_encoding($html, 'UTF-8'));
    }
}
