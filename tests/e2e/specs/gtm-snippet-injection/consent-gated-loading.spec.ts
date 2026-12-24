import { expect, test } from '../../fixtures';
import { SGTM_URL, ABCDEFGH_LOADER, API_LOADER, CONSENT_SCRIPT } from '../../data-layer/gtm-snippet';

const GTM_JS = 'https://www.googletagmanager.com/gtm.js?id=GTM-TESTID';

const GATED_LOADER = '<script type="text/plain" id="custom-loader">';

const COOKIE_REQUEST = 'gtm_server_side_cookie_keeper=1';

const STEP_FAR_BELOW_COOKIE_WAIT_LIMIT_MS = 10;

const WAITS_FOR_CONSENT = {
	placement: 'gtm_consent',
	webContainerUrl: SGTM_URL,
	webIdentifier: 'abcdefgh',
	cookieKeeper: 'yes',
	waitForMarketingConsent: 'yes',
} as const;

test( 'In consent mode, GTM isn\'t loaded before a consent grant: the loader is `type="text/plain"` and no gtm.js request is made @T7e64098c', async ( {
	product,
	storeOptions,
	storefrontPage,
	dataLayer,
} ) => {
	await storeOptions( { placement: 'gtm_consent' } );

	await storefrontPage.goto( product.permalink );
	const source = await storefrontPage.source();
	expect( source.split( CONSENT_SCRIPT ) ).toHaveLength( 2 );
	expect( source.split( GATED_LOADER ) ).toHaveLength( 2 );
	const [ consentLine, loaderLine ] = [ CONSENT_SCRIPT, GATED_LOADER ].map(
		( search ) => source.slice( 0, source.indexOf( search ) ).split( '\n' ).length
	);
	expect( consentLine, `the consent script's line is above the GTM block's (line ${ loaderLine })` ).toBeLessThan( loaderLine );

	// The head's scripts are requested before the load event goto() waits for.
	expect( storefrontPage.requestedUrls( 'gtm.js' ) ).toEqual( [] );
	expect( await storefrontPage.scriptType( 'custom-loader' ) ).toBe( 'text/plain' );
	expect( await dataLayer.entriesWith( 'gtm.start' ) ).toEqual( [] );
} );

test( 'Granting ad_storage or analytics_storage with `consent default|update` loads GTM exactly once @T462779ac', async ( {
	product,
	storeOptions,
	storefrontPage,
	dataLayer,
} ) => {
	await storeOptions( { placement: 'gtm_consent' } );

	await storefrontPage.goto( product.permalink );
	await storefrontPage.gtag( 'consent', 'update', { analytics_storage: 'granted' } );
	// The released snippet inserts gtm.js within the push, but Playwright
	// reports the request to the test a moment later.
	await expect.poll( () => storefrontPage.requestedUrls( 'gtm.js' ) ).toEqual( [ GTM_JS ] );
	expect( await storefrontPage.scriptType( 'custom-loader' ) ).toBe( 'text/javascript' );
	expect( ( await dataLayer.entries() ).filter( ( entry ) => entry.event === 'gtm.js' ) ).toHaveLength( 1 );

	// A second release would run the snippet again within this push, so its
	// gtm.js entry would already be in the dataLayer.
	await storefrontPage.gtag( 'consent', 'update', { ad_storage: 'granted' } );
	expect( await storefrontPage.scriptType( 'custom-loader' ) ).toBe( 'text/javascript' );
	expect( ( await dataLayer.entries() ).filter( ( entry ) => entry.event === 'gtm.js' ) ).toHaveLength( 1 );
	expect( storefrontPage.requestedUrls( 'gtm.js' ) ).toEqual( [ GTM_JS ] );

	await storefrontPage.reload();
	expect( storefrontPage.requestedUrls( 'gtm.js' ) ).toEqual( [] );
	await storefrontPage.pushToDataLayer( [ 'consent', 'default', { ad_storage: 'granted' } ] );
	await expect.poll( () => storefrontPage.requestedUrls( 'gtm.js' ) ).toEqual( [ GTM_JS ] );
	expect( await storefrontPage.scriptType( 'custom-loader' ) ).toBe( 'text/javascript' );
	expect( ( await dataLayer.entries() ).filter( ( entry ) => entry.event === 'gtm.js' ) ).toHaveLength( 1 );
} );

test( 'Denied consent doesn\'t load GTM @T92493895', async ( { product, storeOptions, storefrontPage, dataLayer } ) => {
	await storeOptions( { placement: 'gtm_consent' } );

	await storefrontPage.goto( product.permalink );
	// Still gated: the denial reached a page whose snippet waits for consent.
	expect( await storefrontPage.scriptType( 'custom-loader' ) ).toBe( 'text/plain' );
	await storefrontPage.gtag( 'consent', 'update', { ad_storage: 'denied', analytics_storage: 'denied' } );

	// A release runs the snippet within the push, so it would show at once.
	expect( await storefrontPage.scriptType( 'custom-loader' ) ).toBe( 'text/plain' );
	expect( await dataLayer.entriesWith( 'gtm.start' ) ).toEqual( [] );
	expect( storefrontPage.requestedUrls( 'gtm.js' ) ).toEqual( [] );
} );

test( 'Consent already granted before the plugin\'s consent script (a returning visitor) loads GTM on page load @T40acfaaa', async ( {
	storeOptions,
	testPlugins,
	productPage,
	gtmLoader,
	dataLayer,
	product,
} ) => {
	await storeOptions( { placement: 'gtm_consent' } );
	await testPlugins.cmpStandIn( 'granted' );

	await productPage.goto( product );
	const source = await productPage.source();
	const markers = [ 'gtag("consent","default"', 'gtmVariable:"dataLayer"', 'id="custom-loader"' ];
	expect( markers.map( ( marker ) => source.split( marker ).length - 1 ), 'each search finds one match' ).toEqual( [ 1, 1, 1 ] );
	const lines = markers.map( ( marker ) => source.indexOf( marker ) );
	expect( lines, 'the grant comes before the consent script, and that before the loader' ).toEqual( [ ...lines ].sort( ( a, b ) => a - b ) );

	await expect.poll( () => gtmLoader.gtmJsRequests() ).toEqual( [ GTM_JS ] );
	expect( ( await dataLayer.entries() ).filter( ( entry ) => entry.event === 'gtm.js' ) ).toHaveLength( 1 );
} );

test( 'Consent mode gates every snippet variant: the identifier, Cookie Keeper and API loader snippets are printed as `type="text/plain" id="custom-loader"` @Tfab91dac', async ( {
	loaderCache,
	storeOptions,
	storefrontPage,
} ) => {
	// Empty, as after the case's `wp transient delete`, and nobody else's.
	await loaderCache.isolate();
	await storeOptions( { placement: 'gtm_consent', webContainerUrl: SGTM_URL, webIdentifier: 'abcdefgh' } );

	await storefrontPage.goto( '/' );
	const identifier = await storefrontPage.source();
	expect( identifier.split( 'id="custom-loader"' ) ).toHaveLength( 2 );
	expect( identifier ).toContain( `${ GATED_LOADER }(function(w,d,s,l,i){w[l]=w[l]` );
	const [ , prefix ] = identifier.match( ABCDEFGH_LOADER ) ?? [];
	expect( prefix, 'j.src="https://sgtm.example.test/<PREFIX>abcdefgh.js?"' ).toBeDefined();
	expect( prefix ).not.toMatch( /(kp|gt)$/i );
	expect( storefrontPage.requestedUrls( 'sgtm.example.test' ) ).toEqual( [] );

	await storeOptions( { cookieKeeper: 'yes' } );
	await storefrontPage.reload();
	const cookieKeeper = await storefrontPage.source();
	expect( cookieKeeper.split( 'id="custom-loader"' ) ).toHaveLength( 2 );
	expect( cookieKeeper ).toContain( `${ GATED_LOADER }!function(){"use strict";funct` );
	expect( storefrontPage.requestedUrls( 'sgtm.example.test' ) ).toEqual( [] );

	await storeOptions( { customLoaderFromApi: API_LOADER } );
	await storefrontPage.reload();
	const apiLoader = await storefrontPage.source();
	// The plugin prints the stored loader on the consent script's line, so the
	// case's "the matching line starts" is read from the gated tag on.
	expect( apiLoader.split( 'id="custom-loader"' ) ).toHaveLength( 2 );
	expect( apiLoader ).toContain( `${ GATED_LOADER }/*API-LOADER*/window.dataLayer` );
	expect( await storefrontPage.windowValue( 'snipApiLoader' ) ).toBeUndefined();
} );

test( 'A grant of only ad_user_data, ad_personalization and functionality_storage doesn\'t load GTM @Tfc2e3bfd', async ( {
	product,
	storeOptions,
	storefrontPage,
	dataLayer,
} ) => {
	await storeOptions( { placement: 'gtm_consent' } );

	await storefrontPage.goto( product.permalink );
	expect( await storefrontPage.scriptType( 'custom-loader' ) ).toBe( 'text/plain' );
	await storefrontPage.gtag( 'consent', 'update', {
		ad_user_data: 'granted',
		ad_personalization: 'granted',
		functionality_storage: 'granted',
	} );

	// A release runs the snippet within the push, so it would show at once.
	expect( await storefrontPage.scriptType( 'custom-loader' ) ).toBe( 'text/plain' );
	expect( await dataLayer.entriesWith( 'gtm.start' ) ).toEqual( [] );
	expect( storefrontPage.requestedUrls( 'gtm.js' ) ).toEqual( [] );
} );

test( 'A stored grant followed by a later denial doesn\'t load GTM @T83880b28', async ( {
	storeOptions,
	testPlugins,
	storefrontPage,
	dataLayer,
} ) => {
	await storeOptions( { placement: 'gtm_consent' } );
	await testPlugins.consentPlatform( 'granted-then-denied' );

	await storefrontPage.goto( '/' );
	const source = await storefrontPage.source();
	const searches = [ 'gtag("consent","default"', 'gtag("consent","update"', CONSENT_SCRIPT, 'id="custom-loader"' ];
	expect( searches.map( ( search ) => source.split( search ).length - 1 ) ).toEqual( [ 1, 1, 1, 1 ] );
	// The stand-in prints its default and update on one line, as the case's
	// does, so the order within that line counts too: by position.
	const positions = searches.map( ( search ) => source.indexOf( search ) );
	expect( positions, `positions of ${ searches.join( ', ' ) }` ).toEqual( [ ...positions ].sort( ( a, b ) => a - b ) );

	expect( storefrontPage.requestedUrls( 'gtm.js' ) ).toEqual( [] );
	expect( ( await dataLayer.entries() ).filter( ( entry ) => entry.event === 'gtm.js' ) ).toHaveLength( 0 );
} );

test( 'With "Wait for marketing consent" on, granting ad_storage loads GTM exactly once, after the request for _sbp is answered @T1693f05b', async ( {
	loaderCache,
	product,
	storeOptions,
	storefrontPage,
	dataLayer,
} ) => {
	await loaderCache.isolate();
	await storeOptions( WAITS_FOR_CONSENT );
	await storefrontPage.goto( product.permalink );
	await storefrontPage.pauseTimers();
	const answerCookieRequest = await storefrontPage.holdRequests( COOKIE_REQUEST );

	await storefrontPage.gtag( 'consent', 'update', { ad_storage: 'granted' } );
	await storefrontPage.runTimersFor( 500 );
	await expect.poll( () => storefrontPage.requestedUrls( COOKIE_REQUEST ) ).toHaveLength( 1 );
	expect( await storefrontPage.scriptType( 'custom-loader' ) ).toBe( 'text/plain' );
	expect( await dataLayer.entriesWith( 'gtm.start' ) ).toEqual( [] );

	answerCookieRequest();
	expect( ( await storefrontPage.responseTo( COOKIE_REQUEST ) ).status ).toBe( 204 );
	await expect.poll( async () => {
		await storefrontPage.runTimersFor( STEP_FAR_BELOW_COOKIE_WAIT_LIMIT_MS );
		return storefrontPage.scriptType( 'custom-loader' );
	} ).toBe( 'text/javascript' );
	await expect.poll( () => storefrontPage.requestedUrls( SGTM_URL ) ).toHaveLength( 1 );
	expect( await storefrontPage.cookie( '_sbp' ) ).toBeDefined();

	await storefrontPage.runTimersFor( 2000 );
	expect( ( await dataLayer.entries() ).filter( ( entry ) => entry.event === 'gtm.js' ) ).toHaveLength( 1 );
	expect( storefrontPage.requestedUrls( SGTM_URL ) ).toHaveLength( 1 );
	expect( storefrontPage.requestedUrls( COOKIE_REQUEST ) ).toHaveLength( 1 );
} );

test( 'With "Wait for marketing consent" on, GTM loads exactly once 1.5 s after the grant when the request for _sbp gets no answer @T3c6b77b9', async ( {
	loaderCache,
	product,
	storeOptions,
	storefrontPage,
	dataLayer,
} ) => {
	await loaderCache.isolate();
	await storeOptions( WAITS_FOR_CONSENT );
	await storefrontPage.goto( product.permalink );
	await storefrontPage.pauseTimers();
	await storefrontPage.holdRequests( COOKIE_REQUEST );

	await storefrontPage.gtag( 'consent', 'update', { ad_storage: 'granted' } );
	await storefrontPage.runTimersFor( 1400 );
	await expect.poll( () => storefrontPage.requestedUrls( COOKIE_REQUEST ) ).toHaveLength( 1 );
	expect( await storefrontPage.scriptType( 'custom-loader' ) ).toBe( 'text/plain' );
	expect( await dataLayer.entriesWith( 'gtm.start' ) ).toEqual( [] );

	await storefrontPage.runTimersFor( 300 );
	expect( await storefrontPage.scriptType( 'custom-loader' ) ).toBe( 'text/javascript' );
	await expect.poll( () => storefrontPage.requestedUrls( SGTM_URL ) ).toHaveLength( 1 );

	await storefrontPage.runTimersFor( 2000 );
	expect( ( await dataLayer.entries() ).filter( ( entry ) => entry.event === 'gtm.js' ) ).toHaveLength( 1 );
	expect( storefrontPage.requestedUrls( SGTM_URL ) ).toHaveLength( 1 );
	expect( await storefrontPage.cookie( '_sbp' ) ).toBeUndefined();
} );
