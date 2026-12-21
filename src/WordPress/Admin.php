<?php

declare(strict_types=1);

namespace Alef\IdLogin\WordPress;

final class Admin
{
    public function __construct(
        private readonly Settings $settings,
        private readonly Diagnostics $diagnostics,
    ) {
    }

    public function registerSettings(): void
    {
        register_setting('alef_id_login', Settings::OPTION, [
            'type' => 'array',
            'sanitize_callback' => $this->settings->sanitize(...),
            'default' => $this->settings->defaults(),
            'show_in_rest' => false,
        ]);
    }

    public function menu(): void
    {
        add_options_page(
            __('ALEF ID Login', 'alef-id-login'),
            __('ALEF ID Login', 'alef-id-login'),
            'manage_options',
            'alef-id-login',
            $this->render(...),
        );
    }

    public function render(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You need the manage_options capability to manage ALEF ID Login.', 'alef-id-login'), '', ['response' => 403]);
        }
        $values = $this->settings->all();
        ?>
        <div class="wrap">
            <h1><?php echo esc_html__('ALEF ID Login', 'alef-id-login'); ?></h1>
            <?php settings_errors(Settings::OPTION); ?>
            <form method="post" action="options.php">
                <?php settings_fields('alef_id_login'); ?>
                <table class="form-table" role="presentation">
                    <?php $this->textRow('issuer', __('Issuer URL', 'alef-id-login'), $values['issuer'], 'https://id.api.alef.af'); ?>
                    <?php $this->textRow('client_id', __('Client ID', 'alef-id-login'), $values['client_id']); ?>
                    <?php $this->textRow('redirect_uri', __('Exact redirect URI', 'alef-id-login'), $values['redirect_uri'], $this->settings->redirectUri()); ?>
                    <tr>
                        <th scope="row"><label for="alef-id-client-secret"><?php echo esc_html__('Client secret', 'alef-id-login'); ?></label></th>
                        <td>
                            <input id="alef-id-client-secret" class="regular-text" type="password" name="alef_id_login_settings[client_secret]" value="" autocomplete="new-password" />
                            <p class="description"><?php echo esc_html__('Leave blank to keep the existing encrypted secret. Requires ALEF_ID_LOGIN_ENCRYPTION_KEY in wp-config.php or the server environment.', 'alef-id-login'); ?></p>
                        </td>
                    </tr>
                    <?php $this->textRow('scopes', __('Requested scopes', 'alef-id-login'), implode(' ', $values['scopes']), 'openid profile email'); ?>
                    <?php $this->checkboxRow('automatic_registration', __('Automatic registration', 'alef-id-login'), __('Create a new WordPress account only for a new issuer/subject with a verified, unused email.', 'alef-id-login'), $values['automatic_registration']); ?>
                    <tr>
                        <th scope="row"><label for="alef-id-registration-role"><?php echo esc_html__('Registration role', 'alef-id-login'); ?></label></th>
                        <td><select id="alef-id-registration-role" name="alef_id_login_settings[registration_role]"><?php wp_dropdown_roles($values['registration_role']); ?></select><p class="description"><?php echo esc_html__('Administrator is never accepted for automatic registration.', 'alef-id-login'); ?></p></td>
                    </tr>
                    <?php $this->checkboxRow('sync_profile', __('Profile synchronization', 'alef-id-login'), __('Synchronize only claims approved by the granted profile and email scopes.', 'alef-id-login'), $values['sync_profile']); ?>
                    <?php $this->checkboxRow('rp_logout', __('Provider logout', 'alef-id-login'), __('Use RP-initiated logout with a one-time state and the exact local post-logout callback.', 'alef-id-login'), $values['rp_logout']); ?>
                    <?php $this->textRow('login_redirect', __('Optional login redirect', 'alef-id-login'), $values['login_redirect'], home_url('/')); ?>
                    <?php $this->checkboxRow('show_on_login', __('WordPress login form', 'alef-id-login'), __('Show Continue with ALEF on the standard WordPress login form.', 'alef-id-login'), $values['show_on_login']); ?>
                    <?php $this->checkboxRow('diagnostics_enabled', __('Redacted diagnostics', 'alef-id-login'), __('Store only the latest 20 event names and timestamps. Never store codes, tokens, secrets, email addresses, or IP addresses.', 'alef-id-login'), $values['diagnostics_enabled']); ?>
                </table>
                <?php submit_button(__('Save ALEF ID settings', 'alef-id-login')); ?>
            </form>

            <h2><?php echo esc_html__('Redacted status', 'alef-id-login'); ?></h2>
            <table class="widefat striped">
                <tbody>
                <?php foreach ($this->diagnostics->status() as $name => $status) : ?>
                    <tr><th><?php echo esc_html(ucwords(str_replace('_', ' ', $name))); ?></th><td><?php echo esc_html(is_bool($status) ? ($status ? 'Yes' : 'No') : (string) $status); ?></td></tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <p><code>[alef_id_login]</code> <code>[alef_id_link]</code> <code>[alef_id_logout]</code></p>

            <?php if ($this->diagnostics->events() !== []) : ?>
                <h2><?php echo esc_html__('Recent redacted events', 'alef-id-login'); ?></h2>
                <ul><?php foreach ($this->diagnostics->events() as $event) : ?><li><code><?php echo esc_html($event['event']); ?></code> <?php echo esc_html($event['recorded_at']); ?></li><?php endforeach; ?></ul>
                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                    <input type="hidden" name="action" value="alef_id_clear_diagnostics" />
                    <?php wp_nonce_field('alef_id_clear_diagnostics', '_alef_id_nonce'); ?>
                    <?php submit_button(__('Clear diagnostics', 'alef-id-login'), 'secondary'); ?>
                </form>
            <?php endif; ?>
        </div>
        <?php
    }

    public function clearDiagnostics(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You need the manage_options capability to clear diagnostics.', 'alef-id-login'), '', ['response' => 403]);
        }
        check_admin_referer('alef_id_clear_diagnostics', '_alef_id_nonce');
        update_option(Diagnostics::OPTION, [], false);
        wp_safe_redirect(admin_url('options-general.php?page=alef-id-login'), 303, 'ALEF ID Login');
        exit;
    }

    private function textRow(string $name, string $label, string $value, string $placeholder = ''): void
    {
        ?>
        <tr>
            <th scope="row"><label for="alef-id-<?php echo esc_attr($name); ?>"><?php echo esc_html($label); ?></label></th>
            <td><input id="alef-id-<?php echo esc_attr($name); ?>" class="regular-text" type="text" name="alef_id_login_settings[<?php echo esc_attr($name); ?>]" value="<?php echo esc_attr($value); ?>" placeholder="<?php echo esc_attr($placeholder); ?>" /></td>
        </tr>
        <?php
    }

    private function checkboxRow(string $name, string $label, string $description, bool $value): void
    {
        ?>
        <tr>
            <th scope="row"><?php echo esc_html($label); ?></th>
            <td><label><input type="checkbox" name="alef_id_login_settings[<?php echo esc_attr($name); ?>]" value="1" <?php echo checked($value, true, false); ?> /> <?php echo esc_html($description); ?></label></td>
        </tr>
        <?php
    }
}
