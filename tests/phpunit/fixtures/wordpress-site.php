<?php
/**
 * Router for PHP's built-in server: the wp-env site, with options from the X-Test-Options header.
 *
 * @package GTM_Server_Side
 */

// phpcs:disable WordPress.Security.ValidatedSanitizedInput

// WordPress turns filters found here before it loads into its own.
foreach ( json_decode( $_SERVER['HTTP_X_TEST_OPTIONS'] ?? '{}', true ) as $gtm_server_side_option => $gtm_server_side_value ) {
	$GLOBALS['wp_filter'][ 'pre_option_' . $gtm_server_side_option ][10][] = array(
		'function'      => static function () use ( $gtm_server_side_value ) {
			return $gtm_server_side_value;
		},
		'accepted_args' => 0,
	);
}

$GLOBALS['wp_filter']['set_current_user'][10][] = array(
	'function'      => static function () {
		if ( ! headers_sent() ) {
			header( 'X-Test-Current-User-Set: 1' );
		}
	},
	'accepted_args' => 0,
);

$gtm_server_side_file = $_SERVER['DOCUMENT_ROOT'] . parse_url( $_SERVER['REQUEST_URI'], PHP_URL_PATH ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url
require is_file( $gtm_server_side_file ) ? $gtm_server_side_file : $_SERVER['DOCUMENT_ROOT'] . '/index.php';
