import { expect, test } from '../../fixtures';
import { emptyDomainRow, MATRIX_HOSTS, MULTI_DOMAIN } from '../../fixtures/multi-domain';

/**
 * The Same Origin connection test of each listed domain: the settings page,
 * open on one domain, asks every domain's Proxy path to echo a uid. The proxy
 * answers on /metrics on every host (bin/wp-env-configure.sh), and the
 * ":test" Container API key would send anything but the echo to
 * tests/e2e/mu-plugins/stub-same-origin-upstream.php, which answers with the
 * URL it was sent instead of the uid.
 */

const TOGGLE = 'gtm_server_side_multi_domain_enable';
const DOMAINS = 'gtm_server_side_domains';

const SAME_ORIGIN = {
	gtm_server_side_same_origin_api_key: 'e2e:proxy:key:test',
	[ TOGGLE ]: 'yes',
	[ DOMAINS ]: {
		[ MATRIX_HOSTS.fr ]: { ...emptyDomainRow(), web_container_id: 'GTM-FRTEST1' },
	},
} as const;

const ECHO = '/metrics?test-uid=e2euid1';

test( 'A page in wp-admin on the main domain reads the connection test of every listed domain @T00000000', MULTI_DOMAIN, async ( {
	writeStoredOptions,
	loginAsAdmin,
	adminSettingsPage,
	sameOriginProxy,
} ) => {
	await writeStoredOptions( SAME_ORIGIN );
	await loginAsAdmin();
	await adminSettingsPage.goto( 'general' );

	// de has no stored row: only its source plugin lists it.
	for ( const host of [ undefined, MATRIX_HOSTS.fr, MATRIX_HOSTS.wwwFr, MATRIX_HOSTS.de ] ) {
		expect( await sameOriginProxy.readFromPage( ECHO, { host } ), `on ${ host ?? 'localhost' }` ).toBe( 'e2euid1' );
	}
} );

test( 'A page on a listed domain reads the connection test of the other domains, a page on an unlisted one does not @T00000000', MULTI_DOMAIN, async ( {
	writeStoredOptions,
	storefrontPage,
	sameOriginProxy,
} ) => {
	await writeStoredOptions( SAME_ORIGIN );

	await storefrontPage.goto( '/', { host: MATRIX_HOSTS.fr } );
	expect( await sameOriginProxy.readFromPage( ECHO ) ).toBe( 'e2euid1' );
	expect( await sameOriginProxy.readFromPage( ECHO, { host: MATRIX_HOSTS.de } ) ).toBe( 'e2euid1' );

	await storefrontPage.goto( '/', { host: MATRIX_HOSTS.other } );
	expect( await sameOriginProxy.readFromPage( ECHO ) ).toBeUndefined();
	expect( await sameOriginProxy.readFromPage( ECHO, { host: MATRIX_HOSTS.fr } ) ).toBeUndefined();
} );

test( 'The connection test names the one origin it allows, and never allows credentials @T00000000', MULTI_DOMAIN, async ( {
	writeStoredOptions,
	sameOriginProxy,
	baseURL,
} ) => {
	await writeStoredOptions( SAME_ORIGIN );
	const port = new URL( baseURL! ).port;

	for ( const [ origin, allowed ] of [
		[ `http://${ MATRIX_HOSTS.fr }:${ port }`, `http://${ MATRIX_HOSTS.fr }:${ port }` ],
		[ `http://localhost:${ port }`, `http://localhost:${ port }` ],
		[ `http://${ MATRIX_HOSTS.other }:${ port }`, undefined ],
		[ undefined, undefined ],
	] ) {
		const response = await sameOriginProxy.get( ECHO, { host: MATRIX_HOSTS.de, origin } );

		expect( response.headers()[ 'access-control-allow-origin' ], `from ${ origin }` ).toBe( allowed );
		expect( response.headers().vary ).toContain( 'Origin' );
		expect( response.headers() ).not.toHaveProperty( 'access-control-allow-credentials' );
	}
} );

test( 'With the toggle off, the connection test answers without any cross-origin header @T00000000', MULTI_DOMAIN, async ( {
	writeStoredOptions,
	sameOriginProxy,
	baseURL,
} ) => {
	await writeStoredOptions( { ...SAME_ORIGIN, [ TOGGLE ]: '' } );

	const response = await sameOriginProxy.get( ECHO, {
		host: MATRIX_HOSTS.fr,
		origin: `http://${ MATRIX_HOSTS.fr }:${ new URL( baseURL! ).port }`,
	} );

	expect( await response.text() ).toBe( 'e2euid1' );
	expect( response.headers() ).not.toHaveProperty( 'access-control-allow-origin' );
	expect( response.headers().vary ?? '' ).not.toContain( 'Origin' );
} );
