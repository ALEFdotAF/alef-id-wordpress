<?php

declare(strict_types=1);

$testsDirectory = getenv('WP_TESTS_DIR');
if (!is_string($testsDirectory) || $testsDirectory === '' || !is_readable($testsDirectory . '/includes/bootstrap.php')) {
    throw new RuntimeException('WordPress integration tests require WP_TESTS_DIR pointing to the wordpress-tests-lib installation. NOT RUN without it.');
}

if (getenv('ALEF_ID_LOGIN_ENCRYPTION_KEY') === false) {
    putenv('ALEF_ID_LOGIN_ENCRYPTION_KEY=' . base64_encode(str_repeat('t', 32)));
}

require $testsDirectory . '/includes/functions.php';
tests_add_filter('muplugins_loaded', static function (): void {
    require dirname(__DIR__, 2) . '/alef-id-login.php';
});
require $testsDirectory . '/includes/bootstrap.php';
