<?php
/**
 * Domain loaders: the custom loader of each listed domain.
 *
 * @package    GTM_Server_Side
 * @subpackage GTM_Server_Side/includes
 * @since      2.4.0
 */

defined( 'ABSPATH' ) || exit;

/**
 * The custom loaders of the domain rows, stored by host in
 * `gtm_server_side_domain_loaders` (ADR 0001): which rows need one, what a
 * save of the General tab fetches, and what the cron retries. The default
 * setup's loader stays with GTM_Server_Side_Customer_Loader_Handler::refresh().
 *
 * It also decides which saves of the General tab purge the page caches: a
 * cached page keeps the old loader, or the old consent reader.
 */
class GTM_Server_Side_Domain_Loaders {
	/**
	 * The value each watched option had before this request first changed
	 * it, by option name.
	 *
	 * @var array<string, mixed>
	 */
	private static $before_save = array();

	/**
	 * The options of the General tab that set up Same Origin. While it is
	 * on, every row's loader is fetched through its Container API key, for
	 * its Proxy path, once for each spelling of its host (fr.example and
	 * www.fr.example): Stape builds the loader for the domain it is asked
	 * for, and a visitor loads it through the proxy on that domain.
	 */
	const SAME_ORIGIN_OPTIONS = array(
		GTM_SERVER_SIDE_FIELD_SAME_ORIGIN_ENABLE,
		GTM_SERVER_SIDE_FIELD_SAME_ORIGIN_PATH,
		GTM_SERVER_SIDE_FIELD_SAME_ORIGIN_API_KEY,
	);

	/**
	 * The options of the General tab that decide whether pages carry the
	 * consent reader, apart from Same Origin and the domain settings.
	 */
	const CONSENT_READER_OPTIONS = array(
		GTM_SERVER_SIDE_FIELD_WAIT_FOR_MARKETING_CONSENT,
		GTM_SERVER_SIDE_FIELD_COOKIE_KEEPER,
		GTM_SERVER_SIDE_FIELD_PLACEMENT,
	);

	/**
	 * Watches a save of the General tab, so that the request's shutdown
	 * fetches the loaders of the rows it changed and purges the page caches.
	 *
	 * @return void
	 */
	public static function watch_saves() {
		self::$before_save = array();
		foreach ( array_merge( array( GTM_SERVER_SIDE_FIELD_DOMAINS, GTM_SERVER_SIDE_FIELD_MULTI_DOMAIN_ENABLE ), self::CONSENT_READER_OPTIONS, self::SAME_ORIGIN_OPTIONS ) as $option ) {
			add_action( 'update_option_' . $option, array( self::class, 'remember_before_save' ), 10, 3 );
			add_action( 'add_option_' . $option, array( self::class, 'remember_added' ), 10, 2 );
		}
		// After the default setup's refresh, which keeps today's timing.
		add_action( 'shutdown', array( self::class, 'fetch_after_save' ), 20 );
	}

	/**
	 * Keeps the value an option had before the save, as its update_option
	 * action.
	 *
	 * @param mixed  $old_value The value before the save.
	 * @param mixed  $new_value The value after it.
	 * @param string $option    The option.
	 * @return void
	 */
	public static function remember_before_save( $old_value, $new_value, $option ) {
		if ( ! array_key_exists( $option, self::$before_save ) ) {
			self::$before_save[ $option ] = $old_value;
		}
	}

	/**
	 * Keeps that an option did not exist before the save, as its add_option
	 * action.
	 *
	 * @param string $option The option.
	 * @param mixed  $value  Its first value.
	 * @return void
	 */
	public static function remember_added( $option, $value ) {
		// WordPress stores every option of the tab on a save, so a new one can be added empty.
		if ( ! empty( $value ) ) {
			self::remember_before_save( false, $value, $option );
		}
	}

	/**
	 * Brings the rows' loaders up to date with a save that changed the
	 * toggle, the rows or Same Origin, then purges the page caches if needed,
	 * as the shutdown action.
	 *
	 * @return void
	 */
	public static function fetch_after_save() {
		if ( ! self::$before_save ) {
			return;
		}
		$before            = self::$before_save;
		self::$before_save = array();

		self::fetch_changed( $before );
		if ( self::needs_purge( $before ) ) {
			GTM_Server_Side_Helpers::finish_response();
			$rows_before = $before[ GTM_SERVER_SIDE_FIELD_DOMAINS ] ?? array();
			self::purge_page_caches( is_array( $rows_before ) ? array_keys( $rows_before ) : array() );
		}
	}

	/**
	 * Whether a save purges the page caches.
	 *
	 * @param array<string, mixed> $before The watched options' values before the save, by option name.
	 * @return bool
	 */
	private static function needs_purge( array $before ) {
		if ( self::waits_or_waited_for_consent( $before ) ) {
			return true;
		}
		$changed_besides_consent_reader = array_diff_key( $before, array_flip( self::CONSENT_READER_OPTIONS ) );
		return $changed_besides_consent_reader && ( self::is_on() || self::was_on( $before ) );
	}

	/**
	 * Whether "Wait for marketing consent" is ticked, or was before the save.
	 *
	 * @param array<string, mixed> $before The watched options' values before the save, by option name.
	 * @return bool
	 */
	private static function waits_or_waited_for_consent( array $before ) {
		$waits  = get_option( GTM_SERVER_SIDE_FIELD_WAIT_FOR_MARKETING_CONSENT );
		$waited = $before[ GTM_SERVER_SIDE_FIELD_WAIT_FOR_MARKETING_CONSENT ] ?? $waits;
		return in_array( GTM_SERVER_SIDE_FIELD_VALUE_YES, array( $waited, $waits ), true );
	}

	/**
	 * Removes the loader of every row that no longer needs one, and fetches,
	 * in one batch, the loader of every row the save changed in a way its
	 * loader depends on. While multiple domains are off, rows are not
	 * fetched; turning them on fetches every row that needs a loader, and so
	 * does a change of Same Origin while it is on, or was on before the save.
	 *
	 * @param array<string, mixed> $before The watched options' values before the save, by option name.
	 * @return void
	 */
	private static function fetch_changed( array $before ) {
		self::forget_cached_options();
		$rows    = self::rows();
		$loaders = self::stored();
		$needed  = array_intersect_key( $loaders, self::spellings( $rows ) );
		if ( $needed !== $loaders ) {
			update_option( GTM_SERVER_SIDE_FIELD_DOMAIN_LOADERS, $needed, true );
		}

		if ( ! self::is_on() ) {
			return;
		}

		$fetch_all  = ! self::was_on( $before ) || self::had_same_origin( $before ) || ( self::saved_same_origin( $before ) && GTM_Server_Side_Helpers::has_same_origin_settings() );
		$old_rows   = array_key_exists( GTM_SERVER_SIDE_FIELD_DOMAINS, $before ) ? $before[ GTM_SERVER_SIDE_FIELD_DOMAINS ] : $rows;
		$old_rows   = is_array( $old_rows ) ? $old_rows : array();
		$old_owners = self::spellings( $old_rows );
		$hosts      = array();
		foreach ( self::spellings( $rows ) as $spelling => $host ) {
			$old_owner = $old_owners[ $spelling ] ?? '';
			// A removed www. row hands its spelling to the other row, and a General-tab save has deleted its loader by now.
			$moved = $old_owner !== $host && '' === self::stored_loader( $spelling, $rows[ $host ] );
			if ( $fetch_all || $moved || self::loader_inputs( $old_rows[ $old_owner ] ?? array(), $spelling ) !== self::loader_inputs( $rows[ $host ], $spelling ) ) {
				$hosts[] = $spelling;
			}
		}

		if ( $hosts ) {
			GTM_Server_Side_Helpers::finish_response();
			self::store_fetched( $hosts );
		}
	}

	/**
	 * Fetches the loaders of `$hosts`, as store_fetched() does, and purges
	 * the page caches when a loader the pages print changed.
	 *
	 * @param string[] $hosts Spellings of the hosts of rows that need a loader, as spellings() keys them.
	 * @return void
	 */
	public static function fetch( array $hosts ) {
		if ( self::store_fetched( $hosts ) ) {
			self::purge_page_caches();
		}
	}

	/**
	 * Fetches the loaders of `$hosts` in one batch and stores each one, or
	 * the reason it failed with an empty loader. A row whose request would
	 * now differ keeps its stored loader: the save that changed it fetches
	 * its new one. A failure also keeps a loader another process stored
	 * while this batch ran.
	 *
	 * @param string[] $hosts Spellings of the hosts of rows that need a loader, as spellings() keys them.
	 * @return bool Whether the loader a page prints changed for any of `$hosts`.
	 */
	private static function store_fetched( array $hosts ) {
		$handler   = GTM_Server_Side_Customer_Loader_Handler::instance();
		$rows      = self::rows();
		$spellings = self::spellings( $rows );
		$hosts     = array_values( array_intersect( $hosts, array_keys( $spellings ) ) );
		$contexts  = array();
		$printed   = array();
		foreach ( $hosts as $host ) {
			$contexts[ $host ] = $handler->get_row_request_context( $rows[ $spellings[ $host ] ], $host );
			$printed[ $host ]  = self::stored_loader( $host, $rows[ $spellings[ $host ] ] );
		}

		$before  = self::stored();
		$results = $handler->send_batch( $contexts );
		// The batch can take a while: another save or the cron may have stored rows and loaders since.
		self::forget_cached_options();
		$rows      = self::rows();
		$spellings = self::spellings( $rows );
		$loaders   = self::stored();
		foreach ( $results as $host => $result ) {
			if ( ! isset( $spellings[ $host ] ) ) {
				continue;
			}
			$row = $rows[ $spellings[ $host ] ];
			if ( maybe_serialize( $handler->get_row_request_context( $row, $host ) ) !== maybe_serialize( $contexts[ $host ] ) ) {
				continue;
			}
			$entry  = $handler->loader_entry( $result ) + array( 'inputs' => self::loader_inputs( $row, $host ) );
			$stored = $loaders[ $host ] ?? array();
			if ( '' === $entry['js'] && '' !== (string) ( $stored['js'] ?? '' ) && ( $before[ $host ] ?? array() ) !== $stored ) {
				continue;
			}
			$loaders[ $host ] = $entry;
		}
		update_option( GTM_SERVER_SIDE_FIELD_DOMAIN_LOADERS, $loaders, true );

		foreach ( $printed as $host => $loader ) {
			if ( isset( $spellings[ $host ] ) && self::stored_loader( $host, $rows[ $spellings[ $host ] ] ) !== $loader ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Purges the page caches, WP Rocket's for every listed domain and for
	 * the rows before the save, which it may have deleted.
	 *
	 * @param string[] $rows_before_save Hosts of the rows before a save.
	 * @return void
	 */
	private static function purge_page_caches( array $rows_before_save = array() ) {
		$hosts = array_keys( GTM_Server_Side_Domain_Rows::listed() );
		foreach ( $rows_before_save as $host ) {
			if ( ! GTM_Server_Side_Domain_Rows::is_main_domain( (string) $host ) ) {
				$hosts[] = (string) $host;
			}
		}
		GTM_Server_Side_Page_Caches::purge( array_values( array_unique( $hosts ) ) );
	}

	/**
	 * The spellings, as spellings() keys them, that need a loader and have
	 * none, while multiple domains are on.
	 *
	 * @return string[]
	 */
	public static function missing() {
		if ( ! self::is_on() ) {
			return array();
		}
		$rows    = self::rows();
		$missing = array();
		foreach ( self::spellings( $rows ) as $spelling => $host ) {
			if ( '' === self::stored_loader( $spelling, $rows[ $host ] ) ) {
				$missing[] = (string) $spelling;
			}
		}
		return $missing;
	}

	/**
	 * The hosts a loader is fetched for, each with the host of the row it
	 * is for: every row that needs a loader, and while Same Origin is on,
	 * the other spelling of its host too, when the resolver gives that
	 * spelling's visitors this row.
	 *
	 * @param array<string, array<string, string>> $rows The stored rows, by host.
	 * @return array<string, string> Row host by spelling.
	 */
	private static function spellings( array $rows ) {
		$spellings = array();
		foreach ( $rows as $host => $row ) {
			if ( self::needs_loader( $row ) ) {
				$spellings[ (string) $host ] = (string) $host;
			}
		}
		if ( GTM_Server_Side_Helpers::has_same_origin_settings() ) {
			foreach ( $spellings as $host ) {
				$other = GTM_Server_Side_Domain_Rows::other_spelling( $host );
				if ( GTM_Server_Side_Domain_Resolver::matching_host( $other, $rows ) === $host ) {
					$spellings[ $other ] = $host;
				}
			}
		}
		return $spellings;
	}

	/**
	 * The loader `$row` prints on `$host`, or, while Same Origin is on, the
	 * one fetched for the visitor's own host, empty when that host is not a
	 * spelling of the row (spellings()): empty while the row needs none, or
	 * while the stored loader was fetched for other inputs, which a write
	 * lost to a concurrent one can leave behind.
	 *
	 * @param string                $host     A host, as GTM_Server_Side_Domain_Rows::listed() keys it.
	 * @param array<string, string> $row      Its stored row.
	 * @param string                $visitor  The visitor's host, normalised, when a visitor's request asks.
	 * @return string
	 */
	public static function loader_for( $host, $row, $visitor = '' ) {
		if ( ! self::needs_loader( $row ) ) {
			return '';
		}
		if ( '' === $visitor || ! GTM_Server_Side_Helpers::has_same_origin_settings() ) {
			return self::stored_loader( $host, $row );
		}
		// A Same Origin loader loads through the proxy on the host it was fetched for: only the visitor's own will do.
		return ( self::spellings( self::rows() )[ $visitor ] ?? '' ) === $host ? self::stored_loader( $visitor, $row ) : '';
	}

	/**
	 * The loader stored for `$spelling`, if it was fetched for `$row`'s
	 * current inputs.
	 *
	 * @param string                $spelling A host, as spellings() keys it.
	 * @param array<string, string> $row      The row it is for.
	 * @return string
	 */
	private static function stored_loader( $spelling, $row ) {
		$entry = self::stored()[ $spelling ] ?? array();
		if ( ! is_array( $entry['inputs'] ?? null ) || self::stored_inputs( $entry['inputs'] ) !== self::loader_inputs( $row, $spelling ) ) {
			return '';
		}
		return (string) ( $entry['js'] ?? '' );
	}

	/**
	 * Why the loader of `$host` could not be fetched, while its row has none;
	 * otherwise why the loader of its other spelling could not be, named by
	 * that spelling, when that spelling belongs to this row (spellings()).
	 *
	 * @param string $host A host, as GTM_Server_Side_Domain_Rows::listed() keys it.
	 * @return string Empty when the row has its loaders or never failed.
	 */
	public static function error_for( $host ) {
		$error = self::stored_error( $host );
		$other = GTM_Server_Side_Domain_Rows::other_spelling( $host );
		if ( '' === $error && ( self::spellings( self::rows() )[ $other ] ?? '' ) === $host && '' !== self::stored_error( $other ) ) {
			$error = $other . ': ' . self::stored_error( $other );
		}
		return $error;
	}

	/**
	 * Why the loader stored for `$spelling` could not be fetched, while it
	 * has none.
	 *
	 * @param string $spelling A host, as spellings() keys it.
	 * @return string
	 */
	private static function stored_error( $spelling ) {
		$entry = self::stored()[ $spelling ] ?? array();
		return '' === (string) ( $entry['js'] ?? '' ) ? (string) ( $entry['error'] ?? '' ) : '';
	}

	/**
	 * Whether a row needs its own custom loader: in Same Origin mode every
	 * filled row, which loads through the Container API key; otherwise a
	 * filled row with a Stape container ID.
	 *
	 * @param array<string, string> $row A stored row.
	 * @return bool
	 */
	public static function needs_loader( $row ) {
		return GTM_Server_Side_Domain_Rows::is_filled( $row )
			&& ( GTM_Server_Side_Helpers::has_same_origin_settings() || '' !== (string) ( $row['web_identifier'] ?? '' ) );
	}

	/**
	 * Whether the save changed a Same Origin option.
	 *
	 * @param array<string, mixed> $before The watched options' values before the save, by option name.
	 * @return bool
	 */
	private static function saved_same_origin( array $before ) {
		return array() !== array_intersect_key( $before, array_flip( self::SAME_ORIGIN_OPTIONS ) );
	}

	/**
	 * Whether Same Origin was set up before the save.
	 *
	 * @param array<string, mixed> $before The watched options' values before the save, by option name.
	 * @return bool
	 */
	private static function had_same_origin( array $before ) {
		$value = static function ( $option ) use ( $before ) {
			return (string) ( array_key_exists( $option, $before ) ? $before[ $option ] : get_option( $option, '' ) );
		};
		return array_intersect_key( $before, array_flip( self::SAME_ORIGIN_OPTIONS ) )
			&& GTM_SERVER_SIDE_FIELD_VALUE_YES === $value( GTM_SERVER_SIDE_FIELD_SAME_ORIGIN_ENABLE )
			&& '' !== $value( GTM_SERVER_SIDE_FIELD_SAME_ORIGIN_PATH )
			&& '' !== $value( GTM_SERVER_SIDE_FIELD_SAME_ORIGIN_API_KEY );
	}

	/**
	 * What a row's loader is built from: its fields, and while Same Origin
	 * is on, the Proxy path under the Site Address, the port the site is
	 * served on at `$spelling` and the Container API key's container.
	 *
	 * @param array<string, string> $row      A stored row.
	 * @param string                $spelling The host its loader is for, as spellings() keys it.
	 * @return array<string, string>
	 */
	private static function loader_inputs( $row, $spelling ) {
		$inputs = array();
		foreach ( GTM_Server_Side_Domain_Rows::FIELDS as $field ) {
			$inputs[ $field ] = (string) ( $row[ $field ] ?? '' );
		}
		if ( GTM_Server_Side_Helpers::has_same_origin_settings() ) {
			$key                             = GTM_Server_Side_Helpers::parse_stape_api_key( GTM_Server_Side_Helpers::get_same_origin_api_key() );
			$inputs['same_origin_path']      = GTM_Server_Side_Helpers::get_same_origin_base_path();
			$inputs['same_origin_port']      = GTM_Server_Side_Domain_Rows::port_on( $spelling );
			$inputs['same_origin_container'] = null === $key ? '' : (string) $key[1];
		}
		return $inputs;
	}

	/**
	 * The inputs a stored loader was fetched for, in the shape of
	 * loader_inputs(): its row's fields, and the Same Origin inputs only if
	 * it was fetched while Same Origin was on.
	 *
	 * @param array<string, string> $inputs A stored entry's inputs.
	 * @return array<string, string>
	 */
	private static function stored_inputs( array $inputs ) {
		$stored = array();
		foreach ( GTM_Server_Side_Domain_Rows::FIELDS as $field ) {
			$stored[ $field ] = (string) ( $inputs[ $field ] ?? '' );
		}
		foreach ( array( 'same_origin_path', 'same_origin_port', 'same_origin_container' ) as $name ) {
			if ( isset( $inputs[ $name ] ) ) {
				$stored[ $name ] = (string) $inputs[ $name ];
			}
		}
		return $stored;
	}

	/**
	 * Makes the next get_option() read the database, where another process
	 * may have stored a newer value than this one's cached copy.
	 *
	 * @return void
	 */
	private static function forget_cached_options() {
		foreach ( array( 'alloptions', 'notoptions', GTM_SERVER_SIDE_FIELD_DOMAINS, GTM_SERVER_SIDE_FIELD_DOMAIN_LOADERS ) as $key ) {
			wp_cache_delete( $key, 'options' );
		}
	}

	/**
	 * Whether multiple domains were on before the save.
	 *
	 * @param array<string, mixed> $before The watched options' values before the save, by option name.
	 * @return bool
	 */
	private static function was_on( array $before ) {
		return array_key_exists( GTM_SERVER_SIDE_FIELD_MULTI_DOMAIN_ENABLE, $before )
			? GTM_SERVER_SIDE_FIELD_VALUE_YES === $before[ GTM_SERVER_SIDE_FIELD_MULTI_DOMAIN_ENABLE ]
			: self::is_on();
	}

	/**
	 * Whether multiple domains are on.
	 *
	 * @return bool
	 */
	private static function is_on() {
		return GTM_SERVER_SIDE_FIELD_VALUE_YES === get_option( GTM_SERVER_SIDE_FIELD_MULTI_DOMAIN_ENABLE );
	}

	/**
	 * The stored rows, by host.
	 *
	 * @return array<string, array<string, string>>
	 */
	private static function rows() {
		$rows = get_option( GTM_SERVER_SIDE_FIELD_DOMAINS, array() );
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * The stored loader entries, by host.
	 *
	 * @return array<string, array{js: string, error: string, inputs: array<string, string>}>
	 */
	private static function stored() {
		$loaders = get_option( GTM_SERVER_SIDE_FIELD_DOMAIN_LOADERS, array() );
		return is_array( $loaders ) ? $loaders : array();
	}
}
