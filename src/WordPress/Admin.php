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
            Language::translate('ALEF ID Login'),
            Language::translate('ALEF ID Login'),
            'manage_options',
            'alef-id-login',
            $this->render(...),
        );
    }

    public function render(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html(Language::translate('You need the manage_options capability to manage ALEF ID Login.')), '', ['response' => 403]);
        }
        $values = $this->settings->all();
        $language = (string) ($values['display_language'] ?? Language::AUTO);
        ?>
        <div class="wrap" lang="<?php echo esc_attr(Language::htmlLang()); ?>" dir="<?php echo esc_attr(Language::dir()); ?>">
            <h1><?php echo esc_html(Language::translate('ALEF ID Login')); ?></h1>
            <?php settings_errors(Settings::OPTION); ?>
            <form method="post" action="options.php">
                <?php settings_fields('alef_id_login'); ?>
                <table class="form-table" role="presentation">
                    <?php $this->textRow('issuer', Language::translate('Issuer URL'), $values['issuer'], 'https://id.api.alef.af'); ?>
                    <?php $this->textRow('client_id', Language::translate('Client ID'), $values['client_id']); ?>
                    <?php $this->textRow('redirect_uri', Language::translate('Exact redirect URI'), $values['redirect_uri'], $this->settings->redirectUri()); ?>
                    <tr>
                        <th scope="row"><label for="alef-id-client-secret"><?php echo esc_html(Language::translate('Client secret')); ?></label></th>
                        <td>
                            <input id="alef-id-client-secret" class="regular-text" type="password" name="alef_id_login_settings[client_secret]" value="" autocomplete="new-password" />
                            <p class="description"><?php echo esc_html(Language::translate('Leave blank to keep the existing encrypted secret. Requires ALEF_ID_LOGIN_ENCRYPTION_KEY in wp-config.php or the server environment.')); ?></p>
                        </td>
                    </tr>
                    <?php $this->textRow('scopes', Language::translate('Requested scopes'), implode(' ', $values['scopes']), 'openid profile email'); ?>
                    <?php $this->checkboxRow('automatic_registration', Language::translate('Automatic registration'), Language::translate('Create a new WordPress account only for a new issuer/subject with a verified, unused email.'), $values['automatic_registration']); ?>
                    <tr>
                        <th scope="row"><label for="alef-id-registration-role"><?php echo esc_html(Language::translate('Registration role')); ?></label></th>
                        <td><select id="alef-id-registration-role" name="alef_id_login_settings[registration_role]"><?php wp_dropdown_roles($values['registration_role']); ?></select><p class="description"><?php echo esc_html(Language::translate('Administrator is never accepted for automatic registration.')); ?></p></td>
                    </tr>
                    <?php $this->checkboxRow('sync_profile', Language::translate('Profile synchronization'), Language::translate('Synchronize only claims approved by the granted profile and email scopes.'), $values['sync_profile']); ?>
                    <?php $this->checkboxRow('rp_logout', Language::translate('Provider logout'), Language::translate('Use RP-initiated logout with a one-time state and the exact local post-logout callback.'), $values['rp_logout']); ?>
                    <?php $this->textRow('login_redirect', Language::translate('Optional login redirect'), $values['login_redirect'], home_url('/')); ?>
                    <tr>
                        <th scope="row"><label for="alef-id-display-language"><?php echo esc_html(Language::translate('Display language')); ?></label></th>
                        <td>
                            <select id="alef-id-display-language" name="alef_id_login_settings[display_language]">
                                <option value="auto" <?php echo $language === Language::AUTO ? 'selected' : ''; ?>><?php echo esc_html(Language::translate('Site language or English')); ?></option>
                                <?php foreach (Language::labels() as $code => $label) : ?>
                                    <option value="<?php echo esc_attr($code); ?>" <?php echo $language === $code ? 'selected' : ''; ?>><?php echo esc_html($label); ?></option>
                                <?php endforeach; ?>
                            </select>
                            <p class="description"><?php echo esc_html(Language::translate('Use the site language when it is English, Pashto, Dari, Russian, or Simplified Chinese. Otherwise English is shown. Users can still choose a language.')); ?></p>
                        </td>
                    </tr>
                    <?php $this->checkboxRow('show_on_login', Language::translate('WordPress login form'), Language::translate('Show Continue with ALEF on the standard WordPress login form.'), $values['show_on_login']); ?>
                    <?php $this->checkboxRow('diagnostics_enabled', Language::translate('Redacted diagnostics'), Language::translate('Store only the latest 20 event names and timestamps. Never store codes, tokens, secrets, email addresses, or IP addresses.'), $values['diagnostics_enabled']); ?>
                </table>
                <?php submit_button(Language::translate('Save ALEF ID settings')); ?>
            </form>

            <h2><?php echo esc_html(Language::translate('Redacted status')); ?></h2>
            <table class="widefat striped">
                <tbody>
                <?php foreach ($this->diagnostics->status() as $name => $status) : ?>
                    <tr><th><?php echo esc_html($this->statusLabel((string) $name)); ?></th><td><?php echo esc_html(is_bool($status) ? Language::translate($status ? 'Yes' : 'No') : (string) $status); ?></td></tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <p><code>[alef_id_login]</code> <code>[alef_id_link]</code> <code>[alef_id_logout]</code></p>
            <?php echo Language::switcher(); ?>

            <?php if ($this->diagnostics->events() !== []) : ?>
                <h2><?php echo esc_html(Language::translate('Recent redacted events')); ?></h2>
                <ul><?php foreach ($this->diagnostics->events() as $event) : ?><li><code><?php echo esc_html($event['event']); ?></code> <?php echo esc_html($event['recorded_at']); ?></li><?php endforeach; ?></ul>
                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                    <input type="hidden" name="action" value="alef_id_clear_diagnostics" />
                    <?php wp_nonce_field('alef_id_clear_diagnostics', '_alef_id_nonce'); ?>
                    <?php submit_button(Language::translate('Clear diagnostics'), 'secondary'); ?>
                </form>
            <?php endif; ?>
        </div>
        <?php
    }

    public function clearDiagnostics(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html(Language::translate('You need the manage_options capability to clear diagnostics.')), '', ['response' => 403]);
        }
        check_admin_referer('alef_id_clear_diagnostics', '_alef_id_nonce');
        update_option(Diagnostics::OPTION, [], false);
        wp_safe_redirect(admin_url('options-general.php?page=alef-id-login'), 303, 'ALEF ID Login');
        exit;
    }

    private function statusLabel(string $name): string
    {
        return Language::translate(match ($name) {
            'php_version' => 'PHP version',
            'wordpress_version' => 'WordPress version',
            'sdk_version' => 'SDK version',
            'external_key_configured' => 'External key configured',
            'client_secret_present' => 'Client secret present',
            'client_secret_decryptable' => 'Client secret decryptable',
            'redirect_uri_exact' => 'Redirect URI exact',
            'https_callback' => 'HTTPS callback',
            default => ucwords(str_replace('_', ' ', $name)),
        });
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
