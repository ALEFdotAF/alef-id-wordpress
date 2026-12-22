<?php

declare(strict_types=1);

namespace Alef\IdLogin\WordPress;

final class Language
{
    public const COOKIE = 'alef_id_login_lang';
    public const QUERY = 'alef_lang';
    public const USER_META = 'alef_id_login_lang';
    public const AUTO = 'auto';

    /** @var list<string> */
    public const SUPPORTED = ['en', 'ps', 'da', 'ru', 'zh-CN'];

    private static ?string $resolved = null;
    private static ?string $userChoice = null;

    public static function reset(): void
    {
        self::$resolved = null;
        self::$userChoice = null;
    }

    public static function captureChoice(): void
    {
        $raw = $_GET[self::QUERY] ?? $_POST[self::QUERY] ?? null;
        if (!is_string($raw) || $raw === '') {
            return;
        }

        $language = self::normalize($raw);
        if ($language === null) {
            return;
        }

        self::$userChoice = $language;
        self::$resolved = null;
        self::persist($language);
    }

    public static function current(?array $settings = null): string
    {
        if (self::$resolved !== null && $settings === null) {
            return self::$resolved;
        }

        $language = self::resolve($settings);
        if ($settings === null) {
            self::$resolved = $language;
        }

        return $language;
    }

    public static function translate(string $text): string
    {
        $language = self::current();
        if ($language === 'en') {
            return $text;
        }

        return Translations::catalog($language)[$text] ?? $text;
    }

    public static function isRtl(?string $language = null): bool
    {
        $language ??= self::current();
        return $language === 'ps' || $language === 'da';
    }

    public static function htmlLang(?string $language = null): string
    {
        return $language ?? self::current();
    }

    public static function dir(?string $language = null): string
    {
        return self::isRtl($language) ? 'rtl' : 'ltr';
    }

    public static function wordpressLocale(?string $language = null): string
    {
        return match ($language ?? self::current()) {
            'ps' => 'ps',
            'da' => 'da',
            'ru' => 'ru_RU',
            'zh-CN' => 'zh_CN',
            default => 'en_US',
        };
    }

    public static function pluginLocale(string $locale, string $domain = ''): string
    {
        if ($domain !== '' && $domain !== 'alef-id-login') {
            return $locale;
        }

        return self::wordpressLocale();
    }

    /**
     * @return array<string, string>
     */
    public static function labels(): array
    {
        return [
            'en' => 'English',
            'ps' => 'پښتو',
            'da' => 'دری',
            'ru' => 'Русский',
            'zh-CN' => '简体中文',
        ];
    }

    public static function switcher(): string
    {
        $current = self::current();
        $html = '<nav class="alef-id-login-language" aria-label="' . esc_attr(self::translate('Language')) . '">';
        foreach (self::labels() as $code => $label) {
            $url = add_query_arg(self::QUERY, $code);
            $html .= '<a href="' . esc_url($url) . '" lang="' . esc_attr($code) . '" hreflang="' . esc_attr($code) . '"';
            if ($code === $current) {
                $html .= ' aria-current="true"';
            }
            $html .= '>' . esc_html($label) . '</a>';
        }
        $html .= '</nav>';

        return $html;
    }

    public static function normalize(string $value): ?string
    {
        $value = str_replace('_', '-', trim($value));
        $lower = strtolower($value);

        return match (true) {
            $lower === 'en' || str_starts_with($lower, 'en-') => 'en',
            $lower === 'ps' || str_starts_with($lower, 'ps-') => 'ps',
            $lower === 'da' || $lower === 'prs' || str_starts_with($lower, 'prs-') || $lower === 'fa-af' => 'da',
            $lower === 'ru' || str_starts_with($lower, 'ru-') => 'ru',
            $lower === 'zh-cn' || $lower === 'zh-hans' || str_starts_with($lower, 'zh-hans-') || $lower === 'zh-sg' => 'zh-CN',
            default => in_array($value, self::SUPPORTED, true) ? $value : null,
        };
    }

    public static function fromSiteLocale(?string $locale = null): string
    {
        $locale ??= function_exists('get_locale') ? (string) get_locale() : 'en_US';
        return self::normalize($locale) ?? 'en';
    }

    private static function resolve(?array $settings): string
    {
        $user = self::userChoice();
        if ($user !== null) {
            return $user;
        }

        $owner = is_array($settings) ? (string) ($settings['display_language'] ?? self::AUTO) : self::ownerChoice();
        if ($owner !== self::AUTO) {
            $normalized = self::normalize($owner);
            if ($normalized !== null) {
                return $normalized;
            }
        }

        return self::fromSiteLocale();
    }

    private static function userChoice(): ?string
    {
        if (self::$userChoice !== null) {
            return self::$userChoice;
        }

        if (function_exists('is_user_logged_in') && is_user_logged_in() && function_exists('get_user_meta')) {
            $meta = get_user_meta((int) wp_get_current_user()->ID, self::USER_META, true);
            if (is_string($meta)) {
                $normalized = self::normalize($meta);
                if ($normalized !== null) {
                    return $normalized;
                }
            }
        }

        $cookie = $_COOKIE[self::COOKIE] ?? null;
        if (is_string($cookie)) {
            return self::normalize($cookie);
        }

        return null;
    }

    private static function ownerChoice(): string
    {
        if (!function_exists('get_option')) {
            return self::AUTO;
        }

        $stored = get_option(Settings::OPTION, []);
        if (!is_array($stored)) {
            return self::AUTO;
        }

        $value = $stored['display_language'] ?? self::AUTO;
        return is_string($value) && $value !== '' ? $value : self::AUTO;
    }

    private static function persist(string $language): void
    {
        if (!headers_sent()) {
            setcookie(self::COOKIE, $language, [
                'expires' => time() + 31536000,
                'path' => '/',
                'secure' => true,
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
        }
        $_COOKIE[self::COOKIE] = $language;

        if (function_exists('is_user_logged_in') && is_user_logged_in() && function_exists('update_user_meta')) {
            update_user_meta((int) wp_get_current_user()->ID, self::USER_META, $language);
        }
    }
}
