<?php
/**
 * WPML's part of bin/wp-env-configure-multi-domain.sh, run with
 * `wp eval-file`: English, French and German, each language on its own
 * domain ("A different domain per language"). WPML has no WP-CLI command for
 * its setup wizard, so this runs the wizard's steps through WPML's own
 * installer, then stores the language URL format and the domains as its
 * settings screen does.
 *
 * @package GTM_Server_Side
 */

$home = wp_parse_url( home_url() );
$port = isset( $home['port'] ) ? ':' . $home['port'] : '';

$domains = array(
	'fr' => "{$home['scheme']}://fr.localhost{$port}",
	'de' => "{$home['scheme']}://de.localhost{$port}",
);

global $sitepress;

if ( ! $sitepress->get_setting( 'setup_complete' ) ) {
	$installer = wpml_get_setup_instance();
	$installer->finish_step1( 'en' );
	$installer->finish_step2( array( 'en', 'fr', 'de' ) );
	$installer->finish_step3();
	$installer->finish_installation();
}

$sitepress->set_setting( 'language_negotiation_type', WPML_LANGUAGE_NEGOTIATION_TYPE_DOMAIN );
$sitepress->set_setting( 'language_domains', $domains );
$sitepress->save_settings();

$active = array_keys( $sitepress->get_active_languages( true ) );
sort( $active );
if ( array( 'de', 'en', 'fr' ) !== $active ) {
	WP_CLI::error( 'WPML did not activate English, French and German: ' . wp_json_encode( $active ) );
}
$stored = get_option( 'icl_sitepress_settings' );
if ( WPML_LANGUAGE_NEGOTIATION_TYPE_DOMAIN !== (int) ( $stored['language_negotiation_type'] ?? 0 ) || ( $stored['language_domains'] ?? null ) !== $domains ) {
	WP_CLI::error( 'WPML did not store the language domains: ' . wp_json_encode( $stored['language_domains'] ?? null ) );
}
WP_CLI::success( 'WPML language domains: ' . wp_json_encode( $domains ) );
