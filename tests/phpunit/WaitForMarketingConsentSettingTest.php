<?php
/**
 * The "Wait for marketing consent" checkbox of the General settings tab.
 *
 * @package GTM_Server_Side
 */

/**
 * Stored options in, the General tab's markup out; posted value in, stored option out.
 */
class WaitForMarketingConsentSettingTest extends WP_UnitTestCase {

	const OPTION = 'gtm_server_side_wait_for_marketing_consent';

	/**
	 * Registers the General tab's settings, as admin_init does.
	 */
	public function set_up(): void {
		parent::set_up();

		require_once ABSPATH . 'wp-admin/includes/template.php';
		GTM_Server_Side_Admin_Settings_General::tab();
	}

	/**
	 * Forgets the tab's sections and fields.
	 */
	public function tear_down(): void {
		unset( $GLOBALS['wp_settings_sections'][ GTM_SERVER_SIDE_ADMIN_SLUG ], $GLOBALS['wp_settings_fields'][ GTM_SERVER_SIDE_ADMIN_SLUG ] );

		parent::tear_down();
	}

	/**
	 * The General tab, as the settings page prints it.
	 *
	 * @return DOMXPath
	 */
	private function general_tab() {
		ob_start();
		do_settings_sections( GTM_SERVER_SIDE_ADMIN_SLUG );
		$document = new DOMDocument();
		$document->loadHTML( '<?xml encoding="utf-8"?>' . ob_get_clean(), LIBXML_NOERROR );

		return new DOMXPath( $document );
	}

	/**
	 * The option's checkboxes on the General tab.
	 *
	 * @return DOMNodeList
	 */
	private function checkboxes() {
		return $this->general_tab()->query( '//input[@name="' . self::OPTION . '"]' );
	}

	public function test_the_tab_has_one_unticked_checkbox_until_the_option_is_saved(): void {
		$checkboxes = $this->checkboxes();

		$this->assertSame( 1, $checkboxes->length );
		$this->assertSame( 'checkbox', $checkboxes->item( 0 )->getAttribute( 'type' ) );
		$this->assertFalse( $checkboxes->item( 0 )->hasAttribute( 'checked' ) );
	}

	public function test_the_tab_has_one_checkbox_with_multiple_domains_on(): void {
		update_option( GTM_SERVER_SIDE_FIELD_MULTI_DOMAIN_ENABLE, 'yes' );

		$this->assertSame( 1, $this->checkboxes()->length );
	}

	public function test_the_checkbox_sits_in_the_cookie_keeper_row_with_its_label_and_help_text(): void {
		$tab = $this->general_tab();
		$row = '//tr[.//input[@name="gtm_server_side_cookie_keeper"]]';

		$this->assertSame( 'Wait for marketing consent', trim( $tab->evaluate( 'string(' . $row . '//label[input[@name="' . self::OPTION . '"]])' ) ) );
		$this->assertSame(
			'Set the Cookie Keeper cookie (_sbp) only after Google Consent Mode grants ad_storage. If the visitor denies or withdraws this consent, _sbp is deleted. Needs a consent banner (CMP) that sends Google Consent Mode, for example Stape CMP with Google Consent Mode v2 turned on. On pages without Google Consent Mode, _sbp is set as before.',
			trim( $tab->evaluate( 'string(' . $row . '//p[contains( ., "_sbp" )])' ) )
		);
		$this->assertSame( 'https://stape.io/helpdesk/documentation/consent-management-platform-overview', $tab->evaluate( 'string(' . $row . '//a[.="Stape CMP"]/@href)' ) );
	}

	public function test_a_ticked_checkbox_is_stored_and_shown_ticked(): void {
		update_option( self::OPTION, 'yes' );

		$this->assertSame( 'yes', get_option( self::OPTION ) );
		$this->assertTrue( $this->checkboxes()->item( 0 )->hasAttribute( 'checked' ) );
	}

	public function test_an_unticked_checkbox_posts_nothing_and_is_stored_as_off(): void {
		update_option( self::OPTION, 'yes' );
		update_option( self::OPTION, null );

		$this->assertSame( '', get_option( self::OPTION ) );
		$this->assertFalse( $this->checkboxes()->item( 0 )->hasAttribute( 'checked' ) );
	}

	public function test_unticking_cookie_keeper_keeps_the_saved_value(): void {
		update_option( GTM_SERVER_SIDE_FIELD_COOKIE_KEEPER, 'yes' );
		update_option( self::OPTION, 'yes' );
		update_option( GTM_SERVER_SIDE_FIELD_COOKIE_KEEPER, '' );

		$this->assertTrue( $this->checkboxes()->item( 0 )->hasAttribute( 'checked' ) );
	}

	public function test_a_listed_domain_without_a_setup_is_still_not_set_up_with_the_option_on(): void {
		$empty_row = array(
			'source'            => 'polylang',
			'web_container_id'  => '',
			'web_container_url' => '',
			'web_identifier'    => '',
			'cookie_keeper'     => '',
		);
		update_option( GTM_SERVER_SIDE_FIELD_WEB_CONTAINER_ID, 'GTM-DEFAULT' );
		update_option( GTM_SERVER_SIDE_FIELD_MULTI_DOMAIN_ENABLE, 'yes' );
		update_option( self::OPTION, 'yes' );
		update_option( GTM_SERVER_SIDE_FIELD_DOMAINS, array( 'es.localhost' => $empty_row ) );
		$_SERVER['HTTP_HOST'] = 'es.localhost';
		GTM_Server_Side_Domain_Resolver::reset();

		$this->assertSame( 'GTM-DEFAULT', GTM_Server_Side_Helpers::get_raw_gtm_container_id() );

		unset( $_SERVER['HTTP_HOST'] );
		GTM_Server_Side_Domain_Resolver::reset();
	}
}
