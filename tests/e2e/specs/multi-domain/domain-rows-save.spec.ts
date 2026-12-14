import { expect, test } from '../../fixtures';
import { domainRowFields as row, emptyDomainRow, MATRIX_HOSTS, MULTI_DOMAIN_EXCLUSIVE } from '../../fixtures/multi-domain';

const TOGGLE = 'gtm_server_side_multi_domain_enable';
const DOMAINS = 'gtm_server_side_domains';

// The domains table is DEV-14652's, so these tests post its fields straight to the server.
const EMPTY_ROW = emptyDomainRow();

test( 'A site that never turned multiple domains on stores what it stored before, plus the toggle, off, when the General tab is saved @T00000000', MULTI_DOMAIN_EXCLUSIVE, async ( {
	loginAsAdmin,
	adminSettingsPage,
	storedOptions,
	deleteStoredOption,
} ) => {
	await loginAsAdmin();
	// A first save stores what the General tab stored before multiple domains;
	// without its toggle it is the state of a site saved before the update.
	await adminSettingsPage.goto( 'general' );
	await adminSettingsPage.submitGeneralTab( {} );
	await deleteStoredOption( TOGGLE );
	const before = await storedOptions();

	await adminSettingsPage.goto( 'general' );
	await adminSettingsPage.submitGeneralTab( {} );

	expect( await storedOptions() ).toEqual( { ...before, [ TOGGLE ]: '' } );
} );

test( 'A filled row is stored under its host with only its own fields; the main domain and unlisted hosts get no row @T00000000', MULTI_DOMAIN_EXCLUSIVE, async ( {
	loginAsAdmin,
	adminSettingsPage,
	storedOption,
	storedOptionAutoload,
	storedArrayOption,
} ) => {
	await loginAsAdmin();
	await adminSettingsPage.goto( 'general' );
	await adminSettingsPage.submitGeneralTab( {
		[ TOGGLE ]: 'yes',
		gtm_server_side_web_container_url: 'https://sgtm.example.test',
		gtm_server_side_web_identifier: 'abcdefgh',
		...row( MATRIX_HOSTS.fr, { web_container_id: 'GTM-FRROW1' } ),
		...row( MATRIX_HOSTS.other, { web_container_id: 'GTM-OTHER1' } ),
		...row( 'localhost', { web_container_id: 'GTM-MAIN01' } ),
		...row( 'www.localhost', { web_container_id: 'GTM-MAIN02' } ),
	} );

	expect( await storedOption( TOGGLE ) ).toBe( 'yes' );
	expect( await storedArrayOption( DOMAINS ) ).toEqual( {
		[ MATRIX_HOSTS.de ]: EMPTY_ROW,
		[ MATRIX_HOSTS.fr ]: { ...EMPTY_ROW, web_container_id: 'GTM-FRROW1' },
	} );
	expect( await storedOption( 'gtm_server_side_web_container_id' ) ).toBe( 'GTM-TESTID' );
	expect( await storedOption( 'gtm_server_side_web_container_url' ) ).toBe( 'https://sgtm.example.test' );
	expect( await storedOption( 'gtm_server_side_web_identifier' ) ).toBe( 'abcdefgh' );
	expect( await storedOptionAutoload( DOMAINS ) ).not.toBe( 'off' );
} );

test( 'A filled row without a Web GTM ID is refused and keeps what it had, while the other rows save @T00000000', MULTI_DOMAIN_EXCLUSIVE, async ( {
	loginAsAdmin,
	adminSettingsPage,
	storedArrayOption,
} ) => {
	await loginAsAdmin();
	await adminSettingsPage.goto( 'general' );
	await adminSettingsPage.submitGeneralTab( { [ TOGGLE ]: 'yes', ...row( MATRIX_HOSTS.fr, { web_container_id: 'GTM-FRROW1' } ) } );

	await adminSettingsPage.submitGeneralTab( {
		[ TOGGLE ]: 'yes',
		...row( MATRIX_HOSTS.fr, { web_container_id: '', web_container_url: 'https://sgtm.fr.example.test' } ),
		...row( MATRIX_HOSTS.de, { web_container_id: 'GTM-DEROW1' } ),
	} );

	expect( await adminSettingsPage.settingErrors( DOMAINS ) ).toEqual( [ 'fr.localhost: a domain with its own setup needs a Web GTM ID.' ] );
	expect( await storedArrayOption( DOMAINS ) ).toEqual( {
		[ MATRIX_HOSTS.de ]: { ...EMPTY_ROW, web_container_id: 'GTM-DEROW1' },
		[ MATRIX_HOSTS.fr ]: { ...EMPTY_ROW, web_container_id: 'GTM-FRROW1' },
	} );
} );

test( 'A row with a Stape container ID but no Server GTM container URL of its own is refused @T00000000', MULTI_DOMAIN_EXCLUSIVE, async ( {
	loginAsAdmin,
	adminSettingsPage,
	storedArrayOption,
} ) => {
	await loginAsAdmin();
	await adminSettingsPage.goto( 'general' );
	await adminSettingsPage.submitGeneralTab( {
		[ TOGGLE ]: 'yes',
		gtm_server_side_web_container_url: 'https://sgtm.example.test',
		...row( MATRIX_HOSTS.fr, { web_container_id: 'GTM-FRROW1', web_identifier: 'frstape1' } ),
	} );

	expect( await adminSettingsPage.settingErrors( DOMAINS ) ).toEqual( [ 'fr.localhost: a Stape container ID needs this domain\'s own Server GTM container URL.' ] );
	expect( await storedArrayOption( DOMAINS ) ).toEqual( { [ MATRIX_HOSTS.de ]: EMPTY_ROW, [ MATRIX_HOSTS.fr ]: EMPTY_ROW } );
} );

test( 'Cookie Keeper on a row without its own Server GTM container URL and Stape container ID is refused @T00000000', MULTI_DOMAIN_EXCLUSIVE, async ( {
	loginAsAdmin,
	adminSettingsPage,
	storedArrayOption,
} ) => {
	await loginAsAdmin();
	await adminSettingsPage.goto( 'general' );
	await adminSettingsPage.submitGeneralTab( {
		[ TOGGLE ]: 'yes',
		...row( MATRIX_HOSTS.fr, { web_container_id: 'GTM-FRROW1', web_container_url: 'https://sgtm.fr.example.test', cookie_keeper: 'yes' } ),
		...row( MATRIX_HOSTS.de, { web_container_id: 'GTM-DEROW1', web_container_url: 'https://sgtm.de.example.test', web_identifier: 'destape1', cookie_keeper: 'yes' } ),
	} );

	expect( await adminSettingsPage.settingErrors( DOMAINS ) ).toEqual( [
		'fr.localhost: Cookie Keeper needs this domain\'s own Server GTM container URL and Stape container ID.',
	] );
	expect( await storedArrayOption( DOMAINS ) ).toEqual( {
		[ MATRIX_HOSTS.de ]: { ...EMPTY_ROW, web_container_id: 'GTM-DEROW1', web_container_url: 'https://sgtm.de.example.test', web_identifier: 'destape1', cookie_keeper: 'yes' },
		[ MATRIX_HOSTS.fr ]: EMPTY_ROW,
	} );

	await adminSettingsPage.goto( 'general' );
	await adminSettingsPage.submitGeneralTab( {
		[ TOGGLE ]: 'yes',
		...row( MATRIX_HOSTS.fr, { web_container_id: 'GTM-FRROW1', web_identifier: 'frstape1', cookie_keeper: 'yes' } ),
	} );

	expect( await adminSettingsPage.settingErrors( DOMAINS ) ).toEqual( [
		'fr.localhost: a Stape container ID needs this domain\'s own Server GTM container URL.',
		'fr.localhost: Cookie Keeper needs this domain\'s own Server GTM container URL and Stape container ID.',
	] );
	expect( await storedArrayOption( DOMAINS ) ).toEqual( {
		[ MATRIX_HOSTS.de ]: { ...EMPTY_ROW, web_container_id: 'GTM-DEROW1', web_container_url: 'https://sgtm.de.example.test', web_identifier: 'destape1', cookie_keeper: 'yes' },
		[ MATRIX_HOSTS.fr ]: EMPTY_ROW,
	} );
} );

test( 'Turning multiple domains off keeps the rows, and turning it back on brings them back unchanged @T00000000', MULTI_DOMAIN_EXCLUSIVE, async ( {
	loginAsAdmin,
	adminSettingsPage,
	storedOption,
	storedArrayOption,
} ) => {
	await loginAsAdmin();
	await adminSettingsPage.goto( 'general' );
	await adminSettingsPage.submitGeneralTab( { [ TOGGLE ]: 'yes', ...row( MATRIX_HOSTS.fr, { web_container_id: 'GTM-FRROW1' } ) } );
	const rows = await storedArrayOption( DOMAINS );

	await adminSettingsPage.goto( 'general' );
	await adminSettingsPage.submitGeneralTab( { [ TOGGLE ]: null } );
	expect( await storedOption( TOGGLE ) ).toBe( '' );
	expect( await storedArrayOption( DOMAINS ) ).toEqual( rows );

	await adminSettingsPage.goto( 'general' );
	await adminSettingsPage.submitGeneralTab( { [ TOGGLE ]: 'yes' } );
	expect( await storedOption( TOGGLE ) ).toBe( 'yes' );
	expect( await storedArrayOption( DOMAINS ) ).toEqual( {
		[ MATRIX_HOSTS.de ]: EMPTY_ROW,
		[ MATRIX_HOSTS.fr ]: { ...EMPTY_ROW, web_container_id: 'GTM-FRROW1' },
	} );
} );

test( 'A row posted with delete is removed when its domain left its source plugin, and saved as usual when that plugin still lists it @T00000000', MULTI_DOMAIN_EXCLUSIVE, async ( {
	loginAsAdmin,
	adminSettingsPage,
	storedArrayOption,
	writeStoredArrayOption,
} ) => {
	const filledFr = { ...EMPTY_ROW, web_container_id: 'GTM-FRROW1' };
	await writeStoredArrayOption( DOMAINS, {
		[ MATRIX_HOSTS.fr ]: filledFr,
		[ MATRIX_HOSTS.other ]: { ...EMPTY_ROW, web_container_id: 'GTM-LEFT01' },
	} );
	await loginAsAdmin();
	await adminSettingsPage.goto( 'general' );

	await adminSettingsPage.submitGeneralTab( {
		[ TOGGLE ]: 'yes',
		...row( MATRIX_HOSTS.fr, { web_container_id: 'GTM-FRROW2', delete: 'yes' } ),
		...row( MATRIX_HOSTS.other, { web_container_id: 'GTM-LEFT01', delete: 'yes' } ),
	} );

	expect( await storedArrayOption( DOMAINS ) ).toEqual( {
		[ MATRIX_HOSTS.de ]: EMPTY_ROW,
		[ MATRIX_HOSTS.fr ]: { ...filledFr, web_container_id: 'GTM-FRROW2' },
	} );
} );
