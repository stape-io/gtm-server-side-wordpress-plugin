<?php
/**
 * Boots WordPress' test suite (wp-phpunit) in the wp-env PHPUnit site, with
 * the plugin loaded as if active.
 *
 * @package GTM_Server_Side
 */

require dirname( __DIR__, 2 ) . '/vendor/autoload.php';

$_tests_dir = getenv( 'WP_PHPUNIT__DIR' );

require_once $_tests_dir . '/includes/functions.php';

tests_add_filter(
	'muplugins_loaded',
	static function () {
		require dirname( __DIR__, 2 ) . '/gtm-server-side.php';
	}
);

require $_tests_dir . '/includes/bootstrap.php';
