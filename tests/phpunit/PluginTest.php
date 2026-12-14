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

	public function test_reads_the_stored_web_gtm_id(): void {
		update_option( 'gtm_server_side_web_container_id', 'GTM-PHPUNIT' );

		$this->assertSame( 'GTM-PHPUNIT', GTM_Server_Side_Helpers::get_gtm_container_id() );
	}
}
