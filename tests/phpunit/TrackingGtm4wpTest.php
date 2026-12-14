<?php
/**
 * Placement "Update existing web GTM script" (GTM4WP) with multiple domains.
 *
 * @package GTM_Server_Side
 */

/**
 * GTM4WP mode keeps the default setup on every host, with its three values
 * together, until DEV-14658 makes it follow the domain rows.
 */
class TrackingGtm4wpTest extends WP_UnitTestCase {

	/**
	 * Seeds the default setup, a filled fr row and GTM4WP's own ID.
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
		update_option( GTM_SERVER_SIDE_FIELD_MULTI_DOMAIN_ENABLE, 'yes' );
		update_option(
			GTM_SERVER_SIDE_FIELD_DOMAINS,
			array(
				'fr.localhost' => array(
					'source'            => 'polylang',
					'web_container_id'  => 'GTM-FR',
					'web_container_url' => 'https://sgtm.fr.example',
					'web_identifier'    => 'frstape',
					'cookie_keeper'     => '',
				),
			)
		);
		$_SERVER['HTTP_HOST'] = 'fr.localhost';
		GTM_Server_Side_Domain_Resolver::reset();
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
	 * GTM4WP's noscript iframe gets the default Web GTM ID and server host,
	 * never a mix with the fr row.
	 */
	public function test_the_noscript_iframe_keeps_the_default_setup_on_a_listed_domain(): void {
		$html = GTM_Server_Side_Tracking_Gtm4wp::instance()->gtm4wp_get_the_gtm_tag(
			'<iframe src="https://www.googletagmanager.com/ns.html?id=GTM-4WP"></iframe>'
		);

		$this->assertSame( '<iframe src="https://sgtm.default.example/ns.html?id=GTM-DEFAULT"></iframe>', $html );
	}
}
