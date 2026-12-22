<?php
/**
 * Page caches: purged after a save that changes what cached pages must hold.
 *
 * @package    GTM_Server_Side
 * @subpackage GTM_Server_Side/includes
 * @since      2.4.0
 */

defined( 'ABSPATH' ) || exit;

/**
 * Purges the page cache plugins that are active, so that no domain keeps
 * serving pages made for its previous settings. The Cloudflare
 * plugin is left alone: its purge empties the whole zone.
 */
class GTM_Server_Side_Page_Caches {
	/**
	 * Purges WP Super Cache, WP Rocket, LiteSpeed Cache and W3 Total Cache,
	 * where active. WP Rocket purges the stored Site Address and `$hosts` as
	 * well as its own URLs, which follow a home_url() that a multilingual
	 * plugin may have moved to a language domain.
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
				$site = trailingslashit( (string) get_option( 'home' ) );
				return array_values( array_unique( array_merge( (array) $urls, array( $site ), array_map( array( self::class, 'home_url_on' ), $hosts ) ) ) );
			};
			add_filter( 'rocket_clean_domain_urls', $add_hosts );
			rocket_clean_domain();
			remove_filter( 'rocket_clean_domain_urls', $add_hosts );
		}

		if ( has_action( 'litespeed_purge' ) ) {
			self::purge_litespeed();
		}

		if ( function_exists( 'w3tc_flush_all' ) ) {
			w3tc_flush_all( array( 'cloudflare' => 'skip' ) );
		}
	}

	/**
	 * Purges LiteSpeed Cache. The purge is a response header, and this
	 * response is already sent, so LiteSpeed stores it as a queue that the
	 * next PHP request sends; a request to admin-ajax.php is that request,
	 * as LiteSpeed's own Core::kick_purge_queue() does it.
	 *
	 * @return void
	 */
	private static function purge_litespeed() {
		$queue = static function () {
			return true;
		};
		add_filter( 'litespeed_delay_purge', $queue );
		do_action( 'litespeed_purge', '*' );
		remove_filter( 'litespeed_delay_purge', $queue );

		wp_safe_remote_get( admin_url( 'admin-ajax.php' ) );
	}

	/**
	 * The home URL on `$host`, with the scheme and port its source gives.
	 *
	 * @param string $host A listed host.
	 * @return string
	 */
	private static function home_url_on( $host ) {
		return GTM_Server_Side_Domain_Rows::url_on( $host, home_url( '/' ) );
	}
}
