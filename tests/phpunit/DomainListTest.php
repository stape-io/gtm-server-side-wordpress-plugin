<?php
/**
 * The domain list: which domains the General tab's table lists, which have
 * left their source, and what deleting one removes.
 *
 * WPML is paid and absent from the test site, so it is stood in for by its
 * documented `wpml_setting` filter, in the shape WPML 4.6 stores (DEV-14558),
 * and by a `$sitepress` global that answers get_active_languages().
 *
 * @package GTM_Server_Side
 */

/**
 * The domain list follows the source plugins.
 */
class DomainListTest extends WP_UnitTestCase {

	/**
	 * WPML's settings, as `wpml_setting` returns them, while WPML is "active".
	 *
	 * @var array<string, mixed>|null
	 */
	private $wpml_settings;

	public function set_up(): void {
		parent::set_up();
		add_filter( 'wpml_setting', array( $this, 'wpml_setting' ), 10, 2 );
	}

	public function tear_down(): void {
		unset( $GLOBALS['sitepress'] );
		parent::tear_down();
	}

	/**
	 * Stands in for WPML's `wpml_setting` filter.
	 *
	 * @param mixed  $default_value What the caller gets without WPML.
	 * @param string $key           The setting.
	 * @return mixed
	 */
	public function wpml_setting( $default_value, $key ) {
		if ( null === $this->wpml_settings || ! array_key_exists( $key, $this->wpml_settings ) ) {
			return $default_value;
		}
		return $this->wpml_settings[ $key ];
	}

	/**
	 * Turns WPML on with a domain per language.
	 *
	 * @param array<string, string> $domains Language code => domain.
	 * @param string[]              $active  Active language codes; all of $domains' and `en` when omitted.
	 */
	private function wpml_with_domains( array $domains, ?array $active = null ): void {
		$this->wpml_settings         = array(
			'language_negotiation_type' => 2,
			'language_domains'          => $domains,
		);
		$active                      = $active ?? array_merge( array( 'en' ), array_keys( $domains ) );
		// WPML's SitePress object, which keys its active languages by code,
		// hidden ones included.
		$GLOBALS['sitepress'] = new class( $active ) {
			/**
			 * Active language codes.
			 *
			 * @var string[]
			 */
			private $codes;

			/**
			 * @param string[] $codes Active language codes.
			 */
			public function __construct( array $codes ) {
				$this->codes = $codes;
			}

			/**
			 * @return array<string, array<string, string>>
			 */
			public function get_active_languages() {
				$languages = array();
				foreach ( $this->codes as $code ) {
					$languages[ $code ] = array( 'code' => $code );
				}
				return $languages;
			}
		};
	}

	public function test_wpml_language_domains_are_listed_as_empty_rows_from_wpml(): void {
		$this->wpml_with_domains(
			array(
				'fr' => 'example.fr',
				'de' => 'example.de',
			)
		);

		$rows = GTM_Server_Side_Domain_Rows::listed();

		$this->assertSame( array( 'example.de', 'example.fr' ), array_keys( $rows ) );
		$this->assertSame( 'wpml', $rows['example.fr']['source'] );
		$this->assertFalse( GTM_Server_Side_Domain_Rows::is_filled( $rows['example.fr'] ) );
	}

	public function test_wpml_lists_no_domain_outside_its_domain_per_language_mode(): void {
		$this->wpml_with_domains( array( 'fr' => 'example.fr' ) );
		$this->wpml_settings['language_negotiation_type'] = 1;

		$this->assertSame( array(), GTM_Server_Side_Domain_Rows::listed() );
	}

	public function test_wpml_lists_no_domain_of_a_language_it_no_longer_has_active(): void {
		$this->wpml_with_domains(
			array(
				'fr' => 'example.fr',
				'de' => 'example.de',
			),
			array( 'en', 'fr' )
		);

		$this->assertSame( array( 'example.fr' ), array_keys( GTM_Server_Side_Domain_Rows::listed() ) );
	}

	public function test_wpml_lists_the_domain_of_a_language_it_hides_from_the_language_switcher(): void {
		$this->wpml_with_domains(
			array(
				'fr' => 'example.fr',
				'de' => 'example.de',
			)
		);
		// WPML's language switcher, behind this filter, leaves hidden languages out.
		add_filter(
			'wpml_active_languages',
			static function () {
				return array(
					'en' => array( 'code' => 'en' ),
					'fr' => array( 'code' => 'fr' ),
				);
			}
		);

		$this->assertSame( array( 'example.de', 'example.fr' ), array_keys( GTM_Server_Side_Domain_Rows::listed() ) );
	}

	public function test_a_wpml_domain_stored_as_a_url_is_listed_by_its_host_and_the_main_domain_is_not(): void {
		$this->wpml_with_domains(
			array(
				'fr' => 'https://Example.FR:8443/',
				'en' => 'www.' . wp_parse_url( get_option( 'home' ), PHP_URL_HOST ),
			)
		);

		$this->assertSame( array( 'example.fr' ), array_keys( GTM_Server_Side_Domain_Rows::listed() ) );
	}

	/**
	 * A stored row, as a save of the General tab leaves it.
	 *
	 * @param string $source       The row's source.
	 * @param string $web_gtm_id   The row's Web GTM ID.
	 * @return array<string, string>
	 */
	private function stored_row( string $source, string $web_gtm_id = '' ): array {
		return array(
			'source'            => $source,
			'web_container_id'  => $web_gtm_id,
			'web_container_url' => '',
			'web_identifier'    => '',
			'cookie_keeper'     => '',
		);
	}

	public function test_a_stored_domain_its_source_no_longer_lists_has_left_it_and_keeps_its_settings(): void {
		update_option(
			GTM_SERVER_SIDE_FIELD_DOMAINS,
			array(
				'example.de' => $this->stored_row( 'wpml' ),
				'example.fr' => $this->stored_row( 'wpml', 'GTM-FR' ),
			)
		);
		$this->wpml_with_domains( array( 'de' => 'example.de' ) );

		$this->assertTrue( GTM_Server_Side_Domain_Rows::has_left_source( 'example.fr' ) );
		$this->assertFalse( GTM_Server_Side_Domain_Rows::has_left_source( 'example.de' ) );
		$this->assertSame( 'GTM-FR', GTM_Server_Side_Domain_Rows::listed()['example.fr']['web_container_id'] );
	}

	public function test_every_domain_of_a_deactivated_source_has_left_it(): void {
		update_option(
			GTM_SERVER_SIDE_FIELD_DOMAINS,
			array(
				'example.de' => $this->stored_row( 'wpml' ),
				'example.fr' => $this->stored_row( 'wpml' ),
			)
		);

		$this->assertTrue( GTM_Server_Side_Domain_Rows::has_left_source( 'example.de' ) );
		$this->assertTrue( GTM_Server_Side_Domain_Rows::has_left_source( 'example.fr' ) );
	}

	public function test_a_stored_domain_another_source_now_lists_has_not_left(): void {
		update_option( GTM_SERVER_SIDE_FIELD_DOMAINS, array( 'example.fr' => $this->stored_row( 'polylang', 'GTM-FR' ) ) );
		$this->wpml_with_domains( array( 'fr' => 'example.fr' ) );

		$this->assertFalse( GTM_Server_Side_Domain_Rows::has_left_source( 'example.fr' ) );
	}

	public function test_a_listed_domain_that_became_the_main_domain_has_not_left_its_source(): void {
		update_option( GTM_SERVER_SIDE_FIELD_DOMAINS, array( 'example.fr' => $this->stored_row( 'wpml', 'GTM-FR' ) ) );
		$this->wpml_with_domains( array( 'fr' => 'example.fr' ) );
		// wp-env pins the Site Address in WP_HOME, which WordPress applies on this filter at priority 10.
		add_filter(
			'option_home',
			static function () {
				return 'https://example.fr';
			},
			20
		);

		$this->assertFalse( GTM_Server_Side_Domain_Rows::has_left_source( 'example.fr' ) );
	}

	public function test_a_domain_not_stored_yet_has_not_left_its_source(): void {
		$this->wpml_with_domains( array( 'fr' => 'example.fr' ) );

		$this->assertFalse( GTM_Server_Side_Domain_Rows::has_left_source( 'example.fr' ) );
		$this->assertFalse( GTM_Server_Side_Domain_Rows::has_left_source( 'example.it' ) );
	}

	/**
	 * Stores fr (left WPML, with its own setup) and de (still in WPML), each
	 * with a loader and disguised values, and turns the toggle on: the state
	 * a General tab save starts from.
	 */
	private function fr_left_wpml_and_de_still_in_it(): void {
		update_option( GTM_SERVER_SIDE_FIELD_MULTI_DOMAIN_ENABLE, 'yes' );
		update_option(
			GTM_SERVER_SIDE_FIELD_DOMAINS,
			array(
				'example.de' => $this->stored_row( 'wpml', 'GTM-DE' ),
				'example.fr' => $this->stored_row( 'wpml', 'GTM-FR' ),
			)
		);
		update_option(
			GTM_SERVER_SIDE_FIELD_DOMAIN_LOADERS,
			array(
				'example.de' => array(
					'js'    => 'de loader',
					'error' => '',
				),
				'example.fr' => array(
					'js'    => 'fr loader',
					'error' => '',
				),
			)
		);
		// <h> is the first 12 hex characters of md5( host ) (Epic decision 11).
		foreach ( array( 'c47c4a0cbbab', '5df51721c6ba' ) as $h ) {
			set_transient( 'gtm_server_side_web_container_id__' . $h . '__generated', 'disguised id' );
			set_transient( 'gtm_server_side_web_identifier__' . $h . '__generated', 'disguised identifier' );
		}
		$this->wpml_with_domains( array( 'de' => 'example.de' ) );
		GTM_Server_Side_Domain_Rows::register_settings();
	}

	/**
	 * Saves the domain rows as the General tab posts them.
	 *
	 * @param array<string, array<string, string>> $posted Host => posted fields.
	 */
	private function save_rows( array $posted ): void {
		update_option( GTM_SERVER_SIDE_FIELD_DOMAINS, $posted );
	}

	public function test_deleting_a_domain_that_left_its_source_removes_its_row_loader_and_disguised_values(): void {
		$this->fr_left_wpml_and_de_still_in_it();

		$this->save_rows(
			array(
				'example.fr' => array(
					'web_container_id' => 'GTM-FR',
					'delete'           => 'yes',
				),
			)
		);

		$this->assertSame( array( 'example.de' ), array_keys( GTM_Server_Side_Domain_Rows::listed() ) );
		$this->assertSame( array( 'example.de' ), array_keys( get_option( GTM_SERVER_SIDE_FIELD_DOMAIN_LOADERS ) ) );
		$this->assertFalse( get_transient( 'gtm_server_side_web_container_id__c47c4a0cbbab__generated' ) );
		$this->assertFalse( get_transient( 'gtm_server_side_web_identifier__c47c4a0cbbab__generated' ) );
		$this->assertSame( 'disguised id', get_transient( 'gtm_server_side_web_container_id__5df51721c6ba__generated' ) );
		$this->assertSame( 'disguised identifier', get_transient( 'gtm_server_side_web_identifier__5df51721c6ba__generated' ) );
	}

	public function test_a_domain_its_source_still_serves_cannot_be_deleted(): void {
		$this->fr_left_wpml_and_de_still_in_it();

		$this->save_rows( array( 'example.de' => array( 'delete' => 'yes' ) ) );

		// The Delete link posts no fields, so the row keeps what it had.
		$rows = GTM_Server_Side_Domain_Rows::listed();
		$this->assertSame( array( 'example.de', 'example.fr' ), array_keys( $rows ) );
		$this->assertSame( 'GTM-DE', $rows['example.de']['web_container_id'] );
		$this->assertSame( 'de loader', get_option( GTM_SERVER_SIDE_FIELD_DOMAIN_LOADERS )['example.de']['js'] );
		$this->assertSame( 'disguised id', get_transient( 'gtm_server_side_web_container_id__5df51721c6ba__generated' ) );
	}

	public function test_a_save_without_delete_keeps_a_domain_that_left_its_source(): void {
		$this->fr_left_wpml_and_de_still_in_it();

		$this->save_rows( array( 'example.fr' => array( 'web_container_id' => 'GTM-FR2' ) ) );

		$this->assertSame( 'GTM-FR2', GTM_Server_Side_Domain_Rows::listed()['example.fr']['web_container_id'] );
		$this->assertSame( 'fr loader', get_option( GTM_SERVER_SIDE_FIELD_DOMAIN_LOADERS )['example.fr']['js'] );
	}

	public function test_a_front_end_page_reads_no_source_plugin(): void {
		update_option( GTM_SERVER_SIDE_FIELD_PLACEMENT, GTM_SERVER_SIDE_FIELD_PLACEMENT_VALUE_CODE );
		update_option( GTM_SERVER_SIDE_FIELD_WEB_CONTAINER_ID, 'GTM-FRONT' );
		// The plugin loaded before this test placed the snippet by code, so
		// the snippet's hooks are added now, as a page load would add them.
		GTM_Server_Side_Tracking_Code::instance()->init();
		update_option( GTM_SERVER_SIDE_FIELD_MULTI_DOMAIN_ENABLE, 'yes' );
		update_option( GTM_SERVER_SIDE_FIELD_DOMAINS, array( 'example.fr' => $this->stored_row( 'wpml', 'GTM-FR' ) ) );
		$this->wpml_with_domains( array( 'fr' => 'example.fr' ) );
		$reads = array();
		$count = static function ( $value, $what ) use ( &$reads ) {
			$reads[] = $what;
			return $value;
		};
		add_filter( 'wpml_setting', $count, 1, 2 );
		add_filter( 'wpml_active_languages', static function ( $value ) use ( $count ) { return $count( $value, 'wpml_active_languages' ); }, 1 );
		add_filter( 'option_polylang', static function ( $value ) use ( $count ) { return $count( $value, 'polylang' ); } );
		add_filter( 'option_trp_settings', static function ( $value ) use ( $count ) { return $count( $value, 'trp_settings' ); } );

		$this->go_to( home_url( '/' ) );
		ob_start();
		do_action( 'wp_head' );
		do_action( 'wp_body_open' );
		do_action( 'wp_footer' );
		$page = ob_get_clean();

		$this->assertStringContainsString( 'GTM-FRONT', $page, 'The page printed no GTM snippet, so it proves nothing.' );
		$this->assertSame( array(), $reads );
	}

	public function test_a_url_on_a_listed_domain_takes_the_scheme_and_port_its_source_gives(): void {
		$this->wpml_with_domains(
			array(
				'fr' => 'http://example.fr:8889',
				'de' => ' https://Example.de/',
			)
		);

		$this->assertSame( 'http://example.fr:8889/shop/gtm', GTM_Server_Side_Domain_Rows::url_on( 'example.fr', 'https://example.com/shop/gtm' ) );
		$this->assertSame( 'https://example.de/shop/gtm', GTM_Server_Side_Domain_Rows::url_on( 'example.de', 'http://example.com:8080/shop/gtm' ) );
	}

	public function test_a_url_on_a_listed_domain_takes_the_port_of_a_domain_its_source_gives_without_a_scheme(): void {
		$this->wpml_with_domains( array( 'fr' => 'example.fr:8890' ) );

		$this->assertSame( 'https://example.fr:8890/gtm', GTM_Server_Side_Domain_Rows::url_on( 'example.fr', 'https://example.com/gtm' ) );
	}

	public function test_a_url_on_a_listed_domain_keeps_the_sites_scheme_and_port_when_its_source_gives_none(): void {
		$this->wpml_with_domains( array( 'fr' => 'example.fr' ) );

		$this->assertSame( 'http://example.fr:8889/gtm', GTM_Server_Side_Domain_Rows::url_on( 'example.fr', 'http://example.com:8889/gtm' ) );
	}

	public function test_a_url_on_a_domain_that_left_its_source_keeps_the_sites_scheme_and_port(): void {
		$this->assertSame( 'https://example.fr/gtm', GTM_Server_Side_Domain_Rows::url_on( 'example.fr', 'https://example.com/gtm' ) );
	}
}
