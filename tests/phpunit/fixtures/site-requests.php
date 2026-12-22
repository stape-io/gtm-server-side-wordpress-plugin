<?php
/**
 * Real requests to the wp-env site, for a test case.
 *
 * @package GTM_Server_Side
 */

/**
 * Serves the site behind wordpress-site.php, which takes a request's plugin
 * options from a header, so no test changes the site's own settings.
 */
trait Site_Requests {

	/**
	 * The site's server process.
	 *
	 * @var resource
	 */
	private static $server;

	/**
	 * The port it listens on.
	 *
	 * @var int
	 */
	private static $port;

	/**
	 * Serves the wp-env site on a free local port.
	 */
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

	/**
	 * Stops the server.
	 */
	public static function tear_down_after_class(): void {
		proc_terminate( self::$server );

		parent::tear_down_after_class();
	}

	/**
	 * A request to the site.
	 *
	 * @param string $method  The HTTP method.
	 * @param string $path    The path, with its query.
	 * @param array  $options Plugin options, by name.
	 * @param string $cookies The Cookie header.
	 * @param string $host    The Host header.
	 * @param array  $body    Form fields.
	 * @return array{status: int, body: string, allow: string, cookies: string[], sets_user: bool} `cookies` are the Set-Cookie headers; `sets_user` is whether WordPress set the current user.
	 */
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

	/**
	 * Logs in to the site as wp-env's administrator.
	 *
	 * @return string The Cookie header of the logged-in browser.
	 */
	private function log_in() {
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
