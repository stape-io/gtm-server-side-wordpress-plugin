import { expect, test } from '../../fixtures';
import { domainRowFields as row, MATRIX_HOSTS, MULTI_DOMAIN_EXCLUSIVE } from '../../fixtures/multi-domain';

const TOGGLE = 'gtm_server_side_multi_domain_enable';

// mu-plugins/page-cache-stand-in.php: WP Super Cache, WP Rocket, LiteSpeed
// Cache and W3 Total Cache, which record each purge, one line each.
const STAND_IN = 'gtm_server_side_e2e_page_cache_stand_in';
const PURGES = 'gtm_server_side_e2e_page_cache_purges';

test( 'Saving a domain row purges every active page cache, with every listed domain in WP Rocket\'s purge @T00000000', MULTI_DOMAIN_EXCLUSIVE, async ( {
	baseURL,
	writeStoredOptions,
	loginAsAdmin,
	adminSettingsPage,
	storedOption,
} ) => {
	const { protocol, port } = new URL( baseURL ?? '' );
	await writeStoredOptions( { [ STAND_IN ]: 'yes' } );
	await loginAsAdmin();
	await adminSettingsPage.goto( 'general' );

	await adminSettingsPage.submitGeneralTab( { [ TOGGLE ]: 'yes', ...row( MATRIX_HOSTS.fr, { web_container_id: 'GTM-FRROW1' } ) } );

	expect( ( await storedOption( PURGES ) )?.split( '\n' ).sort() ).toEqual( [
		'litespeed',
		'w3-total-cache',
		`wp-rocket ${ protocol }//${ MATRIX_HOSTS.de }:${ port }/ ${ protocol }//${ MATRIX_HOSTS.fr }:${ port }/ ${ protocol }//localhost:${ port }/`,
		'wp-super-cache',
	] );
} );

test( 'A save that changes only the DEFAULT setup purges no page cache @T00000000', MULTI_DOMAIN_EXCLUSIVE, async ( {
	writeStoredOptions,
	loginAsAdmin,
	adminSettingsPage,
	storedOption,
} ) => {
	const rows = { [ TOGGLE ]: 'yes', ...row( MATRIX_HOSTS.fr, { web_container_id: 'GTM-FRROW1' } ) };
	await writeStoredOptions( { [ STAND_IN ]: 'yes' } );
	await loginAsAdmin();
	await adminSettingsPage.goto( 'general' );
	await adminSettingsPage.submitGeneralTab( rows );
	expect( await storedOption( PURGES ) ).toBeTruthy();
	await writeStoredOptions( { [ PURGES ]: '' } );

	await adminSettingsPage.goto( 'general' );
	await adminSettingsPage.submitGeneralTab( { ...rows, gtm_server_side_web_container_url: 'https://sgtm.other.example.test' } );

	expect( await storedOption( 'gtm_server_side_web_container_url' ) ).toBe( 'https://sgtm.other.example.test' );
	expect( await storedOption( PURGES ) ).toBe( '' );
} );
