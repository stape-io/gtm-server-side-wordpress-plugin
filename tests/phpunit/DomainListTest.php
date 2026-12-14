<?php
/**
 * The domain list: which domains the General tab's table lists, which have
 * left their source, and what deleting one removes.
 *
 * WPML is paid and absent from the test site, so it is stood in for by its
 * documented `wpml_setting` and `wpml_active_languages` filters, in the shape
 * WPML 4.6 stores (DEV-14558).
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

	/**
	 * The language codes WPML has active.
	 *
	 * @var string[]
	 */
	private $wpml_active_languages = array();

	public function set_up(): void {
		parent::set_up();
		add_filter( 'wpml_setting', array( $this, 'wpml_setting' ), 10, 2 );
		add_filter( 'wpml_active_languages', array( $this, 'wpml_active_languages' ) );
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
	 * Stands in for WPML's `wpml_active_languages` filter.
	 *
	 * @param mixed $default_value What the caller gets without WPML.
	 * @return mixed
	 */
	public function wpml_active_languages( $default_value ) {
		if ( null === $this->wpml_settings ) {
			return $default_value;
		}
		$languages = array();
		foreach ( $this->wpml_active_languages as $code ) {
			$languages[ $code ] = array( 'code' => $code );
		}
		return $languages;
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
		$this->wpml_active_languages = $active ?? array_merge( array( 'en' ), array_keys( $domains ) );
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

	public function test_a_domain_not_stored_yet_has_not_left_its_source(): void {
		$this->wpml_with_domains( array( 'fr' => 'example.fr' ) );

		$this->assertFalse( GTM_Server_Side_Domain_Rows::has_left_source( 'example.fr' ) );
		$this->assertFalse( GTM_Server_Side_Domain_Rows::has_left_source( 'example.it' ) );
	}
}
