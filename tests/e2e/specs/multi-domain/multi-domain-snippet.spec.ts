import { expect, test } from '../../fixtures';
import { emptyDomainRow, MATRIX_HOSTS, MULTI_DOMAIN } from '../../fixtures/multi-domain';
import { DISGUISED_SNIPPET, GTM_BLOCK, SGTM_URL } from '../../data-layer/gtm-snippet';

const TOGGLE = 'gtm_server_side_multi_domain_enable';
const DOMAINS = 'gtm_server_side_domains';
const LOADERS = 'gtm_server_side_domain_loaders';

const DEFAULT_SETUP = {
	gtm_server_side_web_container_id: 'GTM-DEFAULT',
	gtm_server_side_web_container_url: SGTM_URL,
	gtm_server_side_web_identifier: '',
	gtm_server_side_cookie_keeper: '',
	gtm_server_side_gtm_custom_loader_from_api: '',
} as const;

const DEFAULT_SETUP_WITH_STAPE_ID = { ...DEFAULT_SETUP, gtm_server_side_web_identifier: 'abcdefgh' } as const;

const EMPTY_ROW = emptyDomainRow() as Record< string, string >;

const FR_ROW = { ...EMPTY_ROW, web_container_id: 'GTM-FRROW1', web_container_url: `${ SGTM_URL }/fr` };
const FR_ROW_WITH_STAPE_ID = { ...FR_ROW, web_identifier: 'frstape1' };
const DE_ROW = { ...EMPTY_ROW, web_container_id: 'GTM-DEROW1', web_container_url: `${ SGTM_URL }/de` };

/** The main domain (no host), both listed domains and a host no row lists. */
const EVERY_HOST = [ undefined, MATRIX_HOSTS.fr, MATRIX_HOSTS.de, MATRIX_HOSTS.other ] as const;

const DEFAULT_GTM_JS = `${ SGTM_URL }/gtm.js?id=GTM-DEFAULT`;

test( 'A filled row loads its own Web GTM ID from its own Server GTM container URL on its domain, while the main domain keeps the default setup @T8661257e', MULTI_DOMAIN, async ( {
	writeStoredOptions,
	storefrontPage,
} ) => {
	await writeStoredOptions( { ...DEFAULT_SETUP, [ TOGGLE ]: 'yes', [ DOMAINS ]: { [ MATRIX_HOSTS.fr ]: FR_ROW, [ MATRIX_HOSTS.de ]: EMPTY_ROW } } );

	await storefrontPage.goto( '/', { host: MATRIX_HOSTS.fr } );
	const fr = await storefrontPage.source();
	expect( fr ).toContain( "'https://sgtm.example.test/fr/gtm.js?id='+i+dl" );
	expect( fr ).toContain( "(window,document,'script','dataLayer','GTM-FRROW1');</script>" );
	expect( fr ).not.toContain( 'GTM-DEFAULT' );
	expect( storefrontPage.requestedUrls( 'gtm.js' ) ).toEqual( [ `${ SGTM_URL }/fr/gtm.js?id=GTM-FRROW1` ] );

	await storefrontPage.goto( '/' );
	expect( await storefrontPage.source() ).not.toContain( 'GTM-FRROW1' );
	expect( storefrontPage.requestedUrls( 'gtm.js' ) ).toEqual( [ DEFAULT_GTM_JS ] );
} );

test( 'A visitor moving from fr to de gets each domain\'s own Web GTM ID and Server GTM container URL @Td1d5f6da', MULTI_DOMAIN, async ( {
	writeStoredOptions,
	storefrontPage,
} ) => {
	await writeStoredOptions( { ...DEFAULT_SETUP, [ TOGGLE ]: 'yes', [ DOMAINS ]: { [ MATRIX_HOSTS.fr ]: FR_ROW, [ MATRIX_HOSTS.de ]: DE_ROW } } );

	await storefrontPage.goto( '/', { host: MATRIX_HOSTS.fr } );
	expect( storefrontPage.requestedUrls( 'gtm.js' ) ).toEqual( [ `${ SGTM_URL }/fr/gtm.js?id=GTM-FRROW1` ] );

	await storefrontPage.goto( '/', { host: MATRIX_HOSTS.de } );
	expect( storefrontPage.requestedUrls( 'gtm.js' ) ).toEqual( [ `${ SGTM_URL }/de/gtm.js?id=GTM-DEROW1` ] );
	expect( await storefrontPage.source() ).not.toContain( 'GTM-FRROW1' );
} );

test( 'The www. spelling of a listed domain gets that domain\'s row @Tdf3bf7b7', MULTI_DOMAIN, async ( { writeStoredOptions, storefrontPage } ) => {
	await writeStoredOptions( { ...DEFAULT_SETUP, [ TOGGLE ]: 'yes', [ DOMAINS ]: { [ MATRIX_HOSTS.fr ]: FR_ROW, [ MATRIX_HOSTS.de ]: EMPTY_ROW } } );

	await storefrontPage.goto( '/', { host: MATRIX_HOSTS.wwwFr } );

	expect( storefrontPage.requestedUrls( 'gtm.js' ) ).toEqual( [ `${ SGTM_URL }/fr/gtm.js?id=GTM-FRROW1` ] );
} );

test( 'A host no row lists gets the default setup @T6f211bb9', MULTI_DOMAIN, async ( { writeStoredOptions, storefrontPage } ) => {
	await writeStoredOptions( { ...DEFAULT_SETUP, [ TOGGLE ]: 'yes', [ DOMAINS ]: { [ MATRIX_HOSTS.fr ]: FR_ROW, [ MATRIX_HOSTS.de ]: DE_ROW } } );

	await storefrontPage.goto( '/', { host: MATRIX_HOSTS.other } );

	expect( storefrontPage.requestedUrls( 'gtm.js' ) ).toEqual( [ DEFAULT_GTM_JS ] );
	expect( await storefrontPage.source() ).not.toMatch( /GTM-FRROW1|GTM-DEROW1/ );
} );

test( 'A listed domain with an empty row gets the default setup @T9a9552ad', MULTI_DOMAIN, async ( { writeStoredOptions, storefrontPage } ) => {
	await writeStoredOptions( { ...DEFAULT_SETUP, [ TOGGLE ]: 'yes', [ DOMAINS ]: { [ MATRIX_HOSTS.fr ]: FR_ROW, [ MATRIX_HOSTS.de ]: EMPTY_ROW } } );

	await storefrontPage.goto( '/', { host: MATRIX_HOSTS.de } );

	expect( storefrontPage.requestedUrls( 'gtm.js' ) ).toEqual( [ DEFAULT_GTM_JS ] );
} );

test( 'With the toggle on and every row empty, each host\'s GTM snippet block is byte-identical to the toggle off @T2232e3eb', MULTI_DOMAIN, async ( {
	writeStoredOptions,
	storefrontPage,
} ) => {
	await writeStoredOptions( { ...DEFAULT_SETUP_WITH_STAPE_ID, [ TOGGLE ]: '', [ DOMAINS ]: { [ MATRIX_HOSTS.fr ]: EMPTY_ROW, [ MATRIX_HOSTS.de ]: EMPTY_ROW } } );
	const off: string[] = [];
	for ( const host of EVERY_HOST ) {
		await storefrontPage.goto( '/', { host } );
		off.push( ( await storefrontPage.source() ).match( GTM_BLOCK )?.[ 0 ] ?? 'no GTM block' );
	}

	await writeStoredOptions( { [ TOGGLE ]: 'yes' } );
	const on: string[] = [];
	for ( const host of EVERY_HOST ) {
		await storefrontPage.goto( '/', { host } );
		on.push( ( await storefrontPage.source() ).match( GTM_BLOCK )?.[ 0 ] ?? 'no GTM block' );
	}

	expect( off[ 0 ] ).toContain( 'abcdefgh.js' );
	expect( on ).toEqual( off );
} );

test( 'With the toggle off, filled rows are ignored and every host gets the default setup @T74a69002', MULTI_DOMAIN, async ( {
	writeStoredOptions,
	storefrontPage,
} ) => {
	await writeStoredOptions( { ...DEFAULT_SETUP, [ TOGGLE ]: '', [ DOMAINS ]: { [ MATRIX_HOSTS.fr ]: FR_ROW, [ MATRIX_HOSTS.de ]: DE_ROW } } );

	for ( const host of [ undefined, MATRIX_HOSTS.fr, MATRIX_HOSTS.de ] ) {
		await storefrontPage.goto( '/', { host } );
		expect( storefrontPage.requestedUrls( 'gtm.js' ), `on ${ host ?? 'localhost' }` ).toEqual( [ DEFAULT_GTM_JS ] );
	}
} );

test( 'A filled row without a Stape container ID loads the standard gtm.js path, with no Stape container ID from the default setup @T56ad6e4a', MULTI_DOMAIN, async ( {
	writeStoredOptions,
	storefrontPage,
} ) => {
	await writeStoredOptions( { ...DEFAULT_SETUP_WITH_STAPE_ID, [ TOGGLE ]: 'yes', [ DOMAINS ]: { [ MATRIX_HOSTS.fr ]: FR_ROW, [ MATRIX_HOSTS.de ]: EMPTY_ROW } } );

	await storefrontPage.goto( '/', { host: MATRIX_HOSTS.fr } );

	const source = await storefrontPage.source();
	expect( source ).toContain( "(window,document,'script','dataLayer','GTM-FRROW1');</script>" );
	expect( source ).not.toContain( 'abcdefgh' );
	expect( storefrontPage.requestedUrls( 'gtm.js' ) ).toEqual( [ `${ SGTM_URL }/fr/gtm.js?id=GTM-FRROW1` ] );
} );

test( 'A filled row with only a Web GTM ID loads gtm.js from www.googletagmanager.com @T998c6e9a', MULTI_DOMAIN, async ( { writeStoredOptions, storefrontPage } ) => {
	await writeStoredOptions( {
		...DEFAULT_SETUP_WITH_STAPE_ID,
		[ TOGGLE ]: 'yes',
		[ DOMAINS ]: { [ MATRIX_HOSTS.fr ]: { ...EMPTY_ROW, web_container_id: 'GTM-FRONLY' }, [ MATRIX_HOSTS.de ]: EMPTY_ROW },
	} );

	await storefrontPage.goto( '/', { host: MATRIX_HOSTS.fr } );

	expect( storefrontPage.requestedUrls( 'gtm.js' ) ).toEqual( [ 'https://www.googletagmanager.com/gtm.js?id=GTM-FRONLY' ] );
	expect( storefrontPage.requestedUrls( 'sgtm.example.test' ) ).toEqual( [] );
} );

test( 'A filled row with its own Stape container ID loads from its own Server GTM container URL with that ID @T43633d16', MULTI_DOMAIN, async ( {
	writeStoredOptions,
	storefrontPage,
} ) => {
	await writeStoredOptions( {
		...DEFAULT_SETUP_WITH_STAPE_ID,
		[ TOGGLE ]: 'yes',
		[ DOMAINS ]: { [ MATRIX_HOSTS.fr ]: { ...FR_ROW, web_identifier: 'frstape1' }, [ MATRIX_HOSTS.de ]: EMPTY_ROW },
	} );

	await storefrontPage.goto( '/', { host: MATRIX_HOSTS.fr } );

	// With no custom loader fetched for the row, it prints the identifier
	// snippet; the default setup's ID shows nowhere.
	const source = await storefrontPage.source();
	expect( source ).toMatch( /j\.src="https:\/\/sgtm\.example\.test\/fr\/[A-Za-z0-9]{1,5}frstape1\.js\?"/ );
	expect( source ).not.toContain( 'abcdefgh' );
} );

test( 'Two filled rows with their own Stape container IDs each print their own disguised Web GTM ID and identifier, the same on every visit @T3cb4633d', MULTI_DOMAIN, async ( {
	writeStoredOptions,
	storefrontPage,
} ) => {
	await writeStoredOptions( {
		...DEFAULT_SETUP_WITH_STAPE_ID,
		[ TOGGLE ]: 'yes',
		[ DOMAINS ]: {
			[ MATRIX_HOSTS.fr ]: { ...FR_ROW, web_identifier: 'frstape1' },
			[ MATRIX_HOSTS.de ]: { ...DE_ROW, web_identifier: 'destape1' },
		},
	} );

	await storefrontPage.goto( '/', { host: MATRIX_HOSTS.fr } );
	const [ , frIdentifier, frId ] = ( await storefrontPage.source() ).match( DISGUISED_SNIPPET ) ?? [];
	await storefrontPage.goto( '/', { host: MATRIX_HOSTS.de } );
	const [ , deIdentifier, deId ] = ( await storefrontPage.source() ).match( DISGUISED_SNIPPET ) ?? [];

	expect( frIdentifier ).toMatch( /^[A-Za-z0-9]{1,5}frstape1$/ );
	expect( frId ).toContain( 'aWQ9R1RNLUZSUk9XMQ%3D%3D' );
	expect( deIdentifier ).toMatch( /^[A-Za-z0-9]{1,5}destape1$/ );
	expect( deId ).toContain( 'aWQ9R1RNLURFUk9XMQ%3D%3D' );

	await storefrontPage.goto( '/', { host: MATRIX_HOSTS.fr } );
	expect( ( await storefrontPage.source() ).match( DISGUISED_SNIPPET )?.slice( 1 ) ).toEqual( [ frIdentifier, frId ] );
	await storefrontPage.goto( '/', { host: MATRIX_HOSTS.de } );
	expect( ( await storefrontPage.source() ).match( DISGUISED_SNIPPET )?.slice( 1 ) ).toEqual( [ deIdentifier, deId ] );
} );

test( 'A filled row with a fetched custom loader prints that loader on its domain, while the main domain and an empty row print the default loader @Teafc77a6', MULTI_DOMAIN, async ( {
	writeStoredOptions,
	storefrontPage,
} ) => {
	await writeStoredOptions( {
		...DEFAULT_SETUP_WITH_STAPE_ID,
		gtm_server_side_gtm_custom_loader_from_api: '<script>window.gtmE2eLoader="default";</script>',
		[ TOGGLE ]: 'yes',
		[ DOMAINS ]: { [ MATRIX_HOSTS.fr ]: FR_ROW_WITH_STAPE_ID, [ MATRIX_HOSTS.de ]: EMPTY_ROW },
		[ LOADERS ]: { [ MATRIX_HOSTS.fr ]: { js: '<script>window.gtmE2eLoader="fr";</script>', error: '', inputs: FR_ROW_WITH_STAPE_ID } },
	} );

	for ( const [ host, loader, other ] of [
		[ MATRIX_HOSTS.fr, 'fr', 'default' ],
		[ undefined, 'default', 'fr' ],
		[ MATRIX_HOSTS.de, 'default', 'fr' ],
	] as const ) {
		await storefrontPage.goto( '/', { host } );
		const source = await storefrontPage.source();
		expect( source, host ?? 'main domain' ).toContain( `window.gtmE2eLoader="${ loader }"` );
		expect( source, host ?? 'main domain' ).not.toContain( `window.gtmE2eLoader="${ other }"` );
	}
} );

test( 'Placement "Disable" prints no GTM snippet on a listed domain with its own setup @T68adaa8e', MULTI_DOMAIN, async ( { writeStoredOptions, storefrontPage } ) => {
	await writeStoredOptions( {
		...DEFAULT_SETUP,
		gtm_server_side_placement: 'disable',
		[ TOGGLE ]: 'yes',
		[ DOMAINS ]: { [ MATRIX_HOSTS.fr ]: FR_ROW, [ MATRIX_HOSTS.de ]: EMPTY_ROW },
	} );

	await storefrontPage.goto( '/', { host: MATRIX_HOSTS.fr } );

	expect( await storefrontPage.language() ).toBe( 'fr-FR' );
	expect( await storefrontPage.source() ).not.toMatch( GTM_BLOCK );
	expect( storefrontPage.requestedUrls( 'gtm.js' ) ).toEqual( [] );
} );

test( 'An excluded user role gets no GTM snippet on a listed domain with its own setup @Tb8917002', MULTI_DOMAIN, async ( {
	writeStoredOptions,
	loginAsAdmin,
	storefrontPage,
} ) => {
	await writeStoredOptions( {
		...DEFAULT_SETUP,
		gtm_server_side_gtm_exclude_roles: 'yes',
		gtm_server_side_gtm_exclude_list_roles: { 0: 'administrator' },
		[ TOGGLE ]: 'yes',
		[ DOMAINS ]: { [ MATRIX_HOSTS.fr ]: FR_ROW, [ MATRIX_HOSTS.de ]: EMPTY_ROW },
	} );

	await storefrontPage.goto( '/', { host: MATRIX_HOSTS.fr } );
	expect( storefrontPage.requestedUrls( 'gtm.js' ), 'logged out' ).toEqual( [ `${ SGTM_URL }/fr/gtm.js?id=GTM-FRROW1` ] );

	await loginAsAdmin( { host: MATRIX_HOSTS.fr } );
	await storefrontPage.goto( '/', { host: MATRIX_HOSTS.fr } );

	expect( await storefrontPage.source() ).not.toMatch( GTM_BLOCK );
	expect( storefrontPage.requestedUrls( 'gtm.js' ) ).toEqual( [] );
} );

test( 'Cookie Keeper on for fr and off for de sets `_sbp` for .fr.localhost on fr, and neither sets nor deletes it on de @Teeb9c59e', MULTI_DOMAIN, async ( {
	writeStoredOptions,
	storefrontPage,
} ) => {
	await writeStoredOptions( {
		...DEFAULT_SETUP,
		[ TOGGLE ]: 'yes',
		[ DOMAINS ]: {
			[ MATRIX_HOSTS.fr ]: { ...FR_ROW, web_identifier: 'frstape1', cookie_keeper: 'yes' },
			[ MATRIX_HOSTS.de ]: { ...DE_ROW, web_identifier: 'destape1', cookie_keeper: '' },
		},
	} );

	await storefrontPage.goto( '/', { host: MATRIX_HOSTS.fr } );
	const [ set, ...more ] = await storefrontPage.setCookieHeaders( '_sbp' );
	expect( more ).toEqual( [] );
	expect( set ).toMatch( /^_sbp=[0-9a-f]{32}; expires=[^;]+; Max-Age=63072000; path=\/; domain=\.fr\.localhost; secure; SameSite=lax$/ );
	const frCookie = await storefrontPage.cookie( '_sbp', { host: MATRIX_HOSTS.fr } );
	expect( frCookie?.domain ).toBe( '.fr.localhost' );

	await storefrontPage.goto( '/', { host: MATRIX_HOSTS.de } );
	// WordPress's German language pack, where installed, shortens `de-DE` to `de`.
	expect( await storefrontPage.language() ).toMatch( /^de(-DE)?$/ );
	expect( await storefrontPage.setCookieHeaders( '_sbp' ) ).toEqual( [] );
	expect( await storefrontPage.cookie( '_sbp', { host: MATRIX_HOSTS.de } ) ).toBeUndefined();

	await storefrontPage.goto( '/', { host: MATRIX_HOSTS.fr } );
	expect( await storefrontPage.setCookieHeaders( '_sbp' ) ).toEqual( [] );
	expect( ( await storefrontPage.cookie( '_sbp', { host: MATRIX_HOSTS.fr } ) )?.value ).toBe( frCookie?.value );
} );
