<?php
/**
 * The endpoint that sets `_sbp` after marketing consent, and the page views
 * that leave `_sbp` to it.
 *
 * @package GTM_Server_Side
 */

/**
 * Real requests to the wp-env site in, status and Set-Cookie out. The site
 * runs behind fixtures/wordpress-site.php, which takes a request's plugin
 * options from a header, so no test changes the site's own settings.
 */
class CookieKeeperEndpointTest extends WP_UnitTestCase {

	/** A new `_sbp` for `.%s`, as the e2e suite's cookie-keeper.spec.ts has it. */
	const SBP_SET = '/^_sbp=[0-9a-f]{32}; expires=\w{3}, \d{2} \w{3} \d{4} \d{2}:\d{2}:\d{2} GMT; Max-Age=63072000; path=\/; domain=\.%s; secure; SameSite=lax$/';

	/** Cookie Keeper on, "Wait for marketing consent" ticked. */
	const WAITING = array(
		'gtm_server_side_placement'                  => 'code',
		'gtm_server_side_web_container_id'           => 'GTM-DEFAULT',
		'gtm_server_side_web_container_url'          => 'https://sgtm.default.example',
		'gtm_server_side_web_identifier'             => 'defaultstape',
		'gtm_server_side_cookie_keeper'              => 'yes',
		'gtm_server_side_wait_for_marketing_consent' => 'yes',
		'gtm_server_side_same_origin_enable'         => '',
		'gtm_server_side_multi_domain_enable'        => '',
		'gtm_server_side_gtm_exclude_roles'          => '',
	);

	const UNTICKED = array( 'gtm_server_side_wait_for_marketing_consent' => '' ) + self::WAITING;

	const COOKIE_KEEPER_OFF = array( 'gtm_server_side_cookie_keeper' => '' ) + self::WAITING;

	const UNTICKED_AND_COOKIE_KEEPER_OFF = array( 'gtm_server_side_cookie_keeper' => '' ) + self::UNTICKED;

	const ADMINS_EXCLUDED = array(
		'gtm_server_side_gtm_exclude_roles'      => 'yes',
		'gtm_server_side_gtm_exclude_list_roles' => array( 'administrator' ),
	);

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
			array( PHP_BINARY, '-S', '127.0.0.1:' . self::$port, '-t', ABSPATH, __DIR__ . '/fixtures/wordpress-site.php' ),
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
	 * A POST to the endpoint, which always answers 204 with no body.
	 *
	 * @param array  $options Plugin options, by name.
	 * @param string $cookies The Cookie header.
	 * @param string $host    The Host header.
	 * @return string[] The Set-Cookie headers.
	 */
	private function post( $options, $cookies = '', $host = 'localhost' ) {
		$response = $this->request( 'POST', GTM_Server_Side_Cookie_Keeper_Endpoint::url(), $options, $cookies, $host );
		$this->assertSame( array( 204, '' ), array( $response['status'], $response['body'] ) );

		return $response['cookies'];
	}

	/**
	 * The `_sbp` Set-Cookie headers of a view of the home page.
	 *
	 * @param array  $options Plugin options, by name.
	 * @param string $cookies The Cookie header.
	 * @return string[]
	 */
	private function view_page( $options, $cookies = '' ) {
		$response = $this->request( 'GET', '/', $options, $cookies, (string) preg_replace( '#^https?://#', '', get_option( 'home' ) ) );
		$this->assertSame( 200, $response['status'] );

		return $response['cookies'];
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

	/**
	 * A POST sets the same cookie as a page view with the option unticked.
	 */
	public function test_a_post_sets_the_cookie_a_page_view_sets_with_the_option_unticked(): void {
		foreach ( array( $this->post( self::WAITING ), $this->view_page( self::UNTICKED ) ) as $cookies ) {
			$this->assertCount( 1, $cookies );
			$this->assertMatchesRegularExpression( sprintf( self::SBP_SET, 'localhost' ), $cookies[0] );
		}
	}

	/**
	 * With the option ticked, a page view neither sets nor renews `_sbp`.
	 */
	public function test_a_page_view_sets_no_cookie_with_the_option_ticked(): void {
		$this->assertSame( array(), $this->view_page( self::WAITING ) );
		$this->assertSame( array(), $this->view_page( self::WAITING, '_sbp=existing123' ) );
	}

	/**
	 * With Cookie Keeper off, a page view removes `_sbp`, ticked or not.
	 */
	public function test_a_page_view_removes_the_cookie_while_cookie_keeper_is_off(): void {
		$deleted = array( '_sbp=deleted; expires=Thu, 01 Jan 1970 00:00:01 GMT; Max-Age=0; path=/; domain=.localhost; secure; SameSite=lax' );

		$this->assertSame( $deleted, $this->view_page( self::COOKIE_KEEPER_OFF, '_sbp=existing123' ) );
		$this->assertSame( $deleted, $this->view_page( self::UNTICKED_AND_COOKIE_KEEPER_OFF, '_sbp=existing123' ) );
	}

	/**
	 * An existing `_sbp` keeps its value and expiry.
	 */
	public function test_a_post_leaves_an_existing_cookie_alone(): void {
		$this->assertSame( array(), $this->post( self::WAITING, '_sbp=existing123' ) );
	}

	/**
	 * Only a POST sets `_sbp`.
	 *
	 * @dataProvider other_methods
	 *
	 * @param string $method The HTTP method.
	 */
	public function test_any_other_method_is_refused( $method ): void {
		$response = $this->request( $method, GTM_Server_Side_Cookie_Keeper_Endpoint::url(), self::WAITING );

		$this->assertSame(
			array(
				'status'    => 405,
				'body'      => '',
				'allow'     => 'POST',
				'cookies'   => array(),
				'sets_user' => false,
			),
			$response
		);
	}

	/**
	 * Methods other than POST.
	 *
	 * @return array<string, array{string}>
	 */
	public function other_methods() {
		return array(
			'GET'     => array( 'GET' ),
			'HEAD'    => array( 'HEAD' ),
			'PUT'     => array( 'PUT' ),
			'OPTIONS' => array( 'OPTIONS' ),
		);
	}

	/**
	 * Where the plugin does not make `_sbp` wait for consent, or does not
	 * print GTM itself, a POST sets nothing.
	 *
	 * @dataProvider setups_where_the_option_has_no_effect
	 *
	 * @param array $options Plugin options, by name.
	 */
	public function test_a_post_sets_nothing_where_the_option_has_no_effect( $options ): void {
		$this->assertSame( array(), $this->post( $options ) );
	}

	/**
	 * Setups in which `_sbp` does not wait for consent.
	 *
	 * @return array<string, array{array}>
	 */
	public function setups_where_the_option_has_no_effect() {
		return array(
			'option unticked'   => array( self::UNTICKED ),
			'Cookie Keeper off' => array( self::COOKIE_KEEPER_OFF ),
			'placement Disable' => array( array( 'gtm_server_side_placement' => 'disable' ) + self::WAITING ),
			'Same Origin'       => array(
				array(
					'gtm_server_side_same_origin_enable'  => 'yes',
					'gtm_server_side_same_origin_path'    => '/gtm',
					'gtm_server_side_same_origin_api_key' => 'a0:a1:a2',
				) + self::WAITING,
			),
		);
	}

	/**
	 * Placement "Load GTM with consent" uses the endpoint too.
	 */
	public function test_a_post_sets_the_cookie_with_placement_gtm_consent(): void {
		$this->assertCount( 1, $this->post( array( 'gtm_server_side_placement' => 'gtm_consent' ) + self::WAITING ) );
	}

	/**
	 * The endpoint recognises a logged-in visitor from the login cookie
	 * alone, and sets nothing only for a role excluded from GTM.
	 */
	public function test_a_post_sets_nothing_for_a_role_excluded_from_gtm(): void {
		$admin            = $this->log_in();
		$editors_excluded = array( 'gtm_server_side_gtm_exclude_list_roles' => array( 'editor' ) ) + self::ADMINS_EXCLUDED;

		$this->assertSame( array(), $this->post( self::ADMINS_EXCLUDED + self::WAITING, $admin ), 'an excluded role' );
		$this->assertCount( 1, $this->post( $editors_excluded + self::WAITING, $admin ), 'another role' );
		$this->assertCount( 1, $this->post( self::ADMINS_EXCLUDED + self::WAITING ), 'a logged-out visitor' );
	}

	/**
	 * The endpoint answers before the theme has loaded, and a plugin acting
	 * on `set_current_user` may need roles the theme registers: bbPress would
	 * store its default forum role for the member. So a POST sets the current
	 * user only when a role could be excluded.
	 */
	public function test_a_post_sets_the_current_user_only_while_roles_are_excluded(): void {
		$url = GTM_Server_Side_Cookie_Keeper_Endpoint::url();

		$this->assertFalse( $this->request( 'POST', $url, self::WAITING )['sets_user'] );
		$this->assertTrue( $this->request( 'POST', $url, self::ADMINS_EXCLUDED + self::WAITING )['sets_user'] );
	}

	/**
	 * With multiple domains on, the visitor's domain decides whether a POST
	 * sets `_sbp`, and for which cookie domain.
	 *
	 * @dataProvider listed_hosts
	 *
	 * @param string      $host   The Host header.
	 * @param string|null $domain The cookie domain, without its leading dot; null for no cookie.
	 */
	public function test_a_post_follows_the_setup_of_the_visitors_domain( $host, $domain ): void {
		$row     = array(
			'source'            => 'polylang',
			'web_container_id'  => 'GTM-FR',
			'web_container_url' => 'https://sgtm.fr.example',
			'web_identifier'    => 'frstape',
			'cookie_keeper'     => 'yes',
		);
		$cookies = $this->post(
			array(
				'gtm_server_side_cookie_keeper'       => '',
				'gtm_server_side_multi_domain_enable' => 'yes',
				'gtm_server_side_domains'             => array(
					'fr.localhost' => $row,
					'de.localhost' => array( 'cookie_keeper' => '' ) + $row,
				),
			) + self::WAITING,
			'',
			$host
		);

		if ( null === $domain ) {
			$this->assertSame( array(), $cookies );
			return;
		}
		$this->assertCount( 1, $cookies );
		$this->assertMatchesRegularExpression( sprintf( self::SBP_SET, preg_quote( $domain, '/' ) ), $cookies[0] );
	}

	/**
	 * Hosts of a site whose default setup and de row have Cookie Keeper off
	 * and whose fr row has it on.
	 *
	 * @return array<string, array{string, string|null}>
	 */
	public function listed_hosts() {
		return array(
			'row with Cookie Keeper'    => array( 'fr.localhost:8887', 'fr.localhost' ),
			'its www spelling'          => array( 'www.fr.localhost:8887', 'www.fr.localhost' ),
			'row without Cookie Keeper' => array( 'de.localhost:8887', null ),
			'default setup'             => array( 'localhost:8887', null ),
		);
	}

	/**
	 * The address holds no host, so a cached page posts to the host it is on,
	 * and keeps the directory WordPress is in.
	 *
	 * @dataProvider site_addresses
	 *
	 * @param string $home The Site Address.
	 * @param string $url  The endpoint's address.
	 */
	public function test_the_address_is_relative_to_the_host( $home, $url ): void {
		add_filter(
			'option_home',
			static function () use ( $home ) {
				return $home;
			},
			99
		);

		$this->assertSame( $url, GTM_Server_Side_Cookie_Keeper_Endpoint::url() );
	}

	/**
	 * Site Addresses, with the endpoint's address on each.
	 *
	 * @return array<string, array{string, string}>
	 */
	public function site_addresses() {
		return array(
			'at the root'    => array( 'https://shop.example', '/?gtm_server_side_cookie_keeper=1' ),
			'with a port'    => array( 'http://localhost:8887', '/?gtm_server_side_cookie_keeper=1' ),
			'in a directory' => array( 'https://shop.example/store/fr', '/store/fr/?gtm_server_side_cookie_keeper=1' ),
		);
	}
}
