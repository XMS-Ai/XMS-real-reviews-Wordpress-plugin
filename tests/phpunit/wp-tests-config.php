<?php
/**
 * WordPress test-suite config. Uses a throwaway database: the suite DROPS
 * every table in it on each run. Never point it at a real site's database.
 */
define('ABSPATH', dirname(__DIR__, 2) . '/vendor/roots/wordpress-no-content/');

define('DB_NAME',     getenv('WP_TESTS_DB_NAME') ?: 'wordpress_tests');
define('DB_USER',     getenv('WP_TESTS_DB_USER') ?: 'root');
define('DB_PASSWORD', getenv('WP_TESTS_DB_PASSWORD') ?: 'root');
define('DB_HOST',     getenv('WP_TESTS_DB_HOST') ?: '127.0.0.1:33061');
define('DB_CHARSET', 'utf8mb4');
define('DB_COLLATE', '');
$table_prefix = 'wptests_';

define('WP_TESTS_DOMAIN', 'example.org');
define('WP_TESTS_EMAIL', 'admin@example.org');
define('WP_TESTS_TITLE', 'Real Reviews Suite tests');
define('WP_PHP_BINARY', 'php');
define('WPLANG', '');
define('WP_DEBUG', true);
