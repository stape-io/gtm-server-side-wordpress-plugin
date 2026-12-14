import { expect, test } from '../../fixtures';
import { domainRowFields as row, emptyDomainRow, MATRIX_HOSTS, MULTI_DOMAIN_EXCLUSIVE, multiDomainSourcePlugin } from '../../fixtures/multi-domain';

const TOGGLE = 'gtm_server_side_multi_domain_enable';
const DOMAINS = 'gtm_server_side_domains';

const EMPTY_ROW = emptyDomainRow();

// The Delete link is DEV-14659's, so these tests post its field straight to the server.
test( 'A domain its plugin still serves is not deleted by a save that asks to delete it @T00000000', MULTI_DOMAIN_EXCLUSIVE, async ( {
	loginAsAdmin,
	adminSettingsPage,
	storedArrayOption,
} ) => {
	await loginAsAdmin();
	await adminSettingsPage.goto( 'general' );
	await adminSettingsPage.submitGeneralTab( { [ TOGGLE ]: 'yes', ...row( MATRIX_HOSTS.fr, { web_container_id: 'GTM-FRROW1' } ) } );

	await adminSettingsPage.submitGeneralTab( {
		[ TOGGLE ]: 'yes',
		...row( MATRIX_HOSTS.fr, { web_container_id: 'GTM-FRROW1' } ),
		[ `${ DOMAINS }[${ MATRIX_HOSTS.fr }][delete]` ]: 'yes',
	} );

	expect( await storedArrayOption( DOMAINS ) ).toEqual( {
		[ MATRIX_HOSTS.de ]: EMPTY_ROW,
		[ MATRIX_HOSTS.fr ]: { ...EMPTY_ROW, web_container_id: 'GTM-FRROW1' },
	} );
} );

test( 'A domain whose plugin is deactivated stays listed with its settings, and deleting it removes only its row @T00000000', MULTI_DOMAIN_EXCLUSIVE, async ( {
	loginAsAdmin,
	adminSettingsPage,
	requestUtils,
	storedArrayOption,
} ) => {
	await loginAsAdmin();
	await adminSettingsPage.goto( 'general' );
	await adminSettingsPage.submitGeneralTab( { [ TOGGLE ]: 'yes', ...row( MATRIX_HOSTS.fr, { web_container_id: 'GTM-FRROW1' } ) } );

	await requestUtils.deactivatePlugin( multiDomainSourcePlugin() );
	await adminSettingsPage.goto( 'general' );

	await expect( adminSettingsPage.domainField( MATRIX_HOSTS.fr, 'Web GTM ID' ) ).toHaveValue( 'GTM-FRROW1' );
	await expect( adminSettingsPage.domainField( MATRIX_HOSTS.de, 'Web GTM ID' ) ).toHaveValue( '' );

	await adminSettingsPage.submitGeneralTab( { [ TOGGLE ]: 'yes', [ `${ DOMAINS }[${ MATRIX_HOSTS.fr }][delete]` ]: 'yes' } );

	expect( await storedArrayOption( DOMAINS ) ).toEqual( { [ MATRIX_HOSTS.de ]: EMPTY_ROW } );
} );
