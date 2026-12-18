<?php
/**
 * The domain resolver: which GTM setup a request gets, from its host and the
 * stored domain rows.
 *
 * @package GTM_Server_Side
 */

/**
 * Request host plus stored options in, resolved setup out.
 */
class DomainResolverTest extends WP_UnitTestCase {

	/**
	 * A filled row for fr.localhost.
	 */
	const FR_ROW = array(
		'source'            => 'polylang',
		'web_container_id'  => 'GTM-FR',
		'web_container_url' => 'https://sgtm.fr.example',
		'web_identifier'    => 'frstape',
		'cookie_keeper'     => 'yes',
	);

	/**
	 * Seeds the default setup and turns multiple domains on with the fr row.
	 */
	public function set_up(): void {
		parent::set_up();

		update_option( GTM_SERVER_SIDE_FIELD_WEB_CONTAINER_ID, 'GTM-DEFAULT' );
		update_option( GTM_SERVER_SIDE_FIELD_WEB_CONTAINER_URL, 'https://sgtm.default.example' );
		update_option( GTM_SERVER_SIDE_FIELD_WEB_IDENTIFIER, 'defaultstape' );
		update_option( GTM_SERVER_SIDE_FIELD_COOKIE_KEEPER, '' );
		update_option( GTM_SERVER_SIDE_GTM_CUSTOM_LOADER_FROM_API, '<script>default loader</script>' );
		update_option( GTM_SERVER_SIDE_FIELD_MULTI_DOMAIN_ENABLE, 'yes' );
		update_option( GTM_SERVER_SIDE_FIELD_DOMAINS, array( 'fr.localhost' => self::FR_ROW ) );
	}

	/**
	 * Restores the host and forgets the resolved setup.
	 */
	public function tear_down(): void {
		unset( $_SERVER['HTTP_HOST'] );
		GTM_Server_Side_Domain_Resolver::reset();

		parent::tear_down();
	}

	/**
	 * The setup a request on `$host` gets.
	 *
	 * @param string $host The request's Host header.
	 * @return array<string, string>
	 */
	private function setup_for( $host ) {
		$_SERVER['HTTP_HOST'] = $host;
		GTM_Server_Side_Domain_Resolver::reset();

		return GTM_Server_Side_Domain_Resolver::setup();
	}

	/**
	 * A visitor on a listed domain with a filled row gets that row's setup.
	 */
	public function test_a_filled_row_gives_its_own_setup(): void {
		$setup = $this->setup_for( 'fr.localhost' );

		$this->assertSame( 'GTM-FR', $setup['web_container_id'] );
		$this->assertSame( 'https://sgtm.fr.example', $setup['web_container_url'] );
		$this->assertSame( 'frstape', $setup['web_identifier'] );
		$this->assertSame( 'yes', $setup['cookie_keeper'] );
	}

	/**
	 * A host no row lists gets the default setup.
	 */
	public function test_an_unlisted_host_gets_the_default_setup(): void {
		$this->assertSame( $this->default_setup(), $this->setup_for( 'other.localhost' ) );
	}

	/**
	 * With multiple domains off, a filled row is ignored.
	 */
	public function test_the_toggle_off_gives_the_default_setup_on_a_filled_row(): void {
		update_option( GTM_SERVER_SIDE_FIELD_MULTI_DOMAIN_ENABLE, '' );

		$this->assertSame( $this->default_setup(), $this->setup_for( 'fr.localhost' ) );
	}

	/**
	 * A domain that became the main domain gets the default setup at once, as
	 * the domains table shows it, though its old row is stored until a save.
	 *
	 * @dataProvider main_domain_spellings
	 *
	 * @param string $host The request's Host header.
	 */
	public function test_the_main_domain_ignores_the_row_it_had_before( $host ): void {
		add_filter( 'pre_option_home', static fn() => 'https://fr.localhost' );

		$this->assertSame( $this->default_setup(), $this->setup_for( $host ) );
	}

	/**
	 * The main domain's two spellings.
	 *
	 * @return array<string, string[]>
	 */
	public static function main_domain_spellings(): array {
		return array(
			'bare' => array( 'fr.localhost' ),
			'www'  => array( 'www.fr.localhost' ),
		);
	}

	/**
	 * A listed domain whose row has every field empty keeps today's tracking.
	 */
	public function test_an_empty_row_gives_the_default_setup(): void {
		$this->store_rows(
			array(
				'de.localhost' => array(
					'source'            => 'polylang',
					'web_container_id'  => '',
					'web_container_url' => '',
					'web_identifier'    => '',
					'cookie_keeper'     => '',
				),
			)
		);

		$this->assertSame( $this->default_setup(), $this->setup_for( 'de.localhost' ) );
	}

	/**
	 * Case, a port and a trailing dot don't stop a host from matching its row.
	 *
	 * @dataProvider spellings_of_fr
	 *
	 * @param string $host A spelling of fr.localhost.
	 */
	public function test_the_request_host_is_normalised_before_matching( $host ): void {
		$this->assertSame( 'GTM-FR', $this->setup_for( $host )['web_container_id'] );
	}

	/**
	 * Request hosts that are fr.localhost once normalised.
	 *
	 * @return array<string, array{string}>
	 */
	public function spellings_of_fr() {
		return array(
			'upper case'          => array( 'FR.LocalHost' ),
			'port'                => array( 'fr.localhost:8889' ),
			'trailing dot'        => array( 'fr.localhost.' ),
			'trailing dot, port'  => array( 'fr.localhost.:8889' ),
			'surrounding spaces'  => array( ' fr.localhost ' ),
		);
	}

	/**
	 * A host in Unicode matches the row stored in punycode, where intl is loaded.
	 */
	public function test_a_unicode_host_matches_its_punycode_row(): void {
		if ( ! function_exists( 'idn_to_ascii' ) ) {
			$this->markTestSkipped( 'The intl extension is not loaded.' );
		}
		$this->store_rows( array( 'xn--mnchen-3ya.localhost' => array( 'web_container_id' => 'GTM-MUC' ) + self::FR_ROW ) );

		$this->assertSame( 'GTM-MUC', $this->setup_for( 'München.localhost' )['web_container_id'] );
	}

	/**
	 * A row stored under a URL or a mixed-case host is reduced to its host.
	 */
	public function test_a_stored_url_is_reduced_to_its_host(): void {
		$this->store_rows( array( 'https://DE.localhost:8889/shop/' => array( 'web_container_id' => 'GTM-DE' ) + self::FR_ROW ) );

		$this->assertSame( 'GTM-DE', $this->setup_for( 'de.localhost' )['web_container_id'] );
	}

	/**
	 * A visitor on the www. spelling of a listed domain gets its row.
	 */
	public function test_the_www_spelling_of_a_listed_domain_gets_its_row(): void {
		$this->assertSame( 'GTM-FR', $this->setup_for( 'www.fr.localhost' )['web_container_id'] );
	}

	/**
	 * A row listed with www. also covers the host without it.
	 */
	public function test_a_row_listed_with_www_covers_the_bare_host(): void {
		$this->store_rows( array( 'www.de.localhost' => array( 'web_container_id' => 'GTM-DE' ) + self::FR_ROW ) );

		$this->assertSame( 'GTM-DE', $this->setup_for( 'de.localhost' )['web_container_id'] );
	}

	/**
	 * When both spellings are listed, each host gets its exact row.
	 */
	public function test_the_exact_host_wins_when_both_spellings_are_listed(): void {
		$this->store_rows(
			array(
				'it.localhost'     => array( 'web_container_id' => 'GTM-IT' ) + self::FR_ROW,
				'www.it.localhost' => array( 'web_container_id' => 'GTM-WWW-IT' ) + self::FR_ROW,
			)
		);

		$this->assertSame( 'GTM-IT', $this->setup_for( 'it.localhost' )['web_container_id'] );
		$this->assertSame( 'GTM-WWW-IT', $this->setup_for( 'www.it.localhost' )['web_container_id'] );
	}

	/**
	 * A subdomain of a listed domain is not that domain.
	 */
	public function test_a_subdomain_of_a_listed_domain_gets_the_default_setup(): void {
		$this->assertSame( $this->default_setup(), $this->setup_for( 'shop.fr.localhost' ) );
	}

	/**
	 * A missing, empty or malformed Host header gets the default setup.
	 *
	 * @dataProvider malformed_hosts
	 *
	 * @param string|null $host The Host header, or null for none.
	 */
	public function test_a_missing_or_malformed_host_gets_the_default_setup( $host ): void {
		if ( null === $host ) {
			unset( $_SERVER['HTTP_HOST'] );
			GTM_Server_Side_Domain_Resolver::reset();
			$setup = GTM_Server_Side_Domain_Resolver::setup();
		} else {
			$setup = $this->setup_for( $host );
		}

		$this->assertSame( $this->default_setup(), $setup );
	}

	/**
	 * Host headers no row may match.
	 *
	 * @return array<string, array{string|null}>
	 */
	public function malformed_hosts() {
		return array(
			'missing'          => array( null ),
			'empty'            => array( '' ),
			'only a port'      => array( ':8889' ),
			'path'             => array( 'fr.localhost/shop' ),
			'user info'        => array( 'evil@fr.localhost' ),
			'non-numeric port' => array( 'fr.localhost:abc' ),
			'space inside'     => array( 'fr .localhost' ),
			'two hosts'        => array( 'fr.localhost, de.localhost' ),
		);
	}

	/**
	 * A proxy that rewrites Host can name the real host through the filter.
	 */
	public function test_the_request_host_filter_names_the_host_to_match(): void {
		add_filter(
			'gtm_server_side_request_host',
			static function () {
				return 'fr.localhost';
			}
		);

		$this->assertSame( 'GTM-FR', $this->setup_for( 'backend.internal:8080' )['web_container_id'] );
	}

	/**
	 * X-Forwarded-Host, which any client can send, never picks a row.
	 */
	public function test_x_forwarded_host_is_ignored(): void {
		$_SERVER['HTTP_X_FORWARDED_HOST'] = 'fr.localhost';

		try {
			$this->assertSame( $this->default_setup(), $this->setup_for( 'localhost' ) );
		} finally {
			unset( $_SERVER['HTTP_X_FORWARDED_HOST'] );
		}
	}

	/**
	 * Cron has no visitor, so it gets the default setup on any host.
	 */
	public function test_cron_gets_the_default_setup(): void {
		add_filter( 'wp_doing_cron', '__return_true' );

		$this->assertSame( $this->default_setup(), $this->setup_for( 'fr.localhost' ) );
	}

	/**
	 * Admin requests never match, even on a listed domain.
	 */
	public function test_admin_gets_the_default_setup(): void {
		set_current_screen( 'dashboard' );

		try {
			$this->assertSame( $this->default_setup(), $this->setup_for( 'fr.localhost' ) );
		} finally {
			set_current_screen( 'front' );
		}
	}

	/**
	 * An admin save that reads the default setup before storing it still
	 * hands the new values to the loader fetch that runs after it.
	 */
	public function test_admin_reads_the_default_setup_as_it_is_now(): void {
		set_current_screen( 'dashboard' );

		try {
			$this->setup_for( 'localhost' );
			update_option( GTM_SERVER_SIDE_FIELD_WEB_CONTAINER_ID, 'GTM-SAVED' );

			$this->assertSame( 'GTM-SAVED', GTM_Server_Side_Helpers::get_raw_gtm_container_id() );
		} finally {
			set_current_screen( 'front' );
		}
	}

	/**
	 * WP-CLI has no visitor, so it gets the default setup on any host.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_wp_cli_gets_the_default_setup(): void {
		define( 'WP_CLI', true );

		$this->assertSame( $this->default_setup(), $this->setup_for( 'fr.localhost' ) );
	}

	/**
	 * The snippet's getters print a filled row's own values.
	 */
	public function test_the_helpers_print_the_rows_values(): void {
		$this->store_rows( array() );
		update_option(
			GTM_SERVER_SIDE_FIELD_DOMAIN_LOADERS,
			array(
				'fr.localhost' => array(
					'js'     => '<script>fr loader</script>',
					'error'  => '',
					'inputs' => self::FR_ROW,
				),
			)
		);
		$this->setup_for( 'fr.localhost' );

		$this->assertSame( 'GTM-FR', GTM_Server_Side_Helpers::get_raw_gtm_container_id() );
		$this->assertSame( 'https://sgtm.fr.example', GTM_Server_Side_Helpers::get_gtm_container_url() );
		$this->assertSame( 'frstape', GTM_Server_Side_Helpers::get_raw_gtm_container_identifier() );
		$this->assertTrue( GTM_Server_Side_Helpers::is_enable_cookie_keeper() );
		$this->assertSame( '<script>fr loader</script>', GTM_Server_Side_Helpers::get_gtm_custom_loader_from_api() );
	}

	/**
	 * Same Origin, set up after a row's loader was fetched, keeps that
	 * loader off the row: the row no longer needs one.
	 */
	public function test_a_rows_stored_loader_is_not_used_once_same_origin_is_set_up(): void {
		update_option(
			GTM_SERVER_SIDE_FIELD_DOMAIN_LOADERS,
			array(
				'fr.localhost' => array(
					'js'     => '<script>fr loader</script>',
					'error'  => '',
					'inputs' => self::FR_ROW,
				),
			)
		);
		update_option( GTM_SERVER_SIDE_FIELD_SAME_ORIGIN_ENABLE, 'yes' );
		update_option( GTM_SERVER_SIDE_FIELD_SAME_ORIGIN_PATH, '/metrics' );
		update_option( GTM_SERVER_SIDE_FIELD_SAME_ORIGIN_API_KEY, 'test-key' );

		$this->assertSame( '', $this->setup_for( 'fr.localhost' )['custom_loader'] );
	}

	/**
	 * The disguised Web GTM ID and Stape container ID the default setup
	 * generated never show on a filled row.
	 */
	public function test_a_row_never_prints_the_default_setups_disguised_values(): void {
		$this->setup_for( 'localhost' );
		$default_id         = GTM_Server_Side_Helpers::get_gtm_container_id();
		$default_identifier = GTM_Server_Side_Helpers::get_gtm_container_identifier();

		$this->setup_for( 'fr.localhost' );

		$this->assertStringContainsString( rawurlencode( base64_encode( 'id=GTM-FR' ) ), GTM_Server_Side_Helpers::get_gtm_container_id() ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
		$this->assertStringEndsWith( 'frstape', GTM_Server_Side_Helpers::get_gtm_container_identifier() );

		$this->setup_for( 'localhost' );

		$this->assertSame( $default_id, GTM_Server_Side_Helpers::get_gtm_container_id() );
		$this->assertSame( $default_identifier, GTM_Server_Side_Helpers::get_gtm_container_identifier() );
	}

	/**
	 * Saving a row with a new Web GTM ID generates its disguised values
	 * again; the rows that kept theirs keep their disguised values.
	 */
	public function test_a_rows_disguised_values_follow_its_saved_ids(): void {
		$this->store_rows( array( 'de.localhost' => array( 'web_container_id' => 'GTM-DE' ) + self::FR_ROW ) );
		$this->setup_for( 'de.localhost' );
		$de_id = GTM_Server_Side_Helpers::get_gtm_container_id();
		$this->setup_for( 'fr.localhost' );
		GTM_Server_Side_Helpers::get_gtm_container_id();
		GTM_Server_Side_Helpers::get_gtm_container_identifier();

		update_option(
			GTM_SERVER_SIDE_FIELD_DOMAINS,
			array(
				'fr.localhost' => array( 'web_container_id' => 'GTM-FR2' ) + self::FR_ROW,
				'de.localhost' => array( 'web_container_id' => 'GTM-DE' ) + self::FR_ROW,
			)
		);

		$this->assertFalse( get_transient( 'gtm_server_side_web_container_id__a3194832d3b1__generated' ) );
		$this->assertFalse( get_transient( 'gtm_server_side_web_identifier__a3194832d3b1__generated' ) );

		$this->setup_for( 'fr.localhost' );
		$this->assertStringContainsString( rawurlencode( base64_encode( 'id=GTM-FR2' ) ), GTM_Server_Side_Helpers::get_gtm_container_id() ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
		$this->setup_for( 'de.localhost' );
		$this->assertSame( $de_id, GTM_Server_Side_Helpers::get_gtm_container_id() );
	}

	/**
	 * The default setup keeps its disguised values under today's transient
	 * names, with the toggle on and filled rows listed.
	 */
	public function test_the_default_setup_keeps_its_disguised_values_under_todays_transients(): void {
		$this->setup_for( 'localhost' );

		$id         = GTM_Server_Side_Helpers::get_gtm_container_id();
		$identifier = GTM_Server_Side_Helpers::get_gtm_container_identifier();

		$this->assertStringContainsString( rawurlencode( base64_encode( 'id=GTM-DEFAULT' ) ), $id ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
		$this->assertStringEndsWith( 'defaultstape', $identifier );
		$this->assertSame( $id, get_transient( 'gtm_server_side_web_container_id__generated' ) );
		$this->assertSame( $identifier, get_transient( 'gtm_server_side_web_identifier__generated' ) );
	}

	/**
	 * Disguised values the default setup cached before the update are the
	 * ones it prints after it, with the toggle on and filled rows listed.
	 */
	public function test_the_default_setup_prints_the_disguised_values_it_cached_before_the_update(): void {
		set_transient( 'gtm_server_side_web_container_id__generated', 'kQ=aWQ9R1RNLURFRkFVTFQ%3D&sort=asc' );
		set_transient( 'gtm_server_side_web_identifier__generated', 'x7Kdefaultstape' );

		$this->setup_for( 'localhost' );

		$this->assertSame( 'kQ=aWQ9R1RNLURFRkFVTFQ%3D&sort=asc', GTM_Server_Side_Helpers::get_gtm_container_id() );
		$this->assertSame( 'x7Kdefaultstape', GTM_Server_Side_Helpers::get_gtm_container_identifier() );
	}

	/**
	 * Saving the default setup's Web GTM ID in the admin clears the default
	 * setup's disguised values as before, and leaves every row's alone.
	 */
	public function test_saving_the_default_web_gtm_id_clears_only_the_default_setups_disguised_values(): void {
		GTM_Server_Side_Admin_Settings::instance()->init();
		$this->setup_for( 'localhost' );
		GTM_Server_Side_Helpers::get_gtm_container_id();
		GTM_Server_Side_Helpers::get_gtm_container_identifier();
		$this->setup_for( 'fr.localhost' );
		$fr_id         = GTM_Server_Side_Helpers::get_gtm_container_id();
		$fr_identifier = GTM_Server_Side_Helpers::get_gtm_container_identifier();

		update_option( GTM_SERVER_SIDE_FIELD_WEB_CONTAINER_ID, 'GTM-DEFAULT2' );

		$this->assertFalse( get_transient( 'gtm_server_side_web_container_id__generated' ) );
		$this->assertFalse( get_transient( 'gtm_server_side_web_identifier__generated' ) );
		$this->setup_for( 'fr.localhost' );
		$this->assertSame( $fr_id, GTM_Server_Side_Helpers::get_gtm_container_id() );
		$this->assertSame( $fr_identifier, GTM_Server_Side_Helpers::get_gtm_container_identifier() );
	}

	/**
	 * Saving a row with a new Stape container ID generates its disguised
	 * values again, and leaves the other row's and the default setup's alone.
	 */
	public function test_a_rows_disguised_values_follow_its_saved_stape_container_id(): void {
		set_transient( 'gtm_server_side_web_container_id__generated', 'kQ=aWQ9R1RNLURFRkFVTFQ%3D&sort=asc' );
		set_transient( 'gtm_server_side_web_identifier__generated', 'x7Kdefaultstape' );
		$de_row = array( 'web_container_id' => 'GTM-DE' ) + self::FR_ROW;
		$this->store_rows( array( 'de.localhost' => $de_row ) );
		$this->setup_for( 'de.localhost' );
		$de_identifier = GTM_Server_Side_Helpers::get_gtm_container_identifier();
		$this->setup_for( 'fr.localhost' );
		GTM_Server_Side_Helpers::get_gtm_container_id();
		GTM_Server_Side_Helpers::get_gtm_container_identifier();

		update_option(
			GTM_SERVER_SIDE_FIELD_DOMAINS,
			array(
				'fr.localhost' => array( 'web_identifier' => 'frstape2' ) + self::FR_ROW,
				'de.localhost' => $de_row,
			)
		);

		$this->assertFalse( get_transient( 'gtm_server_side_web_container_id__a3194832d3b1__generated' ) );
		$this->assertFalse( get_transient( 'gtm_server_side_web_identifier__a3194832d3b1__generated' ) );

		$this->setup_for( 'fr.localhost' );
		$this->assertStringEndsWith( 'frstape2', GTM_Server_Side_Helpers::get_gtm_container_identifier() );
		$this->setup_for( 'de.localhost' );
		$this->assertSame( $de_identifier, GTM_Server_Side_Helpers::get_gtm_container_identifier() );
		$this->assertSame( 'kQ=aWQ9R1RNLURFRkFVTFQ%3D&sort=asc', get_transient( 'gtm_server_side_web_container_id__generated' ) );
		$this->assertSame( 'x7Kdefaultstape', get_transient( 'gtm_server_side_web_identifier__generated' ) );
	}

	/**
	 * Saving a row that keeps its Web GTM ID and Stape container ID keeps its
	 * disguised values, even when its other fields change.
	 */
	public function test_a_save_that_keeps_a_rows_ids_keeps_its_disguised_values(): void {
		$this->setup_for( 'fr.localhost' );
		$fr_id         = GTM_Server_Side_Helpers::get_gtm_container_id();
		$fr_identifier = GTM_Server_Side_Helpers::get_gtm_container_identifier();

		update_option( GTM_SERVER_SIDE_FIELD_DOMAINS, array( 'fr.localhost' => array( 'web_container_url' => 'https://sgtm2.fr.example' ) + self::FR_ROW ) );

		$this->setup_for( 'fr.localhost' );
		$this->assertSame( $fr_id, GTM_Server_Side_Helpers::get_gtm_container_id() );
		$this->assertSame( $fr_identifier, GTM_Server_Side_Helpers::get_gtm_container_identifier() );
	}

	/**
	 * Two filled rows each print disguised values made from their own IDs,
	 * kept under transients named after the first 12 hex characters of the
	 * row host's md5 (DEV-14566 point 7).
	 */
	public function test_each_filled_row_keeps_its_own_disguised_values_under_its_hosts_transients(): void {
		$this->store_rows(
			array(
				'de.localhost' => array(
					'web_container_id' => 'GTM-DE',
					'web_identifier'   => 'destape',
				) + self::FR_ROW,
			)
		);

		$this->setup_for( 'fr.localhost' );
		$fr_id         = GTM_Server_Side_Helpers::get_gtm_container_id();
		$fr_identifier = GTM_Server_Side_Helpers::get_gtm_container_identifier();
		$this->setup_for( 'de.localhost' );
		$de_id         = GTM_Server_Side_Helpers::get_gtm_container_id();
		$de_identifier = GTM_Server_Side_Helpers::get_gtm_container_identifier();

		$this->assertStringContainsString( rawurlencode( base64_encode( 'id=GTM-FR' ) ), $fr_id ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
		$this->assertStringEndsWith( 'frstape', $fr_identifier );
		$this->assertStringContainsString( rawurlencode( base64_encode( 'id=GTM-DE' ) ), $de_id ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
		$this->assertStringEndsWith( 'destape', $de_identifier );
		$this->assertSame( $fr_id, get_transient( 'gtm_server_side_web_container_id__a3194832d3b1__generated' ) );
		$this->assertSame( $fr_identifier, get_transient( 'gtm_server_side_web_identifier__a3194832d3b1__generated' ) );
		$this->assertSame( $de_id, get_transient( 'gtm_server_side_web_container_id__6a8c6d869b66__generated' ) );
		$this->assertSame( $de_identifier, get_transient( 'gtm_server_side_web_identifier__6a8c6d869b66__generated' ) );
		$this->assertFalse( get_transient( 'gtm_server_side_web_container_id__generated' ) );
		$this->assertFalse( get_transient( 'gtm_server_side_web_identifier__generated' ) );
	}

	/**
	 * Rows stored again after their option was deleted, as WP-CLI can do,
	 * generate their disguised values from the new IDs.
	 */
	public function test_deleting_the_rows_option_forgets_their_disguised_values(): void {
		$this->setup_for( 'fr.localhost' );
		GTM_Server_Side_Helpers::get_gtm_container_id();
		GTM_Server_Side_Helpers::get_gtm_container_identifier();

		delete_option( GTM_SERVER_SIDE_FIELD_DOMAINS );
		update_option(
			GTM_SERVER_SIDE_FIELD_DOMAINS,
			array(
				'fr.localhost' => array(
					'web_container_id' => 'GTM-FR2',
					'web_identifier'   => 'frstape2',
				) + self::FR_ROW,
			)
		);
		$this->setup_for( 'fr.localhost' );

		$this->assertStringContainsString( rawurlencode( base64_encode( 'id=GTM-FR2' ) ), GTM_Server_Side_Helpers::get_gtm_container_id() ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
		$this->assertStringEndsWith( 'frstape2', GTM_Server_Side_Helpers::get_gtm_container_identifier() );
	}

	/**
	 * A row with only a Web GTM ID loads Google's standard gtm.js, with nothing
	 * from the default setup.
	 */
	public function test_a_row_with_only_a_web_gtm_id_takes_nothing_from_the_default_setup(): void {
		$this->store_rows(
			array(
				'de.localhost' => array(
					'source'            => 'polylang',
					'web_container_id'  => 'GTM-DE',
					'web_container_url' => '',
					'web_identifier'    => '',
					'cookie_keeper'     => '',
				),
			)
		);
		update_option( GTM_SERVER_SIDE_FIELD_COOKIE_KEEPER, 'yes' );
		$this->setup_for( 'de.localhost' );

		$this->assertSame( 'GTM-DE', GTM_Server_Side_Helpers::get_gtm_container_id() );
		$this->assertSame( 'https://www.googletagmanager.com', GTM_Server_Side_Helpers::get_gtm_container_url() );
		$this->assertSame( 'gtm', GTM_Server_Side_Helpers::get_gtm_container_identifier() );
		$this->assertFalse( GTM_Server_Side_Helpers::is_enable_cookie_keeper() );
		$this->assertFalse( GTM_Server_Side_Helpers::has_gtm_custom_loader_from_api() );
	}

	/**
	 * Stores these rows next to the fr row.
	 *
	 * @param array<string, array<string, string>> $rows Rows by host.
	 * @return void
	 */
	private function store_rows( $rows ) {
		update_option( GTM_SERVER_SIDE_FIELD_DOMAINS, array( 'fr.localhost' => self::FR_ROW ) + $rows );
	}

	/**
	 * The default setup, as set_up() seeds it.
	 *
	 * @return array<string, string>
	 */
	private function default_setup() {
		return array(
			'web_container_id'  => 'GTM-DEFAULT',
			'web_container_url' => 'https://sgtm.default.example',
			'web_identifier'    => 'defaultstape',
			'cookie_keeper'     => '',
			'custom_loader'     => '<script>default loader</script>',
		);
	}
}
