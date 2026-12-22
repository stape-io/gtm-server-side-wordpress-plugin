<?php
/**
 * Custom loaders per domain: what a save and the cron fetch from the Stape
 * API, and what each row stores.
 *
 * @package GTM_Server_Side
 */

/**
 * Stored options and a save in, Stape API calls and stored loaders out. The
 * Stape API is answered through `pre_http_request`.
 */
class DomainLoadersTest extends WP_UnitTestCase {

	/**
	 * The requests sent to the Stape API, oldest first: url and decoded body.
	 *
	 * @var array<int, array{url: string, body: array}>
	 */
	private $api_calls = array();

	/**
	 * How the Stape API answers, by the `webGtmId` a request sends: a loader,
	 * or an HTTP status to fail with.
	 *
	 * @var array<string, string|int>
	 */
	private $api_answers = array();

	/**
	 * A default setup with its loader, and multiple domains on with no rows.
	 */
	public function set_up(): void {
		parent::set_up();

		update_option( GTM_SERVER_SIDE_FIELD_WEB_CONTAINER_ID, 'GTM-DEFAULT' );
		update_option( GTM_SERVER_SIDE_FIELD_WEB_CONTAINER_URL, 'https://sgtm.default.example' );
		update_option( GTM_SERVER_SIDE_FIELD_WEB_IDENTIFIER, 'defaultstape' );
		update_option( GTM_SERVER_SIDE_GTM_CUSTOM_LOADER_FROM_API, 'default loader' );
		update_option( GTM_SERVER_SIDE_FIELD_MULTI_DOMAIN_ENABLE, 'yes' );
		update_option( GTM_SERVER_SIDE_FIELD_DOMAINS, array() );

		add_filter( 'pre_http_request', array( $this, 'answer_stape_api' ), 10, 3 );
		// A test's shutdown must not close PHPUnit's output buffer.
		remove_action( 'shutdown', 'wp_ob_end_flush_all', 1 );
		GTM_Server_Side_Domain_Loaders::watch_saves();
	}

	/**
	 * Forgets the visitor a test started.
	 */
	public function tear_down(): void {
		unset( $_SERVER['HTTP_HOST'] );
		GTM_Server_Side_Domain_Resolver::reset();

		parent::tear_down();
	}

	/**
	 * Answers a request to the Stape API from $api_answers and records it.
	 *
	 * @param false|array|WP_Error $preempt What answers the request so far.
	 * @param array                $args    The request's arguments.
	 * @param string               $url     The request's URL.
	 * @return false|array|WP_Error
	 */
	public function answer_stape_api( $preempt, $args, $url ) {
		if ( ! in_array( wp_parse_url( $url, PHP_URL_HOST ), array( 'api.app.stape.io', 'api.app.eu.stape.io' ), true ) ) {
			return $preempt;
		}
		$body              = json_decode( (string) $args['body'], true );
		$this->api_calls[] = array(
			'url'  => $url,
			'body' => $body,
		);
		$answer            = $this->api_answers[ $body['webGtmId'] . '@' . ( $body['domain'] ?? '' ) ] ?? $this->api_answers[ $body['webGtmId'] ] ?? 500;
		return array(
			'headers'  => array(),
			'body'     => is_int( $answer ) ? '{}' : wp_json_encode( array( 'body' => array( 'jsCode' => $answer ) ) ),
			'response' => array(
				'code'    => is_int( $answer ) ? $answer : 200,
				'message' => '',
			),
			'cookies'  => array(),
		);
	}

	/**
	 * A filled row with its own Stape container ID.
	 *
	 * @param string $id The row's Web GTM ID.
	 * @param string $url The row's Server GTM container URL.
	 * @return array<string, string>
	 */
	private function row( $id, $url = 'https://sgtm.fr.example' ) {
		return array(
			'source'            => 'polylang',
			'web_container_id'  => $id,
			'web_container_url' => $url,
			'web_identifier'    => 'stape' . strtolower( $id ),
			'cookie_keeper'     => '',
		);
	}

	/**
	 * Saves the rows as the General tab does, then ends the request.
	 *
	 * @param array<string, array<string, string>> $rows Host => row.
	 */
	private function save_rows( array $rows ): void {
		update_option( GTM_SERVER_SIDE_FIELD_DOMAINS, $rows );
		do_action( 'shutdown' );
	}

	/**
	 * The stored loader entries, by host.
	 *
	 * @return array<string, array{js: string, error: string}>
	 */
	private function loaders() {
		return get_option( GTM_SERVER_SIDE_FIELD_DOMAIN_LOADERS, array() );
	}

	/**
	 * A stored loader entry, fetched for `$row`.
	 *
	 * @param string                $js    The loader.
	 * @param array<string, string> $row   The row it was fetched for.
	 * @param string                $error Why it failed.
	 * @return array{js: string, error: string, inputs: array<string, string>}
	 */
	private function entry( $js, array $row, $error = '' ) {
		return array(
			'js'     => $js,
			'error'  => $error,
			'inputs' => array_intersect_key( $row, array_flip( GTM_Server_Side_Domain_Rows::FIELDS ) ),
		);
	}

	public function test_a_row_with_a_stape_container_id_gets_its_own_loader_and_default_keeps_its_own(): void {
		$this->api_answers = array( 'GTM-FR' => 'fr loader' );

		$this->save_rows( array( 'fr.localhost' => $this->row( 'GTM-FR' ) ) );

		$this->assertSame(
			array(
				'fr.localhost' => array(
					'js'     => 'fr loader',
					'error'  => '',
					'inputs' => array(
						'web_container_id'  => 'GTM-FR',
						'web_container_url' => 'https://sgtm.fr.example',
						'web_identifier'    => 'stapegtm-fr',
						'cookie_keeper'     => '',
					),
				),
			),
			$this->loaders()
		);
		$this->assertCount( 1, $this->api_calls );
		$this->assertSame( 'https://api.app.stape.io/api/v2/container/stapegtm-fr/custom-loader', $this->api_calls[0]['url'] );
		$this->assertSame(
			array(
				'webGtmId'            => 'GTM-FR',
				'domain'              => 'sgtm.fr.example',
				'source'              => 'wordpress',
				'dataLayerObjectName' => 'dataLayer',
			),
			$this->api_calls[0]['body']
		);
		$this->assertSame( 'default loader', get_option( GTM_SERVER_SIDE_GTM_CUSTOM_LOADER_FROM_API ) );
	}

	public function test_a_save_that_changes_no_loader_input_makes_no_stape_api_call(): void {
		update_option(
			GTM_SERVER_SIDE_FIELD_DOMAINS,
			array(
				'fr.localhost' => $this->row( 'GTM-FR' ),
				'de.localhost' => array( 'source' => 'polylang' ) + array_fill_keys( GTM_Server_Side_Domain_Rows::FIELDS, '' ),
			)
		);
		do_action( 'shutdown' );
		$this->api_calls = array();

		$moved_to_translatepress = array( 'source' => 'translatepress' ) + $this->row( 'GTM-FR' );
		$this->save_rows(
			array(
				'fr.localhost' => $moved_to_translatepress,
				'de.localhost' => array( 'source' => 'polylang' ) + array_fill_keys( GTM_Server_Side_Domain_Rows::FIELDS, '' ),
			)
		);

		$this->assertSame( array(), $this->api_calls );
	}

	public function test_a_save_fetches_only_the_rows_whose_loader_inputs_changed(): void {
		$this->api_answers = array(
			'GTM-FR' => 'fr loader',
			'GTM-DE' => 'de loader',
		);
		$this->save_rows(
			array(
				'fr.localhost' => $this->row( 'GTM-FR' ),
				'de.localhost' => $this->row( 'GTM-DE', 'https://sgtm.de.example' ),
			)
		);
		$this->api_calls = array();

		$de_with_cookie_keeper = array( 'cookie_keeper' => 'yes' ) + $this->row( 'GTM-DE', 'https://sgtm.de.example' );
		$this->save_rows(
			array(
				'fr.localhost' => $this->row( 'GTM-FR' ),
				'de.localhost' => $de_with_cookie_keeper,
			)
		);

		$this->assertCount( 1, $this->api_calls );
		$this->assertSame( 'GTM-DE', $this->api_calls[0]['body']['webGtmId'] );
		$this->assertSame( 'cookie', $this->api_calls[0]['body']['userIdentifierType'] );
	}

	public function test_turning_multiple_domains_on_fetches_every_row_that_needs_a_loader(): void {
		update_option( GTM_SERVER_SIDE_FIELD_MULTI_DOMAIN_ENABLE, '' );
		$this->save_rows(
			array(
				'fr.localhost' => $this->row( 'GTM-FR' ),
				'de.localhost' => $this->row( 'GTM-DE', 'https://sgtm.de.example' ),
				'it.localhost' => array( 'web_identifier' => '' ) + $this->row( 'GTM-IT' ),
			)
		);
		$this->assertSame( array(), $this->api_calls, 'While multiple domains are off, rows are not fetched.' );

		update_option( GTM_SERVER_SIDE_FIELD_MULTI_DOMAIN_ENABLE, 'yes' );
		do_action( 'shutdown' );

		$this->assertSame( array( 'GTM-FR', 'GTM-DE' ), array_column( array_column( $this->api_calls, 'body' ), 'webGtmId' ) );
	}

	public function test_a_save_removes_the_loader_of_a_row_that_no_longer_needs_one(): void {
		$this->api_answers = array(
			'GTM-FR' => 'fr loader',
			'GTM-DE' => 'de loader',
		);
		$this->save_rows(
			array(
				'fr.localhost' => $this->row( 'GTM-FR' ),
				'de.localhost' => $this->row( 'GTM-DE', 'https://sgtm.de.example' ),
			)
		);

		$this->save_rows(
			array(
				'fr.localhost' => array( 'web_identifier' => '' ) + $this->row( 'GTM-FR' ),
				'de.localhost' => $this->row( 'GTM-DE', 'https://sgtm.de.example' ),
			)
		);

		$this->assertSame( array( 'de.localhost' ), array_keys( $this->loaders() ) );
	}

	/**
	 * Sets up Same Origin, or ends it, as a save of the General tab does.
	 *
	 * @param bool $on Whether Same Origin ends up set up.
	 */
	private function save_same_origin( $on ): void {
		update_option( GTM_SERVER_SIDE_FIELD_SAME_ORIGIN_ENABLE, $on ? 'yes' : '' );
		update_option( GTM_SERVER_SIDE_FIELD_SAME_ORIGIN_PATH, '/metrics' );
		update_option( GTM_SERVER_SIDE_FIELD_SAME_ORIGIN_API_KEY, 'test-key' );
		do_action( 'shutdown' );
	}

	/**
	 * Setting up Same Origin fetches the row again through its Container
	 * API key; this key is invalid, so the row keeps no loader.
	 */
	public function test_setting_up_same_origin_replaces_the_rows_loaders(): void {
		$this->api_answers = array( 'GTM-FR' => 'fr loader' );
		$this->save_rows( array( 'fr.localhost' => $this->row( 'GTM-FR' ) ) );

		$this->save_same_origin( true );

		$this->assertSame( '', $this->loaders()['fr.localhost']['js'] ?? null );
	}

	public function test_ending_same_origin_fetches_every_row_that_needs_a_loader(): void {
		$this->save_same_origin( true );
		$this->save_rows( array( 'fr.localhost' => $this->row( 'GTM-FR' ) ) );
		$this->assertSame( array(), $this->api_calls, 'An invalid Container API key sends no request.' );

		$this->api_answers = array( 'GTM-FR' => 'fr loader' );
		$this->save_same_origin( false );

		$this->assertSame( 'fr loader', $this->loaders()['fr.localhost']['js'] ?? null );
	}

	/**
	 * A write lost to a concurrent one can leave a row with the loader of
	 * its earlier inputs: that loader is not printed, and the cron fetches
	 * the row again.
	 */
	public function test_a_loader_fetched_for_other_row_inputs_is_not_printed_and_is_fetched_again(): void {
		$row = $this->row( 'GTM-FR' );
		update_option( GTM_SERVER_SIDE_FIELD_DOMAINS, array( 'fr.localhost' => $row ) );
		update_option(
			GTM_SERVER_SIDE_FIELD_DOMAIN_LOADERS,
			array(
				'fr.localhost' => array(
					'js'     => 'old fr loader',
					'error'  => '',
					'inputs' => array( 'web_identifier' => 'oldstape' ) + $row,
				),
			)
		);

		$this->assertSame( '', GTM_Server_Side_Domain_Loaders::loader_for( 'fr.localhost', $row ) );
		$this->assertSame( array( 'fr.localhost' ), GTM_Server_Side_Domain_Loaders::missing() );
	}

	public function test_a_failed_loader_stores_its_reason_in_its_own_row_only(): void {
		$this->api_answers = array(
			'GTM-FR' => 'fr loader',
			'GTM-DE' => 'de loader',
		);
		$this->save_rows(
			array(
				'fr.localhost' => $this->row( 'GTM-FR' ),
				'de.localhost' => $this->row( 'GTM-DE', 'https://sgtm.de.example' ),
			)
		);
		$this->api_answers = array(
			'GTM-FR2' => 403,
			'GTM-DE2' => 'de loader 2',
		);

		$this->save_rows(
			array(
				'fr.localhost' => $this->row( 'GTM-FR2' ),
				'de.localhost' => $this->row( 'GTM-DE2', 'https://sgtm.de.example' ),
			)
		);

		$this->assertSame(
			array(
				'fr.localhost' => $this->entry( '', $this->row( 'GTM-FR2' ), 'Stape API error. HTTP 403.' ),
				'de.localhost' => $this->entry( 'de loader 2', $this->row( 'GTM-DE2', 'https://sgtm.de.example' ) ),
			),
			$this->loaders()
		);
		$this->assertSame( 'default loader', get_option( GTM_SERVER_SIDE_GTM_CUSTOM_LOADER_FROM_API ) );
		$this->assertFalse( get_option( GTM_SERVER_SIDE_GTM_CUSTOM_LOADER_ERROR ) );
	}

	public function test_a_loader_the_global_api_does_not_know_is_fetched_from_the_eu_api(): void {
		$this->api_answers = array( 'GTM-FR' => 404 );
		add_filter(
			'pre_http_request',
			static function ( $preempt, $args, $url ) {
				return 0 === strpos( $url, 'https://api.app.eu.stape.io/' )
					? array(
						'headers'  => array(),
						'body'     => '{"body":{"jsCode":"fr loader from the EU"}}',
						'response' => array( 'code' => 200 ),
						'cookies'  => array(),
					)
					: $preempt;
			},
			20,
			3
		);

		$this->save_rows( array( 'fr.localhost' => $this->row( 'GTM-FR' ) ) );

		$this->assertSame(
			array(
				'https://api.app.stape.io/api/v2/container/stapegtm-fr/custom-loader',
				'https://api.app.eu.stape.io/api/v2/container/stapegtm-fr/custom-loader',
			),
			array_column( $this->api_calls, 'url' )
		);
		$this->assertSame( 'fr loader from the EU', $this->loaders()['fr.localhost']['js'] );
	}

	/**
	 * Stores fr with a failed loader and de with a working one, with the
	 * cron scheduled.
	 */
	private function fr_failed_and_de_loaded(): void {
		update_option(
			GTM_SERVER_SIDE_FIELD_DOMAINS,
			array(
				'fr.localhost' => $this->row( 'GTM-FR' ),
				'de.localhost' => $this->row( 'GTM-DE', 'https://sgtm.de.example' ),
			)
		);
		update_option(
			GTM_SERVER_SIDE_FIELD_DOMAIN_LOADERS,
			array(
				'fr.localhost' => $this->entry( '', $this->row( 'GTM-FR' ), 'Stape API error. HTTP 500.' ),
				'de.localhost' => $this->entry( 'de loader', $this->row( 'GTM-DE', 'https://sgtm.de.example' ) ),
			)
		);
		GTM_Server_Side_Customer_Loader_Cron::instance()->activation();
	}

	public function test_the_cron_retries_a_failed_row_and_stops_once_every_loader_exists(): void {
		$this->fr_failed_and_de_loaded();
		$this->api_answers = array( 'GTM-FR' => 'fr loader' );

		GTM_Server_Side_Customer_Loader_Cron::instance()->run();

		$this->assertSame( array( 'GTM-FR' ), array_column( array_column( $this->api_calls, 'body' ), 'webGtmId' ) );
		$this->assertSame( 'fr loader', $this->loaders()['fr.localhost']['js'] );
		$this->assertSame( 'de loader', $this->loaders()['de.localhost']['js'] );
		$this->assertFalse( wp_next_scheduled( GTM_Server_Side_Customer_Loader_Cron::HOOK ) );
	}

	public function test_the_cron_keeps_running_while_a_row_still_has_no_loader(): void {
		$this->fr_failed_and_de_loaded();

		GTM_Server_Side_Customer_Loader_Cron::instance()->run();

		$this->assertSame( 'Stape API error. HTTP 500.', $this->loaders()['fr.localhost']['error'] );
		$this->assertNotFalse( wp_next_scheduled( GTM_Server_Side_Customer_Loader_Cron::HOOK ) );
	}

	/**
	 * Turns Same Origin on with the Container API key of container `sgtmid`,
	 * and ends that request.
	 */
	private function turn_same_origin_on(): void {
		update_option( GTM_SERVER_SIDE_FIELD_SAME_ORIGIN_PATH, '/gtm' );
		update_option( GTM_SERVER_SIDE_FIELD_SAME_ORIGIN_API_KEY, 'eu:sgtmid:secret' );
		update_option( GTM_SERVER_SIDE_FIELD_SAME_ORIGIN_ENABLE, 'yes' );
		do_action( 'shutdown' );
	}

	/**
	 * The Web GTM IDs the Stape API was asked for, oldest first.
	 *
	 * @return string[]
	 */
	private function fetched_ids(): array {
		return array_column( array_column( $this->api_calls, 'body' ), 'webGtmId' );
	}

	public function test_in_same_origin_mode_a_filled_row_gets_a_loader_through_the_container_api_key(): void {
		$this->set_home( 'http://localhost' );
		$this->turn_same_origin_on();
		$this->api_answers = array( 'GTM-FR' => '<script src="//fr.localhost/gtm/abcdef.js?id=GTM-FR"></script>' );

		$this->save_rows(
			array(
				'fr.localhost' => array(
					'web_identifier'    => '',
					'web_container_url' => '',
				) + $this->row( 'GTM-FR' ),
				'de.localhost' => array( 'source' => 'polylang' ) + array_fill_keys( GTM_Server_Side_Domain_Rows::FIELDS, '' ),
			)
		);

		$this->assertSame( array( 'fr.localhost', 'www.fr.localhost' ), $this->fetched_domains(), 'One loader for each spelling of the filled row.' );
		$this->assertSame( 'https://api.app.stape.io/api/v2/container/sgtmid/custom-loader', $this->api_calls[0]['url'] );
		$this->assertSame(
			array(
				'webGtmId'            => 'GTM-FR',
				'domain'              => 'fr.localhost',
				'sameOriginPath'      => '/gtm',
				'source'              => 'wordpress',
				'dataLayerObjectName' => 'dataLayer',
			),
			$this->api_calls[0]['body']
		);
		$this->assertSame(
			array(
				'fr.localhost' => array(
					'js'     => '<script src="//fr.localhost/gtm/abcdef.load?id=GTM-FR"></script>',
					'error'  => '',
					'inputs' => array(
						'web_container_id'      => 'GTM-FR',
						'web_container_url'     => '',
						'web_identifier'        => '',
						'cookie_keeper'         => '',
						'same_origin_path'      => '/gtm',
						'same_origin_port'      => '',
						'same_origin_container' => 'sgtmid',
					),
				),
			),
			array_intersect_key( $this->loaders(), array( 'fr.localhost' => true ) )
		);
	}

	/**
	 * Every listed domain is served on the site's port, as the Default
	 * setup's domain is.
	 */
	/**
	 * The domains the Stape API was asked for, oldest first.
	 *
	 * @return string[]
	 */
	private function fetched_domains(): array {
		return array_column( array_column( $this->api_calls, 'body' ), 'domain' );
	}

	/**
	 * A row covers both spellings of its host, and Stape builds a loader
	 * for the domain it is asked for, so each spelling gets its own.
	 *
	 * @dataProvider row_spellings
	 *
	 * @param string $host  The row's host.
	 * @param string $other Its other spelling.
	 */
	public function test_in_same_origin_mode_each_spelling_of_a_row_gets_its_own_loader( string $host, string $other ): void {
		$this->set_home( 'http://localhost' );
		$this->turn_same_origin_on();
		$this->api_answers = array(
			'GTM-FR@' . $host  => '<script src="//' . $host . '/gtm/a.js?id=GTM-FR"></script>',
			'GTM-FR@' . $other => '<script src="//' . $other . '/gtm/b.js?id=GTM-FR"></script>',
		);

		$this->save_rows( array( $host => $this->row( 'GTM-FR' ) ) );

		$this->assertEqualsCanonicalizing( array( $host, $other ), $this->fetched_domains() );
		$loaders = $this->loaders();
		$this->assertSame( '<script src="//' . $host . '/gtm/a.load?id=GTM-FR"></script>', $loaders[ $host ]['js'] ?? null );
		$this->assertSame( '<script src="//' . $other . '/gtm/b.load?id=GTM-FR"></script>', $loaders[ $other ]['js'] ?? null );
	}

	/**
	 * @return array<string, array{string, string}>
	 */
	public function row_spellings(): array {
		return array(
			'a row without www.' => array( 'fr.localhost', 'www.fr.localhost' ),
			'a row with www.'    => array( 'www.fr.localhost', 'fr.localhost' ),
		);
	}

	public function test_a_spelling_listed_as_a_row_of_its_own_gets_only_that_rows_loader(): void {
		$this->turn_same_origin_on();

		$this->save_rows(
			array(
				'fr.localhost'     => $this->row( 'GTM-FR' ),
				'www.fr.localhost' => $this->row( 'GTM-WWW' ),
			)
		);

		$this->assertEqualsCanonicalizing(
			array( 'GTM-FR@fr.localhost', 'GTM-WWW@www.fr.localhost' ),
			array_map(
				static function ( $call ) {
					return $call['body']['webGtmId'] . '@' . preg_replace( '/:\d+$/', '', $call['body']['domain'] );
				},
				$this->api_calls
			)
		);
	}

	/**
	 * Removing the row of a www. spelling hands that spelling to the row of
	 * its other spelling, whose own inputs did not change: the loader left
	 * behind was fetched for the removed row, so it is fetched again.
	 */
	public function test_removing_the_row_of_a_www_spelling_refetches_that_spelling_for_the_remaining_row(): void {
		$this->turn_same_origin_on();
		$this->save_rows(
			array(
				'fr.localhost'     => $this->row( 'GTM-FR' ),
				'www.fr.localhost' => $this->row( 'GTM-WWW' ),
			)
		);
		$this->api_calls   = array();
		$this->api_answers = array( 'GTM-FR' => 'www fr loader' );

		$this->save_rows( array( 'fr.localhost' => $this->row( 'GTM-FR' ) ) );

		$this->assertSame( array( 'GTM-FR' ), $this->fetched_ids() );
		$this->assertSame( 'www.fr.localhost', preg_replace( '/:\d+$/', '', $this->fetched_domains()[0] ?? '' ) );
		$this->assertSame( 'www fr loader', $this->loaders()['www.fr.localhost']['js'] ?? null );
	}

	/**
	 * A General-tab save deletes a removed row's loader (the rows option's
	 * update hook), so even with the same settings on both rows the spelling
	 * it hands over is fetched again for the remaining row.
	 */
	public function test_removing_the_row_of_a_www_spelling_on_the_general_tab_gives_that_spelling_a_loader_again(): void {
		add_action( 'update_option_' . GTM_SERVER_SIDE_FIELD_DOMAINS, array( GTM_Server_Side_Domain_Rows::class, 'forget_deleted_loaders' ), 10, 2 );
		$this->turn_same_origin_on();
		$this->api_answers = array( 'GTM-FR' => 'a loader' );
		$this->save_rows(
			array(
				'fr.localhost'     => $this->row( 'GTM-FR' ),
				'www.fr.localhost' => $this->row( 'GTM-FR' ),
			)
		);
		$this->api_calls = array();

		$this->save_rows( array( 'fr.localhost' => $this->row( 'GTM-FR' ) ) );

		$this->assertSame( array( 'www.fr.localhost' ), array_map( static function ( $domain ) {
			return preg_replace( '/:\d+$/', '', $domain );
		}, $this->fetched_domains() ) );
		$this->assertSame( 'a loader', $this->loaders()['www.fr.localhost']['js'] ?? null );
		$this->assertSame( array(), GTM_Server_Side_Domain_Loaders::missing() );
	}

	/**
	 * A www.www. row's other spelling is the www. spelling of another row,
	 * whose visitors the resolver gives that other row: the loader is
	 * fetched for that row only.
	 */
	public function test_a_spelling_two_rows_could_claim_gets_the_loader_of_the_row_its_visitor_gets(): void {
		$this->turn_same_origin_on();
		$this->api_answers = array(
			'GTM-FR'  => 'fr loader',
			'GTM-WWW' => 'www www loader',
		);

		$this->save_rows(
			array(
				'fr.localhost'         => $this->row( 'GTM-FR' ),
				'www.www.fr.localhost' => $this->row( 'GTM-WWW' ),
			)
		);

		$this->assertSame( 'fr loader', $this->loaders()['www.fr.localhost']['js'] ?? null );
		$this->assertSame( array(), GTM_Server_Side_Domain_Loaders::missing() );
		$this->visit_for_loader( 'www.fr.localhost' );
		$this->assertSame( 'fr loader', GTM_Server_Side_Domain_Resolver::setup()['custom_loader'] );
	}

	/**
	 * A failed loader of a spelling shows on the row that spelling belongs
	 * to only.
	 */
	public function test_a_failed_loader_of_a_spelling_two_rows_could_claim_shows_only_on_its_rows_row(): void {
		$this->set_home( 'http://localhost' );
		$this->turn_same_origin_on();
		$this->api_answers = array(
			'GTM-FR@fr.localhost'          => 'fr loader',
			'GTM-FR@www.fr.localhost'      => 500,
			'GTM-WWW@www.www.fr.localhost' => 'www www loader',
		);

		$this->save_rows(
			array(
				'fr.localhost'         => $this->row( 'GTM-FR' ),
				'www.www.fr.localhost' => $this->row( 'GTM-WWW' ),
			)
		);

		$this->assertStringStartsWith( 'www.fr.localhost: ', GTM_Server_Side_Domain_Loaders::error_for( 'fr.localhost' ) );
		$this->assertSame( '', GTM_Server_Side_Domain_Loaders::error_for( 'www.www.fr.localhost' ) );
	}

	/**
	 * A www. row also matches its host with one more www., a spelling no
	 * loader is fetched for: that visitor loads from Google, never through
	 * another origin's proxy.
	 */
	public function test_a_visitor_on_a_spelling_without_its_own_loader_loads_from_google(): void {
		$this->turn_same_origin_on();
		$this->api_answers = array( 'GTM-WWW' => 'www fr loader' );
		$this->save_rows( array( 'www.fr.localhost' => $this->row( 'GTM-WWW' ) ) );

		$this->visit_for_loader( 'www.fr.localhost' );
		$this->assertSame( 'www fr loader', GTM_Server_Side_Domain_Resolver::setup()['custom_loader'] );

		$this->visit_for_loader( 'www.www.fr.localhost' );
		$this->assertSame( '', GTM_Server_Side_Domain_Resolver::setup()['custom_loader'] );
	}

	/**
	 * Starts a visitor request on `$host`.
	 *
	 * @param string $host The request's Host header.
	 */
	private function visit_for_loader( string $host ): void {
		$_SERVER['HTTP_HOST'] = $host;
		GTM_Server_Side_Domain_Resolver::reset();
	}

	public function test_without_same_origin_a_row_gets_one_loader_for_both_spellings(): void {
		$this->api_answers = array( 'GTM-FR' => 'fr loader' );

		$this->save_rows( array( 'fr.localhost' => $this->row( 'GTM-FR' ) ) );

		$this->assertCount( 1, $this->api_calls );
		$this->assertSame( array( 'fr.localhost' ), array_keys( $this->loaders() ) );
	}

	public function test_turning_same_origin_off_drops_the_loader_of_the_other_spelling(): void {
		$this->turn_same_origin_on();
		$this->api_answers = array( 'GTM-FR' => 'fr loader' );
		$this->save_rows( array( 'fr.localhost' => $this->row( 'GTM-FR' ) ) );
		$this->assertArrayHasKey( 'www.fr.localhost', $this->loaders() );

		update_option( GTM_SERVER_SIDE_FIELD_SAME_ORIGIN_ENABLE, '' );
		do_action( 'shutdown' );

		$this->assertSame( array( 'fr.localhost' ), array_keys( $this->loaders() ) );
	}

	/**
	 * The other spelling's loader fails on its own: the cron retries just
	 * that spelling, and the row shows why.
	 */
	public function test_a_failed_loader_of_the_other_spelling_is_retried_and_shown_on_its_row(): void {
		$this->set_home( 'http://localhost' );
		$this->turn_same_origin_on();
		$this->api_answers = array(
			'GTM-FR@fr.localhost'     => 'fr loader',
			'GTM-FR@www.fr.localhost' => 500,
		);
		$this->save_rows( array( 'fr.localhost' => $this->row( 'GTM-FR' ) ) );

		$this->assertSame( array( 'www.fr.localhost' ), GTM_Server_Side_Domain_Loaders::missing() );
		$this->assertStringStartsWith( 'www.fr.localhost: Stape API error. HTTP 500.', GTM_Server_Side_Domain_Loaders::error_for( 'fr.localhost' ) );

		$this->api_calls   = array();
		$this->api_answers = array( 'GTM-FR' => 'www fr loader' );
		GTM_Server_Side_Domain_Loaders::fetch( GTM_Server_Side_Domain_Loaders::missing() );

		$this->assertSame( array( 'www.fr.localhost' ), $this->fetched_domains() );
		$this->assertSame( 'fr loader', $this->loaders()['fr.localhost']['js'] );
		$this->assertSame( 'www fr loader', $this->loaders()['www.fr.localhost']['js'] );
		$this->assertSame( array(), GTM_Server_Side_Domain_Loaders::missing() );
		$this->assertSame( '', GTM_Server_Side_Domain_Loaders::error_for( 'fr.localhost' ) );
	}

	public function test_in_same_origin_mode_a_rows_loader_is_asked_for_on_the_sites_port(): void {
		$this->set_home( 'http://localhost:8889' );
		$this->turn_same_origin_on();
		$this->api_calls = array();

		$this->save_rows( array( 'fr.localhost' => $this->row( 'GTM-FR' ) ) );

		$this->assertSame( 'fr.localhost:8889', $this->api_calls[0]['body']['domain'] ?? null );
	}

	/**
	 * A row's loader requests the Proxy path under the Site Address, so
	 * moving the site to another sub-directory or port leaves it to refetch.
	 *
	 * @dataProvider moved_site_addresses
	 *
	 * @param string $home Where the site moves to.
	 */
	public function test_moving_the_site_address_leaves_the_rows_loaders_to_refetch( string $home ): void {
		$this->set_home( 'http://localhost:8889' );
		$this->turn_same_origin_on();
		$this->api_answers = array( 'GTM-FR' => 'fr loader' );
		$this->save_rows( array( 'fr.localhost' => $this->row( 'GTM-FR' ) ) );
		$this->assertSame( array(), GTM_Server_Side_Domain_Loaders::missing() );

		$this->set_home( $home );

		$this->assertSame( array( 'fr.localhost', 'www.fr.localhost' ), GTM_Server_Side_Domain_Loaders::missing() );
	}

	/**
	 * @return array<string, array{string}>
	 */
	public function moved_site_addresses(): array {
		return array(
			'into a sub-directory' => array( 'http://localhost:8889/store' ),
			'to another port'      => array( 'http://localhost:8890' ),
		);
	}

	/**
	 * Sets the Site Address, which wp-env otherwise pins to WP_HOME.
	 *
	 * @param string $home The Site Address.
	 */
	private function set_home( string $home ): void {
		remove_filter( 'option_home', '_config_wp_home' );
		update_option( 'home', $home );
	}

	public function test_in_same_origin_mode_a_filled_row_without_a_web_gtm_id_shows_why_it_has_no_loader(): void {
		$this->turn_same_origin_on();

		$this->save_rows( array( 'fr.localhost' => array( 'web_container_id' => '' ) + $this->row( 'GTM-FR' ) ) );

		$this->assertSame( array(), $this->api_calls );
		$this->assertSame( 'GTM Container ID is missing.', GTM_Server_Side_Domain_Loaders::error_for( 'fr.localhost' ) );
	}

	/**
	 * Each change of a site-wide Same Origin setting, from Same Origin on.
	 *
	 * @return array<string, array{string, string}>
	 */
	public function same_origin_changes() {
		return array(
			'switch off'         => array( GTM_SERVER_SIDE_FIELD_SAME_ORIGIN_ENABLE, '' ),
			'Proxy path'         => array( GTM_SERVER_SIDE_FIELD_SAME_ORIGIN_PATH, '/metrics' ),
			'Container API key'  => array( GTM_SERVER_SIDE_FIELD_SAME_ORIGIN_API_KEY, 'eu:othercontainer:secret' ),
		);
	}

	/**
	 * @dataProvider same_origin_changes
	 *
	 * @param string $option The Same Origin option the save changes.
	 * @param string $value  Its new value.
	 */
	public function test_a_same_origin_change_refetches_every_row_that_needs_a_loader( $option, $value ): void {
		$this->turn_same_origin_on();
		$this->save_rows(
			array(
				'fr.localhost' => $this->row( 'GTM-FR' ),
				'de.localhost' => $this->row( 'GTM-DE', 'https://sgtm.de.example' ),
			)
		);
		$this->api_calls = array();

		update_option( $option, $value );
		do_action( 'shutdown' );

		$expected = GTM_Server_Side_Helpers::has_same_origin_settings()
			? array( 'GTM-FR', 'GTM-DE', 'GTM-FR', 'GTM-DE' ) // Each row, then the www. spelling of each.
			: array( 'GTM-FR', 'GTM-DE' );
		$this->assertSame( $expected, $this->fetched_ids() );
	}

	public function test_turning_same_origin_on_refetches_every_filled_row(): void {
		update_option( GTM_SERVER_SIDE_FIELD_SAME_ORIGIN_ENABLE, '' );
		$this->save_rows(
			array(
				'fr.localhost' => $this->row( 'GTM-FR' ),
				'it.localhost' => array( 'web_identifier' => '' ) + $this->row( 'GTM-IT' ),
			)
		);
		$this->assertSame( array( 'GTM-FR' ), $this->fetched_ids() );
		$this->api_calls = array();

		$this->turn_same_origin_on();

		$this->assertSame( array( 'GTM-FR', 'GTM-IT', 'GTM-FR', 'GTM-IT' ), $this->fetched_ids(), 'Each row, then the www. spelling of each.' );
		$this->assertSame( array( 'sgtmid', 'sgtmid', 'sgtmid', 'sgtmid' ), array_map( static function ( $call ) {
			return explode( '/', (string) wp_parse_url( $call['url'], PHP_URL_PATH ) )[4];
		}, $this->api_calls ) );
	}

	public function test_turning_same_origin_off_drops_the_loaders_of_rows_without_a_stape_container_id(): void {
		$this->turn_same_origin_on();
		$this->api_answers = array(
			'GTM-FR' => 'fr loader',
			'GTM-IT' => 'it loader',
		);
		$this->save_rows(
			array(
				'fr.localhost' => $this->row( 'GTM-FR' ),
				'it.localhost' => array( 'web_identifier' => '' ) + $this->row( 'GTM-IT' ),
			)
		);
		$this->api_calls = array();

		update_option( GTM_SERVER_SIDE_FIELD_SAME_ORIGIN_ENABLE, '' );
		do_action( 'shutdown' );

		$this->assertSame( 'https://api.app.stape.io/api/v2/container/stapegtm-fr/custom-loader', $this->api_calls[0]['url'] );
		$this->assertSame( array( 'fr.localhost' ), array_keys( $this->loaders() ) );
	}

	public function test_a_first_save_that_leaves_same_origin_empty_keeps_the_default_loader(): void {
		foreach ( GTM_Server_Side_Domain_Loaders::SAME_ORIGIN_OPTIONS as $option ) {
			delete_option( $option );
		}
		$watcher = ( new ReflectionClass( GTM_Server_Side_Customer_Loader_Options_Watcher::class ) )->newInstanceWithoutConstructor();
		$watcher->init();

		foreach ( GTM_Server_Side_Domain_Loaders::SAME_ORIGIN_OPTIONS as $option ) {
			update_option( $option, '' );
		}
		do_action( 'shutdown' );

		$this->assertSame( array(), $this->fetched_ids() );
		$this->assertSame( 'default loader', get_option( GTM_SERVER_SIDE_GTM_CUSTOM_LOADER_FROM_API ) );
	}

	public function test_a_first_stored_api_key_while_same_origin_is_off_keeps_the_default_loader(): void {
		delete_option( GTM_SERVER_SIDE_FIELD_SAME_ORIGIN_API_KEY );
		update_option( GTM_SERVER_SIDE_FIELD_SAME_ORIGIN_ENABLE, '' );
		update_option( GTM_SERVER_SIDE_FIELD_SAME_ORIGIN_PATH, '/gtm' );
		$watcher = ( new ReflectionClass( GTM_Server_Side_Customer_Loader_Options_Watcher::class ) )->newInstanceWithoutConstructor();
		$watcher->init();

		update_option( GTM_SERVER_SIDE_FIELD_SAME_ORIGIN_API_KEY, 'eu:sgtmid:secret' );
		do_action( 'shutdown' );

		$this->assertSame( array(), $this->fetched_ids() );
		$this->assertSame( 'default loader', get_option( GTM_SERVER_SIDE_GTM_CUSTOM_LOADER_FROM_API ) );
	}

	public function test_the_first_save_of_the_same_origin_settings_refetches_default_too(): void {
		foreach ( GTM_Server_Side_Domain_Loaders::SAME_ORIGIN_OPTIONS as $option ) {
			delete_option( $option );
		}
		$watcher = ( new ReflectionClass( GTM_Server_Side_Customer_Loader_Options_Watcher::class ) )->newInstanceWithoutConstructor();
		$watcher->init();

		$this->turn_same_origin_on();

		$this->assertSame( array( 'GTM-DEFAULT' ), $this->fetched_ids() );
		$this->assertSame( 'https://api.app.stape.io/api/v2/container/sgtmid/custom-loader', $this->api_calls[0]['url'] );
	}

	public function test_a_same_origin_setting_edited_while_same_origin_stays_off_fetches_no_row(): void {
		$this->save_rows( array( 'fr.localhost' => $this->row( 'GTM-FR' ) ) );
		update_option( GTM_SERVER_SIDE_FIELD_SAME_ORIGIN_ENABLE, '' );
		do_action( 'shutdown' );
		$this->api_calls = array();

		update_option( GTM_SERVER_SIDE_FIELD_SAME_ORIGIN_PATH, '/elsewhere' );
		update_option( GTM_SERVER_SIDE_FIELD_SAME_ORIGIN_API_KEY, 'eu:another:secret' );
		do_action( 'shutdown' );

		$this->assertSame( array(), $this->api_calls );
	}

	public function test_while_multiple_domains_are_off_a_same_origin_change_fetches_no_row(): void {
		update_option( GTM_SERVER_SIDE_FIELD_MULTI_DOMAIN_ENABLE, '' );
		$this->save_rows( array( 'fr.localhost' => $this->row( 'GTM-FR' ) ) );

		$this->turn_same_origin_on();

		$this->assertSame( array(), $this->api_calls );
	}

	/**
	 * A visit to a listed domain can start the cron, where TranslatePress's
	 * Multiple Domains add-on filters home_url() to that domain.
	 */
	public function test_the_cron_on_a_listed_domain_asks_for_the_default_loader_of_the_main_domain(): void {
		// wp-env pins home to WP_HOME through this filter.
		remove_filter( 'option_home', '_config_wp_home' );
		update_option( 'home', 'http://localhost:8889' );
		$this->turn_same_origin_on();
		delete_option( GTM_SERVER_SIDE_GTM_CUSTOM_LOADER_FROM_API );
		$this->api_calls   = array();
		$this->api_answers = array( 'GTM-DEFAULT' => 'default loader' );
		add_filter(
			'home_url',
			static function ( $url ) {
				return str_replace( '://localhost', '://fr.localhost', $url );
			}
		);

		GTM_Server_Side_Customer_Loader_Cron::instance()->run();

		$this->assertSame( array( 'GTM-DEFAULT' ), $this->fetched_ids() );
		$this->assertSame( 'localhost:8889', $this->api_calls[0]['body']['domain'] );
		$this->assertSame( '/gtm', $this->api_calls[0]['body']['sameOriginPath'] );
	}

	public function test_in_same_origin_mode_the_cron_retries_a_row_without_a_stape_container_id(): void {
		$this->turn_same_origin_on();
		update_option( GTM_SERVER_SIDE_FIELD_DOMAINS, array( 'it.localhost' => array( 'web_identifier' => '' ) + $this->row( 'GTM-IT' ) ) );

		$this->assertSame( array( 'it.localhost', 'www.it.localhost' ), GTM_Server_Side_Domain_Loaders::missing() );
	}

	/**
	 * Has another process store `$options` while the Stape API answers the
	 * next request: straight to the database, so that this process keeps its
	 * cached copies.
	 *
	 * @param array<string, array> $options Values by option name.
	 */
	private function another_process_stores_during_the_fetch( array $options ): void {
		add_filter(
			'pre_http_request',
			static function ( $answer ) use ( &$options ) {
				global $wpdb;
				foreach ( $options as $name => $value ) {
					$wpdb->update( $wpdb->options, array( 'option_value' => maybe_serialize( $value ) ), array( 'option_name' => $name ) );
				}
				$options = array();
				return $answer;
			},
			20
		);
	}

	/**
	 * The loader entries a later request reads from the database.
	 *
	 * @return array<string, array{js: string, error: string}>
	 */
	private function loaders_of_a_later_request() {
		wp_cache_flush();
		return $this->loaders();
	}

	public function test_a_fetch_keeps_the_loader_another_process_stored_for_another_row_meanwhile(): void {
		$this->fr_failed_and_de_loaded();
		$this->api_answers = array( 'GTM-FR' => 'fr loader' );
		$this->another_process_stores_during_the_fetch(
			array(
				GTM_SERVER_SIDE_FIELD_DOMAIN_LOADERS => array(
					'fr.localhost' => $this->entry( '', $this->row( 'GTM-FR' ), 'Stape API error. HTTP 500.' ),
					'de.localhost' => $this->entry( 'de loader 2', $this->row( 'GTM-DE', 'https://sgtm.de.example' ) ),
				),
			)
		);

		GTM_Server_Side_Customer_Loader_Cron::instance()->run();

		$this->assertSame( array( 'fr loader', 'de loader 2' ), array_column( $this->loaders_of_a_later_request(), 'js' ) );
	}

	public function test_a_fetch_drops_the_loader_of_a_row_another_process_changed_meanwhile(): void {
		$this->fr_failed_and_de_loaded();
		$this->api_answers = array( 'GTM-FR' => 'fr loader' );
		$this->another_process_stores_during_the_fetch(
			array(
				GTM_SERVER_SIDE_FIELD_DOMAINS        => array(
					'fr.localhost' => $this->row( 'GTM-FR2' ),
					'de.localhost' => $this->row( 'GTM-DE', 'https://sgtm.de.example' ),
				),
				GTM_SERVER_SIDE_FIELD_DOMAIN_LOADERS => array(
					'fr.localhost' => $this->entry( 'fr loader 2', $this->row( 'GTM-FR2' ) ),
					'de.localhost' => $this->entry( 'de loader', $this->row( 'GTM-DE', 'https://sgtm.de.example' ) ),
				),
			)
		);

		GTM_Server_Side_Customer_Loader_Cron::instance()->run();

		$this->assertSame( array( 'fr loader 2', 'de loader' ), array_column( $this->loaders_of_a_later_request(), 'js' ) );
	}

	public function test_a_failed_fetch_keeps_the_loader_another_process_fetched_for_the_same_row_meanwhile(): void {
		$this->fr_failed_and_de_loaded();
		$this->api_answers = array( 'GTM-FR' => 500 );
		$this->another_process_stores_during_the_fetch(
			array(
				GTM_SERVER_SIDE_FIELD_DOMAIN_LOADERS => array(
					'fr.localhost' => $this->entry( 'fr loader', $this->row( 'GTM-FR' ) ),
					'de.localhost' => $this->entry( 'de loader', $this->row( 'GTM-DE', 'https://sgtm.de.example' ) ),
				),
			)
		);

		GTM_Server_Side_Customer_Loader_Cron::instance()->run();

		$this->assertSame(
			$this->entry( 'fr loader', $this->row( 'GTM-FR' ) ),
			$this->loaders_of_a_later_request()['fr.localhost']
		);
	}

	public function test_a_failed_fetch_keeps_the_loader_another_process_stored_for_new_inputs_with_the_same_request_meanwhile(): void {
		$http_row  = $this->row( 'GTM-FR', 'http://sgtm.fr.example' );
		$https_row = $this->row( 'GTM-FR', 'https://sgtm.fr.example' );
		update_option( GTM_SERVER_SIDE_FIELD_DOMAINS, array( 'fr.localhost' => $http_row ) );
		update_option( GTM_SERVER_SIDE_FIELD_DOMAIN_LOADERS, array( 'fr.localhost' => $this->entry( 'fr loader', $http_row ) ) );
		$this->api_answers = array( 'GTM-FR' => 500 );
		$this->another_process_stores_during_the_fetch(
			array(
				GTM_SERVER_SIDE_FIELD_DOMAINS        => array( 'fr.localhost' => $https_row ),
				GTM_SERVER_SIDE_FIELD_DOMAIN_LOADERS => array( 'fr.localhost' => $this->entry( 'fr loader', $https_row ) ),
			)
		);

		GTM_Server_Side_Domain_Loaders::fetch( array( 'fr.localhost' ) );

		$this->assertSame( $this->entry( 'fr loader', $https_row ), $this->loaders_of_a_later_request()['fr.localhost'] );
	}

	public function test_a_save_that_removes_a_loader_keeps_the_one_another_process_stored_meanwhile(): void {
		global $wpdb;
		$this->fr_failed_and_de_loaded();
		do_action( 'shutdown' );

		update_option(
			GTM_SERVER_SIDE_FIELD_DOMAINS,
			array(
				'fr.localhost' => array( 'web_identifier' => '' ) + $this->row( 'GTM-FR' ),
				'de.localhost' => $this->row( 'GTM-DE', 'https://sgtm.de.example' ),
			)
		);
		$stored                       = $this->loaders();
		$stored['de.localhost']['js'] = 'de loader 2';
		$wpdb->update( $wpdb->options, array( 'option_value' => maybe_serialize( $stored ) ), array( 'option_name' => GTM_SERVER_SIDE_FIELD_DOMAIN_LOADERS ) );
		do_action( 'shutdown' );

		$loaders = $this->loaders_of_a_later_request();
		$this->assertSame( array( 'de.localhost' ), array_keys( $loaders ) );
		$this->assertSame( 'de loader 2', $loaders['de.localhost']['js'] );
	}

	/**
	 * Starts a Stape API stand-in on a free local port. PHP's built-in
	 * server answers one request at a time, so each fetch gets its own.
	 *
	 * @param string $fixture The stand-in's router, in fixtures/.
	 * @return array{0: resource, 1: int} The server process and its port.
	 */
	private function start_stape_api( $fixture ) {
		return $this->start_stand_in( array( PHP_BINARY, '-S', '127.0.0.1:%port%', __DIR__ . '/fixtures/' . $fixture ) );
	}

	/**
	 * Starts a local stand-in on a free port and waits until it listens.
	 *
	 * @param string[] $command The command, with `%port%` for the port.
	 * @return array{0: resource, 1: int} The process and its port.
	 */
	private function start_stand_in( array $command ) {
		$socket = stream_socket_server( 'tcp://127.0.0.1:0' );
		$port   = (int) substr( strrchr( stream_socket_get_name( $socket, false ), ':' ), 1 );
		fclose( $socket );

		$server = proc_open(
			str_replace( '%port%', (string) $port, $command ),
			array(
				1 => array( 'file', '/dev/null', 'w' ),
				2 => array( 'file', '/dev/null', 'w' ),
			),
			$pipes
		);
		for ( $tries = 0; $tries < 50 && ! @fsockopen( '127.0.0.1', $port ); $tries++ ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors
			usleep( 100000 );
		}
		return array( $server, $port );
	}

	public function test_a_save_with_three_changed_rows_takes_about_as_long_as_one_fetch(): void {
		if ( ! function_exists( 'curl_multi_init' ) ) {
			$this->markTestSkipped( 'Sends the batch through cURL to local stand-ins.' );
		}
		remove_filter( 'pre_http_request', array( $this, 'answer_stape_api' ), 10 );
		$servers = array();
		$ports   = array();
		foreach ( array( 'stapegtm-fr', 'stapegtm-de', 'stapegtm-it' ) as $identifier ) {
			list( $servers[], $ports[ $identifier ] ) = $this->start_stape_api( 'slow-stape-api.php' );
		}
		// Points each request of the batch at its container's stand-in once cURL holds its URL.
		add_action(
			'requests-curl.before_multi_add',
			static function ( $handle ) use ( $ports ) {
				$path = (string) wp_parse_url( (string) curl_getinfo( $handle, CURLINFO_EFFECTIVE_URL ), PHP_URL_PATH );
				curl_setopt( $handle, CURLOPT_URL, 'http://127.0.0.1:' . $ports[ explode( '/', $path )[4] ] . $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_setopt
			}
		);

		$started = microtime( true );
		$this->save_rows(
			array(
				'fr.localhost' => $this->row( 'GTM-FR' ),
				'de.localhost' => $this->row( 'GTM-DE', 'https://sgtm.de.example' ),
				'it.localhost' => $this->row( 'GTM-IT', 'https://sgtm.it.example' ),
			)
		);
		$seconds = microtime( true ) - $started;
		array_map( 'proc_terminate', $servers );

		$this->assertSame(
			array( 'loader of GTM-FR', 'loader of GTM-DE', 'loader of GTM-IT' ),
			array_column( $this->loaders(), 'js' )
		);
		$this->assertLessThan( 2.0, $seconds, 'Each fetch takes a second, so three in a row would take three.' );
	}

	public function test_cookies_and_string_headers_from_http_request_args_reach_the_stape_api(): void {
		if ( ! function_exists( 'curl_multi_init' ) ) {
			$this->markTestSkipped( 'Sends the batch through cURL to a local stand-in.' );
		}
		remove_filter( 'pre_http_request', array( $this, 'answer_stape_api' ), 10 );
		list( $server, $port ) = $this->start_stape_api( 'echo-headers-stape-api.php' );
		add_action(
			'requests-curl.before_multi_add',
			static function ( $handle ) use ( $port ) {
				$path = (string) wp_parse_url( (string) curl_getinfo( $handle, CURLINFO_EFFECTIVE_URL ), PHP_URL_PATH );
				curl_setopt( $handle, CURLOPT_URL, 'http://127.0.0.1:' . $port . $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_setopt
			}
		);
		add_filter(
			'http_request_args',
			static function ( $args ) {
				$args['cookies'] = array( 'session' => 'abc' );
				$args['headers'] = "Accept: */*\r\nContent-Type: application/json\r\nX-Proxy-Auth: token";
				return $args;
			}
		);

		$this->save_rows( array( 'fr.localhost' => $this->row( 'GTM-FR' ) ) );
		proc_terminate( $server );

		$this->assertSame( 'session=abc | token', $this->loaders()['fr.localhost']['js'] ?? null );
	}

	/**
	 * Skips a test that sends the batch over the network, without cURL's
	 * parallel requests.
	 */
	private function needs_curl_multi(): void {
		if ( ! function_exists( 'curl_multi_init' ) ) {
			$this->markTestSkipped( 'Sends the batch through cURL to a local stand-in.' );
		}
		remove_filter( 'pre_http_request', array( $this, 'answer_stape_api' ), 10 );
	}

	/**
	 * Starts the HTTPS Stape API stand-in and sends every Stape API request
	 * there, as cURL resolves it.
	 *
	 * @return array{0: resource, 1: string} The server process and its self-signed certificate.
	 */
	private function start_self_signed_stape_api() {
		$certificate         = tempnam( sys_get_temp_dir(), 'crt' );
		list( $server, $port ) = $this->start_stand_in( array( PHP_BINARY, __DIR__ . '/fixtures/self-signed-stape-api.php', '%port%', $certificate ) );
		add_action(
			'requests-curl.before_request',
			static function ( $handle ) use ( $port ) {
				curl_setopt( $handle, CURLOPT_CONNECT_TO, array( 'api.app.stape.io:443:127.0.0.1:' . $port ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_setopt
			}
		);
		return array( $server, $certificate );
	}

	/**
	 * A row's request goes through the proxy WordPress is set up with, as the
	 * default setup's does.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_a_rows_loader_request_goes_through_the_wordpress_proxy(): void {
		$this->needs_curl_multi();
		$log                  = tempnam( sys_get_temp_dir(), 'proxy' );
		list( $proxy, $port ) = $this->start_stand_in( array( PHP_BINARY, __DIR__ . '/fixtures/logging-proxy.php', '%port%', $log ) );
		define( 'WP_PROXY_HOST', '127.0.0.1' );
		define( 'WP_PROXY_PORT', (string) $port );
		// A request that skips the proxy reaches a closed local port, not the real API.
		add_action(
			'requests-curl.before_request',
			static function ( $handle ) {
				curl_setopt( $handle, CURLOPT_RESOLVE, array( 'api.app.stape.io:443:127.0.0.1' ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_setopt
			}
		);

		$this->save_rows( array( 'fr.localhost' => $this->row( 'GTM-FR' ) ) );
		proc_terminate( $proxy );

		// The stand-in's readiness check logs an empty line.
		$this->assertSame( array( 'CONNECT api.app.stape.io:443 HTTP/1.1' ), array_values( array_filter( file( $log, FILE_IGNORE_NEW_LINES ) ) ) );
	}

	public function test_a_rows_loader_request_skips_certificate_checks_when_http_request_args_turns_sslverify_off(): void {
		$this->needs_curl_multi();
		list( $server ) = $this->start_self_signed_stape_api();
		add_filter(
			'http_request_args',
			static function ( $args ) {
				$args['sslverify'] = false;
				return $args;
			}
		);

		$this->save_rows( array( 'fr.localhost' => $this->row( 'GTM-FR' ) ) );
		proc_terminate( $server );

		$this->assertSame( 'loader of GTM-FR', $this->loaders()['fr.localhost']['js'] ?? null, $this->loaders()['fr.localhost']['error'] ?? '' );
	}

	public function test_a_rows_loader_request_trusts_the_certificates_of_wordpress_ca_bundle(): void {
		$this->needs_curl_multi();
		list( $server, $certificate ) = $this->start_self_signed_stape_api();
		add_filter(
			'http_request_args',
			static function ( $args ) use ( $certificate ) {
				$args['sslcertificates'] = $certificate;
				return $args;
			}
		);

		$this->save_rows( array( 'fr.localhost' => $this->row( 'GTM-FR' ) ) );
		proc_terminate( $server );

		$this->assertSame( 'loader of GTM-FR', $this->loaders()['fr.localhost']['js'] ?? null, $this->loaders()['fr.localhost']['error'] ?? '' );
	}

	public function test_a_rows_loader_request_still_rejects_a_certificate_wordpress_does_not_trust(): void {
		$this->needs_curl_multi();
		list( $server ) = $this->start_self_signed_stape_api();

		$this->save_rows( array( 'fr.localhost' => $this->row( 'GTM-FR' ) ) );
		proc_terminate( $server );

		$this->assertSame( '', $this->loaders()['fr.localhost']['js'] ?? null );
		$this->assertStringContainsString( 'SSL certificate problem', $this->loaders()['fr.localhost']['error'] ?? '' );
	}
}
