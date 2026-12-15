<?php
/**
 * Placement "Update existing web GTM script" (GTM4WP) with multiple domains.
 *
 * @package GTM_Server_Side
 */

if ( ! function_exists( 'gtm4wp_wp_header_begin' ) ) {
	/**
	 * Stands in for GTM4WP's head output: its loader for GTM4WP's own ID.
	 */
	function gtm4wp_wp_header_begin() {
		echo TrackingGtm4wpTest::gtm4wp_head( 'www.googletagmanager.com', 'gtm', 'GTM-4WP' );
	}
}

/**
 * GTM4WP's snippet carries the Web GTM ID, server host and Stape container ID
 * of the visitor's domain row, all three together.
 */
class TrackingGtm4wpTest extends WP_UnitTestCase {

	/**
	 * GTM4WP's head script, the way GTM4WP prints it, for a host, a loader
	 * file name and a Web GTM ID.
	 *
	 * @param string $host   Loader host.
	 * @param string $loader Loader file name without `.js`.
	 * @param string $id     Web GTM ID.
	 * @return string
	 */
	public static function gtm4wp_head( $host, $loader, $id ) {
		return "<script data-cfasync=\"false\">(function(w,d,s,l,i){w[l]=w[l]||[];w[l].push({'gtm.start':new Date().getTime(),event:'gtm.js'});"
			. "var f=d.getElementsByTagName(s)[0],j=d.createElement(s),dl=l!='dataLayer'?'&l='+l:'';j.async=true;"
			. "j.src='//{$host}/{$loader}.js?id='+i+dl;f.parentNode.insertBefore(j,f);})(window,document,'script','dataLayer','{$id}');</script>";
	}

	/**
	 * Seeds the default setup and listed domains with a filled, an empty and a
	 * Web-GTM-ID-only row, Cookie Keeper on, and GTM4WP's own ID; visits fr.
	 */
	public function set_up(): void {
		parent::set_up();

		if ( ! defined( 'GTM4WP_OPTION_GTM_CODE' ) ) {
			define( 'GTM4WP_OPTION_GTM_CODE', 'gtm-code' );
		}
		$GLOBALS['gtm4wp_options'] = array( GTM4WP_OPTION_GTM_CODE => 'GTM-4WP' );

		update_option( GTM_SERVER_SIDE_FIELD_WEB_CONTAINER_ID, 'GTM-DEFAULT' );
		update_option( GTM_SERVER_SIDE_FIELD_WEB_CONTAINER_URL, 'https://sgtm.default.example' );
		update_option( GTM_SERVER_SIDE_FIELD_WEB_IDENTIFIER, 'defaultstape' );
		update_option( GTM_SERVER_SIDE_FIELD_COOKIE_KEEPER, 'yes' );
		update_option( GTM_SERVER_SIDE_FIELD_MULTI_DOMAIN_ENABLE, 'yes' );
		update_option(
			GTM_SERVER_SIDE_FIELD_DOMAINS,
			array(
				'fr.localhost'  => array(
					'source'            => 'polylang',
					'web_container_id'  => 'GTM-FR',
					'web_container_url' => 'https://sgtm.fr.example',
					'web_identifier'    => 'frstape',
					'cookie_keeper'     => 'yes',
				),
				'de.localhost'  => array(
					'source'            => 'polylang',
					'web_container_id'  => '',
					'web_container_url' => '',
					'web_identifier'    => '',
					'cookie_keeper'     => '',
				),
				'gid.localhost' => array(
					'source'            => 'polylang',
					'web_container_id'  => 'GTM-GID',
					'web_container_url' => '',
					'web_identifier'    => '',
					'cookie_keeper'     => '',
				),
			)
		);
		$this->visit( 'fr.localhost' );
	}

	/**
	 * Restores the host and GTM4WP's options.
	 */
	public function tear_down(): void {
		unset( $_SERVER['HTTP_HOST'], $GLOBALS['gtm4wp_options'] );
		GTM_Server_Side_Domain_Resolver::reset();

		parent::tear_down();
	}

	/**
	 * On a listed domain with a filled row, GTM4WP's noscript iframe carries
	 * that row's Web GTM ID and server host.
	 */
	public function test_the_noscript_iframe_carries_the_rows_values_on_a_listed_domain(): void {
		$this->assertSame( '<iframe src="https://sgtm.fr.example/ns.html?id=GTM-FR"></iframe>', $this->noscript() );
	}

	/**
	 * On a listed domain with a filled row, GTM4WP's head script loads from
	 * that row's server host and Stape container ID, with its Web GTM ID, and
	 * without Cookie Keeper although the row turns it on.
	 */
	public function test_the_head_script_carries_the_rows_values_on_a_listed_domain(): void {
		$this->assertSame( self::gtm4wp_head( 'sgtm.fr.example', 'frstape', 'GTM-FR' ), $this->head() );
	}

	/**
	 * A filled row with only a Web GTM ID loads that ID from Google, not from
	 * the default setup's server host and Stape container ID.
	 */
	public function test_a_row_with_only_a_web_gtm_id_loads_it_from_google(): void {
		$this->visit( 'gid.localhost' );

		$this->assertSame( self::gtm4wp_head( 'www.googletagmanager.com', 'gtm', 'GTM-GID' ), $this->head() );
		$this->assertSame( '<iframe src="https://www.googletagmanager.com/ns.html?id=GTM-GID"></iframe>', $this->noscript() );
	}

	/**
	 * A listed domain with an empty row gets the default setup.
	 */
	public function test_a_listed_domain_with_an_empty_row_gets_the_default_setup(): void {
		$this->visit( 'de.localhost' );

		$this->assert_default_setup();
	}

	/**
	 * A host that is not listed gets the default setup.
	 */
	public function test_an_unlisted_host_gets_the_default_setup(): void {
		$this->visit( 'other.localhost' );

		$this->assert_default_setup();
	}

	/**
	 * With multiple domains off, a listed domain with a filled row gets the
	 * default setup, as before multiple domains.
	 */
	public function test_with_multiple_domains_off_a_filled_row_gets_the_default_setup(): void {
		update_option( GTM_SERVER_SIDE_FIELD_MULTI_DOMAIN_ENABLE, 'no' );
		$this->visit( 'fr.localhost' );

		$this->assert_default_setup();
	}

	/**
	 * Both GTM4WP outputs carry the default setup's three values, without
	 * Cookie Keeper although the default setup turns it on.
	 */
	private function assert_default_setup() {
		$this->assertSame( self::gtm4wp_head( 'sgtm.default.example', 'defaultstape', 'GTM-DEFAULT' ), $this->head() );
		$this->assertSame( '<iframe src="https://sgtm.default.example/ns.html?id=GTM-DEFAULT"></iframe>', $this->noscript() );
	}

	/**
	 * Starts a new visitor request on `$host`.
	 *
	 * @param string $host Request host.
	 */
	private function visit( $host ) {
		$_SERVER['HTTP_HOST'] = $host;
		GTM_Server_Side_Domain_Resolver::reset();
	}

	/**
	 * GTM4WP's noscript iframe after the placement's filter.
	 *
	 * @return string
	 */
	private function noscript() {
		return GTM_Server_Side_Tracking_Gtm4wp::instance()->gtm4wp_get_the_gtm_tag(
			'<iframe src="https://www.googletagmanager.com/ns.html?id=GTM-4WP"></iframe>'
		);
	}

	/**
	 * What the placement prints in `wp_head`.
	 *
	 * @return string
	 */
	private function head() {
		ob_start();
		GTM_Server_Side_Tracking_Gtm4wp::instance()->wp_head();
		return ob_get_clean();
	}
}
