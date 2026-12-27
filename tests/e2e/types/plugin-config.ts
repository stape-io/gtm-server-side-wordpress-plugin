/**
 * The `varGtmServerSide` object the plugin localizes into every storefront
 * page - see wp_enqueue_scripts() in
 * includes/class-gtm-server-side-frontend-assets.php.
 *
 * Settings the plugin was rendered with, not anything it pushed, which is why
 * this does not live alongside the dataLayer contract in ../data-layer/.
 */
export type PluginConfig = {
	ajax: string;
	/** The cart state nonce, empty on shared pages. */
	security: string;
	currency: string;
	/** 'yes' when event names carry the DATA_LAYER_CUSTOM_EVENT_NAME suffix. */
	is_custom_event_name: string;
	DATA_LAYER_CUSTOM_EVENT_NAME: string;
	/** Present only with user data on and the page private to this visitor. A guest gets `[]`. */
	user_data?: Record< string, unknown > | [];
};
