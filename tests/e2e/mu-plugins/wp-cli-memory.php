<?php
/**
 * Plugin Name:       GTM Server Side e2e WP-CLI memory
 * Description:       Test-only. Gives WP-CLI 256M of memory on the e2e sites.
 * Version:           1.0.0
 * Requires PHP:      7.4
 * Author:            Stape
 *
 * wp-env's cli container runs PHP with 128M, and WooCommerce alone takes
 * about 117M of it in a WP-CLI command. A matrix site's multilingual plugin
 * (Polylang, TranslatePress) pushes every command past the limit, the ones
 * wp-env runs on each start included, before it writes any wp-config
 * constant, WP_ENVIRONMENT_TYPE among them, so this can't wait for a local
 * environment as the other test plugins do. Must-use plugins load before the
 * regular ones, so it raises the limit in time. Web requests keep their own
 * limit.
 *
 * @package GTM_Server_Side_E2E_WP_CLI_Memory
 */

defined( 'ABSPATH' ) || exit;

if ( defined( 'WP_CLI' ) && WP_CLI ) {
	ini_set( 'memory_limit', '256M' ); // phpcs:ignore WordPress.PHP.IniSet.memory_limit_Disallowed -- see the file comment.
}
