<?php
/**
 * Domain resolver: the GTM setup of the request's domain.
 *
 * @package    GTM_Server_Side
 * @subpackage GTM_Server_Side/includes
 * @since      2.4.0
 */

defined( 'ABSPATH' ) || exit;

/**
 * Picks the GTM setup a request gets: the filled domain row of its host, or
 * the default setup.
 */
class GTM_Server_Side_Domain_Resolver {
	/**
	 * The host whose filled row this request gets, once matched; empty for
	 * the default setup.
	 *
	 * @var string|null
	 */
	private static $matched_host;

	/**
	 * The current domain the last match found: the visitor's own host,
	 * normalised with `www.` kept, when a filled row matched it.
	 *
	 * @var string
	 */
	private static $current_domain = '';

	/**
	 * The setup of the matched row, once read.
	 *
	 * @var array<string, string>|null
	 */
	private static $row_setup;

	/**
	 * The setup this request gets: `web_container_id`, `web_container_url`,
	 * `web_identifier`, `cookie_keeper` and `custom_loader`.
	 *
	 * @return array<string, string>
	 */
	public static function setup() {
		$host = self::matched_host();
		if ( '' === $host ) {
			return self::default_setup();
		}
		if ( null === self::$row_setup ) {
			self::$row_setup = self::row_setup( $host, self::rows()[ $host ] );
		}
		return self::$row_setup;
	}

	/**
	 * The current domain, which the request's cookies are set for: the
	 * visitor's own host when it has a filled row, with `www.` kept if the
	 * visitor used it; home_url()'s host otherwise, and in cron and WP-CLI.
	 * Admin and admin-ajax requests work on the default setup, but a browser
	 * on a listed domain still gets its cookies for that domain, where the
	 * next page reads and deletes them.
	 *
	 * @return string
	 */
	public static function current_domain() {
		if ( ! self::has_browser() ) {
			return self::home_host();
		}
		$matched = self::has_visitor() ? self::matched_host() : self::match();
		return '' === $matched ? self::home_host() : self::$current_domain;
	}

	/**
	 * The domain the request's cookies are set for: the current domain,
	 * unless the browser would reject a cookie for it. That happens when the
	 * current domain fell back to home_url()'s host on a visitor's host that
	 * is neither it nor under it (shop.de with home shop.com); the cookie
	 * then goes to the visitor's own host.
	 *
	 * @return string
	 */
	public static function cookie_domain() {
		$domain = self::current_domain();
		$host   = self::has_browser() ? self::host_header() : '';
		if ( '' === $host || $host === $domain || '.' . $domain === substr( $host, -strlen( '.' . $domain ) ) ) {
			return $domain;
		}
		return $host;
	}

	/**
	 * home_url()'s host when the cookie domain sits under it (a filled row on
	 * fr.shop.com with home shop.com). A cookie the main domain set reaches
	 * this page too, so a flag consumed here must also be deleted there.
	 *
	 * @return string Empty when the cookie domain is home's host or outside it.
	 */
	public static function parent_cookie_domain() {
		$home = self::home_host();
		return '.' . $home === substr( self::cookie_domain(), -strlen( '.' . $home ) ) ? $home : '';
	}

	/**
	 * home_url()'s host, the current domain before multiple domains.
	 *
	 * @return string
	 */
	private static function home_host() {
		return (string) wp_parse_url( home_url(), PHP_URL_HOST );
	}

	/**
	 * The name a generated (disguised) value of `$option` is cached under
	 * for this request's setup: the option itself for the default setup, the
	 * option plus a short hash of the host for a row.
	 *
	 * @param string $option GTM_SERVER_SIDE_FIELD_WEB_CONTAINER_ID or GTM_SERVER_SIDE_FIELD_WEB_IDENTIFIER.
	 * @return string
	 */
	public static function cache_key( $option ) {
		$host = self::matched_host();
		return '' === $host ? $option : self::row_cache_key( $option, $host );
	}

	/**
	 * Forgets the generated values of every row whose Web GTM ID or Stape
	 * container ID a save changed, and of every row it removed, as the
	 * update_option hook of the rows.
	 *
	 * @param mixed $old_rows The rows before the save.
	 * @param mixed $new_rows The rows after it.
	 * @return void
	 */
	public static function forget_changed_generated_values( $old_rows, $new_rows ) {
		$new_rows = is_array( $new_rows ) ? $new_rows : array();
		foreach ( is_array( $old_rows ) ? $old_rows : array() as $host => $old ) {
			$new = $new_rows[ $host ] ?? null;
			if (
				is_array( $new )
				&& ( $old['web_container_id'] ?? '' ) === ( $new['web_container_id'] ?? '' )
				&& ( $old['web_identifier'] ?? '' ) === ( $new['web_identifier'] ?? '' )
			) {
				continue;
			}
			$host = GTM_Server_Side_Domain_Rows::normalise_host( (string) $host );
			GTM_Server_Side_Helpers::delete_cache_field( self::row_cache_key( GTM_SERVER_SIDE_FIELD_WEB_CONTAINER_ID, $host ) );
			GTM_Server_Side_Helpers::delete_cache_field( self::row_cache_key( GTM_SERVER_SIDE_FIELD_WEB_IDENTIFIER, $host ) );
		}
	}

	/**
	 * Forgets the generated values of every row when the rows' option is
	 * deleted, as the delete_option hook, which runs while the rows are still
	 * stored.
	 *
	 * @param string $option The option being deleted.
	 * @return void
	 */
	public static function forget_deleted_generated_values( $option ) {
		if ( GTM_SERVER_SIDE_FIELD_DOMAINS === $option ) {
			self::forget_changed_generated_values( self::rows(), array() );
		}
	}

	/**
	 * The name a row's generated value of `$option` is cached under: the
	 * option plus the host's key (DEV-14651, decision 11).
	 *
	 * @param string $option The option the value is generated from.
	 * @param string $host   The row's normalised host.
	 * @return string
	 */
	private static function row_cache_key( $option, $host ) {
		return $option . '__' . GTM_Server_Side_Domain_Rows::host_key( $host );
	}

	/**
	 * Forgets the match, so the next call matches the host again.
	 *
	 * @return void
	 */
	public static function reset() {
		self::$matched_host   = null;
		self::$current_domain = '';
		self::$row_setup      = null;
	}

	/**
	 * The host whose filled row this request gets.
	 *
	 * @return string Empty for the default setup.
	 */
	private static function matched_host() {
		if ( ! self::has_visitor() ) {
			return '';
		}
		if ( null === self::$matched_host ) {
			self::$matched_host = self::match();
		}
		return self::$matched_host;
	}

	/**
	 * Matches the request's host against the rows.
	 *
	 * @return string The matched row's host; empty for the default setup.
	 */
	private static function match() {
		if ( GTM_SERVER_SIDE_FIELD_VALUE_YES !== get_option( GTM_SERVER_SIDE_FIELD_MULTI_DOMAIN_ENABLE ) ) {
			return '';
		}
		$host = self::host_header();
		if ( '' === $host || GTM_Server_Side_Domain_Rows::is_main_domain( $host ) ) {
			return '';
		}
		$rows  = self::rows();
		$match = self::matching_host( $host, $rows );
		if ( null === $match || ! GTM_Server_Side_Domain_Rows::is_filled( $rows[ $match ] ) ) {
			return '';
		}
		self::$current_domain = $host;
		return $match;
	}

	/**
	 * Whether the request comes from a visitor on a front-end page or REST
	 * route. Admin and admin-ajax always work on the default setup.
	 *
	 * @return bool
	 */
	private static function has_visitor() {
		return self::has_browser() && ! is_admin();
	}

	/**
	 * Whether a browser sent the request: anything but cron and WP-CLI.
	 *
	 * @return bool
	 */
	private static function has_browser() {
		return ! wp_doing_cron() && ! ( defined( 'WP_CLI' ) && WP_CLI );
	}

	/**
	 * The request's Host header, normalised: the Host header only, never
	 * X-Forwarded-Host, which any client can send and page caches don't key
	 * on, nor home_url(), which multilingual plugins rewrite per language.
	 *
	 * @return string Empty when the header is missing or is not a host with an optional port.
	 */
	private static function host_header() {
		$raw = isset( $_SERVER['HTTP_HOST'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_HOST'] ) ) : '';
		/**
		 * Filters the host the domain rows are matched against, for a proxy
		 * that rewrites the Host header. Hook it before `plugins_loaded`.
		 *
		 * @param string $raw The request's Host header.
		 */
		$raw = trim( (string) apply_filters( 'gtm_server_side_request_host', (string) $raw ) );
		if ( ! preg_match( '/^[^\s\/\\\\?#@:,\[\]]+(?::\d*)?$/u', $raw ) ) {
			return '';
		}
		return GTM_Server_Side_Domain_Rows::normalise_host( $raw );
	}

	/**
	 * The listed host whose row `$host` gets: the exact host first, then
	 * its other spelling with or without `www.`.
	 *
	 * @param string                               $host A normalised host.
	 * @param array<string, array<string, string>> $rows The rows, by normalised host.
	 * @return string|null Null when no row matches.
	 */
	public static function matching_host( $host, $rows ) {
		$other = 0 === strpos( $host, 'www.' ) ? substr( $host, 4 ) : 'www.' . $host;
		foreach ( array( $host, $other ) as $candidate ) {
			if ( isset( $rows[ $candidate ] ) ) {
				return $candidate;
			}
		}
		return null;
	}

	/**
	 * The stored rows, keyed by their normalised host.
	 *
	 * @return array<string, array<string, string>>
	 */
	private static function rows() {
		$stored = get_option( GTM_SERVER_SIDE_FIELD_DOMAINS, array() );
		$rows   = array();
		foreach ( is_array( $stored ) ? $stored : array() as $host => $row ) {
			$host = GTM_Server_Side_Domain_Rows::normalise_host( (string) $host );
			if ( '' !== $host && is_array( $row ) && ! isset( $rows[ $host ] ) ) {
				$rows[ $host ] = $row;
			}
		}
		return $rows;
	}

	/**
	 * The default setup, from today's options.
	 *
	 * @return array<string, string>
	 */
	public static function default_setup() {
		return array(
			'web_container_id'  => (string) get_option( GTM_SERVER_SIDE_FIELD_WEB_CONTAINER_ID, '' ),
			'web_container_url' => (string) get_option( GTM_SERVER_SIDE_FIELD_WEB_CONTAINER_URL, '' ),
			'web_identifier'    => (string) get_option( GTM_SERVER_SIDE_FIELD_WEB_IDENTIFIER, '' ),
			'cookie_keeper'     => (string) get_option( GTM_SERVER_SIDE_FIELD_COOKIE_KEEPER, '' ),
			'custom_loader'     => (string) get_option( GTM_SERVER_SIDE_GTM_CUSTOM_LOADER_FROM_API, '' ),
		);
	}

	/**
	 * The setup of a filled row: only its own fields, and its own loader.
	 *
	 * @param string                $host The row's host.
	 * @param array<string, string> $row  The row.
	 * @return array<string, string>
	 */
	private static function row_setup( $host, $row ) {
		return array(
			'web_container_id'  => (string) ( $row['web_container_id'] ?? '' ),
			'web_container_url' => (string) ( $row['web_container_url'] ?? '' ),
			'web_identifier'    => (string) ( $row['web_identifier'] ?? '' ),
			'cookie_keeper'     => (string) ( $row['cookie_keeper'] ?? '' ),
			'custom_loader'     => GTM_Server_Side_Domain_Loaders::loader_for( $host, $row ),
		);
	}
}
