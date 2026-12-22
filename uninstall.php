<?php

declare(strict_types=1);

if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

delete_option('alef_id_login_settings');
delete_option('alef_id_login_diagnostics');
delete_option('alef_id_login_rate_limits');

global $wpdb;
foreach (['alef_id_tx_%', 'alef_id_rl_%'] as $prefix) {
    $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $prefix));
}
delete_metadata('user', 0, '_alef_id_login_issuer', '', true);
delete_metadata('user', 0, '_alef_id_login_subject', '', true);
delete_metadata('user', 0, '_alef_id_login_last_sync', '', true);
delete_metadata('user', 0, 'alef_id_login_lang', '', true);
