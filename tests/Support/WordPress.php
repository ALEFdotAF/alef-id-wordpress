<?php

declare(strict_types=1);

namespace Alef\IdLogin\Tests\Support {
    final class WordPressState
    {
        public static array $options = [];
        public static array $optionAutoload = [];
        public static array $users = [];
        public static array $userMeta = [];
        public static int $currentUserId = 0;
        public static bool $canManageOptions = true;
        public static bool $passwordValid = true;
        public static bool $nonceValid = true;
        public static array $cookies = [];
        public static array $settingsErrors = [];
        public static array $styles = [];
        public static array $blocks = [];
        public static array $shortcodes = [];
        public static array $actions = [];
        public static array $activationHooks = [];
        public static ?int $authCookieUser = null;
        public static bool $loggedOut = false;
        public static int $nextUserId = 10;
        public static array $remoteResponses = [];
        public static array $remoteRequests = [];
        public static string $locale = 'en_US';

        public static function reset(): void
        {
            self::$options = [];
            self::$optionAutoload = [];
            self::$users = [];
            self::$userMeta = [];
            self::$currentUserId = 0;
            self::$canManageOptions = true;
            self::$passwordValid = true;
            self::$nonceValid = true;
            self::$cookies = [];
            self::$settingsErrors = [];
            self::$styles = [];
            self::$blocks = [];
            self::$shortcodes = [];
            self::$actions = [];
            self::$activationHooks = [];
            self::$authCookieUser = null;
            self::$loggedOut = false;
            self::$nextUserId = 10;
            self::$remoteResponses = [];
            self::$remoteRequests = [];
            self::$locale = 'en_US';
        }

        public static function addUser(array $values): \WP_User
        {
            $id = $values['ID'] ?? self::$nextUserId++;
            $user = new \WP_User();
            $user->ID = (int) $id;
            $user->user_login = $values['user_login'] ?? 'user' . $id;
            $user->user_email = $values['user_email'] ?? 'user' . $id . '@example.test';
            $user->display_name = $values['display_name'] ?? $user->user_login;
            $user->first_name = $values['first_name'] ?? '';
            $user->last_name = $values['last_name'] ?? '';
            $user->user_url = $values['user_url'] ?? '';
            $user->roles = $values['roles'] ?? ['subscriber'];
            self::$users[$user->ID] = $user;

            return $user;
        }
    }
}

namespace {
    use Alef\IdLogin\Tests\Support\DieException;
    use Alef\IdLogin\Tests\Support\RedirectException;
    use Alef\IdLogin\Tests\Support\WordPressState;

    if (!class_exists('WP_User')) {
        class WP_User
        {
            public int $ID = 0;
            public string $user_login = '';
            public string $user_email = '';
            public string $display_name = '';
            public string $first_name = '';
            public string $last_name = '';
            public string $user_url = '';
            public array $roles = [];
        }
    }

    if (!class_exists('WP_Error')) {
        class WP_Error
        {
            public function __construct(public string $code = '', public string $message = '')
            {
            }
        }
    }

    function add_option(string $name, mixed $value = '', string $deprecated = '', string|bool|null $autoload = null): bool
    {
        if (array_key_exists($name, WordPressState::$options)) {
            return false;
        }
        WordPressState::$options[$name] = $value;
        WordPressState::$optionAutoload[$name] = $autoload;
        return true;
    }

    function get_option(string $name, mixed $default = false): mixed
    {
        return WordPressState::$options[$name] ?? $default;
    }

    function update_option(string $name, mixed $value, string|bool|null $autoload = null): bool
    {
        WordPressState::$options[$name] = $value;
        WordPressState::$optionAutoload[$name] = $autoload;
        return true;
    }

    function delete_option(string $name): bool
    {
        if (!array_key_exists($name, WordPressState::$options)) {
            return false;
        }
        unset(WordPressState::$options[$name], WordPressState::$optionAutoload[$name]);
        return true;
    }

    function current_user_can(string $capability): bool
    {
        return $capability === 'manage_options' && WordPressState::$canManageOptions;
    }

    function __(string $text, string $domain = 'default'): string
    {
        return $text;
    }

    function esc_html__(string $text, string $domain = 'default'): string
    {
        return esc_html($text);
    }

    function esc_attr__(string $text, string $domain = 'default'): string
    {
        return esc_attr($text);
    }

    function esc_html(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    function esc_attr(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    function esc_url(string $url): string
    {
        return htmlspecialchars($url, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    function esc_url_raw(string $url): string
    {
        return filter_var($url, FILTER_VALIDATE_URL) === false ? '' : $url;
    }

    function sanitize_text_field(string $value): string
    {
        return trim(strip_tags($value));
    }

    function sanitize_key(string $value): string
    {
        return strtolower((string) preg_replace('/[^a-zA-Z0-9_\-]/', '', $value));
    }

    function sanitize_user(string $value, bool $strict = true): string
    {
        return (string) preg_replace('/[^a-zA-Z0-9 _.\-@]/', '', $value);
    }

    function is_email(string $value): string|false
    {
        return filter_var($value, FILTER_VALIDATE_EMAIL) === false ? false : $value;
    }

    function wp_unslash(mixed $value): mixed
    {
        return $value;
    }

    function admin_url(string $path = ''): string
    {
        return 'https://wordpress.example.test/wp-admin/' . ltrim($path, '/');
    }

    function home_url(string $path = ''): string
    {
        return 'https://wordpress.example.test' . ($path === '' ? '' : '/' . ltrim($path, '/'));
    }

    function get_locale(): string
    {
        return WordPressState::$locale;
    }

    function add_query_arg(string $key, string $value): string
    {
        return home_url('/') . '?' . rawurlencode($key) . '=' . rawurlencode($value);
    }

    function wp_set_script_translations(string $handle, string $domain = 'default', string $path = ''): bool
    {
        return true;
    }

    function plugin_dir_url(string $file): string
    {
        return 'https://wordpress.example.test/wp-content/plugins/alef-id-login/';
    }

    function wp_verify_nonce(string $nonce, string $action = ''): int|false
    {
        return WordPressState::$nonceValid ? 1 : false;
    }

    function wp_create_nonce(string $action = ''): string
    {
        return 'test-nonce';
    }

    function wp_nonce_field(string $action = '', string $name = '_wpnonce', bool $referer = true, bool $display = true): string
    {
        $field = '<input type="hidden" name="' . esc_attr($name) . '" value="test-nonce" />';
        if ($display) {
            echo $field;
        }
        return $field;
    }

    function check_admin_referer(string $action = '', string $queryArg = '_wpnonce'): int|false
    {
        if (!WordPressState::$nonceValid) {
            throw new DieException('Invalid nonce.');
        }
        return 1;
    }

    function add_settings_error(string $setting, string $code, string $message, string $type = 'error'): void
    {
        WordPressState::$settingsErrors[] = [$setting, $code, $message, $type];
    }

    function apply_filters(string $hook, mixed $value, mixed ...$args): mixed
    {
        return $value;
    }

    function do_action(string $hook, mixed ...$args): void
    {
    }

    function add_action(string $hook, callable|string $callback, int $priority = 10, int $acceptedArgs = 1): bool
    {
        WordPressState::$actions[$hook][] = $callback;
        return true;
    }

    function add_filter(string $hook, callable|string $callback, int $priority = 10, int $acceptedArgs = 1): bool
    {
        return true;
    }

    function add_shortcode(string $tag, callable $callback): void
    {
        WordPressState::$shortcodes[$tag] = $callback;
    }

    function shortcode_atts(array $pairs, array $atts): array
    {
        return array_merge($pairs, $atts);
    }

    function register_block_type(string $path, array $args = []): array
    {
        WordPressState::$blocks[$path] = $args;
        return $args;
    }

    function wp_enqueue_style(string $handle, string $src = '', array $deps = [], string|bool $ver = false): void
    {
        WordPressState::$styles[$handle] = $src;
    }

    function wp_register_style(string $handle, string $src, array $deps = [], string|bool $ver = false): bool
    {
        WordPressState::$styles[$handle] = $src;
        return true;
    }

    function is_user_logged_in(): bool
    {
        return WordPressState::$currentUserId > 0;
    }

    function wp_get_current_user(): WP_User
    {
        return WordPressState::$users[WordPressState::$currentUserId] ?? new WP_User();
    }

    function get_userdata(int $userId): WP_User|false
    {
        return WordPressState::$users[$userId] ?? false;
    }

    function get_users(array $args = []): array
    {
        $users = array_values(WordPressState::$users);
        foreach ($args['meta_query'] ?? [] as $query) {
            if (!is_array($query)) {
                continue;
            }
            $users = array_values(array_filter($users, static function (WP_User $user) use ($query): bool {
                $values = WordPressState::$userMeta[$user->ID][$query['key']] ?? [];
                return in_array($query['value'], $values, true);
            }));
        }
        if (($args['fields'] ?? '') === 'ID') {
            return array_map(static fn (WP_User $user): int => $user->ID, $users);
        }
        return $users;
    }

    function update_user_meta(int $userId, string $key, mixed $value): int|bool
    {
        WordPressState::$userMeta[$userId][$key] = [$value];
        return true;
    }

    function get_user_meta(int $userId, string $key = '', bool $single = false): mixed
    {
        $values = WordPressState::$userMeta[$userId][$key] ?? [];
        return $single ? ($values[0] ?? '') : $values;
    }

    function email_exists(string $email): int|false
    {
        foreach (WordPressState::$users as $user) {
            if (strcasecmp($user->user_email, $email) === 0) {
                return $user->ID;
            }
        }
        return false;
    }

    function username_exists(string $username): int|false
    {
        foreach (WordPressState::$users as $user) {
            if (strcasecmp($user->user_login, $username) === 0) {
                return $user->ID;
            }
        }
        return false;
    }

    function wp_insert_user(array $data): int|WP_Error
    {
        if (email_exists($data['user_email'] ?? '')) {
            return new WP_Error('existing_user_email', 'Email exists.');
        }
        if (username_exists($data['user_login'] ?? '')) {
            return new WP_Error('existing_user_login', 'Username exists.');
        }
        $user = WordPressState::addUser($data + ['roles' => [$data['role'] ?? 'subscriber']]);
        return $user->ID;
    }

    function wp_update_user(array $data): int|WP_Error
    {
        $user = WordPressState::$users[$data['ID']] ?? null;
        if (!$user) {
            return new WP_Error('invalid_user', 'Invalid user.');
        }
        if (isset($data['user_email']) && email_exists($data['user_email']) !== false && email_exists($data['user_email']) !== $user->ID) {
            return new WP_Error('existing_user_email', 'Email exists.');
        }
        foreach (['user_email', 'display_name', 'first_name', 'last_name', 'user_url'] as $field) {
            if (array_key_exists($field, $data)) {
                $user->$field = $data[$field];
            }
        }
        return $user->ID;
    }

    function wp_authenticate(string $username, string $password): WP_User|WP_Error
    {
        if (!WordPressState::$passwordValid) {
            return new WP_Error('invalid_password', 'Invalid password.');
        }
        return WordPressState::$users[WordPressState::$currentUserId] ?? new WP_Error('invalid_user', 'Invalid user.');
    }

    function wp_set_current_user(int $userId): WP_User
    {
        WordPressState::$currentUserId = $userId;
        return WordPressState::$users[$userId];
    }

    function wp_set_auth_cookie(int $userId, bool $remember = false, bool $secure = false): void
    {
        WordPressState::$authCookieUser = $userId;
    }

    function wp_logout(): void
    {
        WordPressState::$currentUserId = 0;
        WordPressState::$loggedOut = true;
    }

    function wp_validate_redirect(string $location, string $default = ''): string
    {
        return str_starts_with($location, 'https://wordpress.example.test') || str_starts_with($location, '/') ? $location : $default;
    }

    function wp_redirect(string $location, int $status = 302, string $xRedirectBy = 'WordPress'): bool
    {
        throw new RedirectException($location, $status);
    }

    function wp_safe_redirect(string $location, int $status = 302, string $xRedirectBy = 'WordPress'): bool
    {
        throw new RedirectException($location, $status);
    }

    function wp_die(string $message = '', string $title = '', array $args = []): void
    {
        throw new DieException(wp_strip_all_tags($message));
    }

    function wp_strip_all_tags(string $text): string
    {
        return trim(strip_tags($text));
    }

    function wp_salt(string $scheme = 'auth'): string
    {
        return 'test-only-wordpress-salt';
    }

    function current_time(string $type, bool $gmt = false): int|string
    {
        return time();
    }

    function wp_remote_request(string $url, array $args = []): array|WP_Error
    {
        WordPressState::$remoteRequests[] = [$url, $args];
        return array_shift(WordPressState::$remoteResponses) ?? new WP_Error('http_request_failed', 'No response.');
    }

    function wp_remote_retrieve_response_code(array|WP_Error $response): int|string
    {
        return is_array($response) ? ($response['response']['code'] ?? 0) : '';
    }

    function wp_remote_retrieve_headers(array|WP_Error $response): mixed
    {
        return is_array($response) ? ($response['headers'] ?? []) : [];
    }

    function wp_remote_retrieve_body(array|WP_Error $response): string
    {
        return is_array($response) ? ($response['body'] ?? '') : '';
    }

    function is_wp_error(mixed $value): bool
    {
        return $value instanceof WP_Error;
    }

    function get_role(string $role): ?object
    {
        return in_array($role, ['subscriber', 'contributor', 'author', 'editor', 'administrator'], true) ? new stdClass() : null;
    }
}

namespace Alef\IdLogin\WordPress {
    function setcookie(string $name, string $value = '', array|int $expiresOrOptions = 0, string $path = '', string $domain = '', bool $secure = false, bool $httponly = false): bool
    {
        \Alef\IdLogin\Tests\Support\WordPressState::$cookies[$name] = [$value, $expiresOrOptions];
        return true;
    }
}


namespace {
    function register_setting(string $group, string $name, array $args = []): void
    {
    }

    function add_options_page(string $pageTitle, string $menuTitle, string $capability, string $slug, callable $callback): string
    {
        return 'settings_page_alef-id-login';
    }

    function settings_fields(string $group): void
    {
        echo '<input type="hidden" name="_wpnonce" value="test-nonce" />';
    }

    function settings_errors(string $setting = ''): void
    {
    }

    function submit_button(string $text = 'Save Changes', string $type = 'primary'): void
    {
        echo '<button type="submit">' . esc_html($text) . '</button>';
    }

    function checked(mixed $checked, mixed $current = true, bool $display = true): string
    {
        $result = $checked === $current ? 'checked="checked"' : '';
        if ($display) {
            echo $result;
        }
        return $result;
    }

    function wp_dropdown_roles(string $selected = ''): void
    {
        foreach (['subscriber', 'contributor', 'author', 'editor', 'administrator'] as $role) {
            echo '<option value="' . esc_attr($role) . '" ' . ($selected === $role ? 'selected' : '') . '>' . esc_html($role) . '</option>';
        }
    }
}


namespace {
    function is_admin(): bool
    {
        return false;
    }

    function plugin_basename(string $file): string
    {
        return 'alef-id-login/alef-id-login.php';
    }

    function load_plugin_textdomain(string $domain, string|false $deprecated = false, string $path = ''): bool
    {
        return true;
    }

    function register_activation_hook(string $file, callable $callback): void
    {
        \Alef\IdLogin\Tests\Support\WordPressState::$activationHooks[$file] = $callback;
    }
}
