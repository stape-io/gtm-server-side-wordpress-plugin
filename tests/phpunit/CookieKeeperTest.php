<?php
/**
 * Cookie Keeper per domain: the current domain a request's cookies are set
 * for, and whether its `_sbp` cookie applies.
 *
 * @package GTM_Server_Side
 */

/**
 * Request host plus stored options in, cookie domain and Cookie Keeper out.
 */
class CookieKeeperTest extends WP_UnitTestCase {

	/**
	 * A filled row with Cookie Keeper on.
	 */
	const ROW = array(
		'source'            => 'polylang',
		'web_container_id'  => 'GTM-FR',
		'web_container_url' => 'https://sgtm.fr.example',
		'web_identifier'    => 'frstape',
		'cookie_keeper'     => 'yes',
	);

	/**
	 * Turns multiple domains on with a filled fr row (Cookie Keeper on), a
	 * filled de row (Cookie Keeper off) and an empty es row; the default
	 * setup has Cookie Keeper on.
	 */
	public function set_up(): void {
		parent::set_up();

		update_option( GTM_SERVER_SIDE_FIELD_WEB_CONTAINER_URL, 'https://sgtm.default.example' );
		update_option( GTM_SERVER_SIDE_FIELD_WEB_IDENTIFIER, 'defaultstape' );
		update_option( GTM_SERVER_SIDE_FIELD_COOKIE_KEEPER, 'yes' );
		update_option( GTM_SERVER_SIDE_FIELD_MULTI_DOMAIN_ENABLE, 'yes' );
		update_option(
			GTM_SERVER_SIDE_FIELD_DOMAINS,
			array(
				'fr.localhost' => self::ROW,
				'de.localhost' => array( 'cookie_keeper' => '' ) + self::ROW,
				'es.localhost' => array(
					'source'            => 'polylang',
					'web_container_id'  => '',
					'web_container_url' => '',
					'web_identifier'    => '',
					'cookie_keeper'     => '',
				),
			)
		);
	}

	/**
	 * Restores the host and forgets the resolved setup.
	 */
	public function tear_down(): void {
		unset( $_SERVER['HTTP_HOST'] );
		GTM_Server_Side_Domain_Resolver::reset();

		parent::tear_down();
	}

	/**
	 * Makes the next lookups answer for a request on `$host`.
	 *
	 * @param string $host The request's Host header.
	 * @return void
	 */
	private function visit( $host ) {
		$_SERVER['HTTP_HOST'] = $host;
		GTM_Server_Side_Domain_Resolver::reset();
	}

	/**
	 * The main domain's host, as WordPress builds it today.
	 *
	 * @return string
	 */
	private function home_host() {
		return (string) wp_parse_url( home_url(), PHP_URL_HOST );
	}

	/**
	 * On a filled row the current domain is the visitor's own host.
	 */
	public function test_a_filled_row_makes_the_visitors_host_the_current_domain(): void {
		$this->visit( 'FR.localhost:8889' );

		$this->assertSame( 'fr.localhost', GTM_Server_Side_Domain_Resolver::current_domain() );
	}

	/**
	 * A visitor on the www spelling of a listed domain keeps `www.`.
	 */
	public function test_the_current_domain_keeps_the_www_the_visitor_used(): void {
		$this->visit( 'www.fr.localhost' );

		$this->assertSame( 'www.fr.localhost', GTM_Server_Side_Domain_Resolver::current_domain() );
	}

	/**
	 * Wherever the default setup applies, the current domain is home_url()'s
	 * host, as before multiple domains.
	 *
	 * @dataProvider default_setup_hosts
	 *
	 * @param string $host   The request's Host header.
	 * @param bool   $toggle Whether multiple domains is on.
	 */
	public function test_the_default_setup_keeps_home_urls_host( $host, $toggle ): void {
		update_option( GTM_SERVER_SIDE_FIELD_MULTI_DOMAIN_ENABLE, $toggle ? 'yes' : '' );
		$this->visit( $host );

		$this->assertSame( $this->home_host(), GTM_Server_Side_Domain_Resolver::current_domain() );
	}

	/**
	 * Requests that get the default setup.
	 *
	 * @return array<string, array{string, bool}>
	 */
	public function default_setup_hosts() {
		return array(
			'toggle off'     => array( 'fr.localhost', false ),
			'unlisted host'  => array( 'other.localhost', true ),
			'empty row'      => array( 'es.localhost', true ),
			'main domain'    => array( 'localhost', true ),
			'no host header' => array( '', true ),
		);
	}

	/**
	 * An admin or admin-ajax request on a listed domain (a login over
	 * admin-ajax) sets its cookies for that domain, where the next page
	 * deletes them, though it works on the default setup.
	 */
	public function test_admin_on_a_listed_domain_keeps_the_visitors_host(): void {
		set_current_screen( 'dashboard' );

		try {
			$this->visit( 'fr.localhost' );
			$this->assertSame( 'fr.localhost', GTM_Server_Side_Domain_Resolver::current_domain() );

			$this->visit( 'other.localhost' );
			$this->assertSame( $this->home_host(), GTM_Server_Side_Domain_Resolver::current_domain() );
		} finally {
			set_current_screen( 'front' );
		}
	}

	/**
	 * Cron has no visitor, so its cookies keep home_url()'s host.
	 */
	public function test_cron_keeps_home_urls_host(): void {
		add_filter( 'wp_doing_cron', '__return_true' );
		$this->visit( 'fr.localhost' );

		$this->assertSame( $this->home_host(), GTM_Server_Side_Domain_Resolver::current_domain() );
	}

	/**
	 * The register and login flag cookies are deleted on the current domain.
	 */
	public function test_the_flag_cookies_are_deleted_on_the_current_domain(): void {
		$this->visit( 'fr.localhost' );

		ob_start();
		GTM_Server_Side_Helpers::javascript_delete_cookie( GTM_Server_Side_Event_Login::CHECK_NAME );
		$script = (string) ob_get_clean();

		$this->assertStringContainsString( 'domain=.fr.localhost;', $script );
	}

	/**
	 * The default setup deletes the flag cookies on home_url()'s host, as
	 * before.
	 */
	public function test_the_default_setup_deletes_the_flag_cookies_on_home_urls_host(): void {
		$this->visit( 'other.localhost' );

		ob_start();
		GTM_Server_Side_Helpers::javascript_delete_cookie( GTM_Server_Side_Event_Login::CHECK_NAME );
		$script = (string) ob_get_clean();

		$this->assertStringContainsString( 'domain=.' . $this->home_host() . ';', $script );
	}

	/**
	 * The domain the flag cookies are deleted on, for a visitor on `$host`
	 * of a site whose home is https://shop.com.
	 *
	 * @param string $host The request's Host header.
	 * @return string The script's `domain=` value.
	 */
	private function cookie_domain_on_shop_com( $host ) {
		return $this->flag_deletion_domains_on_shop_com( $host )[0];
	}

	/**
	 * Every domain the flag cookies are deleted on, for a visitor on `$host`
	 * of a site whose home is https://shop.com.
	 *
	 * @param string $host The request's Host header.
	 * @return string[] The script's `domain=` values, in order.
	 */
	private function flag_deletion_domains_on_shop_com( $host ) {
		add_filter(
			'option_home',
			static function () {
				return 'https://shop.com';
			},
			99
		);
		$this->visit( $host );

		ob_start();
		GTM_Server_Side_Helpers::javascript_delete_cookie( GTM_Server_Side_Event_Login::CHECK_NAME );
		$script = (string) ob_get_clean();

		$this->assertGreaterThan( 0, preg_match_all( '/domain=([^;]*);/', $script, $found ), $script );
		return $found[1];
	}

	/**
	 * A consumed flag is deleted on the cookie domain and on every domain
	 * above it, where a page of the main domain or the non-www spelling may
	 * have set it: the browser sends those cookies here too.
	 *
	 * @dataProvider flag_deletion_hosts
	 *
	 * @param string   $host     The request's Host header.
	 * @param string[] $expected The domains the flag is deleted on, in order.
	 */
	public function test_a_flag_is_deleted_on_the_cookie_domain_and_every_domain_above( $host, $expected ): void {
		update_option(
			GTM_SERVER_SIDE_FIELD_DOMAINS,
			array(
				'fr.shop.com' => self::ROW,
				'shop.fr'     => self::ROW,
			)
		);

		$this->assertSame( $expected, $this->flag_deletion_domains_on_shop_com( $host ) );
	}

	/**
	 * Hosts and the domains a flag is deleted on there.
	 *
	 * @return array<string, array{string, string[]}>
	 */
	public function flag_deletion_hosts() {
		return array(
			'filled row under home'     => array( 'fr.shop.com', array( '.fr.shop.com', '.shop.com' ) ),
			'www of a row under home'   => array( 'www.fr.shop.com', array( '.www.fr.shop.com', '.fr.shop.com', '.shop.com' ) ),
			'www of a row outside home' => array( 'www.shop.fr', array( '.www.shop.fr', '.shop.fr' ) ),
			'filled row outside home'   => array( 'shop.fr', array( '.shop.fr' ) ),
			'home'                      => array( 'shop.com', array( '.shop.com' ) ),
			'unlisted under home'       => array( 'www.shop.com', array( '.shop.com' ) ),
			'outside home'              => array( 'shop.de', array( '.shop.de' ) ),
		);
	}

	/**
	 * With home_url() filtered to the language's domain, as multilingual
	 * plugins do, a flag the main domain set is still deleted.
	 */
	public function test_a_language_filtered_home_url_still_deletes_the_main_domains_flag(): void {
		update_option( GTM_SERVER_SIDE_FIELD_DOMAINS, array( 'fr.shop.com' => self::ROW ) );
		add_filter(
			'home_url',
			static function () {
				return 'https://fr.shop.com';
			}
		);

		$this->assertSame( array( '.fr.shop.com', '.shop.com' ), $this->flag_deletion_domains_on_shop_com( 'fr.shop.com' ) );
	}

	/**
	 * A single-label host has no domain above it.
	 */
	public function test_a_single_label_host_deletes_its_flag_once(): void {
		$this->visit( 'localhost' );

		ob_start();
		GTM_Server_Side_Helpers::javascript_delete_cookie( GTM_Server_Side_Event_Login::CHECK_NAME );
		$script = (string) ob_get_clean();

		$this->assertSame( 1, substr_count( $script, 'document.cookie' ), $script );
	}

	/**
	 * The default setup keeps home's host as cookie domain wherever the
	 * browser accepts it: on home itself and on any host under it.
	 *
	 * @dataProvider hosts_under_home
	 *
	 * @param string $host The request's Host header.
	 */
	public function test_the_default_setup_keeps_homes_cookie_domain_under_home( $host ): void {
		$this->assertSame( '.shop.com', $this->cookie_domain_on_shop_com( $host ) );
	}

	/**
	 * Hosts the browser accepts a `.shop.com` cookie on.
	 *
	 * @return array<string, array{string}>
	 */
	public function hosts_under_home() {
		return array(
			'home'           => array( 'shop.com' ),
			'www'            => array( 'www.shop.com' ),
			'subdomain'      => array( 'fr.shop.com:8889' ),
			'no host header' => array( '' ),
		);
	}

	/**
	 * On a host outside home's, where the browser would reject a
	 * `.shop.com` cookie, the default setup sets it for the visitor's own
	 * host, without the port.
	 */
	public function test_the_default_setup_uses_the_visitors_host_outside_home(): void {
		$this->assertSame( '.shop.de', $this->cookie_domain_on_shop_com( 'Shop.de:8889' ) );
	}

	/**
	 * A host that only ends like home's is not under it.
	 */
	public function test_a_host_ending_like_home_is_not_under_it(): void {
		$this->assertSame( '.myshop.com', $this->cookie_domain_on_shop_com( 'myshop.com' ) );
	}

	/**
	 * With multiple domains off, cookies keep home's host, as before
	 * multiple domains.
	 */
	public function test_multiple_domains_off_keeps_homes_cookie_domain(): void {
		update_option( GTM_SERVER_SIDE_FIELD_MULTI_DOMAIN_ENABLE, '' );

		$this->assertSame( '.shop.com', $this->cookie_domain_on_shop_com( 'shop.de' ) );
	}

	/**
	 * A filled row keeps its own domain on a site with home shop.com.
	 */
	public function test_a_filled_row_keeps_its_own_cookie_domain_outside_home(): void {
		update_option( GTM_SERVER_SIDE_FIELD_DOMAINS, array( 'shop.fr' => self::ROW ) );

		$this->assertSame( '.www.shop.fr', $this->cookie_domain_on_shop_com( 'www.shop.fr' ) );
	}

	/**
	 * Cron has no visitor, so its cookies keep home's host.
	 */
	public function test_cron_keeps_homes_cookie_domain(): void {
		add_filter( 'wp_doing_cron', '__return_true' );

		$this->assertSame( '.shop.com', $this->cookie_domain_on_shop_com( 'shop.de' ) );
	}

	/**
	 * Cookie Keeper follows the visitor's row, not the default setup.
	 */
	public function test_cookie_keeper_follows_the_rows_own_setting(): void {
		$this->visit( 'fr.localhost' );
		$this->assertTrue( GTM_Server_Side_Helpers::is_enable_cookie_keeper() );

		$this->visit( 'de.localhost' );
		$this->assertFalse( GTM_Server_Side_Helpers::is_enable_cookie_keeper() );
	}

	/**
	 * DEFAULT keeps its own Cookie Keeper setting.
	 */
	public function test_the_default_setup_keeps_its_cookie_keeper(): void {
		$this->visit( 'localhost' );
		$this->assertTrue( GTM_Server_Side_Helpers::is_enable_cookie_keeper() );

		update_option( GTM_SERVER_SIDE_FIELD_COOKIE_KEEPER, '' );
		$this->visit( 'localhost' );
		$this->assertFalse( GTM_Server_Side_Helpers::is_enable_cookie_keeper() );
	}

	/**
	 * Same Origin turns Cookie Keeper off on every domain.
	 */
	public function test_same_origin_turns_cookie_keeper_off_on_every_domain(): void {
		update_option( GTM_SERVER_SIDE_FIELD_SAME_ORIGIN_ENABLE, 'yes' );
		update_option( GTM_SERVER_SIDE_FIELD_SAME_ORIGIN_PATH, '/gtm' );
		update_option( GTM_SERVER_SIDE_FIELD_SAME_ORIGIN_API_KEY, 'a0:a1:a2' );

		foreach ( array( 'fr.localhost', 'localhost' ) as $host ) {
			$this->visit( $host );
			$this->assertFalse( GTM_Server_Side_Helpers::is_enable_cookie_keeper(), $host );
		}
	}

	/**
	 * A site that never saved the option, new or updated, does not wait.
	 */
	public function test_sbp_does_not_wait_for_consent_until_the_option_is_saved(): void {
		$this->visit( 'fr.localhost' );

		$this->assertFalse( GTM_Server_Side_Helpers::is_enable_wait_for_marketing_consent() );
	}

	/**
	 * The one site-wide option applies on each domain whose Cookie Keeper is on.
	 *
	 * @dataProvider domains_that_wait_for_consent
	 *
	 * @param string $host  The request's Host header.
	 * @param bool   $waits Whether `_sbp` waits for consent there.
	 */
	public function test_sbp_waits_for_consent_where_cookie_keeper_is_on( $host, $waits ): void {
		update_option( GTM_SERVER_SIDE_FIELD_WAIT_FOR_MARKETING_CONSENT, 'yes' );
		$this->visit( $host );

		$this->assertSame( $waits, GTM_Server_Side_Helpers::is_enable_wait_for_marketing_consent() );
	}

	/**
	 * Hosts, with whether Cookie Keeper is on there.
	 *
	 * @return array<string, array{string, bool}>
	 */
	public function domains_that_wait_for_consent() {
		return array(
			'main domain, on'              => array( 'localhost', true ),
			'filled row, on'               => array( 'fr.localhost', true ),
			'filled row, off'              => array( 'de.localhost', false ),
			'empty row, the default setup' => array( 'es.localhost', true ),
		);
	}

	/**
	 * Without multiple domains, the option needs Cookie Keeper on too.
	 */
	public function test_sbp_waits_for_consent_on_a_single_domain_only_with_cookie_keeper_on(): void {
		update_option( GTM_SERVER_SIDE_FIELD_MULTI_DOMAIN_ENABLE, '' );
		update_option( GTM_SERVER_SIDE_FIELD_WAIT_FOR_MARKETING_CONSENT, 'yes' );
		$this->visit( 'localhost' );
		$this->assertTrue( GTM_Server_Side_Helpers::is_enable_wait_for_marketing_consent() );

		update_option( GTM_SERVER_SIDE_FIELD_COOKIE_KEEPER, '' );
		$this->visit( 'localhost' );
		$this->assertFalse( GTM_Server_Side_Helpers::is_enable_wait_for_marketing_consent() );
	}

	/**
	 * Same Origin turns Cookie Keeper off, so nothing waits for consent.
	 */
	public function test_sbp_does_not_wait_for_consent_under_same_origin(): void {
		update_option( GTM_SERVER_SIDE_FIELD_WAIT_FOR_MARKETING_CONSENT, 'yes' );
		update_option( GTM_SERVER_SIDE_FIELD_SAME_ORIGIN_ENABLE, 'yes' );
		update_option( GTM_SERVER_SIDE_FIELD_SAME_ORIGIN_PATH, '/gtm' );
		update_option( GTM_SERVER_SIDE_FIELD_SAME_ORIGIN_API_KEY, 'a0:a1:a2' );
		$this->visit( 'fr.localhost' );

		$this->assertFalse( GTM_Server_Side_Helpers::is_enable_wait_for_marketing_consent() );
	}

	/**
	 * The option is not part of a row, so an empty row still gets the default setup.
	 */
	public function test_a_listed_domain_without_a_setup_is_still_not_set_up_with_the_option_on(): void {
		update_option( GTM_SERVER_SIDE_FIELD_WEB_CONTAINER_ID, 'GTM-DEFAULT' );
		update_option( GTM_SERVER_SIDE_FIELD_WAIT_FOR_MARKETING_CONSENT, 'yes' );
		$this->visit( 'es.localhost' );

		$this->assertSame( 'GTM-DEFAULT', GTM_Server_Side_Helpers::get_raw_gtm_container_id() );
	}
}
