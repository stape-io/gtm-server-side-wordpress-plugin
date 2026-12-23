<?php
/**
 * Real requests to the wp-env site, for a test case.
 *
 * @package GTM_Server_Side
 */

trait Site_Requests {

	private static $server;

	private static $port;

	public static function set_up_before_class(): void {
		parent::set_up_before_class();

		$socket     = stream_socket_server( 'tcp://127.0.0.1:0' );
		self::$port = (int) substr( strrchr( stream_socket_get_name( $socket, false ), ':' ), 1 );
		fclose( $socket );

		self::$server = proc_open(
			array( PHP_BINARY, '-S', '127.0.0.1:' . self::$port, '-t', ABSPATH, __DIR__ . '/wordpress-site.php' ),
			array(
				1 => array( 'file', '/dev/null', 'w' ),
				2 => array( 'file', '/dev/null', 'w' ),
			),
			$pipes
		);
		for ( $tries = 0; $tries < 50 && ! @fsockopen( '127.0.0.1', self::$port ); $tries++ ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors
			usleep( 100000 );
		}
	}

	public static function tear_down_after_class(): void {
		proc_terminate( self::$server );

		parent::tear_down_after_class();
	}

	private function request( $method, $path, $options, $cookies = '', $host = 'localhost', $body = array() ) {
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

	private function admin_login_cookies() {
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
