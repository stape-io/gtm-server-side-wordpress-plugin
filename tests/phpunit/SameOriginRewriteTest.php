<?php
/**
 * The Same Origin proxy path's rewrite rule reaches the stored rewrite rules
 * whenever a save changes the Same Origin settings.
 *
 * @package GTM_Server_Side
 */

/**
 * Saves of the Same Origin options in, the stored rewrite rules out.
 */
class SameOriginRewriteTest extends WP_UnitTestCase {

	/**
	 * Pretty permalinks, the Same Origin options never stored, the rules
	 * flushed without the proxy's, and no flush scheduled yet.
	 */
	public function set_up(): void {
		parent::set_up();

		$GLOBALS['wp_rewrite']->set_permalink_structure( '/%postname%/' );
		foreach ( GTM_Server_Side_Domain_Loaders::SAME_ORIGIN_OPTIONS as $option ) {
			delete_option( $option );
		}
		flush_rewrite_rules();
		$this->start_request();

		// The save also asks Stape for loaders: answer nothing.
		add_filter(
			'pre_http_request',
			static function () {
				return new WP_Error( 'offline', 'No Stape API in this test.' );
			}
		);
		// A test's shutdown must not close PHPUnit's output buffer.
		remove_action( 'shutdown', 'wp_ob_end_flush_all', 1 );
	}

	/**
	 * Starts a new request: no rule added by the last one, the proxy's rule
	 * registered on init from the stored options, and no flush scheduled yet
	 * by the proxy, a singleton.
	 */
	private function start_request(): void {
		$GLOBALS['wp_rewrite']->extra_rules_top = array();
		GTM_Server_Side_Same_Origin_Proxy::instance()->register_rewrite_rule();
		$flag = new ReflectionProperty( GTM_Server_Side_Same_Origin_Proxy::class, 'flush_scheduled' );
		$flag->setAccessible( true );
		$flag->setValue( GTM_Server_Side_Same_Origin_Proxy::instance(), false );
	}

	/**
	 * Saves the Same Origin settings as the General tab does, then ends the
	 * request.
	 *
	 * @param string $path The Proxy path.
	 */
	private function save_same_origin( string $path ): void {
		update_option( GTM_SERVER_SIDE_FIELD_SAME_ORIGIN_ENABLE, 'yes' );
		update_option( GTM_SERVER_SIDE_FIELD_SAME_ORIGIN_PATH, $path );
		update_option( GTM_SERVER_SIDE_FIELD_SAME_ORIGIN_API_KEY, 'eu:sgtmid:secret' );
		do_action( 'shutdown' );
	}

	/**
	 * The stored rewrite rules' patterns.
	 *
	 * @return string[]
	 */
	private function stored_patterns(): array {
		return array_keys( (array) get_option( 'rewrite_rules' ) );
	}

	/**
	 * A first save stores each option through add_option(), which fires no
	 * update_option_ action.
	 */
	public function test_the_first_save_of_the_same_origin_settings_stores_the_proxy_paths_rule(): void {
		$this->assertNotContains( '^metrics(/.*)?$', $this->stored_patterns() );

		$this->save_same_origin( '/metrics' );

		$this->assertContains( '^metrics(/.*)?$', $this->stored_patterns() );
	}

	public function test_a_later_save_of_a_new_proxy_path_stores_its_rule(): void {
		$this->save_same_origin( '/metrics' );
		$this->start_request();

		update_option( GTM_SERVER_SIDE_FIELD_SAME_ORIGIN_PATH, '/collect' );
		do_action( 'shutdown' );

		$this->assertContains( '^collect(/.*)?$', $this->stored_patterns() );
	}
}
