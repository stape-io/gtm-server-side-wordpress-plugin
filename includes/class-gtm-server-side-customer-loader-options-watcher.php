<?php
/**
 * Customer Loader Options Watcher.
 *
 * @package    GTM_Server_Side
 * @subpackage GTM_Server_Side/includes
 * @since      2.0.0
 */

defined( 'ABSPATH' ) || exit;

/**
 * Customer Loader Options Watcher.
 */
class GTM_Server_Side_Customer_Loader_Options_Watcher {
	use GTM_Server_Side_Singleton;

	/**
	 * Is updated.
	 *
	 * @var bool
	 */
	private $is_updated = false;

	/**
	 * Shutdown registered or not.
	 *
	 * @var bool
	 */
	private $shutdown_registered = false;

	/**
	 * Init.
	 *
	 * @return void
	 */
	public function init() {
		add_action( 'update_option_' . GTM_SERVER_SIDE_FIELD_WEB_IDENTIFIER, array( $this, 'update_option' ), 10, 2 );
		add_action( 'update_option_' . GTM_SERVER_SIDE_FIELD_WEB_CONTAINER_ID, array( $this, 'update_option' ), 10, 2 );
		add_action( 'update_option_' . GTM_SERVER_SIDE_FIELD_WEB_CONTAINER_URL, array( $this, 'update_option' ), 10, 2 );
		add_action( 'update_option_' . GTM_SERVER_SIDE_FIELD_COOKIE_KEEPER, array( $this, 'update_option' ), 10, 2 );
		add_action( 'update_option_' . GTM_SERVER_SIDE_FIELD_SAME_ORIGIN_ENABLE, array( $this, 'update_option' ), 10, 2 );
		add_action( 'update_option_' . GTM_SERVER_SIDE_FIELD_SAME_ORIGIN_PATH, array( $this, 'update_option' ), 10, 2 );
		add_action( 'update_option_' . GTM_SERVER_SIDE_FIELD_SAME_ORIGIN_API_KEY, array( $this, 'update_option' ), 10, 2 );

		foreach ( GTM_Server_Side_Domain_Loaders::SAME_ORIGIN_OPTIONS as $option ) {
			add_action( 'add_option_' . $option, array( $this, 'add_option' ), 10, 2 );
		}
	}

	/**
	 * Refetches the default loader when a Same Origin setting is stored for
	 * the first time: the activation stores none, so a site's first save of
	 * one adds it instead of updating it. An empty one changes nothing: not
	 * stored and empty both mean Same Origin is off.
	 *
	 * @param  string $option The option.
	 * @param  string $value  Its first value.
	 * @return void
	 */
	public function add_option( $option, $value ) {
		$this->update_option( '', $value );
	}

	/**
	 * Hook shutdown.
	 *
	 * @return void
	 */
	public function shutdown() {
		if ( ! $this->is_updated ) {
			return;
		}

		GTM_Server_Side_Customer_Loader_Handler::instance()->refresh();
	}

	/**
	 * Update option.
	 *
	 * @param  string $old_value Old value.
	 * @param  string $new_value New value.
	 * @return void
	 */
	public function update_option( $old_value, $new_value ) {
		if ( $old_value === $new_value ) {
			return;
		}

		$this->is_updated = true;

		if ( ! $this->shutdown_registered ) {
			$this->shutdown_registered = true;
			add_action( 'shutdown', array( $this, 'shutdown' ) );
		}
	}
}
