<?php

declare(strict_types=1);

namespace Alef\IdLogin\Tests\Unit;

use Alef\IdLogin\Tests\Support\WordPressState;
use Alef\IdLogin\Tests\TestCase;
use Alef\IdLogin\WordPress\Language;
use Alef\IdLogin\WordPress\SecretStore;
use Alef\IdLogin\WordPress\Settings;

final class LanguageTest extends TestCase
{
    public function testSiteLanguageIsUsedWhenSupportedOtherwiseEnglish(): void
    {
        WordPressState::$locale = 'ps';
        self::assertSame('ps', Language::current());
        self::assertTrue(Language::isRtl());

        Language::reset();
        WordPressState::$locale = 'fa_AF';
        self::assertSame('da', Language::current());
        self::assertTrue(Language::isRtl());

        Language::reset();
        WordPressState::$locale = 'ru_RU';
        self::assertSame('ru', Language::current());
        self::assertFalse(Language::isRtl());

        Language::reset();
        WordPressState::$locale = 'zh_CN';
        self::assertSame('zh-CN', Language::current());

        Language::reset();
        WordPressState::$locale = 'de_DE';
        self::assertSame('en', Language::current());
        self::assertSame('Continue with ALEF', Language::translate('Continue with ALEF'));
    }

    public function testOwnerAndUserCanChooseDisplayLanguage(): void
    {
        $settings = new Settings(new SecretStore(fn (): string => $this->encryptionKey()));
        $settings->install();
        $values = $settings->all();
        $values['display_language'] = 'ru';
        update_option(Settings::OPTION, $values, false);
        WordPressState::$locale = 'de_DE';

        self::assertSame('ru', Language::current());
        self::assertSame('Продолжить с ALEF', Language::translate('Continue with ALEF'));

        Language::reset();
        $_GET['alef_lang'] = 'ps';
        Language::captureChoice();
        self::assertSame('ps', Language::current());
        self::assertSame('د ALEF سره دوام ورکړئ', Language::translate('Continue with ALEF'));
        self::assertSame('ps', $_COOKIE[Language::COOKIE]);
    }

    public function testUnsupportedExplicitChoiceIsIgnored(): void
    {
        WordPressState::$locale = 'zh_CN';
        $_GET['alef_lang'] = 'fr_FR';
        Language::captureChoice();

        self::assertSame('zh-CN', Language::current());
        self::assertArrayNotHasKey(Language::COOKIE, $_COOKIE);
    }
}
