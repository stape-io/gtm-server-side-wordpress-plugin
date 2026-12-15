<?php
/**
 * Page caches: purged after a multi-domain save.
 *
 * @package    GTM_Server_Side
 * @subpackage GTM_Server_Side/includes
 * @since      2.4.0
 */

defined( 'ABSPATH' ) || exit;

/**
 * Purges the page cache plugins that are active, so that no domain keeps
 * serving pages with the snippet of its previous setup. The Cloudflare
 * plugin is left alone: its purge empties the whole zone.
 */
class GTM_Server_Side_Page_Caches {
	/**
	 * Purges WP Super Cache, WP Rocket, LiteSpeed Cache and W3 Total Cache,
	 * where active. WP Rocket purges `$hosts` as well as its own URLs.
	 *
	 * @param string[] $hosts Hosts of the listed domains.
	 * @return void
	 */
	public static function purge( array $hosts ) {
		if ( function_exists( 'wp_cache_clear_cache' ) ) {
			wp_cache_clear_cache();
		}

		if ( function_exists( 'rocket_clean_domain' ) ) {
			$add_hosts = static function ( $urls ) use ( $hosts ) {
				return array_merge( (array) $urls, array_map( array( self::class, 'home_url_on' ), $hosts ) );
			};
			add_filter( 'rocket_clean_domain_urls', $add_hosts );
			rocket_clean_domain();
			remove_filter( 'rocket_clean_domain_urls', $add_hosts );
		}

		do_action( 'litespeed_purge_all' );

		if ( function_exists( 'w3tc_flush_all' ) ) {
			w3tc_flush_all();
		}
	}

	/**
	 * The home URL with `$host` in place of the main domain's host.
	 *
	 * @param string $host A listed host.
	 * @return string
	 */
	private static function home_url_on( $host ) {
		$home = home_url( '/' );
		return (string) preg_replace( '#^(\w+://)[^/:]+#', '${1}' . $host, $home );
	}
}
