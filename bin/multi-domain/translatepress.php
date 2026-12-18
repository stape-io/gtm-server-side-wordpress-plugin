<?php
/**
 * TranslatePress's part of bin/wp-env-configure-multi-domain.sh, run with
 * `wp eval-file`: English, French and German, each language on its own
 * domain. A domain per language is the paid "Multiple Domains" add-on's; the
 * free plugin is installed, and its settings get `trp-multiple-domains` in the
 * shape the add-on stores, keyed by language code. The add-on's part of
 * serving a language on its domain is played by
 * tests/e2e/mu-plugins/translatepress-multiple-domains-stand-in.php.
 *
 * @package GTM_Server_Side
 */

$home = wp_parse_url( home_url() );
$port = isset( $home['port'] ) ? ':' . $home['port'] : '';

$languages = array(
	'en_US' => array( 'slug' => 'en', 'host' => null ),
	'fr_FR' => array( 'slug' => 'fr', 'host' => 'fr.localhost' ),
	'de_DE' => array( 'slug' => 'de', 'host' => 'de.localhost' ),
);

$settings = get_option( 'trp_settings', array() );

$settings['default-language']      = 'en_US';
$settings['translation-languages'] = array_keys( $languages );
$settings['publish-languages']     = array_keys( $languages );
$settings['url-slugs']             = wp_list_pluck( $languages, 'slug' );
$settings['trp-multiple-domains']  = array();
foreach ( $languages as $code => $language ) {
	if ( $language['host'] ) {
		$settings['trp-multiple-domains'][ $code ] = array(
			'enabled' => 'yes',
			'domain'  => "{$home['scheme']}://{$language['host']}{$port}",
		);
	}
}

// Saving the settings screen runs this, which creates the languages' tables;
// without them TranslatePress reports SQL errors.
TRP_Translate_Press::get_trp_instance()->get_component( 'settings' )->sanitize_settings( $settings );

update_option( 'trp_settings', $settings );

$stored = get_option( 'trp_settings' );
if ( $stored['trp-multiple-domains'] !== $settings['trp-multiple-domains'] ) {
	WP_CLI::error( 'TranslatePress did not store the language domains: ' . wp_json_encode( $stored['trp-multiple-domains'] ) );
}
WP_CLI::success( 'TranslatePress language domains: ' . wp_json_encode( $settings['trp-multiple-domains'] ) );
