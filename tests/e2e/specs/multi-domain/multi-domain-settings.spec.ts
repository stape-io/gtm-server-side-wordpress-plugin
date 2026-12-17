import { expect, test } from '../../fixtures';
import { MATRIX_HOSTS, MULTI_DOMAIN, MULTI_DOMAIN_EXCLUSIVE, multiDomainSourceLabel } from '../../fixtures/multi-domain';

test( 'Use multiple domains is off by default @T00000000', MULTI_DOMAIN, async ( { adminSettingsPage, loginAsAdmin } ) => {
	await loginAsAdmin();
	await adminSettingsPage.goto( 'general' );

	await expect( adminSettingsPage.multiDomainsTitle ).toHaveText( 'Use multiple domains Beta' );
	await expect( adminSettingsPage.multiDomainsCheckbox ).not.toBeChecked();
	await expect( adminSettingsPage.domainsTable ).toBeHidden();
	await expect( adminSettingsPage.webContainerIdInput ).toBeVisible();
} );

test( 'Turning on Use multiple domains lists the default domain first, then the plugin\'s domains @T00000000', MULTI_DOMAIN, async ( { adminSettingsPage, loginAsAdmin, baseURL } ) => {
	const source = multiDomainSourceLabel();
	await loginAsAdmin();
	await adminSettingsPage.goto( 'general' );
	await adminSettingsPage.setSameOriginProxy( false );

	await expect( adminSettingsPage.domainsFoundPill ).toHaveText( `2 domains found in ${ source }` );
	await adminSettingsPage.setMultipleDomains( true );

	await expect( adminSettingsPage.domainColumns ).toHaveText( [
		'Domain',
		'Web GTM ID',
		'Server GTM container URL',
		'Stape container ID',
		'Cookie Keeper',
	] );
	await expect( adminSettingsPage.domainRowHeaders ).toHaveText( [
		`${ new URL( baseURL! ).hostname } DEFAULT From WordPress settings`,
		`${ MATRIX_HOSTS.de } From ${ source } Not set up: falls back to default`,
		`${ MATRIX_HOSTS.fr } From ${ source } Not set up: falls back to default`,
	] );
	await expect( adminSettingsPage.defaultDomainRowFields ).toHaveCount( 4 );
} );

test( 'With the same-origin proxy on, the domains table shows only Domain and Web GTM ID @T00000000', MULTI_DOMAIN, async ( { adminSettingsPage, loginAsAdmin } ) => {
	await loginAsAdmin();
	await adminSettingsPage.goto( 'general' );
	await adminSettingsPage.setSameOriginProxy( false );
	await adminSettingsPage.setMultipleDomains( true );

	await adminSettingsPage.setSameOriginProxy( true );

	await expect( adminSettingsPage.domainColumns ).toHaveText( [ 'Domain', 'Web GTM ID' ] );
	await expect( adminSettingsPage.domainRowHeaders ).toHaveText( [ /\bDEFAULT\b/, new RegExp( MATRIX_HOSTS.de ), new RegExp( MATRIX_HOSTS.fr ) ] );
	await expect( adminSettingsPage.defaultDomainRowFields ).toHaveCount( 4 );
} );

test( 'A domain row that fails validation shows its messages on that row @T00000000', MULTI_DOMAIN_EXCLUSIVE, async ( { adminSettingsPage, loginAsAdmin, storedOption } ) => {
	await loginAsAdmin();
	await adminSettingsPage.goto( 'general' );
	await adminSettingsPage.setSameOriginProxy( false );
	await adminSettingsPage.setMultipleDomains( true );

	await adminSettingsPage.domainField( MATRIX_HOSTS.fr, 'Stape container ID' ).fill( 'abcdef' );

	expect( await adminSettingsPage.clickSave() ).toBe( false );
	await expect( adminSettingsPage.domainRowErrors( MATRIX_HOSTS.fr ) ).toHaveText( [
		'A domain with its own setup needs a Web GTM ID.',
		'A Stape container ID needs this domain\'s own Server GTM container URL.',
	] );
	await expect( adminSettingsPage.domainRowErrors( MATRIX_HOSTS.de ) ).toHaveCount( 0 );
	expect( await storedOption( 'gtm_server_side_domains' ) ).toBeUndefined();
} );

test( 'A domain\'s Cookie Keeper can be ticked only with its own Server GTM container URL and Stape container ID @T00000000', MULTI_DOMAIN, async ( { adminSettingsPage, loginAsAdmin } ) => {
	await loginAsAdmin();
	await adminSettingsPage.goto( 'general' );
	await adminSettingsPage.setSameOriginProxy( false );
	await adminSettingsPage.setMultipleDomains( true );
	const cookieKeeper = adminSettingsPage.domainCookieKeeper( MATRIX_HOSTS.fr );

	await expect( cookieKeeper ).toBeDisabled();
	await adminSettingsPage.domainField( MATRIX_HOSTS.fr, 'Server GTM container URL' ).fill( 'https://sgtm.example.test' );
	await expect( cookieKeeper ).toBeDisabled();
	await adminSettingsPage.domainField( MATRIX_HOSTS.fr, 'Stape container ID' ).fill( 'abcdef' );
	await expect( cookieKeeper ).toBeEnabled();

	await cookieKeeper.check();
	await adminSettingsPage.domainField( MATRIX_HOSTS.fr, 'Server GTM container URL' ).clear();
	await expect( cookieKeeper ).toBeDisabled();
	await expect( cookieKeeper ).not.toBeChecked();
	await expect( adminSettingsPage.domainCookieKeeper( MATRIX_HOSTS.de ) ).toBeDisabled();
} );

test( 'Turning Use multiple domains off and on again keeps the domain rows @T00000000', MULTI_DOMAIN_EXCLUSIVE, async ( { adminSettingsPage, loginAsAdmin } ) => {
	const source = multiDomainSourceLabel();
	await loginAsAdmin();
	await adminSettingsPage.goto( 'general' );
	await adminSettingsPage.setSameOriginProxy( false );
	await adminSettingsPage.setMultipleDomains( true );
	await adminSettingsPage.domainField( MATRIX_HOSTS.fr, 'Web GTM ID' ).fill( 'GTM-FR12345' );
	await adminSettingsPage.save();

	await adminSettingsPage.setMultipleDomains( false );
	await adminSettingsPage.save();
	await expect( adminSettingsPage.multiDomainsCheckbox ).not.toBeChecked();

	await adminSettingsPage.setMultipleDomains( true );
	await expect( adminSettingsPage.domainField( MATRIX_HOSTS.fr, 'Web GTM ID' ) ).toHaveValue( 'GTM-FR12345' );
	await expect( adminSettingsPage.domainRow( MATRIX_HOSTS.fr ).getByRole( 'rowheader' ) ).toHaveText( `${ MATRIX_HOSTS.fr } From ${ source } Own setup` );
} );

test( 'A domain row reads Own setup once any field is filled, and Not set up when all are empty @T00000000', MULTI_DOMAIN, async ( { adminSettingsPage, loginAsAdmin } ) => {
	const source = multiDomainSourceLabel();
	await loginAsAdmin();
	await adminSettingsPage.goto( 'general' );
	await adminSettingsPage.setSameOriginProxy( false );
	await adminSettingsPage.setMultipleDomains( true );
	const rowHeader = adminSettingsPage.domainRow( MATRIX_HOSTS.de ).getByRole( 'rowheader' );

	await adminSettingsPage.domainField( MATRIX_HOSTS.de, 'Server GTM container URL' ).fill( 'https://sgtm.example.test' );
	await expect( rowHeader ).toHaveText( `${ MATRIX_HOSTS.de } From ${ source } Own setup` );

	await adminSettingsPage.domainField( MATRIX_HOSTS.de, 'Server GTM container URL' ).clear();
	await expect( rowHeader ).toHaveText( `${ MATRIX_HOSTS.de } From ${ source } Not set up: falls back to default` );
} );

test( 'Empty domain fields show placeholders of the format they expect @T00000000', MULTI_DOMAIN, async ( { adminSettingsPage, loginAsAdmin } ) => {
	await loginAsAdmin();
	await adminSettingsPage.goto( 'general' );
	await adminSettingsPage.setSameOriginProxy( false );
	await adminSettingsPage.setMultipleDomains( true );

	await expect( adminSettingsPage.domainField( MATRIX_HOSTS.fr, 'Web GTM ID' ) ).toHaveAttribute( 'placeholder', 'GTM-XXXXXXX' );
	await expect( adminSettingsPage.domainField( MATRIX_HOSTS.fr, 'Server GTM container URL' ) ).toHaveAttribute( 'placeholder', 'https://sgtm.example.fr' );
	await expect( adminSettingsPage.domainField( MATRIX_HOSTS.fr, 'Stape container ID' ) ).toHaveAttribute( 'placeholder', 'Stape container ID' );
	await expect( adminSettingsPage.webContainerIdInput ).toHaveAttribute( 'placeholder', 'GTM-XXXXXXX' );
	await expect( adminSettingsPage.webContainerUrlInput ).toHaveAttribute( 'placeholder', 'https://sgtm.example.fr' );
	await expect( adminSettingsPage.webIdentifierInput ).toHaveAttribute( 'placeholder', 'Stape container ID' );

	await adminSettingsPage.setMultipleDomains( false );
	await expect( adminSettingsPage.webContainerIdInput ).not.toHaveAttribute( 'placeholder' );
} );

test( 'The default domain\'s validation message moves with its field into the domains table @T00000000', MULTI_DOMAIN_EXCLUSIVE, async ( { adminSettingsPage, loginAsAdmin } ) => {
	await loginAsAdmin();
	await adminSettingsPage.goto( 'general' );
	await adminSettingsPage.setSameOriginProxy( false );
	await adminSettingsPage.webContainerIdInput.clear();
	expect( await adminSettingsPage.clickSave() ).toBe( false );
	await expect( adminSettingsPage.validationError( 'gtm_server_side_web_container_id' ) ).toBeVisible();

	await adminSettingsPage.setMultipleDomains( true );

	await expect( adminSettingsPage.validationError( 'gtm_server_side_web_container_id' ) ).toBeVisible();
} );
