<?php
/**
 * The cron that retries fetching the default setup's custom loader.
 *
 * @package GTM_Server_Side
 */

/**
 * Request host plus stored options in, the retry's hooks out.
 */
class CustomerLoaderCronTest extends WP_UnitTestCase {

	/**
	 * Turns multiple domains on with a filled row that has no loader.
	 */
	public function set_up(): void {
		parent::set_up();

		update_option( GTM_SERVER_SIDE_FIELD_MULTI_DOMAIN_ENABLE, 'yes' );
		update_option(
			GTM_SERVER_SIDE_FIELD_DOMAINS,
			array(
				'fr.localhost' => array(
					'source'           => 'polylang',
					'web_container_id' => 'GTM-FR',
				),
			)
		);
		$_SERVER['HTTP_HOST'] = 'fr.localhost';
		GTM_Server_Side_Domain_Resolver::reset();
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
	 * A page of a listed domain without its own loader starts no retry when
	 * the default setup has its loader.
	 */
	public function test_a_listed_domain_without_a_loader_starts_no_retry(): void {
		update_option( GTM_SERVER_SIDE_GTM_CUSTOM_LOADER_FROM_API, '<script>default loader</script>' );

		$this->assertFalse( has_action( 'init', array( $this->booted_cron(), 'activation' ) ) );
	}

	/**
	 * A page of a listed domain with its own loader still starts the retry
	 * when the default setup has no loader.
	 */
	public function test_a_listed_domain_with_a_loader_still_retries_the_default_one(): void {
		$fields = array(
			'web_container_id'  => 'GTM-FR',
			'web_container_url' => 'https://gtm.fr.localhost',
			'web_identifier'    => 'frloader',
			'cookie_keeper'     => '',
		);
		update_option( GTM_SERVER_SIDE_FIELD_DOMAINS, array( 'fr.localhost' => array( 'source' => 'polylang' ) + $fields ) );
		update_option( GTM_SERVER_SIDE_GTM_CUSTOM_LOADER_FROM_API, '' );
		update_option(
			GTM_SERVER_SIDE_FIELD_DOMAIN_LOADERS,
			array(
				'fr.localhost' => array(
					'js'     => '<script>fr loader</script>',
					'error'  => '',
					'inputs' => $fields,
				),
			)
		);
		GTM_Server_Side_Domain_Resolver::reset();

		$this->assertSame( '<script>fr loader</script>', GTM_Server_Side_Domain_Resolver::setup()['custom_loader'] );
		$this->assertNotFalse( has_action( 'init', array( $this->booted_cron(), 'activation' ) ) );
	}

	/**
	 * A retry still scheduled after a save fetched every loader clears
	 * itself on its next run.
	 */
	public function test_a_scheduled_retry_clears_itself_once_every_loader_exists(): void {
		update_option( GTM_SERVER_SIDE_GTM_CUSTOM_LOADER_FROM_API, '<script>default loader</script>' );
		wp_schedule_event( time(), 'hourly', GTM_Server_Side_Customer_Loader_Cron::HOOK );
		remove_all_actions( GTM_Server_Side_Customer_Loader_Cron::HOOK );
		$this->booted_cron();

		$this->assertNotFalse( wp_next_scheduled( GTM_Server_Side_Customer_Loader_Cron::HOOK ) );
		do_action( GTM_Server_Side_Customer_Loader_Cron::HOOK );

		$this->assertFalse( wp_next_scheduled( GTM_Server_Side_Customer_Loader_Cron::HOOK ) );
	}

	/**
	 * The cron, booted again as on a new request.
	 *
	 * @return GTM_Server_Side_Customer_Loader_Cron
	 */
	private function booted_cron() {
		$instance = new ReflectionProperty( GTM_Server_Side_Customer_Loader_Cron::class, 'instance' );
		$instance->setAccessible( true );
		$instance->setValue( null, null );

		return GTM_Server_Side_Customer_Loader_Cron::instance();
	}
}
