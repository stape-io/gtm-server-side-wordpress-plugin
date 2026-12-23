<?php
/**
 * The consent reader and the consent gate in the page's head.
 *
 * @package GTM_Server_Side
 */

require_once __DIR__ . '/fixtures/site-requests.php';

class ConsentReaderTest extends WP_UnitTestCase {
	use Site_Requests;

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

	const API_LOADER = array( 'gtm_server_side_gtm_custom_loader_from_api' => '<script>"loader from the API"</script>' );

	const READER_SCRIPT_AROUND_FILE = '#\A<script>\(function \(\) \{\n\[file\]\nwindow\.gtmServerSideConsentReader = stapeConsentReader\((.+)\);\n\}\)\(\);</script>\n\z#';

	const GATE_START = '<script>!function(){"use strict";var t={window:window,gtmVariable:"dataLayer"';

	public function tear_down(): void {
		unset( $_SERVER['HTTP_HOST'] );
		GTM_Server_Side_Domain_Resolver::reset();

		parent::tear_down();
	}

	private function home_page_html( $options, $cookies = '' ) {
		$response = $this->request( 'GET', '/', $options, $cookies, (string) preg_replace( '#^https?://#', '', get_option( 'home' ) ) );
		$this->assertSame( 200, $response['status'] );

		return $response['body'];
	}

	private function wp_head_on( $host, $options ) {
		foreach ( $options as $option => $value ) {
			update_option( $option, $value );
		}
		$_SERVER['HTTP_HOST'] = $host;
		GTM_Server_Side_Domain_Resolver::reset();

		ob_start();
		GTM_Server_Side_Tracking_Code::instance()->wp_head();
		return (string) ob_get_clean();
	}

	private function reader_scripts( $html ) {
		$file = file_get_contents( GTM_SERVER_SIDE_PATH . 'assets/js/consent-reader.js' );
		preg_match_all( '#<script\b[^>]*>.*?</script>\n?#s', $html, $scripts );

		return array_values(
			array_filter(
				$scripts[0],
				static function ( $script ) use ( $file ) {
					return false !== strpos( $script, $file );
				}
			)
		);
	}

	private function gate_that_does_not_wait() {
		return trim( file_get_contents( __DIR__ . '/fixtures/consent-gate.html' ) );
	}

	private function gate_script( $html ) {
		$this->assertSame( 1, substr_count( $html, self::GATE_START ) );
		$start = strpos( $html, self::GATE_START );

		return substr( $html, $start, strpos( $html, '</script>', $start ) + strlen( '</script>' ) - $start );
	}

	private function reader_config( $html ) {
		$readers = $this->reader_scripts( $html );
		$this->assertCount( 1, $readers );
		$around = str_replace( file_get_contents( GTM_SERVER_SIDE_PATH . 'assets/js/consent-reader.js' ), '[file]', $readers[0] );
		$this->assertMatchesRegularExpression( self::READER_SCRIPT_AROUND_FILE, $around );
		preg_match( self::READER_SCRIPT_AROUND_FILE, $around, $call );

		return json_decode( $call[1], true );
	}

	/** @dataProvider setups_that_wait */
	public function test_the_reader_is_printed_once_before_the_gate_and_gtm( $options, $gtm, $gated ): void {
		$page    = $this->home_page_html( $options );
		$head    = substr( $page, 0, strpos( $page, '</head>' ) );
		$readers = $this->reader_scripts( $page );

		$this->assertCount( 1, $readers );
		$this->assertStringNotContainsString( $gtm, $readers[0] );
		$this->assertStringStartsWith( '<script>', $readers[0], 'it runs without consent' );

		$expected = $gated ? array( $readers[0], self::GATE_START, $gtm ) : array( $readers[0], $gtm );
		$places   = array();
		foreach ( $expected as $piece ) {
			$this->assertStringContainsString( $piece, $head );
			$places[] = strpos( $head, $piece );
		}
		$sorted = $places;
		sort( $sorted );
		$this->assertSame( $sorted, $places );
		$this->assertSame( $gated, false !== strpos( $page, self::GATE_START ) );
	}

	public function setups_that_wait() {
		$with_consent = array( 'gtm_server_side_placement' => 'gtm_consent' );

		return array(
			'Code'                                   => array( self::TICKED, 'https://sgtm.default.example', false ),
			'Code, loader from the API'              => array( self::API_LOADER + self::TICKED, '"loader from the API"', false ),
			'Load GTM with consent'                  => array( $with_consent + self::TICKED, 'https://sgtm.default.example', true ),
			'Load GTM with consent, loader from the API' => array( $with_consent + self::API_LOADER + self::TICKED, '"loader from the API"', true ),
		);
	}

	/** @dataProvider setups_that_wait */
	public function test_unticked_the_page_differs_only_by_the_reader_and_a_gate_that_does_not_wait( $options, $gtm, $gated ): void {
		$ticked   = $this->home_page_html( $options );
		$expected = str_replace( $this->reader_scripts( $ticked )[0], '', $ticked );
		if ( $gated ) {
			$expected = str_replace( $this->gate_script( $ticked ), $this->gate_that_does_not_wait(), $expected );
		}

		$this->assertSame( $expected, $this->home_page_html( array( 'gtm_server_side_wait_for_marketing_consent' => '' ) + $options ) );
	}

	/** @dataProvider setups_that_wait */
	public function test_only_the_gate_waits_for_the_cookie( $options, $gtm, $gated ): void {
		$page = $this->home_page_html( $options );
		$asks = 'window.gtmServerSideConsentReader.whenSettled(';

		$this->assertSame( $gated ? 1 : 0, substr_count( $page, $asks ) );
		if ( $gated ) {
			$this->assertStringContainsString( $asks, $this->gate_script( $page ) );
			$this->assertStringContainsString( 'r||waitsForCookie()||', $this->gate_script( $page ) );
		}
	}

	/** @dataProvider setups_without_a_reader */
	public function test_no_reader_where_nothing_waits_for_consent( $options ): void {
		$this->assertStringNotContainsString( 'stapeConsentReader', $this->home_page_html( $options ) );
	}

	/** @dataProvider gated_setups_without_a_reader */
	public function test_the_gate_does_not_wait_without_a_reader( $options ): void {
		$this->assertSame( $this->gate_that_does_not_wait(), $this->gate_script( $this->home_page_html( $options ) ) );
	}

	public function gated_setups_without_a_reader() {
		$setups = $this->setups_without_a_reader();
		unset( $setups['placement Disable'] );

		return array_map(
			static function ( $setup ) {
				return array( array( 'gtm_server_side_placement' => 'gtm_consent' ) + $setup[0] );
			},
			$setups
		);
	}

	public function setups_without_a_reader() {
		return array(
			'option unticked'   => array( self::UNTICKED ),
			'Cookie Keeper off' => array( array( 'gtm_server_side_cookie_keeper' => '' ) + self::TICKED ),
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

	public function test_a_role_excluded_from_gtm_gets_no_reader(): void {
		$admin    = $this->admin_login_cookies();
		$excluded = static function ( $role ) {
			return array(
				'gtm_server_side_gtm_exclude_roles'      => 'yes',
				'gtm_server_side_gtm_exclude_list_roles' => array( $role ),
			) + self::TICKED;
		};

		$this->assertStringNotContainsString( 'stapeConsentReader', $this->home_page_html( $excluded( 'administrator' ), $admin ), 'an excluded role' );
		$this->assertCount( 1, $this->reader_scripts( $this->home_page_html( $excluded( 'editor' ), $admin ) ), 'another role' );
		$this->assertCount( 1, $this->reader_scripts( $this->home_page_html( $excluded( 'administrator' ) ) ), 'a logged-out visitor' );
	}

	/** @dataProvider hosts_of_shop_com */
	public function test_the_reader_follows_the_visitors_domain( $host, $domains ): void {
		$this->use_site_address( 'https://shop.com' );
		$row  = array(
			'source'            => 'polylang',
			'web_container_id'  => 'GTM-FR',
			'web_container_url' => 'https://sgtm.fr.example',
			'web_identifier'    => 'frstape',
			'cookie_keeper'     => 'yes',
		);
		$head = $this->wp_head_on(
			$host,
			array(
				'gtm_server_side_multi_domain_enable' => 'yes',
				'gtm_server_side_domains'             => array(
					'fr.shop.com' => $row,
					'shop.de'     => array( 'cookie_keeper' => '' ) + $row,
				),
			) + self::TICKED
		);

		if ( null === $domains ) {
			$this->assertStringNotContainsString( 'stapeConsentReader', $head );
			return;
		}
		$this->assertSame(
			array(
				'endpoint'      => '/?gtm_server_side_cookie_keeper=1',
				'cookieDomains' => $domains,
			),
			$this->reader_config( $head )
		);
	}

	public function hosts_of_shop_com() {
		return array(
			'main domain'               => array( 'shop.com', array( '.shop.com' ) ),
			'row with Cookie Keeper'    => array( 'fr.shop.com', array( '.fr.shop.com', '.shop.com' ) ),
			'its www spelling'          => array( 'www.fr.shop.com', array( '.www.fr.shop.com', '.fr.shop.com', '.shop.com' ) ),
			'row without Cookie Keeper' => array( 'shop.de', null ),
			'unlisted outside home'     => array( 'shop.es', array( '.shop.es' ) ),
		);
	}

	public function test_a_single_domain_deletes_the_cookie_on_the_site_address_and_its_parents(): void {
		$this->use_site_address( 'https://www.shop.com' );

		$this->assertSame( array( '.www.shop.com', '.shop.com' ), $this->reader_config( $this->wp_head_on( 'www.shop.com', self::TICKED ) )['cookieDomains'] );
	}

	/**
	 * @dataProvider settings_without_a_row_for_fr
	 */
	public function test_a_cookie_set_while_the_domain_had_a_row_is_still_deleted( $options ): void {
		$this->use_site_address( 'https://shop.com' );

		$cookie_domains = $this->reader_config( $this->wp_head_on( 'www.fr.shop.com', $options + self::TICKED ) )['cookieDomains'];

		$this->assertSame( array( '.shop.com', '.www.fr.shop.com', '.fr.shop.com' ), $cookie_domains );
	}

	public function settings_without_a_row_for_fr() {
		return array(
			'multiple domains turned off' => array( array( 'gtm_server_side_multi_domain_enable' => '' ) ),
			'the row removed'             => array(
				array(
					'gtm_server_side_multi_domain_enable' => 'yes',
					'gtm_server_side_domains'             => array(),
				),
			),
		);
	}

	/**
	 * @dataProvider hosts_no_browser_sends
	 */
	public function test_a_host_no_browser_sends_stays_out_of_the_script( $host ): void {
		$this->use_site_address( 'https://shop.com' );

		$this->assertSame( array( '.shop.com' ), $this->reader_config( $this->wp_head_on( $host, self::TICKED ) )['cookieDomains'] );
	}

	public function hosts_no_browser_sends() {
		return array(
			'a cookie attribute'      => array( 'x;max-age=999;domain=.shop.com' ),
			'longer than a host name' => array( str_repeat( 'a.', 130 ) . 'shop.com' ),
		);
	}

	public function test_a_site_address_with_markup_stays_inside_the_script(): void {
		$this->use_site_address( 'https://shop.com/</script><script>alert(1)</script><!--' );

		$head = $this->wp_head_on( 'shop.com', self::TICKED );

		$this->assertStringNotContainsString( '<script>alert(1)', $head );
		$this->assertStringNotContainsString( '<!--', $this->reader_scripts( $head )[0] );
		$this->assertSame( '/</script><script>alert(1)</script><!--/?gtm_server_side_cookie_keeper=1', $this->reader_config( $head )['endpoint'] );
	}

	private function use_site_address( $home ) {
		add_filter(
			'option_home',
			static function () use ( $home ) {
				return $home;
			},
			99
		);
	}
}
