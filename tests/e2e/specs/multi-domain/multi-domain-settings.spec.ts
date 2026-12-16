import { expect, test } from '../../fixtures';
import {
	emptyDomainRow,
	inactiveMultiDomainSource,
	MATRIX_HOSTS,
	MULTI_DOMAIN,
	MULTI_DOMAIN_EXCLUSIVE,
	multiDomainSourceLabel,
} from '../../fixtures/multi-domain';

const DOMAINS = 'gtm_server_side_domains';

const EMPTY_ROW = emptyDomainRow();
// Stored for a host the matrix site's plugin doesn't list: how a domain that
// left that plugin looks to the settings page.
const LEFT_ROW = { ...EMPTY_ROW, web_container_id: 'GTM-LEFT123' };

test( 'Use multiple domains is off by default @T00000000', MULTI_DOMAIN, async ( { adminSettingsPage, loginAsAdmin } ) => {
	await loginAsAdmin();
	await adminSettingsPage.goto( 'general' );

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
		`${ MATRIX_HOSTS.de } From ${ source } Not set up: same as today`,
		`${ MATRIX_HOSTS.fr } From ${ source } Not set up: same as today`,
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
	await expect( rowHeader ).toHaveText( `${ MATRIX_HOSTS.de } From ${ source } Not set up: same as today` );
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

test( 'A domain that left its source plugin shows No longer in that plugin with its settings, and only its row has Delete @T00000000', MULTI_DOMAIN, async ( {
	adminSettingsPage,
	loginAsAdmin,
	writeStoredArrayOption,
} ) => {
	const source = multiDomainSourceLabel();
	await writeStoredArrayOption( DOMAINS, { [ MATRIX_HOSTS.fr ]: EMPTY_ROW, [ MATRIX_HOSTS.other ]: LEFT_ROW } );
	await loginAsAdmin();
	await adminSettingsPage.goto( 'general' );
	await adminSettingsPage.setSameOriginProxy( false );
	await adminSettingsPage.setMultipleDomains( true );

	await expect( adminSettingsPage.domainRowHeaders ).toHaveText( [
		/\bDEFAULT\b/,
		`${ MATRIX_HOSTS.de } From ${ source } Not set up: same as today`,
		`${ MATRIX_HOSTS.fr } From ${ source } Not set up: same as today`,
		`${ MATRIX_HOSTS.other } No longer in ${ source } Own setup Delete`,
	] );
	await expect( adminSettingsPage.domainField( MATRIX_HOSTS.other, 'Web GTM ID' ) ).toHaveValue( 'GTM-LEFT123' );
	await expect( adminSettingsPage.domainDeleteButtons ).toHaveCount( 1 );
	await expect( adminSettingsPage.domainDeleteButton( MATRIX_HOSTS.other ) ).toBeVisible();
	await expect( adminSettingsPage.domainsFoundPill ).toHaveText( `2 domains found in ${ source }` );
} );

test( 'Delete removes a domain that left its source plugin, without asking, when the settings are saved @T00000000', MULTI_DOMAIN_EXCLUSIVE, async ( {
	adminSettingsPage,
	loginAsAdmin,
	storedArrayOption,
	writeStoredArrayOption,
} ) => {
	const filledFr = { ...EMPTY_ROW, web_container_id: 'GTM-FR12345' };
	await writeStoredArrayOption( DOMAINS, { [ MATRIX_HOSTS.fr ]: filledFr, [ MATRIX_HOSTS.other ]: LEFT_ROW } );
	await loginAsAdmin();
	await adminSettingsPage.goto( 'general' );
	await adminSettingsPage.setSameOriginProxy( false );
	await adminSettingsPage.setMultipleDomains( true );

	await adminSettingsPage.deleteDomain( MATRIX_HOSTS.other );
	await adminSettingsPage.save();

	expect( await storedArrayOption( DOMAINS ) ).toEqual( { [ MATRIX_HOSTS.de ]: EMPTY_ROW, [ MATRIX_HOSTS.fr ]: filledFr } );
	await expect( adminSettingsPage.domainRow( MATRIX_HOSTS.other ) ).toHaveCount( 0 );
	await expect( adminSettingsPage.domainDeleteButtons ).toHaveCount( 0 );
} );

test( 'The domains of a source plugin that is not active show as having left it @T00000000', MULTI_DOMAIN, async ( {
	adminSettingsPage,
	loginAsAdmin,
	writeStoredArrayOption,
} ) => {
	const inactive = inactiveMultiDomainSource();
	await writeStoredArrayOption( DOMAINS, { [ MATRIX_HOSTS.other ]: { ...EMPTY_ROW, source: inactive.source } } );
	await loginAsAdmin();
	await adminSettingsPage.goto( 'general' );
	await adminSettingsPage.setSameOriginProxy( false );
	await adminSettingsPage.setMultipleDomains( true );

	await expect( adminSettingsPage.domainRowHeader( MATRIX_HOSTS.other ) ).toHaveText(
		`${ MATRIX_HOSTS.other } No longer in ${ inactive.label } Not set up: same as today Delete`
	);
	await expect( adminSettingsPage.domainsFoundPill ).toHaveText( `2 domains found in ${ multiDomainSourceLabel() }` );
} );

test( 'A domain whose custom loader fails shows why in its own row under Stape container ID, and no other row does @T00000000', MULTI_DOMAIN_EXCLUSIVE, async ( { adminSettingsPage, loginAsAdmin } ) => {
	await loginAsAdmin();
	await adminSettingsPage.goto( 'general' );
	await adminSettingsPage.setSameOriginProxy( false );
	await adminSettingsPage.setMultipleDomains( true );
	await adminSettingsPage.domainField( MATRIX_HOSTS.fr, 'Web GTM ID' ).fill( 'GTM-FR12345' );
	await adminSettingsPage.domainField( MATRIX_HOSTS.fr, 'Server GTM container URL' ).fill( 'https://sgtm.example.test' );
	await adminSettingsPage.domainField( MATRIX_HOSTS.fr, 'Stape container ID' ).fill( 'frstape' );
	await adminSettingsPage.domainField( MATRIX_HOSTS.de, 'Web GTM ID' ).fill( 'GTM-DE12345' );
	await adminSettingsPage.save();

	// The save fetches the loader as its request ends, which the redirect can
	// beat; mu-plugins/block-stape-api.php fails every fetch.
	await expect( async () => {
		await adminSettingsPage.goto( 'general' );
		await expect( adminSettingsPage.domainLoaderError( MATRIX_HOSTS.fr ) ).toHaveText(
			'The custom loader could not be fetched from Stape. The plugin retries every 3 hours. Reason: Blocked by the e2e Stape API block',
			{ timeout: 1_000 }
		);
	} ).toPass();
	await expect( adminSettingsPage.domainLoaderError( MATRIX_HOSTS.de ) ).toHaveCount( 0 );
} );

test( 'With the same-origin proxy on, a domain whose custom loader failed shows why under Web GTM ID @T00000000', MULTI_DOMAIN, async ( {
	adminSettingsPage,
	loginAsAdmin,
	writeStoredOptions,
} ) => {
	await writeStoredOptions( {
		gtm_server_side_same_origin_enable: 'yes',
		gtm_server_side_same_origin_path: '/metrics',
		gtm_server_side_same_origin_api_key: 'e2e:proxy:key:test',
		gtm_server_side_multi_domain_enable: 'yes',
		[ DOMAINS ]: {
			[ MATRIX_HOSTS.fr ]: { ...EMPTY_ROW, web_container_id: 'GTM-FR12345' },
			[ MATRIX_HOSTS.de ]: { ...EMPTY_ROW, web_container_id: 'GTM-DE12345' },
		},
		gtm_server_side_domain_loaders: {
			[ MATRIX_HOSTS.fr ]: { js: '', error: 'Blocked by the e2e Stape API block' },
			[ MATRIX_HOSTS.de ]: { js: '<script>/* de */</script>', error: '' },
		},
	} );
	await loginAsAdmin();
	await adminSettingsPage.goto( 'general' );

	await expect( adminSettingsPage.domainLoaderError( MATRIX_HOSTS.fr, 'Web GTM ID' ) ).toBeVisible();
	await expect( adminSettingsPage.domainLoaderError( MATRIX_HOSTS.fr, 'Web GTM ID' ) ).toHaveText(
		'The custom loader could not be fetched from Stape. The plugin retries every 3 hours. Reason: Blocked by the e2e Stape API block'
	);
	await expect( adminSettingsPage.domainLoaderError( MATRIX_HOSTS.de, 'Web GTM ID' ) ).toHaveCount( 0 );
} );
