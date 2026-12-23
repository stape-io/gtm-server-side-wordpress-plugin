<?php
/**
 * The consent reader in the pages' head: where it is printed, for whom, and
 * what it is told. And the consent gate, which asks it when to load GTM.
 *
 * @package GTM_Server_Side
 */

require_once __DIR__ . '/fixtures/site-requests.php';

/**
 * Real pages of the wp-env site, and the head printed for a given host. What
 * the reader does with consent has its own browser suite, outside this repo.
 */
class ConsentReaderTest extends WP_UnitTestCase {
	use Site_Requests;

	/** Cookie Keeper on, "Wait for marketing consent" ticked. */
	const WAITING = array(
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

	const UNTICKED = array( 'gtm_server_side_wait_for_marketing_consent' => '' ) + self::WAITING;

	const API_LOADER = array( 'gtm_server_side_gtm_custom_loader_from_api' => '<script>"loader from the API"</script>' );

	/** The reader's script element, with `[file]` for the file's content. */
	const AROUND_THE_FILE = '#\A<script>\(function \(\) \{\n\[file\]\nwindow\.gtmServerSideConsentReader = stapeConsentReader\((.+)\);\n\}\)\(\);</script>\n\z#';

	/** The start of the script that holds GTM back until consent. */
	const GATE = '<script>!function(){"use strict";var t={window:window,gtmVariable:"dataLayer"';

	/**
	 * Forgets the host a test visited.
	 */
	public function tear_down(): void {
		unset( $_SERVER['HTTP_HOST'] );
		GTM_Server_Side_Domain_Resolver::reset();

		parent::tear_down();
	}

	/**
	 * The site's home page, as a visitor gets it.
	 *
	 * @param array  $options Plugin options, by name.
	 * @param string $cookies The Cookie header.
	 * @return string
	 */
	private function page( $options, $cookies = '' ) {
		$response = $this->request( 'GET', '/', $options, $cookies, (string) preg_replace( '#^https?://#', '', get_option( 'home' ) ) );
		$this->assertSame( 200, $response['status'] );

		return $response['body'];
	}

	/**
	 * What wp_head prints for a visitor on `$host`.
	 *
	 * @param string $host    The request's Host header.
	 * @param array  $options Plugin options, by name.
	 * @return string
	 */
	private function head_on( $host, $options ) {
		foreach ( $options as $option => $value ) {
			update_option( $option, $value );
		}
		$_SERVER['HTTP_HOST'] = $host;
		GTM_Server_Side_Domain_Resolver::reset();

		ob_start();
		GTM_Server_Side_Tracking_Code::instance()->wp_head();
		return (string) ob_get_clean();
	}

	/**
	 * The script elements of `$html` that hold the reader's file, unedited.
	 *
	 * @param string $html A page.
	 * @return string[]
	 */
	private function readers( $html ) {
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

	/**
	 * The gate from before it could wait for `_sbp`, frozen. Update it only when
	 * the gate changes on purpose.
	 *
	 * @return string
	 */
	private function gate_that_does_not_wait() {
		return trim( file_get_contents( __DIR__ . '/fixtures/consent-gate.html' ) );
	}

	/**
	 * The gate `$html` holds.
	 *
	 * @param string $html A page.
	 * @return string
	 */
	private function gate( $html ) {
		$this->assertSame( 1, substr_count( $html, self::GATE ) );
		$start = strpos( $html, self::GATE );

		return substr( $html, $start, strpos( $html, '</script>', $start ) + strlen( '</script>' ) - $start );
	}

	/**
	 * The config the only reader of `$html` is started with. Around the file,
	 * the script element holds nothing but the call and the global that hands
	 * the reader to later scripts.
	 *
	 * @param string $html A page.
	 * @return array{endpoint: string, cookieDomains: string[]}
	 */
	private function config( $html ) {
		$readers = $this->readers( $html );
		$this->assertCount( 1, $readers );
		$around = str_replace( file_get_contents( GTM_SERVER_SIDE_PATH . 'assets/js/consent-reader.js' ), '[file]', $readers[0] );
		$this->assertMatchesRegularExpression( self::AROUND_THE_FILE, $around );
		preg_match( self::AROUND_THE_FILE, $around, $call );

		return json_decode( $call[1], true );
	}

	/**
	 * The reader has a script element of its own, before the consent gate and
	 * the GTM snippet, so it hears every consent command and is there before
	 * GTM starts.
	 *
	 * @dataProvider setups_that_wait
	 *
	 * @param array  $options Plugin options, by name.
	 * @param string $gtm     A piece of the GTM snippet the page prints.
	 * @param bool   $gated   Whether the page holds GTM back until consent.
	 */
	public function test_the_reader_is_printed_once_before_the_gate_and_gtm( $options, $gtm, $gated ): void {
		$page    = $this->page( $options );
		$head    = substr( $page, 0, strpos( $page, '</head>' ) );
		$readers = $this->readers( $page );

		$this->assertCount( 1, $readers );
		$this->assertStringNotContainsString( $gtm, $readers[0] );
		$this->assertStringStartsWith( '<script>', $readers[0], 'it runs without consent' );

		$expected = $gated ? array( $readers[0], self::GATE, $gtm ) : array( $readers[0], $gtm );
		$places   = array();
		foreach ( $expected as $piece ) {
			$this->assertStringContainsString( $piece, $head );
			$places[] = strpos( $head, $piece );
		}
		$sorted = $places;
		sort( $sorted );
		$this->assertSame( $sorted, $places );
		$this->assertSame( $gated, false !== strpos( $page, self::GATE ) );
	}

	/**
	 * Both placements, each with both GTM snippets a page can hold while
	 * Cookie Keeper is on.
	 *
	 * @return array<string, array{array, string, bool}>
	 */
	public function setups_that_wait() {
		$with_consent = array( 'gtm_server_side_placement' => 'gtm_consent' );

		return array(
			'Code'                                   => array( self::WAITING, 'https://sgtm.default.example', false ),
			'Code, loader from the API'              => array( self::API_LOADER + self::WAITING, '"loader from the API"', false ),
			'Load GTM with consent'                  => array( $with_consent + self::WAITING, 'https://sgtm.default.example', true ),
			'Load GTM with consent, loader from the API' => array( $with_consent + self::API_LOADER + self::WAITING, '"loader from the API"', true ),
		);
	}

	/**
	 * @dataProvider setups_that_wait
	 *
	 * @param array  $options Plugin options, by name.
	 * @param string $gtm     A piece of the GTM snippet the page prints.
	 * @param bool   $gated   Whether the page holds GTM back until consent.
	 */
	public function test_unticked_the_page_differs_only_by_the_reader_and_a_gate_that_does_not_wait( $options, $gtm, $gated ): void {
		$ticked   = $this->page( $options );
		$expected = str_replace( $this->readers( $ticked )[0], '', $ticked );
		if ( $gated ) {
			$expected = str_replace( $this->gate( $ticked ), $this->gate_that_does_not_wait(), $expected );
		}

		$this->assertSame( $expected, $this->page( array( 'gtm_server_side_wait_for_marketing_consent' => '' ) + $options ) );
	}

	/**
	 * What the gate does with the answer needs a browser. Here: it asks the
	 * reader, and only the gate does, so with "Code" nothing holds GTM back.
	 *
	 * @dataProvider setups_that_wait
	 *
	 * @param array  $options Plugin options, by name.
	 * @param string $gtm     A piece of the GTM snippet the page prints.
	 * @param bool   $gated   Whether the page holds GTM back until consent.
	 */
	public function test_only_the_gate_waits_for_the_cookie( $options, $gtm, $gated ): void {
		$page = $this->page( $options );
		$asks = 'window.gtmServerSideConsentReader.whenSettled(';

		$this->assertSame( $gated ? 1 : 0, substr_count( $page, $asks ) );
		if ( $gated ) {
			$this->assertStringContainsString( $asks, $this->gate( $page ) );
			$this->assertStringContainsString( 'r||waitsForCookie()||', $this->gate( $page ) );
		}
	}

	/**
	 * @dataProvider setups_without_a_reader
	 *
	 * @param array $options Plugin options, by name.
	 */
	public function test_no_reader_where_nothing_waits_for_consent( $options ): void {
		$this->assertStringNotContainsString( 'stapeConsentReader', $this->page( $options ) );
	}

	/**
	 * @dataProvider gated_setups_without_a_reader
	 *
	 * @param array $options Plugin options, by name.
	 */
	public function test_the_gate_does_not_wait_without_a_reader( $options ): void {
		$this->assertSame( $this->gate_that_does_not_wait(), $this->gate( $this->page( $options ) ) );
	}

	/**
	 * @return array<string, array{array}>
	 */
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

	/**
	 * @return array<string, array{array}>
	 */
	public function setups_without_a_reader() {
		return array(
			'option unticked'   => array( self::UNTICKED ),
			'Cookie Keeper off' => array( array( 'gtm_server_side_cookie_keeper' => '' ) + self::WAITING ),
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

	public function test_a_role_excluded_from_gtm_gets_no_reader(): void {
		$admin    = $this->log_in();
		$excluded = static function ( $role ) {
			return array(
				'gtm_server_side_gtm_exclude_roles'      => 'yes',
				'gtm_server_side_gtm_exclude_list_roles' => array( $role ),
			) + self::WAITING;
		};

		$this->assertStringNotContainsString( 'stapeConsentReader', $this->page( $excluded( 'administrator' ), $admin ), 'an excluded role' );
		$this->assertCount( 1, $this->readers( $this->page( $excluded( 'editor' ), $admin ) ), 'another role' );
		$this->assertCount( 1, $this->readers( $this->page( $excluded( 'administrator' ) ) ), 'a logged-out visitor' );
	}

	/**
	 * With multiple domains on, a domain's own Cookie Keeper decides whether
	 * its pages hold the reader, which deletes `_sbp` on that domain and every
	 * domain above it.
	 *
	 * @dataProvider hosts_of_shop_com
	 *
	 * @param string        $host    The Host header.
	 * @param string[]|null $domains The domains `_sbp` is deleted on; null for no reader.
	 */
	public function test_the_reader_follows_the_visitors_domain( $host, $domains ): void {
		$this->use_site_address( 'https://shop.com' );
		$row  = array(
			'source'            => 'polylang',
			'web_container_id'  => 'GTM-FR',
			'web_container_url' => 'https://sgtm.fr.example',
			'web_identifier'    => 'frstape',
			'cookie_keeper'     => 'yes',
		);
		$head = $this->head_on(
			$host,
			array(
				'gtm_server_side_multi_domain_enable' => 'yes',
				'gtm_server_side_domains'             => array(
					'fr.shop.com' => $row,
					'shop.de'     => array( 'cookie_keeper' => '' ) + $row,
				),
			) + self::WAITING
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
			$this->config( $head )
		);
	}

	/**
	 * Hosts of a site with home shop.com, whose default setup and fr row have
	 * Cookie Keeper on and whose de row has it off.
	 *
	 * @return array<string, array{string, string[]|null}>
	 */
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

		$this->assertSame( array( '.www.shop.com', '.shop.com' ), $this->config( $this->head_on( 'www.shop.com', self::WAITING ) )['cookieDomains'] );
	}

	public function test_a_site_address_with_markup_stays_inside_the_script(): void {
		$this->use_site_address( 'https://shop.com/</script><script>alert(1)</script><!--' );

		$head = $this->head_on( 'shop.com', self::WAITING );

		$this->assertStringNotContainsString( '<script>alert(1)', $head );
		$this->assertStringNotContainsString( '<!--', $this->readers( $head )[0] );
		$this->assertSame( '/</script><script>alert(1)</script><!--/?gtm_server_side_cookie_keeper=1', $this->config( $head )['endpoint'] );
	}

	/**
	 * @param string $home The Site Address.
	 * @return void
	 */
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
