import { expect, test } from '../../fixtures';
import { emptyDomainRow, MATRIX_HOSTS, MULTI_DOMAIN } from '../../fixtures/multi-domain';
import { GTM_BLOCK, SGTM_URL } from '../../data-layer/gtm-snippet';

const TOGGLE = 'gtm_server_side_multi_domain_enable';
const DOMAINS = 'gtm_server_side_domains';

/**
 * The default setup every test starts from: a Web GTM ID served from the sGTM
 * URL, without a Stape container ID, Cookie Keeper or a loader from the API.
 */
const DEFAULT_SETUP = {
	gtm_server_side_web_container_id: 'GTM-DEFAULT',
	gtm_server_side_web_container_url: SGTM_URL,
	gtm_server_side_web_identifier: '',
	gtm_server_side_cookie_keeper: '',
	gtm_server_side_gtm_custom_loader_from_api: '',
} as const;

const EMPTY_ROW = emptyDomainRow() as Record< string, string >;

/** Rows on paths of the sGTM URL, which stubGtm answers, so each domain's requests tell apart. */
const FR_ROW = { ...EMPTY_ROW, web_container_id: 'GTM-FRROW1', web_container_url: `${ SGTM_URL }/fr` };
const DE_ROW = { ...EMPTY_ROW, web_container_id: 'GTM-DEROW1', web_container_url: `${ SGTM_URL }/de` };

const DEFAULT_GTM_JS = `${ SGTM_URL }/gtm.js?id=GTM-DEFAULT`;

test( 'A filled row loads its own Web GTM ID from its own Server GTM container URL on its domain, while the main domain keeps the default setup @T00000000', MULTI_DOMAIN, async ( {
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

test( 'A visitor moving from fr to de gets each domain\'s own Web GTM ID and Server GTM container URL @T00000000', MULTI_DOMAIN, async ( {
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

test( 'The www. spelling of a listed domain gets that domain\'s row @T00000000', MULTI_DOMAIN, async ( { writeStoredOptions, storefrontPage } ) => {
	await writeStoredOptions( { ...DEFAULT_SETUP, [ TOGGLE ]: 'yes', [ DOMAINS ]: { [ MATRIX_HOSTS.fr ]: FR_ROW, [ MATRIX_HOSTS.de ]: EMPTY_ROW } } );

	await storefrontPage.goto( '/', { host: MATRIX_HOSTS.wwwFr } );

	expect( storefrontPage.requestedUrls( 'gtm.js' ) ).toEqual( [ `${ SGTM_URL }/fr/gtm.js?id=GTM-FRROW1` ] );
} );

test( 'A host no row lists gets the default setup @T00000000', MULTI_DOMAIN, async ( { writeStoredOptions, storefrontPage } ) => {
	await writeStoredOptions( { ...DEFAULT_SETUP, [ TOGGLE ]: 'yes', [ DOMAINS ]: { [ MATRIX_HOSTS.fr ]: FR_ROW, [ MATRIX_HOSTS.de ]: DE_ROW } } );

	await storefrontPage.goto( '/', { host: MATRIX_HOSTS.other } );

	expect( storefrontPage.requestedUrls( 'gtm.js' ) ).toEqual( [ DEFAULT_GTM_JS ] );
	expect( await storefrontPage.source() ).not.toMatch( /GTM-FRROW1|GTM-DEROW1/ );
} );

test( 'A listed domain with an empty row gets the default setup @T00000000', MULTI_DOMAIN, async ( { writeStoredOptions, storefrontPage } ) => {
	await writeStoredOptions( { ...DEFAULT_SETUP, [ TOGGLE ]: 'yes', [ DOMAINS ]: { [ MATRIX_HOSTS.fr ]: FR_ROW, [ MATRIX_HOSTS.de ]: EMPTY_ROW } } );

	await storefrontPage.goto( '/', { host: MATRIX_HOSTS.de } );

	expect( storefrontPage.requestedUrls( 'gtm.js' ) ).toEqual( [ DEFAULT_GTM_JS ] );
} );

test( 'With the toggle on and every row empty, each host\'s GTM snippet block is byte-identical to the toggle off @T00000000', MULTI_DOMAIN, async ( {
	writeStoredOptions,
	storefrontPage,
} ) => {
	// With a Stape container ID, so the disguised values, generated once and
	// kept, are part of what has to stay the same.
	await writeStoredOptions( { ...DEFAULT_SETUP, gtm_server_side_web_identifier: 'abcdefgh', [ TOGGLE ]: '', [ DOMAINS ]: { [ MATRIX_HOSTS.fr ]: EMPTY_ROW, [ MATRIX_HOSTS.de ]: EMPTY_ROW } } );
	const off: string[] = [];
	for ( const host of [ undefined, MATRIX_HOSTS.fr, MATRIX_HOSTS.de, MATRIX_HOSTS.other ] ) {
		await storefrontPage.goto( '/', { host } );
		off.push( ( await storefrontPage.source() ).match( GTM_BLOCK )?.[ 0 ] ?? 'no GTM block' );
	}

	await writeStoredOptions( { [ TOGGLE ]: 'yes' } );
	const on: string[] = [];
	for ( const host of [ undefined, MATRIX_HOSTS.fr, MATRIX_HOSTS.de, MATRIX_HOSTS.other ] ) {
		await storefrontPage.goto( '/', { host } );
		on.push( ( await storefrontPage.source() ).match( GTM_BLOCK )?.[ 0 ] ?? 'no GTM block' );
	}

	expect( off[ 0 ] ).toContain( 'abcdefgh.js' );
	expect( on ).toEqual( off );
} );

test( 'With the toggle off, filled rows are ignored and every host gets the default setup @T00000000', MULTI_DOMAIN, async ( {
	writeStoredOptions,
	storefrontPage,
} ) => {
	await writeStoredOptions( { ...DEFAULT_SETUP, [ TOGGLE ]: '', [ DOMAINS ]: { [ MATRIX_HOSTS.fr ]: FR_ROW, [ MATRIX_HOSTS.de ]: DE_ROW } } );

	for ( const host of [ undefined, MATRIX_HOSTS.fr, MATRIX_HOSTS.de ] ) {
		await storefrontPage.goto( '/', { host } );
		expect( storefrontPage.requestedUrls( 'gtm.js' ), `on ${ host ?? 'localhost' }` ).toEqual( [ DEFAULT_GTM_JS ] );
	}
} );

test( 'A filled row without a Stape container ID loads the standard gtm.js path, with no Stape container ID from the default setup @T00000000', MULTI_DOMAIN, async ( {
	writeStoredOptions,
	storefrontPage,
} ) => {
	await writeStoredOptions( { ...DEFAULT_SETUP, gtm_server_side_web_identifier: 'abcdefgh', [ TOGGLE ]: 'yes', [ DOMAINS ]: { [ MATRIX_HOSTS.fr ]: FR_ROW, [ MATRIX_HOSTS.de ]: EMPTY_ROW } } );

	await storefrontPage.goto( '/', { host: MATRIX_HOSTS.fr } );

	const source = await storefrontPage.source();
	expect( source ).toContain( "(window,document,'script','dataLayer','GTM-FRROW1');</script>" );
	expect( source ).not.toContain( 'abcdefgh' );
	expect( storefrontPage.requestedUrls( 'gtm.js' ) ).toEqual( [ `${ SGTM_URL }/fr/gtm.js?id=GTM-FRROW1` ] );
} );

test( 'A filled row with only a Web GTM ID loads gtm.js from www.googletagmanager.com @T00000000', MULTI_DOMAIN, async ( { writeStoredOptions, storefrontPage } ) => {
	await writeStoredOptions( {
		...DEFAULT_SETUP,
		gtm_server_side_web_identifier: 'abcdefgh',
		[ TOGGLE ]: 'yes',
		[ DOMAINS ]: { [ MATRIX_HOSTS.fr ]: { ...EMPTY_ROW, web_container_id: 'GTM-FRONLY' }, [ MATRIX_HOSTS.de ]: EMPTY_ROW },
	} );

	await storefrontPage.goto( '/', { host: MATRIX_HOSTS.fr } );

	expect( storefrontPage.requestedUrls( 'gtm.js' ) ).toEqual( [ 'https://www.googletagmanager.com/gtm.js?id=GTM-FRONLY' ] );
	expect( storefrontPage.requestedUrls( 'sgtm.example.test' ) ).toEqual( [] );
} );

test( 'A filled row with its own Stape container ID loads from its own Server GTM container URL with that ID @T00000000', MULTI_DOMAIN, async ( {
	writeStoredOptions,
	storefrontPage,
} ) => {
	await writeStoredOptions( {
		...DEFAULT_SETUP,
		gtm_server_side_web_identifier: 'abcdefgh',
		[ TOGGLE ]: 'yes',
		[ DOMAINS ]: { [ MATRIX_HOSTS.fr ]: { ...FR_ROW, web_identifier: 'frstape1' }, [ MATRIX_HOSTS.de ]: EMPTY_ROW },
	} );

	await storefrontPage.goto( '/', { host: MATRIX_HOSTS.fr } );

	// Until the row's custom loader is fetched (DEV-14655), the row prints the
	// identifier snippet; the default setup's ID shows nowhere.
	const source = await storefrontPage.source();
	expect( source ).toMatch( /j\.src="https:\/\/sgtm\.example\.test\/fr\/[A-Za-z0-9]{1,5}frstape1\.js\?"/ );
	expect( source ).not.toContain( 'abcdefgh' );
} );

test( 'Placement "Disable" prints no GTM snippet on a listed domain with its own setup @T00000000', MULTI_DOMAIN, async ( { writeStoredOptions, storefrontPage } ) => {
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

test( 'An excluded user role gets no GTM snippet on a listed domain with its own setup @T00000000', MULTI_DOMAIN, async ( {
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
