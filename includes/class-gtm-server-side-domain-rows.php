<?php
/**
 * Domain rows: the settings of each listed domain, for multi-domain support.
 *
 * @package    GTM_Server_Side
 * @subpackage GTM_Server_Side/includes
 * @since      2.4.0
 */

defined( 'ABSPATH' ) || exit;

/**
 * The domain rows of the General tab's domains table: which domains are
 * listed, what each row holds, and what a save stores.
 */
class GTM_Server_Side_Domain_Rows {
	/** The fields of a row that the admin fills in. */
	const FIELDS = array( 'web_container_id', 'web_container_url', 'web_identifier', 'cookie_keeper' );

	/** The field the General tab posts as `yes` for a row the admin deleted. */
	const DELETE_FIELD = 'delete';

	const SOURCE_WPML = 'wpml';

	const SOURCE_POLYLANG = 'polylang';

	const SOURCE_TRANSLATEPRESS = 'translatepress';

	/** How TranslatePress's Multiple Domains add-on marks a language's domain as in use. */
	const TRANSLATEPRESS_DOMAIN_ENABLED = 'yes';

	/** WPML's "A different domain per language" language URL format. */
	const WPML_NEGOTIATION_DOMAINS = 2;

	/** Polylang's "The language is set from different domains" mode. */
	const POLYLANG_FORCE_LANG_DOMAINS = 3;

	/**
	 * Registers the toggle and the rows with the General tab's settings
	 * group. The toggle goes first: options.php saves in registration order,
	 * so the rows' sanitizer reads the toggle submitted with them.
	 *
	 * @return void
	 */
	public static function register_settings() {
		register_setting(
			GTM_SERVER_SIDE_ADMIN_GROUP,
			GTM_SERVER_SIDE_FIELD_MULTI_DOMAIN_ENABLE,
			array(
				'sanitize_callback' => 'GTM_Server_Side_Helpers::sanitize_bool',
			)
		);
		register_setting(
			GTM_SERVER_SIDE_ADMIN_GROUP,
			GTM_SERVER_SIDE_FIELD_DOMAINS,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( self::class, 'sanitize' ),
			)
		);
		add_action( 'update_option_' . GTM_SERVER_SIDE_FIELD_DOMAINS, array( self::class, 'forget_deleted_loaders' ), 10, 2 );
		GTM_Server_Side_Domain_Loaders::watch_saves();
	}

	/**
	 * Removes the loader of every row a save deleted, as the rows option's
	 * update_option action. GTM_Server_Side_Domain_Resolver removes the row's
	 * generated values on the same action.
	 *
	 * @param mixed $old_rows The rows before the save.
	 * @param mixed $new_rows The rows after it.
	 * @return void
	 */
	public static function forget_deleted_loaders( $old_rows, $new_rows ) {
		$removed = array_diff_key( is_array( $old_rows ) ? $old_rows : array(), is_array( $new_rows ) ? $new_rows : array() );
		$loaders = get_option( GTM_SERVER_SIDE_FIELD_DOMAIN_LOADERS );
		if ( is_array( $loaders ) && array_intersect_key( $loaders, $removed ) ) {
			update_option( GTM_SERVER_SIDE_FIELD_DOMAIN_LOADERS, array_diff_key( $loaders, $removed ) );
		}
	}

	/**
	 * The rows of the domains table, by host: every stored row, plus every
	 * domain the source plugin lists that has none yet, as an empty row. The
	 * main domain is the DEFAULT row and is never among them, even if it got a
	 * row before it became the Site Address.
	 *
	 * @return array<string, array<string, string>>
	 */
	public static function listed() {
		$rows = array();
		foreach ( self::stored() as $host => $row ) {
			if ( ! self::is_main_domain( (string) $host ) ) {
				$rows[ $host ] = $row;
			}
		}
		foreach ( self::source_domains() as $host => $source ) {
			if ( ! isset( $rows[ $host ] ) ) {
				$rows[ $host ] = self::empty_row( $source );
			}
		}
		ksort( $rows );

		return $rows;
	}

	/**
	 * Whether `$host` is a listed domain, matched as the resolver matches a
	 * visitor's host.
	 *
	 * @param string $host A normalised host.
	 * @return bool
	 */
	public static function is_listed( $host ) {
		return null !== GTM_Server_Side_Domain_Resolver::matching_host( $host, self::listed() );
	}

	/**
	 * Whether `$host` has a stored row that no source lists any more: the
	 * domain was removed there, or its source plugin left its
	 * domain-per-language mode or was deactivated. Only such a row can be
	 * deleted, so a domain another source now lists stays. The main domain is
	 * the DEFAULT row, so it never counts as left.
	 *
	 * @param string $host A host, as listed() keys it.
	 * @return bool
	 */
	public static function has_left_source( $host ) {
		return isset( self::stored()[ $host ] ) && ! self::is_main_domain( $host ) && ! isset( self::source_domains()[ $host ] );
	}

	/**
	 * `$url`, a URL of this site, on a listed domain: with the scheme and port
	 * the domain's source gives, or the site's own when it gives none or no
	 * longer lists the domain.
	 *
	 * @param string $host A host, as listed() keys it.
	 * @param string $url  An absolute URL on the main domain.
	 * @return string
	 */
	public static function url_on( $host, $url ) {
		$site      = wp_parse_url( $url );
		$listed_as = array_column( self::source_entries(), 'listed_as', 'host' )[ $host ] ?? '';
		$listed    = wp_parse_url( false === strpos( $listed_as, '://' ) ? '//' . $listed_as : $listed_as );
		$origin    = isset( $listed['scheme'] ) || isset( $listed['port'] ) ? $listed : $site;

		return ( $origin['scheme'] ?? $site['scheme'] ) . '://' . $host
			. ( isset( $origin['port'] ) ? ':' . $origin['port'] : '' )
			. ( $site['path'] ?? '' );
	}

	/**
	 * The port the site is served on at `$host`, or its `www.` spelling: the
	 * one its source gives, otherwise the stored Site Address's, as url_on()
	 * picks them.
	 *
	 * @param string $host A normalised host.
	 * @return string Empty for the scheme's default port.
	 */
	public static function port_on( $host ) {
		$listed = array_column( self::source_entries(), 'host', 'host' );
		$host   = isset( $listed[ $host ] ) ? $host : self::other_spelling( $host );
		return (string) wp_parse_url( self::url_on( $host, (string) get_option( 'home' ) ), PHP_URL_PORT );
	}

	/**
	 * The part of a per-domain transient's name that stands for `$host`:
	 * the first 12 hex characters of its md5, so that a long host keeps the
	 * name within WordPress's limit.
	 *
	 * @param string $host A normalised host.
	 * @return string
	 */
	public static function host_key( $host ) {
		return substr( md5( $host ), 0, 12 );
	}

	/**
	 * The main domain: the host of the site's stored Site Address. Stored, not
	 * home_url(): multilingual plugins filter home_url() to the language of the
	 * request.
	 *
	 * @return string A normalised host.
	 */
	public static function main_domain() {
		return self::normalise_host( (string) get_option( 'home' ) );
	}

	/**
	 * Whether a row has any field set, making it its own setup.
	 *
	 * @param array<string, string> $row A row of listed().
	 * @return bool
	 */
	public static function is_filled( $row ) {
		foreach ( self::FIELDS as $field ) {
			if ( '' !== (string) ( $row[ $field ] ?? '' ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The messages that refused the row of `$host` on the last save.
	 *
	 * @param string $host A host, as listed() keys it.
	 * @return string[]
	 */
	public static function errors_for( $host ) {
		$messages = array();
		foreach ( get_settings_errors( GTM_SERVER_SIDE_FIELD_DOMAINS ) as $error ) {
			if ( 0 === strpos( $error['code'], self::error_code_prefix( $host ) ) ) {
				$messages[] = $error['message'];
			}
		}
		return $messages;
	}

	/**
	 * Sanitizes the rows the General tab posts, as their option's
	 * sanitize_callback.
	 *
	 * The result is listed(), with the posted fields of each listed host
	 * that passes validation. A refused row keeps what it had and adds a
	 * settings error. A row posted with `delete` set to `yes` is removed if
	 * it has left its source, and keeps what it had if not. A host nobody
	 * lists is dropped, and a form that posts no rows keeps the stored ones.
	 * A site that has no rows and keeps the toggle off stores nothing: false,
	 * which update_option() sees as the missing option's value.
	 *
	 * @param mixed $posted What the form posted, host => fields.
	 * @return array<string, array<string, string>>|false
	 */
	public static function sanitize( $posted ) {
		$rows = self::listed();

		foreach ( is_array( $posted ) ? $posted : array() as $host => $fields ) {
			$host = self::normalise_host( (string) $host );
			if ( ! isset( $rows[ $host ] ) || ! is_array( $fields ) ) {
				continue;
			}
			if ( GTM_SERVER_SIDE_FIELD_VALUE_YES === ( $fields[ self::DELETE_FIELD ] ?? '' ) ) {
				if ( self::has_left_source( $host ) ) {
					unset( $rows[ $host ] );
				}
				continue;
			}
			$row    = self::row_from_form( $fields, $rows[ $host ]['source'] );
			$errors = self::validate( $row );
			foreach ( $errors as $rule => $message ) {
				add_settings_error(
					GTM_SERVER_SIDE_FIELD_DOMAINS,
					self::error_code_prefix( $host ) . $rule,
					/* translators: 1: a domain, 2: why its row was not saved. */
					sprintf( __( '%1$s: %2$s', 'gtm-server-side' ), esc_html( $host ), $message )
				);
			}
			if ( empty( $errors ) ) {
				$rows[ $host ] = $row;
			}
		}

		$toggle_on = GTM_SERVER_SIDE_FIELD_VALUE_YES === GTM_Server_Side_Helpers::get_option( GTM_SERVER_SIDE_FIELD_MULTI_DOMAIN_ENABLE );
		if ( ! $toggle_on && false === get_option( GTM_SERVER_SIDE_FIELD_DOMAINS ) ) {
			return false;
		}

		return $rows;
	}

	/**
	 * A host as rows are keyed and matched by: lowercase, without scheme,
	 * path, port or trailing dot, in punycode where the intl extension is
	 * loaded.
	 *
	 * @param string $value A host, or a URL.
	 * @return string
	 */
	public static function normalise_host( $value ) {
		$value = strtolower( trim( $value ) );
		if ( false !== strpos( $value, '://' ) ) {
			$value = (string) wp_parse_url( $value, PHP_URL_HOST );
		}
		$value = preg_replace( '#[/?\#].*$#', '', $value );
		$value = preg_replace( '#:\d*$#', '', $value );
		$value = rtrim( $value, '.' );
		if ( '' !== $value && function_exists( 'idn_to_ascii' ) ) {
			$ascii = idn_to_ascii( $value, IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46 );
			if ( false !== $ascii ) {
				$value = $ascii;
			}
		}
		return $value;
	}

	/**
	 * The stored rows, by host.
	 *
	 * @return array<string, array<string, string>>
	 */
	private static function stored() {
		$rows = get_option( GTM_SERVER_SIDE_FIELD_DOMAINS, array() );
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * The domains the source plugin lists now, host => source, without the
	 * main domain.
	 *
	 * @return array<string, string>
	 */
	private static function source_domains() {
		return array_column( self::source_entries(), 'source', 'host' );
	}

	/**
	 * The domains the source plugin lists now, without the main domain: each
	 * one's host, its source, and what the source lists it as, which may be a
	 * URL with a scheme and port.
	 *
	 * @return array<int, array{host: string, source: string, listed_as: string}>
	 */
	private static function source_entries() {
		$by_source = array(
			self::SOURCE_WPML           => self::wpml_domains(),
			self::SOURCE_POLYLANG       => self::polylang_domains(),
			self::SOURCE_TRANSLATEPRESS => self::translatepress_domains(),
		);
		$entries   = array();
		foreach ( $by_source as $source => $domains ) {
			foreach ( $domains as $listed_as ) {
				$listed_as = trim( $listed_as );
				$host      = self::normalise_host( $listed_as );
				if ( '' !== $host && ! self::is_main_domain( $host ) && ! isset( $entries[ $host ] ) ) {
					$entries[ $host ] = compact( 'host', 'source', 'listed_as' );
				}
			}
		}
		return array_values( $entries );
	}

	/**
	 * WPML's language domains, while it is active and gives each language
	 * its own domain. Read through WPML's documented `wpml_setting` filter,
	 * which returns the default while WPML is inactive. WPML keeps the
	 * domains of languages it no longer has active, so only active ones
	 * count, hidden ones included: the `wpml_active_languages` filter is the
	 * language switcher's and leaves hidden languages out.
	 *
	 * @return string[] Domains, as it stores them.
	 */
	private static function wpml_domains() {
		if ( self::WPML_NEGOTIATION_DOMAINS !== (int) apply_filters( 'wpml_setting', 0, 'language_negotiation_type' ) ) {
			return array();
		}
		$domains   = apply_filters( 'wpml_setting', array(), 'language_domains' );
		$sitepress = $GLOBALS['sitepress'] ?? null;
		$active    = is_object( $sitepress ) && method_exists( $sitepress, 'get_active_languages' ) ? $sitepress->get_active_languages() : null;
		if ( ! is_array( $domains ) || ! is_array( $active ) ) {
			return array();
		}
		$domains = array_intersect_key( $domains, $active );
		return array_map( 'strval', array_values( $domains ) );
	}

	/**
	 * Polylang's language domains, while it is active and sets the language
	 * from the domain.
	 *
	 * @return string[] Domains, as it stores them.
	 */
	private static function polylang_domains() {
		if ( ! defined( 'POLYLANG_VERSION' ) ) {
			return array();
		}
		$options = get_option( 'polylang' );
		if (
			! is_array( $options )
			|| self::POLYLANG_FORCE_LANG_DOMAINS !== (int) ( $options['force_lang'] ?? 0 )
			|| ! is_array( $options['domains'] ?? null )
		) {
			return array();
		}
		return array_map( 'strval', $options['domains'] );
	}

	/**
	 * TranslatePress's language domains, from its Multiple Domains add-on's
	 * `trp-multiple-domains` setting, while TranslatePress and that add-on
	 * are active: turning the add-on off keeps the setting.
	 *
	 * @return string[] Domains, as it stores them.
	 */
	private static function translatepress_domains() {
		if ( ! class_exists( 'TRP_Translate_Press' ) || ! class_exists( 'TRP_Multiple_Domains' ) ) {
			return array();
		}
		$settings = get_option( 'trp_settings' );
		$domains  = array();
		foreach ( (array) ( $settings['trp-multiple-domains'] ?? array() ) as $mapping ) {
			if ( is_array( $mapping ) && self::TRANSLATEPRESS_DOMAIN_ENABLED === ( $mapping['enabled'] ?? '' ) ) {
				$domains[] = (string) ( $mapping['domain'] ?? '' );
			}
		}
		return $domains;
	}

	/**
	 * Whether `$host` is the main domain, with or without `www.`.
	 *
	 * @param string $host A normalised host.
	 * @return bool
	 */
	public static function is_main_domain( $host ) {
		return self::without_www( $host ) === self::without_www( self::main_domain() );
	}

	/**
	 * The other spelling of `$host`: without its leading `www.`, or with one.
	 *
	 * @param string $host A normalised host.
	 * @return string
	 */
	public static function other_spelling( $host ) {
		return 0 === strpos( $host, 'www.' ) ? substr( $host, 4 ) : 'www.' . $host;
	}

	/**
	 * `$host` without a leading `www.`.
	 *
	 * @param string $host A normalised host.
	 * @return string
	 */
	private static function without_www( $host ) {
		return 0 === strpos( $host, 'www.' ) ? substr( $host, 4 ) : $host;
	}

	/**
	 * A row with every field empty.
	 *
	 * @param string $source The source plugin that lists its domain.
	 * @return array<string, string>
	 */
	private static function empty_row( $source ) {
		return array( 'source' => $source ) + array_fill_keys( self::FIELDS, '' );
	}

	/**
	 * A row from the fields the form posted for it.
	 *
	 * @param array<string, mixed> $fields The posted fields.
	 * @param string               $source The row's source, which the form never posts.
	 * @return array<string, string>
	 */
	private static function row_from_form( $fields, $source ) {
		$row = array( 'source' => $source );
		foreach ( self::FIELDS as $field ) {
			$row[ $field ] = trim( sanitize_text_field( (string) ( $fields[ $field ] ?? '' ) ) );
		}
		$row['cookie_keeper'] = GTM_Server_Side_Helpers::sanitize_bool( $row['cookie_keeper'] );
		return $row;
	}

	/**
	 * Why a row can't be saved, rule => message; empty when it can.
	 *
	 * @param array<string, string> $row A row from the form.
	 * @return array<string, string>
	 */
	private static function validate( $row ) {
		$errors = array();
		if ( self::is_filled( $row ) && '' === $row['web_container_id'] ) {
			$errors['web_container_id_required'] = __( 'a domain with its own setup needs a Web GTM ID.', 'gtm-server-side' );
		}
		if ( '' !== $row['web_identifier'] && '' === $row['web_container_url'] ) {
			$errors['web_identifier_needs_url'] = __( 'a Stape container ID needs this domain\'s own Server GTM container URL.', 'gtm-server-side' );
		}
		if ( GTM_SERVER_SIDE_FIELD_VALUE_YES === $row['cookie_keeper'] && ( '' === $row['web_container_url'] || '' === $row['web_identifier'] ) ) {
			$errors['cookie_keeper_needs_stape'] = __( 'Cookie Keeper needs this domain\'s own Server GTM container URL and Stape container ID.', 'gtm-server-side' );
		}
		return $errors;
	}

	/**
	 * The start of the code of every settings error about the row of `$host`.
	 *
	 * @param string $host A normalised host.
	 * @return string
	 */
	private static function error_code_prefix( $host ) {
		return GTM_SERVER_SIDE_FIELD_DOMAINS . '__' . $host . '__';
	}
}
