<?php
/**
 * Plugin Name:       GTM Server Side e2e page cache stand-in
 * Description:       Test-only. While the option below is "yes", stands in for the purge calls of WP Super Cache, WP Rocket, LiteSpeed Cache and W3 Total Cache, and records each purge. Works on a local environment only.
 * Version:           1.0.0
 * Requires PHP:      7.4
 * Author:            Stape
 *
 * Each purge adds one line to the record option: the cache plugin's name, and
 * for WP Rocket the URLs it purges, its home URL plus what
 * `rocket_clean_domain_urls` adds. Both options are the plugin's own prefix,
 * so the site state of an exclusive test puts them back.
 *
 * @package GTM_Server_Side_E2E_Page_Cache_Stand_In
 */

defined( 'ABSPATH' ) || exit;

/** Turns the stand-in on with "yes". */
const GTM_SERVER_SIDE_E2E_PAGE_CACHE_SWITCH = 'gtm_server_side_e2e_page_cache_stand_in';

/** The purges recorded so far, one line each. */
const GTM_SERVER_SIDE_E2E_PAGE_CACHE_PURGES = 'gtm_server_side_e2e_page_cache_purges';

/** Adds one purge to the record. */
function gtm_server_side_e2e_record_page_cache_purge( string $line ): void {
	$purges = (string) get_option( GTM_SERVER_SIDE_E2E_PAGE_CACHE_PURGES, '' );
	update_option( GTM_SERVER_SIDE_E2E_PAGE_CACHE_PURGES, ltrim( $purges . "\n" . $line ), false );
}

if ( 'local' === wp_get_environment_type() && 'yes' === get_option( GTM_SERVER_SIDE_E2E_PAGE_CACHE_SWITCH ) ) {
	if ( ! function_exists( 'wp_cache_clear_cache' ) ) {
		/** WP Super Cache's purge of the whole page cache. */
		function wp_cache_clear_cache(): void {
			gtm_server_side_e2e_record_page_cache_purge( 'wp-super-cache' );
		}
	}

	if ( ! function_exists( 'rocket_clean_domain' ) ) {
		/** WP Rocket's purge of its home URL and of every URL rocket_clean_domain_urls adds. */
		function rocket_clean_domain( string $lang = '' ): void {
			$urls = (array) apply_filters( 'rocket_clean_domain_urls', array( home_url( '/' ) ), $lang );
			sort( $urls );
			gtm_server_side_e2e_record_page_cache_purge( 'wp-rocket ' . implode( ' ', $urls ) );
		}
	}

	if ( ! function_exists( 'w3tc_flush_all' ) ) {
		/** W3 Total Cache's purge of every cache. */
		function w3tc_flush_all(): void {
			gtm_server_side_e2e_record_page_cache_purge( 'w3-total-cache' );
		}
	}

	add_action(
		'litespeed_purge_all',
		static function () {
			gtm_server_side_e2e_record_page_cache_purge( 'litespeed' );
		}
	);
}
