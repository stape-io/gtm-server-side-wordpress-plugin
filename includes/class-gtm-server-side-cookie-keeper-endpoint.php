<?php
/**
 * Cookie Keeper endpoint: sets `_sbp` after marketing consent.
 *
 * @package    GTM_Server_Side
 * @subpackage GTM_Server_Side/includes
 * @since      2.4.0
 */

defined( 'ABSPATH' ) || exit;

/**
 * Runs on plugins_loaded: a multilingual plugin's later redirect would turn the POST into a GET.
 */
class GTM_Server_Side_Cookie_Keeper_Endpoint {
	use GTM_Server_Side_Singleton;

	const QUERY_VAR = 'gtm_server_side_cookie_keeper';

	/**
	 * Answer a request to the endpoint and end it.
	 *
	 * @return void
	 */
	public function init() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a page cache would serve a stale nonce.
		if ( ! isset( $_GET[ self::QUERY_VAR ] ) ) {
			return;
		}

		if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
			header( 'Allow: POST' );
			status_header( 405 );
			exit;
		}

		if ( $this->is_in_effect() ) {
			GTM_Server_Side_Helpers::add_cookie_keeper_cookie();
		}
		status_header( 204 );
		exit;
	}

	/**
	 * The endpoint's address, without scheme and host.
	 *
	 * @return string
	 */
	public static function url() {
		$home_path = (string) wp_parse_url( (string) get_option( 'home' ), PHP_URL_PATH );

		return rtrim( $home_path, '/' ) . '/?' . self::QUERY_VAR . '=1';
	}

	/**
	 * Whether this visitor gets `_sbp` from the endpoint.
	 *
	 * @return bool
	 */
	private function is_in_effect() {
		return ( GTM_Server_Side_Helpers::is_enable_placement_code() || GTM_Server_Side_Helpers::is_enable_placement_gtm_consent() )
			&& GTM_Server_Side_Helpers::is_enable_wait_for_marketing_consent()
			&& ! GTM_Server_Side_Helpers::is_current_user_gtm_excluded();
	}
}
