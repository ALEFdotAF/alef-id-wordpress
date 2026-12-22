<?php

declare(strict_types=1);

namespace Alef\IdLogin\WordPress;

final class Button
{
    public function __construct(private readonly Settings $settings)
    {
    }

    public function render(array $attributes = []): string
    {
        $attributes = shortcode_atts(['label' => '', 'class' => '', 'redirect' => ''], $attributes);
        $redirect = wp_validate_redirect((string) $attributes['redirect'], '');
        if ($this->linkedUserProfile() !== null) {
            return $this->renderSignedIn($redirect);
        }

        $label = sanitize_text_field($attributes['label']);
        if ($label === '') {
            $label = Language::translate('Continue with ALEF');
        }
        $label = (string) apply_filters('alef_id_login_button_label', $label);
        $classes = trim('alef-id-login-button ' . sanitize_text_field((string) $attributes['class']));
        $classes = (string) apply_filters('alef_id_login_button_classes', $classes);
        wp_enqueue_style('alef-id-login');

        ob_start();
        ?>
        <form class="alef-id-login-form" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" lang="<?php echo esc_attr(Language::htmlLang()); ?>" dir="<?php echo esc_attr(Language::dir()); ?>">
            <input type="hidden" name="action" value="alef_id_login" />
            <?php wp_nonce_field('alef_id_login', '_alef_id_nonce'); ?>
            <?php if ($redirect !== '') : ?>
                <input type="hidden" name="redirect_to" value="<?php echo esc_attr($redirect); ?>" />
            <?php endif; ?>
            <button type="submit" class="<?php echo esc_attr($classes); ?>">
                <span class="alef-id-login-mark" aria-hidden="true"><?php echo $this->markSvg(); ?></span>
                <span><?php echo esc_html($label); ?></span>
            </button>
            <?php echo Language::switcher(); ?>
        </form>
        <?php
        return (string) ob_get_clean();
    }

    public function renderLoginPage(): string
    {
        $label = (string) apply_filters('alef_id_login_button_label', Language::translate('Continue with ALEF'));
        $url = admin_url('admin-post.php?action=alef_id_login&_alef_id_nonce=' . rawurlencode(wp_create_nonce('alef_id_login')));
        wp_enqueue_style('alef-id-login');

        return '<p class="alef-id-login-form" lang="' . esc_attr(Language::htmlLang()) . '" dir="' . esc_attr(Language::dir()) . '"><a class="alef-id-login-button" href="' . esc_url($url) . '">'
            . '<span class="alef-id-login-mark" aria-hidden="true">' . $this->markSvg() . '</span><span>' . esc_html($label) . '</span></a>'
            . Language::switcher() . '</p>';
    }

    public function renderLink(): string
    {
        if (!is_user_logged_in()) {
            return '';
        }
        wp_enqueue_style('alef-id-login');

        ob_start();
        ?>
        <form class="alef-id-login-form" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" lang="<?php echo esc_attr(Language::htmlLang()); ?>" dir="<?php echo esc_attr(Language::dir()); ?>">
            <input type="hidden" name="action" value="alef_id_link" />
            <?php wp_nonce_field('alef_id_link', '_alef_id_nonce'); ?>
            <label class="alef-id-login-password">
                <span><?php echo esc_html(Language::translate('Current WordPress password')); ?></span>
                <input type="password" name="alef_id_current_password" autocomplete="current-password" required />
            </label>
            <label class="alef-id-login-confirm">
                <input type="checkbox" name="alef_id_confirm_link" value="1" required />
                <span><?php echo esc_html(Language::translate('I explicitly approve linking my ALEF ID to this WordPress account.')); ?></span>
            </label>
            <button type="submit" class="alef-id-login-button">
                <span class="alef-id-login-mark" aria-hidden="true"><?php echo $this->markSvg(); ?></span>
                <span><?php echo esc_html(Language::translate('Link ALEF ID')); ?></span>
            </button>
            <?php echo Language::switcher(); ?>
        </form>
        <?php
        return (string) ob_get_clean();
    }

    public function renderLogout(): string
    {
        if (!is_user_logged_in()) {
            return '';
        }

        ob_start();
        ?>
        <form class="alef-id-login-form" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" lang="<?php echo esc_attr(Language::htmlLang()); ?>" dir="<?php echo esc_attr(Language::dir()); ?>">
            <input type="hidden" name="action" value="alef_id_logout" />
            <?php wp_nonce_field('alef_id_logout', '_alef_id_nonce'); ?>
            <button type="submit" class="alef-id-login-button alef-id-login-logout"><?php echo esc_html(Language::translate('Log out with ALEF ID')); ?></button>
            <?php echo Language::switcher(); ?>
        </form>
        <?php
        return (string) ob_get_clean();
    }

    /**
     * Returns the signed-in WordPress user when the account is linked to ALEF ID.
     *
     * @return array{name: string, email: string}|null
     */
    private function linkedUserProfile(): ?array
    {
        if (!is_user_logged_in()) {
            return null;
        }
        $user = wp_get_current_user();
        $subject = get_user_meta((int) $user->ID, AccountRepository::SUBJECT_META, true);
        if (!is_string($subject) || $subject === '') {
            return null;
        }
        $name = trim((string) $user->display_name) !== '' ? (string) $user->display_name : (string) $user->user_login;

        return ['name' => $name, 'email' => (string) $user->user_email];
    }

    private function renderSignedIn(string $redirect): string
    {
        $profile = $this->linkedUserProfile();
        if ($profile === null) {
            return '';
        }
        wp_enqueue_style('alef-id-login');
        $name = $profile['name'];
        $target = wp_validate_redirect($redirect, home_url('/'));
        $label = (string) apply_filters(
            'alef_id_login_continue_label',
            sprintf(Language::translate('Continue as %s'), $name),
            $name
        );
        $signedIn = Language::translate('Signed in with ALEF ID');
        $secondary = $profile['email'] !== '' && $profile['email'] !== $name
            ? $profile['email'] . ' · ' . $signedIn
            : $signedIn;
        $initials = $this->initials($name);

        ob_start();
        ?>
        <div class="alef-id-login-profile" role="group" aria-label="<?php echo esc_attr(Language::translate('ALEF ID profile')); ?>" lang="<?php echo esc_attr(Language::htmlLang()); ?>" dir="<?php echo esc_attr(Language::dir()); ?>">
            <span class="alef-id-login-profile-identity">
                <span class="alef-id-login-profile-avatar" aria-hidden="true"><?php echo esc_html($initials); ?></span>
                <span class="alef-id-login-profile-details">
                    <span class="alef-id-login-profile-name-row">
                        <strong class="alef-id-login-profile-name"><?php echo esc_html($name); ?></strong>
                        <span class="alef-id-login-profile-badge"><span class="alef-id-login-profile-badge-mark" aria-hidden="true"><?php echo $this->markSvg(); ?></span><?php echo esc_html(Language::translate('ALEF ID')); ?></span>
                    </span>
                    <span class="alef-id-login-profile-meta"><?php echo esc_html($secondary); ?></span>
                </span>
            </span>
            <a class="alef-id-login-button alef-id-login-continue" href="<?php echo esc_url($target); ?>"><?php echo esc_html($label); ?></a>
            <?php echo Language::switcher(); ?>
        </div>
        <?php
        return (string) ob_get_clean();
    }

    private function initials(string $name): string
    {
        $parts = preg_split('/\s+/', trim($name)) ?: [];
        $parts = array_values(array_filter($parts, static fn (string $part): bool => $part !== ''));
        if ($parts === []) {
            return 'A';
        }
        if (count($parts) === 1) {
            return $this->upper($this->slice($parts[0], 2));
        }

        return $this->upper($this->slice($parts[0], 1) . $this->slice($parts[count($parts) - 1], 1));
    }

    private function slice(string $value, int $length): string
    {
        return function_exists('mb_substr') ? mb_substr($value, 0, $length) : substr($value, 0, $length);
    }

    private function upper(string $value): string
    {
        return function_exists('mb_strtoupper') ? mb_strtoupper($value) : strtoupper($value);
    }

    private function markSvg(): string
    {
        return '<svg class="alef-id-login-mark-svg" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 512 512" width="24" height="24" aria-hidden="true" focusable="false">'
            . '<rect width="512" height="512" rx="100" fill="#4CA36C"/>'
            . '<rect x="288" y="102" width="36" height="310" rx="18" fill="#FFFFFF"/>'
            . '<path d="M306 139 H333 C354 139 368 153 368 177" fill="none" stroke="#FFFFFF" stroke-width="36" stroke-linecap="round" stroke-linejoin="round"/>'
            . '<circle cx="209" cy="361" r="25" fill="#E3AB41"/>'
            . '</svg>';
    }
}
