<?php
/**
 * Stand-ins for the purge functions of WP Super Cache, WP Rocket and W3 Total
 * Cache. Each records its call in `$GLOBALS['gtm_server_side_test_purges']`
 * with the domain loaders stored at that moment.
 *
 * @package GTM_Server_Side
 */

/**
 * Records a purge call.
 *
 * @param string $cache The cache plugin.
 * @param array  $args  What the call purges.
 * @return void
 */
function gtm_server_side_test_record_purge( $cache, $args = array() ) {
	$GLOBALS['gtm_server_side_test_purges'][] = array(
		'cache'   => $cache,
		'args'    => $args,
		'loaders' => get_option( GTM_SERVER_SIDE_FIELD_DOMAIN_LOADERS, array() ),
	);
}

if ( ! function_exists( 'wp_cache_clear_cache' ) ) {
	/**
	 * WP Super Cache's purge of the whole page cache.
	 *
	 * @param int $blog_id The site.
	 * @return void
	 */
	function wp_cache_clear_cache( $blog_id = 0 ) {
		gtm_server_side_test_record_purge( 'wp-super-cache' );
	}
}

if ( ! function_exists( 'rocket_clean_domain' ) ) {
	/**
	 * WP Rocket's purge of the domain's cache: it purges the home URL and
	 * every URL `rocket_clean_domain_urls` adds.
	 *
	 * @param string $lang The language, or empty for every one.
	 * @return void
	 */
	function rocket_clean_domain( $lang = '' ) {
		$urls = (array) apply_filters( 'rocket_clean_domain_urls', array( home_url( '/' ) ), $lang );
		gtm_server_side_test_record_purge( 'wp-rocket', $urls );
	}
}

if ( ! function_exists( 'w3tc_flush_all' ) ) {
	/**
	 * W3 Total Cache's purge of every cache.
	 *
	 * @param array|null $extras What to skip, by cache: `'cloudflare' => 'skip'`.
	 * @return void
	 */
	function w3tc_flush_all( $extras = null ) {
		gtm_server_side_test_record_purge( 'w3-total-cache', (array) $extras );
	}
}
