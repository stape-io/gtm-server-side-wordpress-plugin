<?php
/**
 * Plugin Name: GTM Server Side e2e page cache
 * Description: Test-only. Marks the current browser's pages as shared without running a cache.
 *
 * @package GTM_Server_Side_E2E_Page_Cache
 */

defined( 'ABSPATH' ) || exit;

/** Cookie set by testPlugins.enablePageCache() for this browser only. */
const GTM_SERVER_SIDE_E2E_PAGE_CACHE_COOKIE = 'gtm_e2e_page_cache';

if ( 'local' === wp_get_environment_type() && isset( $_COOKIE[ GTM_SERVER_SIDE_E2E_PAGE_CACHE_COOKIE ] ) && '1' === $_COOKIE[ GTM_SERVER_SIDE_E2E_PAGE_CACHE_COOKIE ] ) {
	add_filter( 'gtm_server_side_is_page_cached', '__return_true' );
}
