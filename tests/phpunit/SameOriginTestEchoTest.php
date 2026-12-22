<?php
/**
 * The echo of the Same Origin connection test, read cross-origin by the
 * settings page's test of each listed domain.
 *
 * @package GTM_Server_Side
 */

/**
 * Request Origin plus stored rows in, the echo's headers out.
 */
class SameOriginTestEchoTest extends WP_UnitTestCase {

	/** The echo's headers from before multiple domains. */
	const TODAY = array(
		'Content-Type'           => 'text/plain; charset=utf-8',
		'Cache-Control'          => 'no-store',
		'X-Content-Type-Options' => 'nosniff',
	);

	const EMPTY_ROW = array(
		'source'            => 'polylang',
		'web_container_id'  => '',
		'web_container_url' => '',
		'web_identifier'    => '',
		'cookie_keeper'     => '',
	);

	/**
	 * Multiple domains on, with a filled fr row and an empty de row.
	 */
	public function set_up(): void {
		parent::set_up();

		// wp-env pins both addresses to its constants through these filters.
		remove_filter( 'option_home', '_config_wp_home' );
		remove_filter( 'option_siteurl', '_config_wp_siteurl' );
		update_option( 'home', 'https://shop.example' );
		update_option( 'siteurl', 'https://shop.example' );
		update_option( GTM_SERVER_SIDE_FIELD_MULTI_DOMAIN_ENABLE, 'yes' );
		update_option(
			GTM_SERVER_SIDE_FIELD_DOMAINS,
			array(
				'shop.fr' => array_merge( self::EMPTY_ROW, array( 'web_container_id' => 'GTM-FR' ) ),
				'shop.de' => self::EMPTY_ROW,
			)
		);
	}

	/**
	 * Forgets the request's Origin.
	 */
	public function tear_down(): void {
		unset( $_SERVER['HTTP_ORIGIN'] );

		parent::tear_down();
	}

	/**
	 * Under WPML wp-admin can be open on any listed domain, filled or not,
	 * on either spelling.
	 *
	 * @dataProvider listed_origins
	 * @param string $origin The request's Origin.
	 */
	public function test_a_listed_domains_origin_is_allowed( $origin ): void {
		$headers = $this->echo_headers( $origin );

		$this->assertSame( $origin, $headers['Access-Control-Allow-Origin'] ?? null );
		$this->assertSame( 'Origin', $headers['Vary'] ?? null );
		$this->assertArrayNotHasKey( 'Access-Control-Allow-Credentials', $headers );
	}

	/**
	 * Origins of listed domains.
	 *
	 * @return array<string, array{string}>
	 */
	public function listed_origins() {
		return array(
			'filled row' => array( 'https://shop.fr' ),
			'empty row'  => array( 'https://shop.de' ),
			'www.'       => array( 'https://www.shop.fr' ),
			'port'       => array( 'http://shop.fr:8889' ),
		);
	}

	/**
	 * Under Polylang and TranslatePress wp-admin stays on the main domain.
	 */
	public function test_the_wp_admin_hosts_origin_is_allowed(): void {
		update_option( 'siteurl', 'https://admin.shop.example/wp' );

		$headers = $this->echo_headers( 'https://admin.shop.example' );

		$this->assertSame( 'https://admin.shop.example', $headers['Access-Control-Allow-Origin'] ?? null );
	}

	/**
	 * Polylang points site_url() at the requested domain, which here is the
	 * tested one, not the one wp-admin is open on.
	 */
	public function test_wp_admin_is_allowed_while_a_plugin_moves_admin_url_to_the_tested_domain(): void {
		add_filter(
			'site_url',
			static function ( $url ) {
				return str_replace( '//shop.example', '//shop.fr', $url );
			}
		);

		$headers = $this->echo_headers( 'https://shop.example' );

		$this->assertSame( 'https://shop.example', $headers['Access-Control-Allow-Origin'] ?? null );
	}

	/**
	 * WPML, with a domain per language, rewrites the WordPress Address itself
	 * to the requested domain, which here is the tested one, so only the
	 * stored value still names the host wp-admin is open on.
	 */
	public function test_wp_admin_is_allowed_while_a_plugin_moves_the_wordpress_address_to_the_tested_domain(): void {
		$to_tested = static function ( $url ) {
			return str_replace( '//shop.example', '//shop.fr', $url );
		};
		add_filter( 'option_siteurl', $to_tested );
		add_filter( 'site_url', $to_tested );

		$headers = $this->echo_headers( 'https://shop.example' );

		$this->assertSame( 'https://shop.example', $headers['Access-Control-Allow-Origin'] ?? null );
	}

	/**
	 * Any other origin gets no permission, only the note that the answer
	 * depends on it.
	 *
	 * @dataProvider other_origins
	 * @param string|null $origin The request's Origin.
	 */
	public function test_any_other_origin_is_not_allowed( $origin ): void {
		$this->assertSame( self::TODAY + array( 'Vary' => 'Origin' ), $this->echo_headers( $origin ) );
	}

	/**
	 * Origins of no listed domain, and values no browser sends as one.
	 *
	 * @return array<string, array{string|null}>
	 */
	public function other_origins() {
		return array(
			'unlisted domain'        => array( 'https://evil.example' ),
			'sub-domain of a listed' => array( 'https://evil.shop.fr' ),
			'listed as a prefix'     => array( 'https://shop.fr.evil.example' ),
			'listed as userinfo'     => array( 'https://shop.fr@evil.example' ),
			'sandboxed page'         => array( 'null' ),
			'empty'                  => array( '' ),
			'none'                   => array( null ),
			'no scheme'              => array( 'shop.fr' ),
			'other scheme'           => array( 'ftp://shop.fr' ),
			'with a path'            => array( 'https://shop.fr/page' ),
			'header injection'       => array( "https://shop.fr\r\nX-Evil: 1" ),
		);
	}

	/**
	 * With multiple domains off, the echo's headers are today's.
	 */
	public function test_the_toggle_off_keeps_todays_headers(): void {
		update_option( GTM_SERVER_SIDE_FIELD_MULTI_DOMAIN_ENABLE, '' );

		$this->assertSame( self::TODAY, $this->echo_headers( 'https://shop.fr' ) );
		$this->assertSame( self::TODAY, $this->echo_headers( 'https://shop.example' ) );
	}

	/**
	 * The echo's headers for a request from `$origin`.
	 *
	 * @param string|null $origin The request's Origin; null for none.
	 * @return array<string, string>
	 */
	private function echo_headers( $origin ) {
		unset( $_SERVER['HTTP_ORIGIN'] );
		if ( null !== $origin ) {
			$_SERVER['HTTP_ORIGIN'] = $origin;
		}
		$method = new ReflectionMethod( GTM_Server_Side_Same_Origin_Proxy::class, 'get_test_echo_headers' );
		$method->setAccessible( true );
		return $method->invoke( GTM_Server_Side_Same_Origin_Proxy::instance() );
	}
}
