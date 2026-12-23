<?php
/**
 * Polylang's part of bin/wp-env-configure-multi-domain.sh, run with
 * `wp eval-file`: English, French and German, each language on its own
 * domain ("The language is set from different domains"), as the settings page
 * stores them. Polylang has no WP-CLI commands, so this goes through its own
 * model and options, which validate what they store.
 *
 * @package GTM_Server_Side
 */

$home = wp_parse_url( home_url() );
$port = isset( $home['port'] ) ? ':' . $home['port'] : '';

$languages = array(
	'en' => array( 'locale' => 'en_US', 'host' => $home['host'] ),
	'fr' => array( 'locale' => 'fr_FR', 'host' => 'fr.localhost' ),
	'de' => array( 'locale' => 'de_DE', 'host' => 'de.localhost' ),
);

$model = PLL()->model;
$order = 0;
foreach ( $languages as $slug => $language ) {
	// The first language added becomes the default one.
	if ( ! $model->get_language( $slug ) ) {
		$added = $model->languages->add(
			array(
				'locale'     => $language['locale'],
				'slug'       => $slug,
				'term_group' => $order,
			)
		);
		if ( is_wp_error( $added ) ) {
			WP_CLI::error( $added );
		}
		$model->clean_languages_cache();
	}
	++$order;
}

// Content created before the languages has none, and Polylang hides it on the
// front end; it goes to the default language, as the settings page offers.
$model->set_language_in_mass();

$options = PLL()->options;
$domains = array();
foreach ( $languages as $slug => $language ) {
	$domains[ $slug ] = "{$home['scheme']}://{$language['host']}{$port}";
}
// force_lang first: how the domains are checked depends on it.
foreach ( array( 'force_lang' => 3, 'domains' => $domains ) as $key => $value ) {
	$errors = $options->set( $key, $value );
	foreach ( $errors->get_error_codes() as $code ) {
		// Polylang pings each domain from this container, where *.localhost is
		// not the site: a failed ping is a warning, and the value is kept.
		if ( 'warning' === $errors->get_error_data( $code ) ) {
			WP_CLI::warning( $errors->get_error_message( $code ) );
			continue;
		}
		WP_CLI::error( $errors->get_error_message( $code ) );
	}
}
$options->save();

$stored = get_option( 'polylang' );
// Polylang keeps the domains sorted by slug.
ksort( $domains );
ksort( $stored['domains'] );
if ( 3 !== $stored['force_lang'] || $stored['domains'] !== $domains ) {
	WP_CLI::error( 'Polylang did not store the language domains: ' . wp_json_encode( $stored['domains'] ) );
}
WP_CLI::success( 'Polylang language domains: ' . wp_json_encode( $domains ) );
