<?php
/**
 * Real requests to the wp-env site, with the stored options each one names.
 *
 * @package GTM_Server_Side
 */

require_once __DIR__ . '/local-server.php';

abstract class Site_Requests_TestCase extends WP_UnitTestCase {
	use Local_Server;

	const TICKED = array(
		'gtm_server_side_placement'                  => 'code',
		'gtm_server_side_web_container_id'           => 'GTM-DEFAULT',
		'gtm_server_side_web_container_url'          => 'https://sgtm.default.example',
		'gtm_server_side_web_identifier'             => 'defaultstape',
		'gtm_server_side_cookie_keeper'              => 'yes',
		'gtm_server_side_wait_for_marketing_consent' => 'yes',
		'gtm_server_side_gtm_custom_loader_from_api' => '',
		'gtm_server_side_same_origin_enable'         => '',
		'gtm_server_side_multi_domain_enable'        => '',
		'gtm_server_side_gtm_exclude_roles'          => '',
	);

	const UNTICKED = array( 'gtm_server_side_wait_for_marketing_consent' => '' ) + self::TICKED;

	const COOKIE_KEEPER_OFF = array( 'gtm_server_side_cookie_keeper' => '' ) + self::TICKED;

	private static $server;

	private static $port;

	public static function set_up_before_class(): void {
		parent::set_up_before_class();

		list( self::$server, self::$port ) = self::start_server( array( PHP_BINARY, '-S', '127.0.0.1:%port%', '-t', ABSPATH, __DIR__ . '/wordpress-site.php' ) );
	}

	public static function tear_down_after_class(): void {
		proc_terminate( self::$server );

		parent::tear_down_after_class();
	}

	protected function request( $method, $path, $options, $cookies = '', $host = 'localhost', $body = array() ) {
		$response = wp_remote_request(
			'http://127.0.0.1:' . self::$port . $path,
			array(
				'method'      => $method,
				'redirection' => 0,
				'timeout'     => 30,
				'body'        => $body,
				'headers'     => array(
					'Host'           => $host,
					'Cookie'         => $cookies,
					'X-Test-Options' => wp_json_encode( $options ),
				),
			)
		);
		$this->assertNotWPError( $response );

		return array(
			'status'    => wp_remote_retrieve_response_code( $response ),
			'body'      => wp_remote_retrieve_body( $response ),
			'allow'     => wp_remote_retrieve_header( $response, 'allow' ),
			'cookies'   => array_filter( (array) wp_remote_retrieve_header( $response, 'set-cookie' ) ),
			'sets_user' => '' !== wp_remote_retrieve_header( $response, 'x-test-current-user-set' ),
		);
	}

	public function setups_where_the_option_has_no_effect() {
		return array(
			'option unticked'   => array( self::UNTICKED ),
			'Cookie Keeper off' => array( self::COOKIE_KEEPER_OFF ),
			'placement Disable' => array( array( 'gtm_server_side_placement' => 'disable' ) + self::TICKED ),
			'Same Origin'       => array(
				array(
					'gtm_server_side_same_origin_enable'  => 'yes',
					'gtm_server_side_same_origin_path'    => '/gtm',
					'gtm_server_side_same_origin_api_key' => 'a0:a1:a2',
				) + self::TICKED,
			),
		);
	}

	protected function admin_login_cookies() {
		$response = $this->request(
			'POST',
			'/wp-login.php',
			array(),
			'',
			'localhost',
			array(
				'log' => 'admin',
				'pwd' => 'password',
			)
		);
		$cookies  = array();
		foreach ( $response['cookies'] as $cookie ) {
			$cookies[] = strtok( $cookie, ';' );
		}
		$this->assertStringContainsString( 'wordpress_logged_in_', implode( '; ', $cookies ) );

		return implode( '; ', $cookies );
	}
}
