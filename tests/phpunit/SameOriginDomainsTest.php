<?php
/**
 * Same Origin on every listed domain: the current domain, the Same Origin
 * URL the snippet loads from, and the `x-stape-host` the proxy forwards.
 *
 * @package GTM_Server_Side
 */

/**
 * Request host plus stored options in, current domain, Same Origin URL,
 * snippet and proxy headers out.
 */
class SameOriginDomainsTest extends WP_UnitTestCase {

	/**
	 * A filled row for fr.localhost: in Same Origin mode only its Web GTM ID
	 * matters.
	 */
	const FR_ROW = array(
		'source'            => 'polylang',
		'web_container_id'  => 'GTM-FR',
		'web_container_url' => '',
		'web_identifier'    => '',
		'cookie_keeper'     => '',
	);

	/**
	 * The fr row's loader, as fetched through the Container API key for the
	 * Proxy path.
	 */
	const FR_LOADER = array(
		'js'     => '<script>fr loader</script>',
		'error'  => '',
		'inputs' => array(
			'web_container_id'      => 'GTM-FR',
			'web_container_url'     => '',
			'web_identifier'        => '',
			'cookie_keeper'         => '',
			'same_origin_path'      => '/gtm',
			'same_origin_port'      => '8889',
			'same_origin_container' => 'sgtmid',
		),
	);

	/**
	 * A listed domain whose row has every field empty.
	 */
	const EMPTY_ROW = array(
		'source'            => 'polylang',
		'web_container_id'  => '',
		'web_container_url' => '',
		'web_identifier'    => '',
		'cookie_keeper'     => '',
	);

	/**
	 * Same Origin on, with a DEFAULT loader, and multiple domains on with
	 * a filled fr row (with its own loader) and an empty de row.
	 */
	public function set_up(): void {
		parent::set_up();

		// wp-env pins home to WP_HOME through this filter.
		remove_filter( 'option_home', '_config_wp_home' );
		update_option( 'home', 'http://localhost:8889' );
		update_option( GTM_SERVER_SIDE_FIELD_WEB_CONTAINER_ID, 'GTM-DEFAULT' );
		update_option( GTM_SERVER_SIDE_FIELD_SAME_ORIGIN_ENABLE, 'yes' );
		update_option( GTM_SERVER_SIDE_FIELD_SAME_ORIGIN_PATH, '/gtm' );
		update_option( GTM_SERVER_SIDE_FIELD_SAME_ORIGIN_API_KEY, 'eu:sgtmid:secret' );
		update_option( GTM_SERVER_SIDE_GTM_CUSTOM_LOADER_FROM_API, '<script>default loader</script>' );
		update_option( GTM_SERVER_SIDE_FIELD_MULTI_DOMAIN_ENABLE, 'yes' );
		update_option(
			GTM_SERVER_SIDE_FIELD_DOMAINS,
			array(
				'fr.localhost' => self::FR_ROW,
				'de.localhost' => self::EMPTY_ROW,
			)
		);
		update_option(
			GTM_SERVER_SIDE_FIELD_DOMAIN_LOADERS,
			array(
				'fr.localhost' => self::FR_LOADER,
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
	 * Starts a visitor request on `$host`.
	 *
	 * @param string $host The request's Host header.
	 * @return void
	 */
	private function visit( $host ) {
		$_SERVER['HTTP_HOST'] = $host;
		GTM_Server_Side_Domain_Resolver::reset();
	}

	/**
	 * The current domain of a request on `$host`.
	 *
	 * @param string $host The request's Host header.
	 * @return string
	 */
	private function current_domain_on( $host ) {
		$this->visit( $host );
		return GTM_Server_Side_Domain_Resolver::current_domain();
	}

	/**
	 * On a filled row the current domain is the visitor's own host, with
	 * `www.` kept, without the port.
	 */
	public function test_a_filled_row_makes_the_visitors_host_the_current_domain(): void {
		$this->assertSame( 'fr.localhost', $this->current_domain_on( 'fr.localhost:8889' ) );
		$this->assertSame( 'www.fr.localhost', $this->current_domain_on( 'WWW.fr.localhost' ) );
	}

	/**
	 * Everywhere else the current domain is the main domain, as today.
	 */
	public function test_otherwise_the_current_domain_is_the_main_domain(): void {
		$this->assertSame( 'localhost', $this->current_domain_on( 'de.localhost' ), 'empty row' );
		$this->assertSame( 'localhost', $this->current_domain_on( 'other.localhost' ), 'unlisted host' );

		update_option( GTM_SERVER_SIDE_FIELD_MULTI_DOMAIN_ENABLE, '' );
		$this->assertSame( 'localhost', $this->current_domain_on( 'fr.localhost' ), 'toggle off' );
	}

	/**
	 * Admin on a listed domain keeps the Same Origin URL on the main domain:
	 * the connection test on the Same Origin card and DEFAULT's loader request
	 * are built from it.
	 */
	public function test_admin_on_a_listed_domain_keeps_the_same_origin_url_on_the_main_domain(): void {
		set_current_screen( 'dashboard' );

		try {
			$this->visit( 'fr.localhost:8889' );
			$this->assertSame( 'http://localhost:8889/gtm', GTM_Server_Side_Helpers::get_same_origin_url() );
		} finally {
			set_current_screen( 'front' );
		}
	}

	/**
	 * A page loads GTM from the Proxy path on the current domain, with the
	 * site's scheme and port.
	 */
	public function test_a_page_loads_gtm_from_the_proxy_path_on_the_current_domain(): void {
		update_option(
			GTM_SERVER_SIDE_FIELD_DOMAIN_LOADERS,
			array(
				'fr.localhost'     => self::FR_LOADER,
				'www.fr.localhost' => self::FR_LOADER,
			)
		);

		$this->visit( 'fr.localhost:8889' );
		$this->assertSame( 'http://fr.localhost:8889/gtm', GTM_Server_Side_Helpers::get_gtm_container_url() );

		$this->visit( 'www.fr.localhost:8889' );
		$this->assertSame( 'http://www.fr.localhost:8889/gtm', GTM_Server_Side_Helpers::get_gtm_container_url() );

		$this->visit( 'de.localhost:8889' );
		$this->assertSame( 'http://localhost:8889/gtm', GTM_Server_Side_Helpers::get_gtm_container_url() );
	}

	/**
	 * The Proxy path stays one site-wide setting, also under a site in a
	 * sub-directory.
	 */
	public function test_a_sub_directory_site_keeps_its_path_on_every_domain(): void {
		update_option( 'home', 'https://shop.example/store' );
		update_option(
			GTM_SERVER_SIDE_FIELD_DOMAINS,
			array( 'shop.fr' => self::FR_ROW )
		);
		update_option(
			GTM_SERVER_SIDE_FIELD_DOMAIN_LOADERS,
			array(
				'shop.fr' => array(
					'inputs' => array(
						'same_origin_path' => '/store/gtm',
						'same_origin_port' => '',
					) + self::FR_LOADER['inputs'],
				) + self::FR_LOADER,
			)
		);

		$this->visit( 'shop.fr' );

		$this->assertSame( 'https://shop.fr/store/gtm', GTM_Server_Side_Helpers::get_gtm_container_url() );
		$this->assertSame( '/store/gtm', GTM_Server_Side_Helpers::get_same_origin_base_path() );
	}

	/**
	 * A filled row prints its own loader; an empty row prints DEFAULT's.
	 */
	public function test_each_filled_row_prints_its_own_loader_and_an_empty_row_defaults(): void {
		$this->visit( 'fr.localhost' );
		$this->assertStringContainsString( 'fr loader', $this->head() );

		$this->visit( 'de.localhost' );
		$this->assertStringContainsString( 'default loader', $this->head() );
	}

	/**
	 * With multiple domains off, every host gets today's Same Origin URL and
	 * DEFAULT's loader.
	 */
	/**
	 * A visitor on the www. spelling of a listed domain gets the loader
	 * fetched for that spelling, which loads through its own www. address.
	 */
	public function test_a_www_visitor_gets_the_loader_of_its_own_spelling(): void {
		update_option(
			GTM_SERVER_SIDE_FIELD_DOMAIN_LOADERS,
			array(
				'fr.localhost'     => self::FR_LOADER,
				'www.fr.localhost' => array( 'js' => '<script>www fr loader</script>' ) + self::FR_LOADER,
			)
		);

		$this->visit( 'www.fr.localhost:8889' );
		$this->assertSame( '<script>www fr loader</script>', GTM_Server_Side_Domain_Resolver::setup()['custom_loader'] );

		$this->visit( 'fr.localhost:8889' );
		$this->assertSame( '<script>fr loader</script>', GTM_Server_Side_Domain_Resolver::setup()['custom_loader'] );
	}

	/**
	 * Until the www. spelling has a loader of its own, its visitor gets the
	 * row's Web GTM ID from Google, never a loader built for the other
	 * spelling's origin.
	 */
	public function test_a_www_visitor_without_a_loader_of_its_own_spelling_loads_from_google(): void {
		$this->visit( 'www.fr.localhost:8889' );

		$this->assertSame( '', GTM_Server_Side_Domain_Resolver::setup()['custom_loader'] );
		$this->assertStringContainsString( 'googletagmanager.com', $this->head() );
		$this->assertStringContainsString( 'GTM-FR', $this->head() );
	}

	/**
	 * A domain its source lists on its own port gets a loader for that
	 * port, and a loader fetched for the Site Address's port is stale there.
	 */
	public function test_a_domain_its_source_lists_on_another_port_gets_a_loader_for_that_port(): void {
		add_filter(
			'wpml_setting',
			static function ( $value, $key ) {
				$settings = array(
					'language_negotiation_type' => 2,
					'language_domains'          => array( 'fr' => 'fr.localhost:8443' ),
				);
				return $settings[ $key ] ?? $value;
			},
			10,
			2
		);
		$GLOBALS['sitepress'] = new class() {
			/**
			 * @return array<string, array<string, string>>
			 */
			public function get_active_languages() {
				return array( 'fr' => array( 'code' => 'fr' ) );
			}
		};

		$context = GTM_Server_Side_Customer_Loader_Handler::instance()->get_row_request_context( self::FR_ROW, 'www.fr.localhost' );
		$this->visit( 'fr.localhost' );
		$loader = GTM_Server_Side_Domain_Resolver::setup()['custom_loader'];
		unset( $GLOBALS['sitepress'] );

		$this->assertSame( 'www.fr.localhost:8443', $context['data']['domain'] );
		$this->assertSame( '', $loader, 'a loader fetched for port 8889 is stale' );
	}

	public function test_the_toggle_off_keeps_todays_same_origin(): void {
		update_option( GTM_SERVER_SIDE_FIELD_MULTI_DOMAIN_ENABLE, '' );

		$this->visit( 'fr.localhost:8889' );

		$this->assertSame( 'http://localhost:8889/gtm', GTM_Server_Side_Helpers::get_gtm_container_url() );
		$this->assertStringContainsString( 'default loader', $this->head() );
		$this->assertSame( 'localhost', $this->forwarded_headers()['x-stape-host'] );
	}

	/**
	 * The proxy forwards the current domain as `x-stape-host`.
	 */
	public function test_the_proxy_forwards_the_current_domain_as_x_stape_host(): void {
		$this->visit( 'www.fr.localhost:8889' );
		$this->assertSame( 'www.fr.localhost', $this->forwarded_headers()['x-stape-host'] );

		$this->visit( 'other.localhost' );
		$this->assertSame( 'localhost', $this->forwarded_headers()['x-stape-host'] );
	}

	/**
	 * What wp_head prints.
	 *
	 * @return string
	 */
	private function head() {
		ob_start();
		GTM_Server_Side_Tracking_Code::instance()->wp_head();
		return (string) ob_get_clean();
	}

	/**
	 * The headers the proxy forwards upstream for this request.
	 *
	 * @return array<string, string>
	 */
	private function forwarded_headers() {
		$method = new ReflectionMethod( GTM_Server_Side_Same_Origin_Proxy::class, 'get_forward_headers' );
		$method->setAccessible( true );
		return $method->invoke( GTM_Server_Side_Same_Origin_Proxy::instance() );
	}

	/**
	 * A multilingual plugin may filter home_url() to a language, so wp-admin opened
	 * on a listed domain must still name and test the main one as DEFAULT.
	 */
	public function test_the_default_row_tests_the_main_domain_when_a_plugin_rewrites_home_url(): void {
		add_filter(
			'home_url',
			static function ( $url ) {
				return str_replace( '//localhost', '//fr.localhost', $url );
			}
		);

		ob_start();
		GTM_Server_Side_Admin_Settings_General::render_multi_domain_card();
		$card = ob_get_clean();

		$this->assertStringContainsString( 'data-url="http://localhost:8889/gtm"', $card );
		$this->assertStringContainsString( 'data-url="http://fr.localhost:8889/gtm"', $card );
		$this->assertStringContainsString( '<span class="gtm-md-domain">localhost</span>', $card );
	}

	/**
	 * A filter that moves home_url() to another scheme and port must not move
	 * the URLs the domains table tests either.
	 */
	public function test_the_domains_table_tests_with_the_stored_scheme_and_port_when_a_plugin_rewrites_home_url(): void {
		add_filter(
			'home_url',
			static function ( $url ) {
				return str_replace( 'http://localhost:8889', 'https://fr.localhost:8890', $url );
			}
		);

		ob_start();
		GTM_Server_Side_Admin_Settings_General::render_multi_domain_card();
		$card = ob_get_clean();

		$this->assertStringContainsString( 'data-url="http://localhost:8889/gtm"', $card );
		$this->assertStringContainsString( 'data-url="http://de.localhost:8889/gtm"', $card );
		$this->assertStringNotContainsString( ':8890', $card );
	}
}
