<?php
/**
 * Customer Loader Handler.
 *
 * @package    GTM_Server_Side
 * @subpackage GTM_Server_Side/includes
 * @since      2.0.0
 */

defined( 'ABSPATH' ) || exit;

/**
 * Customer Loader Handler.
 */
class GTM_Server_Side_Customer_Loader_Handler {
	use GTM_Server_Side_Singleton;

	/** The custom-loader endpoint, with %s for the Stape container ID. */
	const GLOBAL_API_URL = 'https://api.app.stape.io/api/v2/container/%s/custom-loader';

	/** The EU endpoint, asked when the global one answers 404. */
	const EU_API_URL = 'https://api.app.eu.stape.io/api/v2/container/%s/custom-loader';

	/**
	 * Fetch the loader from the API and store it, or store the reason it
	 * could not be fetched for the settings page.
	 *
	 * @return bool Whether a loader was stored.
	 */
	public function refresh() {
		$entry = $this->loader_entry( $this->send_data() );

		if ( '' === $entry['js'] ) {
			delete_option( GTM_SERVER_SIDE_GTM_CUSTOM_LOADER_FROM_API );
			update_option( GTM_SERVER_SIDE_GTM_CUSTOM_LOADER_ERROR, $entry['error'], false );
			return false;
		}

		update_option( GTM_SERVER_SIDE_GTM_CUSTOM_LOADER_FROM_API, $entry['js'] );
		delete_option( GTM_SERVER_SIDE_GTM_CUSTOM_LOADER_ERROR );
		return true;
	}

	/**
	 * The loader a fetch returned, or the reason it failed with an empty
	 * loader.
	 *
	 * @param array|WP_Error $result What send_data() or send_batch() returned for one loader.
	 * @return array{js: string, error: string}
	 */
	public function loader_entry( $result ) {
		if ( ! is_wp_error( $result ) && empty( $result['body']['jsCode'] ) ) {
			$result = new WP_Error( 'stape_api_no_loader', 'Stape API returned no loader.' );
		}

		if ( is_wp_error( $result ) ) {
			return array(
				'js'    => '',
				'error' => $this->get_error_reason( $result ),
			);
		}

		return array(
			'js'    => (string) $result['body']['jsCode'],
			'error' => '',
		);
	}

	/**
	 * Send data.
	 *
	 * @return array|WP_Error
	 */
	public function send_data() {
		$request_context = $this->get_request_context();
		if ( is_wp_error( $request_context ) ) {
			return $request_context;
		}

		$global_url = sprintf(
			self::GLOBAL_API_URL,
			rawurlencode( $request_context['identifier'] )
		);

		$response = $this->request_custom_loader( $global_url, $request_context['data'] );

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$status_code = (int) wp_remote_retrieve_response_code( $response );

		/**
		 * Retry only on 404.
		 */
		if ( 404 === $status_code ) {
			$eu_url = sprintf(
				self::EU_API_URL,
				rawurlencode( $request_context['identifier'] )
			);

			$response = $this->request_custom_loader( $eu_url, $request_context['data'] );

			if ( is_wp_error( $response ) ) {
				return $response;
			}
		}

		return $this->parse_response( $response, $request_context['data'] );
	}

	/**
	 * Fetch several loaders in parallel: one batch to the global API, then
	 * one batch to the EU API for the loaders it answered with a 404.
	 *
	 * @param array<string, array|WP_Error> $contexts Request contexts by key, as get_row_request_context() builds them.
	 * @return array<string, array|WP_Error> What send_data() would return for each key.
	 */
	public function send_batch( array $contexts ) {
		$results = array();
		$pending = array();
		foreach ( $contexts as $key => $context ) {
			if ( is_wp_error( $context ) ) {
				$results[ $key ] = $context;
			} else {
				$pending[ $key ] = $context;
			}
		}

		$responses = $this->post_batch( self::GLOBAL_API_URL, $pending );

		$not_found = array();
		foreach ( $responses as $key => $response ) {
			if ( ! is_wp_error( $response ) && 404 === (int) wp_remote_retrieve_response_code( $response ) ) {
				$not_found[ $key ] = $pending[ $key ];
			}
		}
		if ( $not_found ) {
			$responses = array_replace( $responses, $this->post_batch( self::EU_API_URL, $not_found ) );
		}

		foreach ( $responses as $key => $response ) {
			$results[ $key ] = is_wp_error( $response ) ? $response : $this->parse_response( $response, $pending[ $key ]['data'] );
		}

		return $results;
	}

	/**
	 * POST every request context to its loader URL at once, the way
	 * wp_remote_post() sends one: its filters and actions run for each
	 * request, so a `pre_http_request` filter can still answer one.
	 *
	 * @param string                       $url_format The loader URL, with %s for the Stape container ID.
	 * @param array<string, array>         $contexts   Request contexts by key.
	 * @return array<string, array|WP_Error> The response of each key, as wp_remote_post() returns it.
	 */
	private function post_batch( $url_format, array $contexts ) {
		$responses = array();
		$requests  = array();
		$sent      = array();
		foreach ( $contexts as $key => $context ) {
			$url  = sprintf( $url_format, rawurlencode( $context['identifier'] ) );
			$args = apply_filters(
				'http_request_args',
				array(
					'method'          => 'POST',
					'timeout'         => 20,
					'redirection'     => 5,
					'httpversion'     => '1.0',
					'user-agent'      => apply_filters( 'http_headers_useragent', 'WordPress/' . get_bloginfo( 'version' ) . '; ' . get_bloginfo( 'url' ), $url ),
					'blocking'        => true,
					'headers'         => array(
						'accept'       => '*/*',
						'content-type' => 'application/json',
					),
					'cookies'         => array(),
					'body'            => wp_json_encode( $context['data'] ),
					'sslverify'       => true,
					'sslcertificates' => ABSPATH . WPINC . '/certificates/ca-bundle.crt',
					'stream'          => false,
					'filename'        => null,
				),
				$url
			);

			$pre = apply_filters( 'pre_http_request', false, $args, $url );
			if ( false !== $pre ) {
				$responses[ $key ] = $pre;
				continue;
			}

			if ( _wp_http_get_object()->block_request( $url ) ) {
				/* translators: %s: URL to which the HTTP request was blocked. */
				$responses[ $key ] = new WP_Error( 'http_request_not_executed', sprintf( __( 'User has blocked requests through HTTP to the URL: %s.' ), $url ) ); // phpcs:ignore WordPress.WP.I18n.MissingArgDomain -- WordPress's own message, as WP_Http::request() gives it.
				do_action( 'http_api_debug', $responses[ $key ], 'response', 'Requests', $args, $url );
				continue;
			}

			$sent[ $key ]     = array( $url, $args );
			$requests[ $key ] = array(
				'url'     => $url,
				'headers' => $this->request_headers( $url, $args ),
				'data'    => $args['body'],
				'type'    => $args['method'],
				'options' => $this->requests_options( $url, $args ),
			);
		}

		if ( ! $requests ) {
			return $responses;
		}

		$requests_class = class_exists( '\WpOrg\Requests\Requests' ) ? '\WpOrg\Requests\Requests' : 'Requests';
		mbstring_binary_safe_encoding();
		try {
			$results = $requests_class::request_multiple( $requests );
		} catch ( Exception $e ) {
			$results = array_fill_keys( array_keys( $requests ), $e );
		}
		reset_mbstring_encoding();

		foreach ( $sent as $key => list( $url, $args ) ) {
			$result = $results[ $key ] ?? null;
			if ( is_object( $result ) && ! $result instanceof Exception ) {
				$http_response             = new WP_HTTP_Requests_Response( $result );
				$response                  = $http_response->to_array();
				$response['http_response'] = $http_response;
			} else {
				$response = new WP_Error( 'http_request_failed', $result instanceof Exception ? $result->getMessage() : 'No response.' );
			}

			do_action( 'http_api_debug', $response, 'response', $requests_class, $args, $url );
			$responses[ $key ] = is_wp_error( $response ) ? $response : apply_filters( 'http_response', $response, $args, $url );
		}

		return $responses;
	}

	/**
	 * The headers of one request, with its cookies, set the way
	 * WP_Http::request() sets them: Requests::request_multiple() sends no
	 * cookie jar of its own.
	 *
	 * @param string $url  URL.
	 * @param array  $args Request arguments, after `http_request_args`.
	 * @return array<string, string>
	 */
	private function request_headers( $url, $args ) {
		$headers = is_array( $args['headers'] ) ? $args['headers'] : WP_Http::processHeaders( $args['headers'] )['headers'];
		if ( ! empty( $args['cookies'] ) ) {
			$data    = $args['body'];
			$type    = $args['method'];
			$options = array();
			WP_Http::normalize_cookies( $args['cookies'] )->before_request( $url, $headers, $data, $type, $options );
		}
		return $headers;
	}

	/**
	 * The Requests options of one request, set the way WP_Http::request()
	 * sets them.
	 *
	 * @param string $url  URL.
	 * @param array  $args Request arguments, after `http_request_args`.
	 * @return array
	 */
	private function requests_options( $url, $args ) {
		$options = array(
			'timeout'     => $args['timeout'],
			'useragent'   => $args['user-agent'],
			'blocking'    => true,
			'hooks'       => new WP_HTTP_Requests_Hooks( $url, $args ),
			'redirects'   => $args['redirection'],
			'data_format' => 'body',
			'verify'      => apply_filters( 'https_ssl_verify', $args['sslverify'] ? $args['sslcertificates'] : false, $url ),
		);
		if ( ! $args['sslverify'] ) {
			$options['verifyname'] = false;
		}
		$options['hooks']->register( 'requests.before_redirect', array( 'WP_Http', 'browser_redirect_compatibility' ) );
		$options['hooks']->register( 'curl.before_multi_add', self::before_send( $options ) );

		$proxy = new WP_HTTP_Proxy();
		if ( $proxy->is_enabled() && $proxy->send_through_proxy( $url ) ) {
			$proxy_class        = class_exists( '\WpOrg\Requests\Proxy\Http' ) ? '\WpOrg\Requests\Proxy\Http' : 'Requests_Proxy_HTTP';
			$options['proxy']   = new $proxy_class( $proxy->host() . ':' . $proxy->port() );
			if ( $proxy->use_authentication() ) {
				$options['proxy']->use_authentication = true;
				$options['proxy']->user               = $proxy->username();
				$options['proxy']->pass               = $proxy->password();
			}
		}

		return $options;
	}

	/**
	 * What cURL's single request does to its handle before sending it, and
	 * request_multiple() leaves out: the `curl.before_send` hook, where the
	 * proxy is set, then `verify` and `verifyname`. See Curl::request() and
	 * Curl::get_subrequest_handle() in Requests.
	 *
	 * @param array $options The request's Requests options; `proxy` registers on its hooks later.
	 * @return Closure A `curl.before_multi_add` callback.
	 */
	private static function before_send( $options ) {
		$hooks      = $options['hooks'];
		$verify     = $options['verify'];
		$verifyname = $options['verifyname'] ?? true;
		return static function ( &$handle ) use ( $hooks, $verify, $verifyname ) {
			$hooks->dispatch( 'curl.before_send', array( &$handle ) );
			// phpcs:disable WordPress.WP.AlternativeFunctions.curl_curl_setopt
			if ( false === $verify ) {
				curl_setopt( $handle, CURLOPT_SSL_VERIFYHOST, 0 );
				curl_setopt( $handle, CURLOPT_SSL_VERIFYPEER, 0 );
			} elseif ( is_string( $verify ) ) {
				curl_setopt( $handle, CURLOPT_CAINFO, $verify );
			}
			if ( false === $verifyname ) {
				curl_setopt( $handle, CURLOPT_SSL_VERIFYHOST, 0 );
			}
			// phpcs:enable
		};
	}

	/**
	 * Execute custom loader request.
	 *
	 * @param string $url  Endpoint URL.
	 * @param array  $data Request data.
	 *
	 * @return array|WP_Error
	 */
	private function request_custom_loader( $url, $data ) {
		return wp_remote_post(
			$url,
			array(
				'headers' => array(
					'accept'       => '*/*',
					'content-type' => 'application/json',
				),
				'body'    => wp_json_encode( $data ),
				'timeout' => 20,
			)
		);
	}

	/**
	 * Build custom-loader request context for current mode.
	 *
	 * @return array|WP_Error
	 */
	private function get_request_context() {
		if ( GTM_Server_Side_Helpers::has_same_origin_settings() ) {
			return $this->get_same_origin_request_context();
		}

		return $this->get_default_request_context();
	}

	/**
	 * Build custom-loader request context for the default mode.
	 *
	 * @return array|WP_Error
	 */
	private function get_default_request_context() {
		return $this->get_direct_request_context(
			GTM_Server_Side_Helpers::get_raw_gtm_container_identifier(),
			GTM_Server_Side_Helpers::get_raw_gtm_container_id(),
			GTM_Server_Side_Helpers::get_raw_gtm_container_url(),
			GTM_Server_Side_Helpers::is_enable_cookie_keeper()
		);
	}

	/**
	 * Build the custom-loader request context of a domain row: in Same Origin
	 * mode through the Container API key, for the row's own host and Web GTM
	 * ID; otherwise from its own Server GTM container URL.
	 *
	 * @param array<string, string> $row  A stored domain row.
	 * @param string                $host The row's host, as stored.
	 * @return array|WP_Error
	 */
	public function get_row_request_context( $row, $host ) {
		if ( GTM_Server_Side_Helpers::has_same_origin_settings() ) {
			return $this->get_proxy_request_context( (string) ( $row['web_container_id'] ?? '' ), self::with_home_port( $host ) );
		}

		return $this->get_direct_request_context(
			(string) ( $row['web_identifier'] ?? '' ),
			(string) ( $row['web_container_id'] ?? '' ),
			(string) ( $row['web_container_url'] ?? '' ),
			GTM_SERVER_SIDE_FIELD_VALUE_YES === ( $row['cookie_keeper'] ?? '' )
		);
	}

	/**
	 * Build the custom-loader request context of a setup that loads from its
	 * Server GTM container URL.
	 *
	 * @param string $gtm_container_identifier Stape container ID.
	 * @param string $gtm_container_id         Web GTM ID.
	 * @param string $gtm_container_url        Server GTM container URL.
	 * @param bool   $cookie_keeper            Whether Cookie Keeper applies.
	 * @return array|WP_Error
	 */
	private function get_direct_request_context( $gtm_container_identifier, $gtm_container_id, $gtm_container_url, $cookie_keeper ) {
		if ( empty( $gtm_container_identifier ) ) {
			return new WP_Error( 'missing_container_identifier', 'GTM Container Identifier is missing.' );
		}

		if ( empty( $gtm_container_id ) ) {
			return new WP_Error( 'missing_container_id', 'GTM Container ID is missing.' );
		}

		if ( empty( $gtm_container_url ) ) {
			return new WP_Error( 'missing_container_url', 'GTM Container URL is missing.' );
		}

		$data = array(
			'webGtmId'            => $gtm_container_id,
			'domain'              => '',
			'source'              => 'wordpress',
			'dataLayerObjectName' => 'dataLayer',
		);

		$parsed_url = wp_parse_url( $gtm_container_url );

		if ( ! empty( $parsed_url['host'] ) ) {
			$data['domain'] = $parsed_url['host'];
		}

		if ( ! empty( $parsed_url['path'] ) ) {
			$data['sameOriginPath'] = $parsed_url['path'];
		}

		if ( $cookie_keeper ) {
			$data['userIdentifierType']  = 'cookie';
			$data['userIdentifierValue'] = GTM_SERVER_SIDE_COOKIE_KEEPER_NAME;
		}

		return array(
			'identifier' => $gtm_container_identifier,
			'data'       => $data,
		);
	}

	/**
	 * Build custom-loader request context for same-origin mode.
	 *
	 * The domain is the stored main domain's, not home_url()'s: a visit to
	 * a listed domain can start the cron, and a multilingual plugin may filter
	 * home_url() to that domain.
	 *
	 * @return array|WP_Error
	 */
	private function get_same_origin_request_context() {
		$host = (string) wp_parse_url( (string) get_option( 'home' ), PHP_URL_HOST );

		return $this->get_proxy_request_context( GTM_Server_Side_Helpers::get_raw_gtm_container_id(), '' === $host ? '' : self::with_home_port( $host ) );
	}

	/**
	 * A host as the Stape API takes it for the loader's domain: with the
	 * Site Address's port, which every listed domain is served on.
	 *
	 * @param string $host A host without a port.
	 * @return string
	 */
	private static function with_home_port( $host ) {
		$port = GTM_Server_Side_Helpers::get_home_port();
		return '' === $port ? $host : $host . ':' . $port;
	}

	/**
	 * Build the custom-loader request context of a setup that loads through
	 * the Same Origin proxy: the Container API key's container, the site-wide
	 * Proxy path, and this setup's Web GTM ID and domain.
	 *
	 * @param string $gtm_container_id Web GTM ID.
	 * @param string $domain           The domain the loader is served on.
	 * @return array|WP_Error
	 */
	private function get_proxy_request_context( $gtm_container_id, $domain ) {
		$api_key = GTM_Server_Side_Helpers::get_same_origin_api_key();
		if ( '' === trim( $api_key ) ) {
			return new WP_Error( 'missing_same_origin_api_key', 'Stape same-origin API key is missing.' );
		}

		$parsed = GTM_Server_Side_Helpers::parse_stape_api_key( $api_key );
		if ( null === $parsed ) {
			return new WP_Error( 'invalid_same_origin_api_key', 'Stape same-origin API key format is invalid.' );
		}

		if ( empty( $gtm_container_id ) ) {
			return new WP_Error( 'missing_container_id', 'GTM Container ID is missing.' );
		}

		// The API rejects a path with a trailing slash.
		$data = array(
			'webGtmId'            => $gtm_container_id,
			'domain'              => $domain,
			'sameOriginPath'      => GTM_Server_Side_Helpers::get_same_origin_base_path(),
			'source'              => 'wordpress',
			'dataLayerObjectName' => 'dataLayer',
		);

		return array(
			'identifier' => $parsed[1],
			'data'       => $data,
		);
	}

	/**
	 * Parse API response.
	 *
	 * @param array $response Response.
	 * @param array $request  Original request.
	 *
	 * @return array|WP_Error
	 */
	private function parse_response( $response, $request ) {
		$status_code = (int) wp_remote_retrieve_response_code( $response );
		$raw_body    = (string) wp_remote_retrieve_body( $response );

		if ( $status_code < 200 || $status_code >= 300 ) {
			return new WP_Error(
				'stape_api_http_error',
				sprintf( 'Stape API error. HTTP %d.', $status_code ),
				array(
					'status_code' => $status_code,
					'body'        => $raw_body,
					'request'     => $request,
				)
			);
		}

		$decoded = json_decode( $raw_body, true );

		if ( JSON_ERROR_NONE !== json_last_error() || ! is_array( $decoded ) ) {
			return new WP_Error(
				'stape_api_invalid_json',
				'Stape API returned a response that could not be decoded.',
				array(
					'status_code' => $status_code,
					'body'        => $raw_body,
					'request'     => $request,
				)
			);
		}

		if ( ! empty( $decoded['body']['jsCode'] ) && GTM_Server_Side_Helpers::has_same_origin_settings() ) {
			$decoded['body']['jsCode'] = $this->rewrite_loader_extension( (string) $decoded['body']['jsCode'] );
		}

		return $decoded;
	}

	/**
	 * Describe a failed request for the admin, adding the API's own message
	 * when its error body carries one.
	 *
	 * @param  WP_Error $error Error.
	 * @return string
	 */
	private function get_error_reason( WP_Error $error ) {
		$reason = $error->get_error_message();
		$data   = $error->get_error_data();

		if ( ! is_array( $data ) || empty( $data['body'] ) ) {
			return $reason;
		}

		$body = json_decode( (string) $data['body'], true );
		if ( ! is_array( $body ) ) {
			return $reason;
		}

		foreach ( array( $body, isset( $body['error'] ) ? $body['error'] : null, isset( $body['body'] ) ? $body['body'] : null ) as $source ) {
			if ( is_array( $source ) && ! empty( $source['message'] ) && is_string( $source['message'] ) ) {
				return $reason . ' ' . $source['message'];
			}
		}

		return $reason;
	}

	/**
	 * Rewrite the loader extension from ".js" to ".load".
	 *
	 * Web servers often serve ".js" paths as static files, so the same-origin loader is
	 * requested with the ".load" extension and mapped back by the proxy handler.
	 *
	 * The match is anchored to a URL whose path begins with the same value that was
	 * sent to the API as `sameOriginPath`, so it cannot touch the GTM bootstrap event
	 * name ("gtm.js") or third-party URLs that merely contain the proxy path further
	 * down their own path.
	 *
	 * @param  string $js_code Loader snippet returned by the API.
	 * @return string
	 */
	private function rewrite_loader_extension( $js_code ) {
		$path = GTM_Server_Side_Helpers::get_same_origin_base_path();

		if ( '' === $path ) {
			return $js_code;
		}

		$pattern = '#((?:https?:)?//[^/"\'\s?]+'
			. preg_quote( $path, '#' )
			. '(?:/[A-Za-z0-9._~-]+)+)\.js(?=[?"\'])#i';

		return (string) preg_replace( $pattern, '$1.load', $js_code );
	}
}
