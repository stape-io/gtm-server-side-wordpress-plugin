<?php
/**
 * CRON.
 *
 * @package    GTM_Server_Side
 * @subpackage GTM_Server_Side/includes
 * @since      2.0.0
 */

defined( 'ABSPATH' ) || exit;

/**
 * CRON.
 */
class GTM_Server_Side_Customer_Loader_Cron {
	use GTM_Server_Side_Singleton;

	const HOOK = 'gtm_server_side_customer_loader_cron';

	const INTERVAL_NAME = '3h';
	const INTERVAL_TIME = HOUR_IN_SECONDS * 3;


	/**
	 * Init.
	 *
	 * @return void
	 */
	protected function init() {
		// A retry scheduled before a save fetched every loader still needs run() to clear itself.
		add_filter( 'cron_schedules', array( $this, 'cron_schedules' ) ); // phpcs:ignore WordPress.WP.CronInterval.ChangeDetected
		add_action( self::HOOK, array( $this, 'run' ) );

		if ( $this->has_missing_loader() ) {
			add_action( 'init', array( $this, 'activation' ) );
		}
	}

	/**
	 * Activation.
	 *
	 * @return void
	 */
	public function activation() {
		if ( ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_event( time(), self::INTERVAL_NAME, self::HOOK );
		}
	}

	/**
	 * Deactivation.
	 *
	 * @return void
	 */
	public function deactivation() {
		wp_clear_scheduled_hook( self::HOOK );
	}

	/**
	 * Filter: cron_schedules.
	 *
	 * @param  array $schedules Schedules.
	 * @return array
	 */
	public function cron_schedules( $schedules ) {
		if ( ! isset( $schedules[ self::INTERVAL_NAME ] ) ) {
			$schedules[ self::INTERVAL_NAME ] = array(
				'interval' => self::INTERVAL_TIME,
			);
		}
		return $schedules;
	}

	/**
	 * Run actions.
	 *
	 * @return void
	 */
	public function run() {
		if ( ! $this->has_default_loader() ) {
			GTM_Server_Side_Customer_Loader_Handler::instance()->refresh();
		}

		$missing_rows = GTM_Server_Side_Domain_Loaders::missing();
		if ( $missing_rows ) {
			GTM_Server_Side_Domain_Loaders::fetch( $missing_rows );
		}

		if ( ! $this->has_missing_loader() ) {
			$this->deactivation();
		}
	}

	/**
	 * Whether the default setup or a domain row that needs a loader has none.
	 *
	 * @return bool
	 */
	private function has_missing_loader() {
		return ! $this->has_default_loader() || array() !== GTM_Server_Side_Domain_Loaders::missing();
	}

	/**
	 * Whether the default setup has its loader. The default setup, not the
	 * request's: this also runs on a page of a listed domain.
	 *
	 * @return bool
	 */
	private function has_default_loader() {
		return '' !== GTM_Server_Side_Domain_Resolver::default_setup()['custom_loader'];
	}
}
