<?php
/**
 * Plugin Name:       GTM Server Side e2e TranslatePress Multiple Domains stand-in
 * Description:       Test-only. Serves a TranslatePress language on the domain its settings map it to, as the paid Multiple Domains add-on does. Works on a local environment only.
 * Version:           1.0.0
 * Requires PHP:      7.4
 * Author:            Stape
 *
 * The TranslatePress matrix site runs the free plugin, which takes the
 * language from the URL path (/fr/) only. Its settings hold the add-on's
 * `trp-multiple-domains` list (bin/multi-domain/translatepress.php), which
 * is what the GTM plugin reads. This stand-in plays the add-on's other part:
 * on a host the list maps to a language, the page is served in that language,
 * with no redirect to the language's path on the main domain. It does no
 * more than that: links and home_url() stay on the main domain.
 *
 * Inert anywhere but on that site: without TranslatePress, with the real
 * add-on, or on a host the list doesn't map, it changes nothing.
 *
 * @package GTM_Server_Side_E2E_TranslatePress_Multiple_Domains_Stand_In
 */

defined( 'ABSPATH' ) || exit;

/**
 * The language code (`fr_FR`) TranslatePress's settings map the request's
 * host to, or null.
 */
function gtm_server_side_e2e_translatepress_domain_language(): ?string {
	if ( ! class_exists( 'TRP_Translate_Press' ) || class_exists( 'TRP_Multiple_Domains' ) ) {
		return null;
	}
	$host     = strtolower( (string) wp_parse_url( 'http://' . ( $_SERVER['HTTP_HOST'] ?? '' ), PHP_URL_HOST ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- only compared below.
	$settings = get_option( 'trp_settings', array() );
	foreach ( $settings['trp-multiple-domains'] ?? array() as $code => $mapping ) {
		if ( ! empty( $mapping['enabled'] ) && strtolower( (string) wp_parse_url( $mapping['domain'] ?? '', PHP_URL_HOST ) ) === $host ) {
			return $code;
		}
	}
	return null;
}

if ( 'local' === wp_get_environment_type() ) {
	add_filter(
		'trp_needed_language',
		static function ( $needed_language, $lang_from_url ) {
			if ( null !== $lang_from_url ) {
				return $needed_language;
			}
			return gtm_server_side_e2e_translatepress_domain_language() ?? $needed_language;
		},
		10,
		2
	);
	add_filter(
		'trp_allow_language_redirect',
		static function ( $allow ) {
			return null === gtm_server_side_e2e_translatepress_domain_language() ? $allow : false;
		}
	);
}
