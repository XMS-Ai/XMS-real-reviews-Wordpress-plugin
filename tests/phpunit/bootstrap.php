<?php
/**
 * Boots the official WordPress test suite (wp-phpunit) with this plugin loaded.
 */
require dirname(__DIR__, 2) . '/vendor/autoload.php';

putenv('WP_PHPUNIT__TESTS_CONFIG=' . __DIR__ . '/wp-tests-config.php');
$tests_dir = getenv('WP_PHPUNIT__DIR');

require_once $tests_dir . '/includes/functions.php';

tests_add_filter('muplugins_loaded', function () {
    require dirname(__DIR__, 2) . '/real-reviews-suite.php';
});

// The WP bootstrap echoes install progress. Printed through PHP's output layer it
// marks headers as sent, and wp_send_json() then skips status_header(), so tests
// could not observe HTTP status codes. Capture it and write it to STDOUT directly.
ob_start();
require $tests_dir . '/includes/bootstrap.php';
fwrite(STDOUT, (string) ob_get_clean());

require __DIR__ . '/HttpMock.php';
