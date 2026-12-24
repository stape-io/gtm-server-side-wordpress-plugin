<?php
/**
 * Helper class.
 *
 * @since      2.0.0
 * @package    GTM_Server_Side
 * @subpackage GTM_Server_Side/includes
 */

defined( 'ABSPATH' ) || exit;

/**
 * Helper class.
 */
class GTM_Server_Side_Helpers {
	/**
	 * Enable or disable data layer ecommerce.
	 *
	 * @var bool
	 */
	private static $is_enable_data_layer_ecommerce;

	/**
	 * Enable or disable data layer user data.
	 *
	 * @var bool
	 */
	private static $is_enable_data_layer_user_data;

	/**
	 * Enable or disable data layer custom event name.
	 *
	 * @var bool
	 */
	private static $is_enable_data_layer_custom_event_name;

	/**
	 * Enable or disable webhook request.
	 *
	 * @var bool
	 */
	private static $is_enable_webhook;

	/**
	 * Enable or disable GTM exclude roles.
	 *
	 * @var bool
	 */
	private static $is_enable_gtm_exclude_roles;

	/**
	 * Get attr option.
	 *
	 * @param string $option The option ID.
	 * @param string $default Default value.
	 *
	 * @return mixed
	 */
	public static function get_option( $option, $default = false ) {
		return get_option( $option, $default );
	}

	/**
	 * Return option container placement
	 *
	 * @return string
	 */
	public static function get_option_container_placement() {
		return self::get_option( GTM_SERVER_SIDE_FIELD_PLACEMENT );
	}

	/**
	 * Return the raw Web GTM ID of the request's GTM setup (its domain row, or the default setup).
	 *
	 * @return string
	 */
	public static function get_raw_gtm_container_id() {
		return GTM_Server_Side_Domain_Resolver::setup()['web_container_id'];
	}

	/**
	 * Return the raw Server GTM container URL of the request's GTM setup.
	 *
	 * @return string
	 */
	public static function get_raw_gtm_container_url() {
		return GTM_Server_Side_Domain_Resolver::setup()['web_container_url'];
	}

	/**
	 * Return the raw Stape container ID of the request's GTM setup.
	 *
	 * @return string
	 */
	public static function get_raw_gtm_container_identifier() {
		return GTM_Server_Side_Domain_Resolver::setup()['web_identifier'];
	}

	/**
	 * Return data layer custom event name.
	 *
	 * @return string
	 */
	public static function get_data_layer_custom_event_name() {
		return self::get_option( GTM_SERVER_SIDE_FIELD_DATA_LAYER_CUSTOM_EVENT_NAME );
	}

	/**
	 * Return the custom loader of the request's GTM setup.
	 *
	 * @return string
	 */
	public static function get_gtm_custom_loader_from_api() {
		return GTM_Server_Side_Domain_Resolver::setup()['custom_loader'];
	}

	/**
	 * Send the response to the browser now, where PHP-FPM allows it, so that
	 * work left for shutdown, such as fetching the domain rows' loaders,
	 * doesn't keep the admin waiting.
	 *
	 * @return void
	 */
	public static function finish_response() {
		if ( function_exists( 'fastcgi_finish_request' ) ) {
			fastcgi_finish_request();
		}
	}

	/**
	 * Return why the last attempt to fetch the custom loader from the API failed.
	 *
	 * @return string  Empty string when it did not fail.
	 */
	public static function get_gtm_custom_loader_error() {
		return (string) self::get_option( GTM_SERVER_SIDE_GTM_CUSTOM_LOADER_ERROR, '' );
	}

	/**
	 * Return the raw same-origin proxy path (e.g. '/gtm/').
	 *
	 * @return string
	 */
	public static function get_raw_same_origin_path() {
		return (string) self::get_option( GTM_SERVER_SIDE_FIELD_SAME_ORIGIN_PATH );
	}

	/**
	 * Return the Stape same-origin API key.
	 *
	 * @return string
	 */
	public static function get_same_origin_api_key() {
		return (string) self::get_option( GTM_SERVER_SIDE_FIELD_SAME_ORIGIN_API_KEY );
	}

	/**
	 * Whether the same-origin proxy is enabled.
	 *
	 * @return bool
	 */
	public static function is_enable_same_origin() {
		return GTM_SERVER_SIDE_FIELD_VALUE_YES === self::get_option( GTM_SERVER_SIDE_FIELD_SAME_ORIGIN_ENABLE );
	}

	/**
	 * Whether all three same-origin settings are configured.
	 *
	 * @return bool
	 */
	public static function has_same_origin_settings() {
		return self::is_enable_same_origin()
			&& '' !== self::get_raw_same_origin_path()
			&& '' !== self::get_same_origin_api_key();
	}

	/**
	 * Parse a Stape API key into its component segments.
	 *
	 * Format: a0:a1:a2[:a3] where a3 is the TLD (defaults to 'io').
	 * Returns null when any of the first three segments are missing or empty.
	 *
	 * @param  string $key Raw API key.
	 * @return array|null  Indexed array [0..3] or null on parse failure.
	 */
	public static function parse_stape_api_key( $key ) {
		if ( ! preg_match( '/^([A-Za-z0-9.-]+):([A-Za-z0-9.-]+):([^:\s]+)(?::([A-Za-z0-9.-]+))?$/', trim( (string) $key ), $matches ) ) {
			return null;
		}

		return array(
			0 => $matches[1],
			1 => $matches[2],
			2 => $matches[3],
			3 => isset( $matches[4] ) ? $matches[4] : 'io',
		);
	}

	/**
	 * Derive the upstream sGTM endpoint URL from the API key.
	 *
	 * The API key is colon-separated: a0:a1:a2:a3 where the optional a3 is
	 * the TLD (defaults to 'io'). The endpoint is: https://a1.a0.stape.{tld}
	 *
	 * @return string  Empty string when the key is malformed.
	 */
	public static function get_same_origin_endpoint() {
		$parsed = self::parse_stape_api_key( self::get_same_origin_api_key() );
		if ( null === $parsed ) {
			return '';
		}

		return 'https://' . $parsed[1] . '.' . $parsed[0] . '.stape.' . $parsed[3];
	}

	/**
	 * Return the same-origin proxy path with a guaranteed leading slash.
	 *
	 * Use this wherever the path is assembled into a URL. The raw stored
	 * value is left untouched so the admin always sees what they typed.
	 *
	 * @return string
	 */
	public static function get_same_origin_path() {
		$path = self::get_raw_same_origin_path();
		if ( '' !== $path && '/' !== $path[0] ) {
			$path = '/' . $path;
		}
		return $path;
	}

	/**
	 * Absolute URL to the same-origin proxy path on this site.
	 *
	 * Built from home_url() so it reflects WordPress's canonical host, scheme
	 * and (sub-directory) path. Used directly as the connection-test target in
	 * the admin; its path is registered with Stape for the custom loader.
	 *
	 * @return string  Empty string when no path is configured.
	 */
	public static function get_same_origin_url() {
		if ( '' === self::get_raw_same_origin_path() ) {
			return '';
		}
		return home_url( self::get_same_origin_path() );
	}

	/**
	 * The Same Origin URL a page loads GTM from: the Proxy path on the
	 * current domain, with the site's scheme, port and sub-directory.
	 *
	 * @return string  Empty string when no path is configured.
	 */
	private static function get_current_domain_same_origin_url() {
		$url    = self::get_same_origin_url();
		$domain = GTM_Server_Side_Domain_Resolver::current_domain();
		if ( '' === $url || strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) ) === $domain ) {
			return $url;
		}
		return (string) preg_replace( '#^([a-z][a-z0-9+.-]*://)[^/:?\#]+#i', '${1}' . $domain, $url, 1 );
	}

	/**
	 * The port of the Site Address, which every listed domain is served on.
	 *
	 * @return string Empty when the Site Address names none.
	 */
	public static function get_home_port() {
		return (string) wp_parse_url( (string) get_option( 'home' ), PHP_URL_PORT );
	}

	/**
	 * Absolute path prefix the proxy answers on, as it appears in browser URLs.
	 *
	 * Taken from get_same_origin_url() so it carries the home path of a
	 * sub-directory install. Leading slash, no trailing slash.
	 *
	 * @return string  Empty string when no path is configured.
	 */
	public static function get_same_origin_base_path() {
		$path = rtrim( (string) wp_parse_url( self::get_same_origin_url(), PHP_URL_PATH ), '/' );

		if ( '' === $path ) {
			return '';
		}

		return '/' . ltrim( $path, '/' );
	}

	/**
	 * Inline script that keeps service worker registrations on the proxy path.
	 *
	 * Built from assets/src/service-worker-patch.ts, which explains what it does.
	 * After editing that, run `npm run build` and commit the rebuilt bundle.
	 *
	 * @return string  Script tag, or an empty string when same-origin is not
	 *                 configured or the built asset is unreadable.
	 */
	public static function get_same_origin_service_worker_patch() {
		$js = self::get_same_origin_service_worker_patch_js();

		return '' === $js ? '' : '<script>' . $js . '</script>';
	}

	/**
	 * The same patch without a script element, to place inside an existing one.
	 *
	 * @return string  Empty when same-origin is not configured or the built
	 *                 asset is unreadable.
	 */
	public static function get_same_origin_service_worker_patch_js() {
		if ( ! self::has_same_origin_settings() ) {
			return '';
		}

		$base_path = self::get_same_origin_base_path();
		if ( '' === $base_path ) {
			return '';
		}

		$script = self::get_inline_script( 'service-worker-patch.js' );
		if ( '' === $script ) {
			return '';
		}

		// The HEX flags keep a stray "<" from closing the script element.
		$base = wp_json_encode(
			$base_path . '/',
			JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
		);

		return 'window.gtmServerSideSameOriginBase=' . $base . ';' . $script;
	}

	/**
	 * Read a script the plugin prints inline, once per request.
	 *
	 * @param  string $name File name in assets/js.
	 * @return string  Its contents, or an empty string when it cannot be read.
	 */
	public static function get_inline_script( $name ) {
		static $cache = array();

		if ( ! isset( $cache[ $name ] ) ) {
			$file = GTM_SERVER_SIDE_PATH . 'assets/js/' . $name;

			// phpcs:ignore WordPress.WP.AlternativeFunctions
			$cache[ $name ] = is_readable( $file ) ? trim( (string) file_get_contents( $file ) ) : '';
		}

		return $cache[ $name ];
	}

	/**
	 * Whether the same-origin proxy path is live on this site.
	 *
	 * Mirrors the conditions under which the rewrite rule is registered, so it
	 * answers the same question the admin status check does: can this path be
	 * reached? The API key is deliberately not considered — it governs whether
	 * requests can be forwarded upstream, not whether the path resolves.
	 *
	 * @return bool
	 */
	public static function is_same_origin_path_active() {
		return self::is_enable_same_origin() && '' !== self::get_raw_same_origin_path();
	}

	/**
	 * Sanitize a same-origin path value.
	 * Trims whitespace; the trailing slash is preserved if the user included it.
	 * Rejects values that don't start with '/' and keeps the previously saved
	 * value instead, surfacing a settings error to the admin.
	 *
	 * @param  mixed $value Raw input value.
	 * @return string
	 */
	public static function sanitize_same_origin_path( $value ) {
		$value = trim( (string) $value );

		if ( '' === $value ) {
			return '';
		}

		// Drop any query/fragment if the user pasted it, and normalize duplicate slashes.
		$value = preg_replace( '/[?#].*$/', '', $value );
		$value = preg_replace( '#/+#', '/', $value );

		if ( ! preg_match( '#^/[^/\s]\S*$#', $value ) ) {
			add_settings_error(
				GTM_SERVER_SIDE_FIELD_SAME_ORIGIN_PATH,
				'gtm_server_side_same_origin_path_invalid',
				__( 'Same-origin proxy path must start with "/" and contain a path segment (e.g. /gtm). The previous value was kept.', GTM_SERVER_SIDE_TRANSLATION_DOMAIN )
			);
			return self::get_raw_same_origin_path();
		}

		return $value;
	}

	/**
	 * Return gtm exclude list roles.
	 *
	 * @return array
	 */
	public static function get_gtm_exclude_list_roles() {
		static $cache = null;

		if ( null !== $cache ) {
			return $cache;
		}

		$cache = self::get_option( GTM_SERVER_SIDE_FIELD_GTM_EXCLUDE_LIST_ROLES, array() );
		if ( ! is_array( $cache ) ) {
			$cache = array();
		}

		return $cache;
	}

	/**
	 * Check has gtm container identifier or not.
	 *
	 * @return bool
	 */
	public static function has_gtm_container_identifier() {
		return ! empty( self::get_raw_gtm_container_identifier() );
	}

	/**
	 * Check has gtm custom loader from api or not.
	 *
	 * @return bool
	 */
	public static function has_gtm_custom_loader_from_api() {
		return ! empty( self::get_gtm_custom_loader_from_api() );
	}

	/**
	 * Return filtering GTM web container ID (Web Google Tag Manager ID).
	 *
	 * @return string
	 */
	public static function get_gtm_container_id() {
		$container_id = self::get_raw_gtm_container_id();

		if ( ! self::has_gtm_container_identifier() ) {
			return $container_id;
		}

		$container_id = self::get_cache_field(
			GTM_Server_Side_Domain_Resolver::cache_key( GTM_SERVER_SIDE_FIELD_WEB_CONTAINER_ID ),
			function() use ( $container_id ) {
				$query_ends = array(
					'cgm=nmB',
					'asq=2',
					'tl=dr',
					'type=' . mb_substr( md5( self::get_raw_gtm_container_identifier() ), 0, 8 ),
					'sort=asc',
					'sort=desc',
				);
				$random_end = array_rand( $query_ends );
				$query_end  = $query_ends[ $random_end ];

				$container_params = array(
					'id=' . $container_id,
				);

				$container_id = sprintf(
					'%s=%s&%s',
					self::generate_random_string( 1, 8 ),
					urlencode( base64_encode( join( '&', $container_params ) ) ), //phpcs:ignore
					$query_end
				);

				return $container_id;
			}
		);

		return $container_id;
	}

	/**
	 * Return GTM web container url (Server GTM container URL).
	 *
	 * @return string
	 */
	public static function get_gtm_container_url() {
		if ( self::has_same_origin_settings() && self::has_gtm_custom_loader_from_api()) {
			return rtrim( self::get_current_domain_same_origin_url(), '/' );
		}

		$url = self::get_raw_gtm_container_url();

		if ( empty( $url ) ) {
			return 'https://www.googletagmanager.com';
		}
		
		return $url;
	}

	/**
	 * Return GTM identifier (Stape container identifier).
	 *
	 * @return string
	 */
	public static function get_gtm_container_identifier() {
		if ( self::has_same_origin_settings() ) {
			$parsed = self::parse_stape_api_key( self::get_same_origin_api_key() );
			return ( null !== $parsed ) ? $parsed[1] : 'gtm';
		}

		if ( ! self::has_gtm_container_identifier() ) {
			return 'gtm';
		}

		$identifier = self::get_cache_field(
			GTM_Server_Side_Domain_Resolver::cache_key( GTM_SERVER_SIDE_FIELD_WEB_IDENTIFIER ),
			function() {
				$raw_identifier = self::get_raw_gtm_container_identifier();
				$random_string  = self::generate_gtm_container_identifier_prefix( 1, 5 );
				$identifier     = $random_string . $raw_identifier;

				return $identifier;
			}
		);

		return $identifier;
	}

	/**
	 * Enable or disable data layer ecommerce.
	 *
	 * @return bool
	 */
	public static function is_enable_data_layer_ecommerce() {
		if ( null === static::$is_enable_data_layer_ecommerce ) {
			static::$is_enable_data_layer_ecommerce = GTM_SERVER_SIDE_FIELD_VALUE_YES === self::get_option( GTM_SERVER_SIDE_FIELD_DATA_LAYER_ECOMMERCE );
		}

		return static::$is_enable_data_layer_ecommerce;
	}

	/**
	 * Enable or disable data layer user data.
	 *
	 * @return bool
	 */
	public static function is_enable_data_layer_user_data() {
		if ( null === static::$is_enable_data_layer_user_data ) {
			static::$is_enable_data_layer_user_data = GTM_SERVER_SIDE_FIELD_VALUE_YES === self::get_option( GTM_SERVER_SIDE_FIELD_DATA_LAYER_USER_DATA );
		}

		return static::$is_enable_data_layer_user_data;
	}

	/**
	 * Enable or disable data layer custom event name.
	 *
	 * @return bool
	 */
	public static function is_enable_data_layer_custom_event_name() {
		if ( null === static::$is_enable_data_layer_custom_event_name ) {
			static::$is_enable_data_layer_custom_event_name = GTM_SERVER_SIDE_FIELD_VALUE_YES === self::get_data_layer_custom_event_name();
		}

		return static::$is_enable_data_layer_custom_event_name;
	}

	/**
	 * Enable or disable webhook request.
	 *
	 * @return bool
	 */
	public static function is_enable_webhook() {
		if ( null === static::$is_enable_webhook ) {
			static::$is_enable_webhook = GTM_SERVER_SIDE_FIELD_VALUE_YES === self::get_option( GTM_SERVER_SIDE_FIELD_WEBHOOKS_ENABLE );
		}

		return static::$is_enable_webhook;
	}

	/**
	 * Enable or disable cookie keeper.
	 *
	 * @return bool
	 */
	public static function is_enable_cookie_keeper() {
		return GTM_SERVER_SIDE_FIELD_VALUE_YES === GTM_Server_Side_Domain_Resolver::setup()['cookie_keeper'] && ! self::has_same_origin_settings();
	}

	/**
	 * Whether `_sbp` waits for marketing consent on the current domain.
	 *
	 * @return bool
	 */
	public static function is_enable_wait_for_marketing_consent() {
		return self::is_enable_cookie_keeper() && GTM_SERVER_SIDE_FIELD_VALUE_YES === self::get_option( GTM_SERVER_SIDE_FIELD_WAIT_FOR_MARKETING_CONSENT );
	}

	/**
	 * Enable or disable GTM exclude roles.
	 *
	 * @return bool
	 */
	public static function is_enable_gtm_exclude_roles() {
		if ( null === static::$is_enable_gtm_exclude_roles ) {
			static::$is_enable_gtm_exclude_roles = GTM_SERVER_SIDE_FIELD_VALUE_YES === self::get_option( GTM_SERVER_SIDE_FIELD_GTM_EXCLUDE_ROLES );
		}

		return static::$is_enable_gtm_exclude_roles;
	}

	/**
	 * Whether "Exclude GTM for user roles" lists a role of the logged-in user.
	 *
	 * @return bool
	 */
	public static function is_current_user_gtm_excluded() {
		if ( ! self::is_enable_gtm_exclude_roles() || ! is_user_logged_in() ) {
			return false;
		}

		return (bool) array_intersect( self::get_gtm_exclude_list_roles(), wp_get_current_user()->roles );
	}

	/**
	 * Check container placement is code or not.
	 *
	 * @return bool
	 */
	public static function is_enable_placement_code() {
		return GTM_SERVER_SIDE_FIELD_PLACEMENT_VALUE_CODE === self::get_option_container_placement();
	}

	/**
	 * Check container placement is GTM Consent or not.
	 *
	 * @return bool
	 */
	public static function is_enable_placement_gtm_consent() {
		return GTM_SERVER_SIDE_FIELD_PLACEMENT_VALUE_GTM_CONSENT === self::get_option_container_placement();
	}

	/**
	 * Whether the plugin itself prints GTM: neither GTM4WP nor "Disable" is chosen as its placement.
	 *
	 * @return bool
	 */
	public static function is_gtm_printed() {
		return self::is_enable_placement_code() || self::is_enable_placement_gtm_consent();
	}

	/**
	 * Return cust. match backfill date.
	 *
	 * @return string
	 */
	public static function get_cust_match_backfill_date() {
		$option = get_option( GTM_SERVER_SIDE_CUST_MATCH_BACKFILL_DATE, false );
		if ( ! $option ) {
			$option = wp_date( 'Y-m-d H:i:s' );
			update_option( GTM_SERVER_SIDE_CUST_MATCH_BACKFILL_DATE, $option, false );
		}

		return $option;
	}

	/**
	 * Return gtm server side api key.
	 *
	 * @return string
	 */
	public static function get_stape_container_api_key() {
		static $cache;

		if ( null !== $cache ) {
			return $cache;
		}

		$cache = self::get_option( GTM_SERVER_SIDE_FIELD_CUST_MATCH_CONTAINER_API_KEY, false );

		return $cache;
	}

	/**
	 * Set session.
	 *
	 * @param  mixed $name Name.
	 * @param  mixed $value Value.
	 * @return void
	 */
	public static function set_session( $name, $value ) {
		self::set_cookie(
			array(
				'name'     => $name,
				'value'    => $value,
				'secure'   => false,
				'samesite' => '',
			)
		);
	}

	/**
	 * Return session.
	 *
	 * @param  mixed $name Name.
	 * @param  mixed $default Default.
	 * @return mixed
	 */
	public static function get_session( $name, $default = null ) {
		if ( ! isset( $_COOKIE[ $name ] ) ) {
			return $default;
		}

		return filter_input( INPUT_COOKIE, $name, FILTER_DEFAULT );
	}

	/**
	 * Check exists session or not.
	 *
	 * @param  string $name Name.
	 * @param  mixed  $value Value.
	 * @return bool
	 */
	public static function exists_session( $name, $value ) {
		if ( ! isset( $_COOKIE[ $name ] ) ) {
			return false;
		}

		return $_COOKIE[ $name ] === $value;
	}

	/**
	 * Delete session.
	 *
	 * @param  string $name Name.
	 * @return void
	 */
	public static function delete_session( $name ) {
		if ( isset( $_COOKIE[ $name ] ) ) {
			self::delete_cookie( $name );
		}
	}

	/**
	 * Set cookie.
	 *
	 * @param  array $args Parameters.
	 * @return void
	 */
	public static function set_cookie( $args ) {
		$args = wp_parse_args(
			$args,
			self::get_default_cookie_options()
		);

		if ( version_compare( PHP_VERSION, '7.3.0', '>=' ) ) {
			$name  = $args['name'];
			$value = $args['value'];

			unset( $args['name'] );
			unset( $args['value'] );

			setcookie(
				$name,
				$value,
				$args,
			);
		} else {
			setcookie(
				$args['name'],
				$args['value'],
				$args['expires'],
				$args['path'],
				$args['domain'],
				$args['secure'],
				$args['httponly']
			);
		}
	}

	/**
	 * Delete cookie.
	 *
	 * @param  string $name Name.
	 * @return void
	 */
	public static function delete_cookie( $name ) {
		self::set_cookie(
			array(
				'name'    => $name,
				'value'   => '',
				'expires' => -1,
			)
		);
		unset( $_COOKIE[ $name ] );
	}

	/**
	 * Set `_sbp`, unless the visitor already has it.
	 *
	 * @return void
	 */
	public static function add_cookie_keeper_cookie() {
		if ( ! empty( $_COOKIE[ GTM_SERVER_SIDE_COOKIE_KEEPER_NAME ] ) ) {
			return;
		}

		self::set_cookie(
			array(
				'name'    => GTM_SERVER_SIDE_COOKIE_KEEPER_NAME,
				'value'   => md5( wp_rand( PHP_INT_MIN, PHP_INT_MAX ) . '|' . filter_input( INPUT_SERVER, 'HTTP_USER_AGENT', FILTER_DEFAULT ) . '|' . time() ),
				'expires' => time() + ( YEAR_IN_SECONDS * 2 ),
			)
		);
	}

	/**
	 * The cookie domain and each domain above it, down to two labels.
	 *
	 * @return string[]
	 */
	private static function cookie_domain_and_parents() {
		return self::domain_and_parents( self::get_default_cookie_options()['domain'] );
	}

	/**
	 * Every domain the visitor can have `_sbp` on, whatever the settings were.
	 *
	 * @return string[]
	 */
	public static function possible_cookie_domains() {
		$domains = self::cookie_domain_and_parents();
		$host    = GTM_Server_Side_Domain_Resolver::host_header();
		if ( '' !== $host ) {
			$domains = array_merge( $domains, self::domain_and_parents( '.' . $host ) );
		}
		return array_values( array_unique( $domains ) );
	}

	/**
	 * A cookie domain and each domain above it, down to two labels.
	 *
	 * @param  string $domain Domain with a leading dot.
	 * @return string[]
	 */
	private static function domain_and_parents( $domain ) {
		$domains = array( $domain );
		$labels  = explode( '.', ltrim( $domain, '.' ) );
		while ( count( $labels ) > 2 ) {
			array_shift( $labels );
			$domains[] = '.' . implode( '.', $labels );
		}
		return $domains;
	}

	/**
	 * Return default cookie options.
	 *
	 * @return array
	 */
	private static function get_default_cookie_options() {
		return array(
			'name'     => '',
			'value'    => '',
			'expires'  => 0,
			'path'     => '/',
			'domain'   => '.' . GTM_Server_Side_Domain_Resolver::cookie_domain(),
			'secure'   => true,
			'httponly' => false,
			'samesite' => 'lax',
		);
	}

	/**
	 * Delete cookie using javascript, on the cookie domain and every domain
	 * above it: a flag the main domain or a domain's non-www spelling set
	 * reaches this page too, and must not fire again on the next one.
	 *
	 * @param  string $name Name.
	 * @return void
	 */
	public static function javascript_delete_cookie( $name ) {
		$options = self::get_default_cookie_options();
		$domains = self::cookie_domain_and_parents();
		?>
			<script>
				<?php foreach ( $domains as $domain ) : ?>
				document.cookie = '<?php echo esc_attr( $name ); ?>=; max-age=-1; path=<?php echo esc_attr( $options['path'] ); ?>; domain=<?php echo esc_attr( $domain ); ?>;';
				<?php endforeach; ?>
			</script>
		<?php
	}

	/**
	 * Print a data layer event, after clearing the previous ecommerce object.
	 *
	 * Only a GTM snippet creates dataLayer, and none is printed with placement
	 * "Disable" or for an excluded role, so the push creates it if missing: a
	 * GTM loaded later reads what is already there.
	 *
	 * @param  array $data_layer Event.
	 * @return void
	 */
	public static function print_data_layer_event( $data_layer ) {
		?>
		<script type="text/javascript">
			window.dataLayer = window.dataLayer || [];
			dataLayer.push( { ecommerce: null } );
			dataLayer.push(<?php echo self::array_to_json( $data_layer ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>);
		</script>
		<?php
	}

	/**
	 * Sanitize bool.
	 *
	 * @param  string $value Bool.
	 * @return string
	 */
	public static function sanitize_bool( $value ) {
		return 'yes' === $value ? 'yes' : '';
	}

	/**
	 * Check if GTM plugin is enabled.
	 *
	 * @return bool
	 */
	public static function is_plugin_gtm4wp_enabled() {
		self::include_functions_plugin();

		return is_plugin_active( 'duracelltomi-google-tag-manager/duracelltomi-google-tag-manager-for-wordpress.php' );
	}

	/**
	 * Check if WooCommerce plugin is enabled.
	 *
	 * @return bool
	 */
	public static function is_plugin_wc_enabled() {
		self::include_functions_plugin();

		return is_plugin_active( 'woocommerce/woocommerce.php' );
	}

	/**
	 * Include functions plugin
	 *
	 * @return void
	 */
	private static function include_functions_plugin() {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
	}

	/**
	 * Return maybe in json format or not
	 *
	 * @param  mixed $data Data.
	 * @return mixed
	 */
	public static function array_to_json( $data ) {
		return wp_json_encode( $data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION );
	}

	/**
	 * Send request to webhook.
	 *
	 * @param  array $body post data.
	 * @return array|false|WP_Error The response or WP_Error on failure.
	 */
	public static function send_webhook_request( $body ) {
		$container_url = self::get_option( GTM_SERVER_SIDE_FIELD_WEBHOOKS_CONTAINER_URL );
		if ( empty( $container_url ) ) {
			return false;
		}

		return wp_remote_post(
			$container_url,
			array(
				'headers' => array(
					'cache-control'       => 'no-cache',
					'content-type'        => 'application/json',
					'x-stape-app-version' => get_gtm_server_side_version(),
				),
				'body'    => wp_json_encode( $body ),
			)
		);
	}

	/**
	 * Return data layer event name.
	 *
	 * @param  string $event_name Event name.
	 * @return string
	 */
	public static function get_data_layer_event_name( $event_name ) {
		if ( self::is_enable_data_layer_custom_event_name() ) {
			return $event_name . GTM_SERVER_SIDE_DATA_LAYER_CUSTOM_EVENT_NAME;
		}
		return $event_name;
	}

	/**
	 * Return request cookies.
	 *
	 * @return array
	 */
	public static function get_request_cookies() {
		$request_cookies = array(
			'_fbp'                       => filter_input( INPUT_COOKIE, '_fbp', FILTER_DEFAULT ),
			'_fbc'                       => filter_input( INPUT_COOKIE, '_fbc', FILTER_DEFAULT ),
			'FPGCLAW'                    => filter_input( INPUT_COOKIE, 'FPGCLAW', FILTER_DEFAULT ),
			'_gcl_aw'                    => filter_input( INPUT_COOKIE, '_gcl_aw', FILTER_DEFAULT ),
			'ttclid'                     => filter_input( INPUT_COOKIE, 'ttclid', FILTER_DEFAULT ),
			'_dcid'                      => filter_input( INPUT_COOKIE, '_dcid', FILTER_DEFAULT ),
			'FPID'                       => filter_input( INPUT_COOKIE, 'FPID', FILTER_DEFAULT ),
			'FPLC'                       => filter_input( INPUT_COOKIE, 'FPLC', FILTER_DEFAULT ),
			'_ttp'                       => filter_input( INPUT_COOKIE, '_ttp', FILTER_DEFAULT ),
			'FPGCLGB'                    => filter_input( INPUT_COOKIE, 'FPGCLGB', FILTER_DEFAULT ),
			'li_fat_id'                  => filter_input( INPUT_COOKIE, 'li_fat_id', FILTER_DEFAULT ),
			'taboola_cid'                => filter_input( INPUT_COOKIE, 'taboola_cid', FILTER_DEFAULT ),
			'outbrain_cid'               => filter_input( INPUT_COOKIE, 'outbrain_cid', FILTER_DEFAULT ),
			'impact_cid'                 => filter_input( INPUT_COOKIE, 'impact_cid', FILTER_DEFAULT ),
			'_epik'                      => filter_input( INPUT_COOKIE, '_epik', FILTER_DEFAULT ),
			'_scid'                      => filter_input( INPUT_COOKIE, '_scid', FILTER_DEFAULT ),
			'_scclid'                    => filter_input( INPUT_COOKIE, '_scclid', FILTER_DEFAULT ),
			'_uetmsclkid'                => filter_input( INPUT_COOKIE, '_uetmsclkid', FILTER_DEFAULT ),
			'_ga'                        => filter_input( INPUT_COOKIE, '_ga', FILTER_DEFAULT ),
			'euconsent-v2'               => filter_input( INPUT_COOKIE, 'euconsent-v2', FILTER_DEFAULT ),
			'addtl_consent'              => filter_input( INPUT_COOKIE, 'addtl_consent', FILTER_DEFAULT ),
			'usprivacy'                  => filter_input( INPUT_COOKIE, 'usprivacy', FILTER_DEFAULT ),
			'OptanonConsent'             => filter_input( INPUT_COOKIE, 'OptanonConsent', FILTER_DEFAULT ),
			'CookieConsent'              => filter_input( INPUT_COOKIE, 'CookieConsent', FILTER_DEFAULT ),
			'didomi_token'               => filter_input( INPUT_COOKIE, 'didomi_token', FILTER_DEFAULT ),
			'didomi_dcs'                 => filter_input( INPUT_COOKIE, 'didomi_dcs', FILTER_DEFAULT ),
			'axeptio_cookies'            => filter_input( INPUT_COOKIE, 'axeptio_cookies', FILTER_DEFAULT ),
			'axeptio_authorized_vendors' => filter_input( INPUT_COOKIE, 'axeptio_authorized_vendors', FILTER_DEFAULT ),
			'cookieyes-consent'          => filter_input( INPUT_COOKIE, 'cookieyes-consent', FILTER_DEFAULT ),
			'complianz_consent_status'   => filter_input( INPUT_COOKIE, 'complianz_consent_status', FILTER_DEFAULT ),
			'borlabs-cookie'             => filter_input( INPUT_COOKIE, 'borlabs-cookie', FILTER_DEFAULT ),
			'uc_settings'                => filter_input( INPUT_COOKIE, 'uc_settings', FILTER_DEFAULT ),
		);

		if ( ! empty( $_COOKIE ) ) {
			$filtered_cookies = array_filter(
				$_COOKIE,
				function( $key ) {
					if ( preg_match( '/^_ga_.+/', $key ) ) {
						return true;
					}

					if ( 0 === strpos( $key, '_iub_cs-' ) ) {
						return true;
					}

					if ( 0 === strpos( $key, 'cmplz_' ) ) {
						return true;
					}

					return false;
				},
				ARRAY_FILTER_USE_KEY
			);

			$request_cookies = array_merge( $request_cookies, $filtered_cookies );
		}

		$request_cookies = array_filter( $request_cookies );

		return $request_cookies;
	}

	/**
	 * Return generated prefix for GTM container identifier.
	 *
	 * @param  int $min_length Min length.
	 * @param  int $max_length Max length.
	 * @return string
	 */
	public static function generate_gtm_container_identifier_prefix( $min_length, $max_length ) {
		$max_attempts = 1000;

		do {
			$random_string = self::generate_random_string( $min_length, $max_length );
			$valid         = ! preg_match( '/(kp|gt)$/i', $random_string );

			if ( $valid || --$max_attempts <= 0 ) {
				break;
			}
		} while ( true );

		return $random_string;
	}

	/**
	 * Return generated random string.
	 *
	 * @param  int $min_length Min length.
	 * @param  int $max_length Max length.
	 * @return string
	 */
	public static function generate_random_string( $min_length, $max_length ) {
		$characters = '0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ';
		$length     = wp_rand( $min_length, $max_length );

		$random_string = '';
		for ( $i = 0; $i < $length; $i++ ) {
			$random_string .= $characters[ wp_rand( 0, strlen( $characters ) - 1 ) ];
		}

		return $random_string;
	}

	/**
	 * Return field from cahce.
	 *
	 * @param  string   $key      Cache key.
	 * @param  callable $callback callback.
	 * @return string
	 */
	public static function get_cache_field( $key, $callback ) {
		$key   = $key . '__generated';
		$cache = get_transient( $key );
		if ( false !== $cache ) {
			return $cache;
		}

		$value = call_user_func( $callback );
		set_transient( $key, $value, YEAR_IN_SECONDS );

		return $value;
	}

	/**
	 * Delete field from cahce.
	 *
	 * @param  string $key Cache key.
	 * @return void
	 */
	public static function delete_cache_field( $key ) {
		delete_transient( $key . '__generated' );
	}
}
