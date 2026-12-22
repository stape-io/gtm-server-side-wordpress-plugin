<?php
/**
 * Plugin Name:       GTM Server Side e2e www. without redirect
 * Description:       Test-only. Serves a page on a www. host as it is, without the redirect to the host without www., for the requests of one e2e test. Works on a local environment only.
 * Version:           1.0.0
 * Requires PHP:      7.4
 * Author:            Stape
 *
 * A site can answer both spellings of a listed domain, fr.example and
 * www.fr.example, with no redirect between them. On a matrix site Polylang
 * redirects www.fr.localhost to fr.localhost, and so does WordPress's
 * canonical redirect, whose home_url() Polylang puts on fr.localhost. This
 * plugin turns both off for a browser carrying its cookie, so a test can
 * open the page a visitor of such a site gets on the www. spelling.
 *
 * @package GTM_Server_Side_E2E_Www_Without_Redirect
 */

defined( 'ABSPATH' ) || exit;

/** Cookie the testPlugins.wwwWithoutRedirect() fixture sets, on the www. host. */
const GTM_SERVER_SIDE_E2E_WWW_WITHOUT_REDIRECT_COOKIE = 'gtm_e2e_www_without_redirect';

if (
	'local' === wp_get_environment_type()
	&& isset( $_COOKIE[ GTM_SERVER_SIDE_E2E_WWW_WITHOUT_REDIRECT_COOKIE ] )
	&& 0 === strpos( strtolower( (string) ( $_SERVER['HTTP_HOST'] ?? '' ) ), 'www.' ) // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- only compared.
) {
	remove_action( 'template_redirect', 'redirect_canonical' );
	add_filter( 'pll_check_canonical_url', '__return_false' );
}
