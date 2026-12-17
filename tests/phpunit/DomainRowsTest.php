<?php
/**
 * The domain rows: which domains are listed and what a save stores.
 *
 * @package GTM_Server_Side
 */

/**
 * Site Address plus stored options in, listed and saved rows out.
 */
class DomainRowsTest extends WP_UnitTestCase {

	/**
	 * A filled row, as a save stores it.
	 */
	const ROW = array(
		'source'            => 'polylang',
		'web_container_id'  => 'GTM-FR',
		'web_container_url' => '',
		'web_identifier'    => '',
		'cookie_keeper'     => '',
	);

	/**
	 * A domain that got a row and then became the Site Address has the default
	 * setup only: it is not listed, and the next save drops its row.
	 */
	public function test_the_main_domain_loses_the_row_it_had_before(): void {
		update_option( GTM_SERVER_SIDE_FIELD_MULTI_DOMAIN_ENABLE, 'yes' );
		update_option(
			GTM_SERVER_SIDE_FIELD_DOMAINS,
			array(
				'de.example.com' => self::ROW,
				'fr.example.com' => self::ROW,
			)
		);
		// wp-env pins the Site Address in WP_HOME, which WordPress applies on this filter at priority 10.
		add_filter(
			'option_home',
			static function () {
				return 'https://www.fr.example.com';
			},
			20
		);

		$expected = array( 'de.example.com' => self::ROW );
		$this->assertSame( $expected, GTM_Server_Side_Domain_Rows::listed() );
		$this->assertSame( $expected, GTM_Server_Side_Domain_Rows::sanitize( null ) );
	}

	/**
	 * The DEFAULT row names the stored Site Address, as the list does when it
	 * leaves the main domain out, even while a plugin filters home_url() to a
	 * language's domain.
	 */
	public function test_the_default_row_names_the_stored_site_address(): void {
		// wp-env pins the Site Address in WP_HOME, which WordPress applies on this filter at priority 10.
		add_filter(
			'option_home',
			static function () {
				return 'https://example.com';
			},
			20
		);
		add_filter(
			'home_url',
			static function () {
				return 'https://fr.example.com';
			}
		);

		ob_start();
		GTM_Server_Side_Admin_Settings_General::render_multi_domain_card();
		$card = ob_get_clean();

		$this->assertStringContainsString( '<span class="gtm-md-domain">example.com</span>', $card );
		$this->assertStringNotContainsString( 'fr.example.com', $card );
	}
}
