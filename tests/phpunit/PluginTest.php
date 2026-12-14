<?php
/**
 * Smoke test: the plugin loads in WordPress' test suite.
 *
 * @package GTM_Server_Side
 */

/**
 * The plugin is loaded and reads its stored options.
 */
class PluginTest extends WP_UnitTestCase {

	/**
	 * The Web GTM ID saved in the settings is the one the plugin uses.
	 */
	public function test_reads_the_stored_web_gtm_id(): void {
		update_option( GTM_SERVER_SIDE_FIELD_WEB_CONTAINER_ID, 'GTM-PHPUNIT' );

		$this->assertSame( 'GTM-PHPUNIT', GTM_Server_Side_Helpers::get_gtm_container_id() );
	}
}
