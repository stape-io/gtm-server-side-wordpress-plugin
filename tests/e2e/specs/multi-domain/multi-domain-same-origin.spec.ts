import { expect, test } from '../../fixtures';
import { emptyDomainRow, MATRIX_HOSTS, MULTI_DOMAIN, type MatrixHost } from '../../fixtures/multi-domain';

/**
 * Same Origin on a matrix site: the proxy answers on /metrics on every host
 * (bin/wp-env-configure.sh). The ":test" Container API key sends it to
 * https://proxy.e2e.stape.test, which tests/e2e/mu-plugins/stub-same-origin-upstream.php
 * answers with the URL it was sent, and the `x-stape-host` it got back as
 * `x-e2e-stape-host`.
 *
 * Each row's stored loader stands in for Stape's: like the real one, it
 * requests the Proxy path on the page's own origin.
 */

const TOGGLE = 'gtm_server_side_multi_domain_enable';
const DOMAINS = 'gtm_server_side_domains';
const LOADERS = 'gtm_server_side_domain_loaders';

const EMPTY_ROW = emptyDomainRow() as Record< string, string >;

/**
 * A loader that requests `<origin>/metrics/<name>.load?id=<id>`: on the
 * page's own origin, or on `origin` where given, as Stape's carries the
 * domain it was fetched for.
 */
function loader( name: string, id: string, origin = '' ): string {
	return `<script>(function(){var s=document.createElement('script');s.src='${ origin }/metrics/${ name }.load?id=${ id }';document.head.appendChild(s);})();</script>`;
}

const FR_ROW = { ...EMPTY_ROW, web_container_id: 'GTM-FRSAME1' };
const DE_ROW = { ...EMPTY_ROW, web_container_id: 'GTM-DESAME1' };

/**
 * The inputs a row's loader was fetched for in Same Origin mode: its fields,
 * the site's Proxy path and port, and the container from the Container API
 * key below.
 */
function proxyInputs( row: Record< string, string >, port: string ): Record< string, string > {
	const { source: _source, ...fields } = row;
	return { ...fields, same_origin_path: '/metrics', same_origin_port: port, same_origin_container: 'proxy' };
}

/** Same Origin on, with a loader for the Default setup and each listed domain, on the site at `baseURL`. */
const sameOrigin = ( baseURL: string | undefined ) => ( {
	gtm_server_side_web_container_id: 'GTM-DEFAULT',
	gtm_server_side_same_origin_api_key: 'e2e:proxy:key:test',
	gtm_server_side_gtm_custom_loader_from_api: loader( 'defaultloader', 'GTM-DEFAULT' ),
	[ TOGGLE ]: 'yes',
	[ DOMAINS ]: {
		[ MATRIX_HOSTS.fr ]: FR_ROW,
		[ MATRIX_HOSTS.de ]: DE_ROW,
	},
	[ LOADERS ]: {
		[ MATRIX_HOSTS.fr ]: { js: loader( 'frloader', 'GTM-FRSAME1' ), error: '', inputs: proxyInputs( FR_ROW, new URL( baseURL ?? '' ).port ) },
		[ MATRIX_HOSTS.de ]: { js: loader( 'deloader', 'GTM-DESAME1' ), error: '', inputs: proxyInputs( DE_ROW, new URL( baseURL ?? '' ).port ) },
	},
} ) as const;

const FR_FILLED = { [ MATRIX_HOSTS.fr ]: { ...EMPTY_ROW, web_container_id: 'GTM-FRSAME1' } };
/** Every domain of a matrix site's domains table: DEFAULT, de (empty in FR_FILLED) and fr. */
const TABLE_HOSTS = [ 'localhost', MATRIX_HOSTS.de, MATRIX_HOSTS.fr ];

/** What the proxy answered to the loader request of the page goto() opened. */
const LOADER_REQUEST = '/metrics/';

test( 'Two listed domains with their own Web GTM IDs load GTM through the proxy on their own host, which forwards that host as x-stape-host @T700a0a6d', MULTI_DOMAIN, async ( {
	baseURL,
	writeStoredOptions,
	storefrontPage,
} ) => {
	await writeStoredOptions( sameOrigin( baseURL ) );

	for ( const [ host, name, id ] of [
		[ MATRIX_HOSTS.fr, 'frloader', 'GTM-FRSAME1' ],
		[ MATRIX_HOSTS.de, 'deloader', 'GTM-DESAME1' ],
	] as [ MatrixHost, string, string ][] ) {
		await storefrontPage.goto( '/', { host } );
		const response = await storefrontPage.responseTo( LOADER_REQUEST );

		expect( new URL( response.url ).hostname, `on ${ host }` ).toBe( host );
		expect( new URL( response.url ).pathname ).toBe( `/metrics/${ name }.load` );
		expect( response.status ).toBe( 200 );
		expect( response.body ).toBe( `https://proxy.e2e.stape.test/${ name }.js?id=${ id }` );
		expect( response.headers[ 'x-e2e-stape-host' ] ).toBe( host );
	}
} );

// Polylang sends a page on www.fr.localhost to fr.localhost itself, so the
// www. spelling is checked on the proxy, which answers before it.
test( 'The proxy on the www. spelling of a listed domain forwards that spelling as x-stape-host @T94c1762a', MULTI_DOMAIN, async ( {
	baseURL,
	writeStoredOptions,
	sameOriginProxy,
} ) => {
	await writeStoredOptions( sameOrigin( baseURL ) );

	const response = await sameOriginProxy.get( '/metrics/frloader.load?id=GTM-FRSAME1', { host: MATRIX_HOSTS.wwwFr } );

	expect( await response.text() ).toBe( 'https://proxy.e2e.stape.test/frloader.js?id=GTM-FRSAME1' );
	expect( response.headers()[ 'x-e2e-stape-host' ] ).toBe( MATRIX_HOSTS.wwwFr );
} );

test( 'A visitor on the www. spelling of a listed domain loads GTM through the proxy on that www. host, which forwards it as x-stape-host @Tdc03468c', MULTI_DOMAIN, async ( {
	baseURL,
	writeStoredOptions,
	testPlugins,
	storefrontPage,
} ) => {
	const port = new URL( baseURL ?? '' ).port;
	const origin = ( host: string ) => `//${ host }:${ port }`;
	const options = sameOrigin( baseURL );
	await writeStoredOptions( {
		...options,
		[ LOADERS ]: {
			...options[ LOADERS ],
			[ MATRIX_HOSTS.fr ]: { js: loader( 'frloader', 'GTM-FRSAME1', origin( MATRIX_HOSTS.fr ) ), error: '', inputs: proxyInputs( FR_ROW, port ) },
			[ MATRIX_HOSTS.wwwFr ]: { js: loader( 'wwwfrloader', 'GTM-FRSAME1', origin( MATRIX_HOSTS.wwwFr ) ), error: '', inputs: proxyInputs( FR_ROW, port ) },
		},
	} );
	await testPlugins.wwwWithoutRedirect( MATRIX_HOSTS.wwwFr );

	await storefrontPage.goto( '/', { host: MATRIX_HOSTS.wwwFr } );
	const response = await storefrontPage.responseTo( LOADER_REQUEST );

	expect( new URL( response.url ).hostname ).toBe( MATRIX_HOSTS.wwwFr );
	expect( new URL( response.url ).pathname ).toBe( '/metrics/wwwfrloader.load' );
	expect( response.status ).toBe( 200 );
	expect( response.headers[ 'x-e2e-stape-host' ] ).toBe( MATRIX_HOSTS.wwwFr );

	await storefrontPage.goto( '/', { host: MATRIX_HOSTS.fr } );
	const bare = await storefrontPage.responseTo( LOADER_REQUEST );
	expect( new URL( bare.url ).hostname ).toBe( MATRIX_HOSTS.fr );
	expect( new URL( bare.url ).pathname ).toBe( '/metrics/frloader.load' );
} );

test( 'With Same Origin on, the main domain and a host no row lists keep the default loader and the main domain as x-stape-host @Tc9e0d095', MULTI_DOMAIN, async ( {
	baseURL,
	writeStoredOptions,
	storefrontPage,
} ) => {
	await writeStoredOptions( sameOrigin( baseURL ) );

	for ( const host of [ undefined, MATRIX_HOSTS.other ] ) {
		await storefrontPage.goto( '/', { host } );
		const response = await storefrontPage.responseTo( LOADER_REQUEST );

		expect( response.body, `on ${ host ?? 'localhost' }` ).toBe( 'https://proxy.e2e.stape.test/defaultloader.js?id=GTM-DEFAULT' );
		expect( response.headers[ 'x-e2e-stape-host' ] ).toBe( 'localhost' );
	}
} );

// As before multiple domains: the main domain, unless the multilingual plugin
// filters home_url() to the visitor's, as TranslatePress's real add-on does.
test( 'With the toggle off, every host keeps the default loader and the host of its home_url() as x-stape-host @T14d157ef', MULTI_DOMAIN, async ( {
	baseURL,
	writeStoredOptions,
	storefrontPage,
} ) => {
	await writeStoredOptions( { ...sameOrigin( baseURL ), [ TOGGLE ]: '' } );

	for ( const host of [ MATRIX_HOSTS.fr, MATRIX_HOSTS.de ] ) {
		await storefrontPage.goto( '/wp-json/?_fields=home', { host } );
		const { home } = JSON.parse( await storefrontPage.source() ) as { home: string };
		await storefrontPage.goto( '/', { host } );
		const response = await storefrontPage.responseTo( LOADER_REQUEST );

		expect( response.body, `on ${ host }` ).toBe( 'https://proxy.e2e.stape.test/defaultloader.js?id=GTM-DEFAULT' );
		expect( response.headers[ 'x-e2e-stape-host' ] ).toBe( new URL( home ).hostname );
	}
} );

test( 'With Same Origin on, every row of the domains table, DEFAULT and an empty one included, passes its own Same Origin test @Tfc510105', MULTI_DOMAIN, async ( {
	adminSettingsPage,
	loginAsAdmin,
	writeStoredOptions,
} ) => {
	await writeStoredOptions( { [ TOGGLE ]: 'yes', [ DOMAINS ]: FR_FILLED } );
	await loginAsAdmin();
	await adminSettingsPage.goto( 'general' );

	await expect( adminSettingsPage.domainColumns ).toHaveText( [ 'Domain', 'Web GTM ID', 'Same Origin' ] );
	for ( const host of TABLE_HOSTS ) {
		await expect( adminSettingsPage.domainSameOriginTest( host ), `on ${ host }` ).toHaveText( 'Connected' );
	}
} );

test( 'A domain whose Proxy path does not answer fails in its own row only, and the Same Origin card\'s own test still passes @Td0df503d', MULTI_DOMAIN, async ( {
	adminSettingsPage,
	loginAsAdmin,
	writeStoredOptions,
} ) => {
	const unreachable = 'unreachable.example.test';
	await writeStoredOptions( { [ TOGGLE ]: 'yes', [ DOMAINS ]: { ...FR_FILLED, [ unreachable ]: EMPTY_ROW } } );
	await loginAsAdmin();
	await adminSettingsPage.goto( 'general' );

	await expect( adminSettingsPage.domainSameOriginTest( unreachable ) ).toHaveText( 'Connection failed' );
	for ( const host of TABLE_HOSTS ) {
		await expect( adminSettingsPage.domainSameOriginTest( host ), `on ${ host }` ).toHaveText( 'Connected' );
	}

	await adminSettingsPage.testConnectionButton.click();
	await expect( adminSettingsPage.testConnectionMessage ).toHaveText( 'Connection successful!' );
} );

test( 'A domain that answers the test with an empty response fails in its row @Tc9fd8ab9', MULTI_DOMAIN, async ( { adminSettingsPage, loginAsAdmin, writeStoredOptions } ) => {
	await writeStoredOptions( { [ TOGGLE ]: 'yes', [ DOMAINS ]: FR_FILLED } );
	await loginAsAdmin();
	await adminSettingsPage.answerSameOriginTestsWithNoContent( MATRIX_HOSTS.fr );
	await adminSettingsPage.goto( 'general' );

	await expect( adminSettingsPage.domainSameOriginTest( MATRIX_HOSTS.fr ) ).toHaveText( 'Connection failed' );
	await expect( adminSettingsPage.domainSameOriginTest( MATRIX_HOSTS.de ) ).toHaveText( 'Connected' );
} );

test( 'The Test connection button runs every row\'s Same Origin test again @Tcc92a364', MULTI_DOMAIN, async ( { adminSettingsPage, loginAsAdmin, writeStoredOptions } ) => {
	await writeStoredOptions( { [ TOGGLE ]: 'yes', [ DOMAINS ]: FR_FILLED } );
	await loginAsAdmin();
	const unblock = await adminSettingsPage.blockSameOriginTests();
	await adminSettingsPage.goto( 'general' );
	for ( const host of TABLE_HOSTS ) {
		await expect( adminSettingsPage.domainSameOriginTest( host ), `on ${ host }` ).toHaveText( 'Connection failed' );
	}

	await unblock();
	await adminSettingsPage.testConnectionButton.click();

	for ( const host of TABLE_HOSTS ) {
		await expect( adminSettingsPage.domainSameOriginTest( host ), `on ${ host }` ).toHaveText( 'Connected' );
	}
} );

test( 'With Same Origin off, the domains table has no Same Origin column @T73e05f63', MULTI_DOMAIN, async ( { adminSettingsPage, loginAsAdmin, writeStoredOptions } ) => {
	await writeStoredOptions( { gtm_server_side_same_origin_enable: '', [ TOGGLE ]: 'yes', [ DOMAINS ]: FR_FILLED } );
	await loginAsAdmin();
	await adminSettingsPage.goto( 'general' );

	await expect( adminSettingsPage.domainColumns ).toHaveText( [ 'Domain', 'Web GTM ID', 'Server GTM container URL', 'Stape container ID', 'Cookie Keeper' ] );
	await expect( adminSettingsPage.domainSameOriginTest( MATRIX_HOSTS.fr ) ).toBeHidden();
} );

// The proxy lets the settings page read another domain's answer only once the
// toggle is stored, so a test before the save would fail on every domain.
test( 'Before Use multiple domains is saved, the Same Origin column asks to save instead of testing @Tbe65ae55', MULTI_DOMAIN, async ( { adminSettingsPage, loginAsAdmin } ) => {
	await loginAsAdmin();
	await adminSettingsPage.goto( 'general' );
	await adminSettingsPage.setMultipleDomains( true );

	for ( const host of TABLE_HOSTS ) {
		await expect( adminSettingsPage.domainSameOriginTest( host ), `on ${ host }` ).toHaveText( 'Save settings to test' );
	}
} );
