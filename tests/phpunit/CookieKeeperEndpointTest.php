<?php
/**
 * The Cookie Keeper endpoint.
 *
 * @package GTM_Server_Side
 */

require_once __DIR__ . '/fixtures/site-requests.php';

class CookieKeeperEndpointTest extends WP_UnitTestCase {
	use Site_Requests;

	const NEW_SBP_COOKIE = '/^_sbp=[0-9a-f]{32}; expires=\w{3}, \d{2} \w{3} \d{4} \d{2}:\d{2}:\d{2} GMT; Max-Age=63072000; path=\/; domain=\.%s; secure; SameSite=lax$/';

	const TICKED = array(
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

	const UNTICKED = array( 'gtm_server_side_wait_for_marketing_consent' => '' ) + self::TICKED;

	const COOKIE_KEEPER_OFF = array( 'gtm_server_side_cookie_keeper' => '' ) + self::TICKED;

	const UNTICKED_AND_COOKIE_KEEPER_OFF = array( 'gtm_server_side_cookie_keeper' => '' ) + self::UNTICKED;

	const ADMINS_EXCLUDED = array(
		'gtm_server_side_gtm_exclude_roles'      => 'yes',
		'gtm_server_side_gtm_exclude_list_roles' => array( 'administrator' ),
	);

	private function cookies_set_by_post( $options, $cookies = '', $host = 'localhost' ) {
		$response = $this->request( 'POST', GTM_Server_Side_Cookie_Keeper_Endpoint::url(), $options, $cookies, $host );
		$this->assertSame( array( 204, '' ), array( $response['status'], $response['body'] ) );

		return $response['cookies'];
	}

	private function cookies_set_by_page_view( $options, $cookies = '' ) {
		$response = $this->request( 'GET', '/', $options, $cookies, (string) preg_replace( '#^https?://#', '', get_option( 'home' ) ) );
		$this->assertSame( 200, $response['status'] );

		return $response['cookies'];
	}

	public function test_a_post_sets_the_cookie_a_page_view_sets_with_the_option_unticked(): void {
		foreach ( array( $this->cookies_set_by_post( self::TICKED ), $this->cookies_set_by_page_view( self::UNTICKED ) ) as $cookies ) {
			$this->assertCount( 1, $cookies );
			$this->assertMatchesRegularExpression( sprintf( self::NEW_SBP_COOKIE, 'localhost' ), $cookies[0] );
		}
	}

	public function test_a_page_view_sets_no_cookie_with_the_option_ticked(): void {
		$this->assertSame( array(), $this->cookies_set_by_page_view( self::TICKED ) );
		$this->assertSame( array(), $this->cookies_set_by_page_view( self::TICKED, '_sbp=existing123' ) );
	}

	public function test_a_page_view_removes_the_cookie_while_cookie_keeper_is_off(): void {
		$deleted = array( '_sbp=deleted; expires=Thu, 01 Jan 1970 00:00:01 GMT; Max-Age=0; path=/; domain=.localhost; secure; SameSite=lax' );

		$this->assertSame( $deleted, $this->cookies_set_by_page_view( self::COOKIE_KEEPER_OFF, '_sbp=existing123' ) );
		$this->assertSame( $deleted, $this->cookies_set_by_page_view( self::UNTICKED_AND_COOKIE_KEEPER_OFF, '_sbp=existing123' ) );
	}

	public function test_a_post_leaves_an_existing_cookie_alone(): void {
		$this->assertSame( array(), $this->cookies_set_by_post( self::TICKED, '_sbp=existing123' ) );
	}

	/** @dataProvider other_methods */
	public function test_any_other_method_is_refused( $method ): void {
		$response = $this->request( $method, GTM_Server_Side_Cookie_Keeper_Endpoint::url(), self::TICKED );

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

	public function other_methods() {
		return array(
			'GET'     => array( 'GET' ),
			'HEAD'    => array( 'HEAD' ),
			'PUT'     => array( 'PUT' ),
			'OPTIONS' => array( 'OPTIONS' ),
		);
	}

	/** @dataProvider setups_where_the_option_has_no_effect */
	public function test_a_post_sets_nothing_where_the_option_has_no_effect( $options ): void {
		$this->assertSame( array(), $this->cookies_set_by_post( $options ) );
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

	public function test_a_post_sets_the_cookie_with_placement_gtm_consent(): void {
		$this->assertCount( 1, $this->cookies_set_by_post( array( 'gtm_server_side_placement' => 'gtm_consent' ) + self::TICKED ) );
	}

	public function test_a_post_sets_nothing_for_a_role_excluded_from_gtm(): void {
		$admin            = $this->admin_login_cookies();
		$editors_excluded = array( 'gtm_server_side_gtm_exclude_list_roles' => array( 'editor' ) ) + self::ADMINS_EXCLUDED;

		$this->assertSame( array(), $this->cookies_set_by_post( self::ADMINS_EXCLUDED + self::TICKED, $admin ), 'an excluded role' );
		$this->assertCount( 1, $this->cookies_set_by_post( $editors_excluded + self::TICKED, $admin ), 'another role' );
		$this->assertCount( 1, $this->cookies_set_by_post( self::ADMINS_EXCLUDED + self::TICKED ), 'a logged-out visitor' );
	}

	// bbPress stores a member's forum role on set_current_user, here before the theme registers its roles.
	public function test_a_post_sets_the_current_user_only_while_roles_are_excluded(): void {
		$url = GTM_Server_Side_Cookie_Keeper_Endpoint::url();

		$this->assertFalse( $this->request( 'POST', $url, self::TICKED )['sets_user'] );
		$this->assertTrue( $this->request( 'POST', $url, self::ADMINS_EXCLUDED + self::TICKED )['sets_user'] );
	}

	/** @dataProvider listed_hosts */
	public function test_a_post_follows_the_setup_of_the_visitors_domain( $host, $domain ): void {
		$row     = array(
			'source'            => 'polylang',
			'web_container_id'  => 'GTM-FR',
			'web_container_url' => 'https://sgtm.fr.example',
			'web_identifier'    => 'frstape',
			'cookie_keeper'     => 'yes',
		);
		$cookies = $this->cookies_set_by_post(
			array(
				'gtm_server_side_cookie_keeper'       => '',
				'gtm_server_side_multi_domain_enable' => 'yes',
				'gtm_server_side_domains'             => array(
					'fr.localhost' => $row,
					'de.localhost' => array( 'cookie_keeper' => '' ) + $row,
				),
			) + self::TICKED,
			'',
			$host
		);

		if ( null === $domain ) {
			$this->assertSame( array(), $cookies );
			return;
		}
		$this->assertCount( 1, $cookies );
		$this->assertMatchesRegularExpression( sprintf( self::NEW_SBP_COOKIE, preg_quote( $domain, '/' ) ), $cookies[0] );
	}

	public function listed_hosts() {
		return array(
			'row with Cookie Keeper'    => array( 'fr.localhost:8887', 'fr.localhost' ),
			'its www spelling'          => array( 'www.fr.localhost:8887', 'www.fr.localhost' ),
			'row without Cookie Keeper' => array( 'de.localhost:8887', null ),
			'default setup'             => array( 'localhost:8887', null ),
		);
	}

	/** @dataProvider site_addresses */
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

	public function site_addresses() {
		return array(
			'at the root'    => array( 'https://shop.example', '/?gtm_server_side_cookie_keeper=1' ),
			'with a port'    => array( 'http://localhost:8887', '/?gtm_server_side_cookie_keeper=1' ),
			'in a directory' => array( 'https://shop.example/store/fr', '/store/fr/?gtm_server_side_cookie_keeper=1' ),
		);
	}
}
