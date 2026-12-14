<?php
/**
 * The listed domains' rows of the multi-domain settings.
 *
 * Stand-in for DEV-14653, which owns the storage and validation of these rows:
 * only what the General tab's domains table (DEV-14652) reads, under the names
 * of DEV-14653's form contract. DEV-14653's class replaces this file.
 *
 * @package    GTM_Server_Side
 * @subpackage GTM_Server_Side/includes
 */

defined( 'ABSPATH' ) || exit;

/**
 * The listed domains' rows: stored rows plus the source plugins' domains.
 */
class GTM_Server_Side_Domain_Rows {
	/**
	 * The fields of a row that hold its setup.
	 */
	const SETUP_FIELDS = array( 'web_container_id', 'web_container_url', 'web_identifier', 'cookie_keeper' );

	/**
	 * The listed domains, keyed by host: stored rows, then source domains not
	 * stored yet as empty rows. The main domain is never listed.
	 *
	 * @return array<string, array<string, string>>
	 */
	public static function listed() {
		$rows = array();
		foreach ( self::stored() as $host => $row ) {
			$rows[ $host ] = $row;
		}
		foreach ( self::source_domains() as $host => $source ) {
			if ( ! isset( $rows[ $host ] ) ) {
				$rows[ $host ] = self::empty_row( $source );
			}
		}
		return $rows;
	}

	/**
	 * Whether a row has its own setup: any of its fields is filled.
	 *
	 * @param array $row A row from listed().
	 * @return bool
	 */
	public static function is_filled( $row ) {
		foreach ( self::SETUP_FIELDS as $field ) {
			if ( '' !== (string) ( $row[ $field ] ?? '' ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The messages a save refused this host's row with. DEV-14653 fills them.
	 *
	 * @param string $host A host from listed().
	 * @return string[]
	 */
	public static function errors_for( $host ) {
		$messages = array();
		foreach ( get_settings_errors( GTM_SERVER_SIDE_FIELD_DOMAINS ) as $error ) {
			if ( substr( $error['code'], -strlen( '__' . $host ) ) === '__' . $host ) {
				$messages[] = $error['message'];
			}
		}
		return $messages;
	}

	/**
	 * Keeps the posted rows of listed hosts, with only their setup fields.
	 *
	 * @param mixed $value The posted rows.
	 * @return array
	 */
	public static function sanitize( $value ) {
		$listed = self::listed();
		$rows   = array();
		foreach ( is_array( $value ) ? $value : array() as $host => $row ) {
			if ( ! isset( $listed[ $host ] ) || ! is_array( $row ) ) {
				continue;
			}
			$rows[ $host ] = array(
				'source'            => $listed[ $host ]['source'],
				'web_container_id'  => sanitize_text_field( $row['web_container_id'] ?? '' ),
				'web_container_url' => sanitize_text_field( $row['web_container_url'] ?? '' ),
				'web_identifier'    => sanitize_text_field( $row['web_identifier'] ?? '' ),
				'cookie_keeper'     => GTM_SERVER_SIDE_FIELD_VALUE_YES === ( $row['cookie_keeper'] ?? '' ) ? GTM_SERVER_SIDE_FIELD_VALUE_YES : '',
			);
		}
		return $rows;
	}

	/**
	 * The stored rows.
	 *
	 * @return array
	 */
	private static function stored() {
		$stored = get_option( GTM_SERVER_SIDE_FIELD_DOMAINS, array() );
		return is_array( $stored ) ? $stored : array();
	}

	/**
	 * An empty row of a source.
	 *
	 * @param string $source wpml, polylang or translatepress.
	 * @return array
	 */
	private static function empty_row( $source ) {
		return array(
			'source'            => $source,
			'web_container_id'  => '',
			'web_container_url' => '',
			'web_identifier'    => '',
			'cookie_keeper'     => '',
		);
	}

	/**
	 * The domains the active multilingual plugins list, host => source,
	 * without the main domain.
	 *
	 * @return array<string, string>
	 */
	private static function source_domains() {
		$urls = array();

		if ( defined( 'ICL_SITEPRESS_VERSION' ) ) {
			$wpml = get_option( 'icl_sitepress_settings', array() );
			if ( 2 === (int) ( $wpml['language_negotiation_type'] ?? 0 ) ) {
				foreach ( (array) ( $wpml['language_domains'] ?? array() ) as $url ) {
					$urls[] = array( $url, 'wpml' );
				}
			}
		}

		if ( defined( 'POLYLANG_VERSION' ) ) {
			$polylang = get_option( 'polylang', array() );
			if ( 3 === (int) ( $polylang['force_lang'] ?? 0 ) ) {
				foreach ( (array) ( $polylang['domains'] ?? array() ) as $url ) {
					$urls[] = array( $url, 'polylang' );
				}
			}
		}

		if ( class_exists( 'TRP_Translate_Press' ) ) {
			$trp = get_option( 'trp_settings', array() );
			foreach ( (array) ( $trp['trp-multiple-domains'] ?? array() ) as $domain ) {
				if ( 'yes' === ( $domain['enabled'] ?? '' ) ) {
					$urls[] = array( $domain['domain'] ?? '', 'translatepress' );
				}
			}
		}

		$main    = self::normalize_host( home_url() );
		$domains = array();
		foreach ( $urls as list( $url, $source ) ) {
			$host = self::normalize_host( (string) $url );
			if ( '' !== $host && self::without_www( $host ) !== self::without_www( $main ) && ! isset( $domains[ $host ] ) ) {
				$domains[ $host ] = $source;
			}
		}
		return $domains;
	}

	/**
	 * A URL or host as the rows are keyed: lowercase, no scheme, port, path or
	 * trailing dot.
	 *
	 * @param string $url A URL or a bare host.
	 * @return string
	 */
	private static function normalize_host( $url ) {
		$host = wp_parse_url( false === strpos( $url, '//' ) ? '//' . $url : $url, PHP_URL_HOST );
		return rtrim( strtolower( (string) $host ), '.' );
	}

	/**
	 * A host with any leading `www.` removed, to compare it with the main domain.
	 *
	 * @param string $host A normalised host.
	 * @return string
	 */
	private static function without_www( $host ) {
		return 0 === strpos( $host, 'www.' ) ? substr( $host, 4 ) : $host;
	}
}
