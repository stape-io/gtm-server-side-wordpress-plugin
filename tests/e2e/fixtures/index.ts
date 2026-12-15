import { randomUUID } from 'node:crypto';
import type { APIResponse, Request } from '@playwright/test';
import { test as base, expect } from '@wordpress/e2e-test-utils-playwright';
import { DataLayer } from '../data-layer/data-layer';
import { AdminNewOrderPage } from '../pages/admin-new-order-page';
import { AdminSettingsPage } from '../pages/admin-settings-page';
import { CartPage } from '../pages/cart-page';
import { CategoryPage } from '../pages/category-page';
import { CheckoutPage } from '../pages/checkout-page';
import { GtmLoader } from '../pages/gtm-loader';
import { ClassicCartPage } from '../pages/classic-cart-page';
import { ContentPage } from '../pages/content-page';
import { HomePage } from '../pages/home-page';
import { MiniCart } from '../pages/mini-cart';
import { MyAccountPage } from '../pages/my-account-page';
import { ClassicLoopPage } from '../pages/classic-loop-page';
import { CART_STATE_ACTION } from '../pages/product-listing';
import { OrderReceivedPage } from '../pages/order-received-page';
import { PluginsPage } from '../pages/plugins-page';
import { ProductPage } from '../pages/product-page';
import { ProductSearchPage } from '../pages/product-search-page';
import { ProductTagPage } from '../pages/product-tag-page';
import { ShopPage } from '../pages/shop-page';
import { StorefrontPage } from '../pages/storefront-page';
import { WpLoginPage } from '../pages/wp-login-page';
import { findThisPlugin, getInstalledPlugins, RECREATE_ENVIRONMENT } from '../api/plugins';
import {
	createCategory,
	createProduct,
	createTag,
	deleteCategory,
	deleteProduct,
	deleteTag,
	updateProduct,
	type CreatedCategory,
	type CreatedProduct,
	type CreatedTag,
	type ProductChanges,
	type ProductOptions,
} from '../api/products';
import { createClassicCartPage, createClassicLoopPage, createPage, deletePage, type CreatedPage } from '../api/pages';
import {
	buildGuestBuyer,
	buildNewCustomer,
	createCustomer,
	createUser,
	deleteAccount,
	deleteAccountsOf,
	findAccountId,
	type BillingDetails,
	type CreatedCustomer,
	type CustomerOptions,
	type CreatedUser,
	type NewCustomer,
} from '../api/customers';
import { deleteOrder, deleteOrdersOf, deleteOrdersOfCustomer, setOrderStatus } from '../api/orders';
import { clearLoaderCache, LOADER_CACHE_COOKIE, readLoaderCache, type LoaderCacheValues } from '../api/loader-cache';
import { deleteOutgoingHttp, OUTGOING_HTTP_COOKIE, readOutgoingHttp, type OutgoingRequest } from '../api/outgoing-http';
import {
	deleteStoredOption,
	readSiteState,
	readStoredArrayOption,
	readStoredOption,
	readStoredOptionAutoload,
	readStoredOptions,
	restoreSiteState,
	writeStoredOptions,
	type OptionValue,
	writeStoredArrayOption,
	type PluginOptionName,
	type StoredArray,
	type StoredValue,
} from '../api/site-state';
import { createCoupon, deleteCoupon, type CreatedCoupon } from '../api/coupons';
import { createTaxRate, deleteTaxRate, type CreatedTaxRate, type TaxRateOptions } from '../api/taxes';
import { STORE_OPTIONS_COOKIE, storeOptionsCookieValue, type StoreOptions } from './store-options';
import { EXCLUSIVE } from './exclusive';
import { MULTI_DOMAIN, type MatrixHost } from './multi-domain';

/** Read by mu-plugins/record-php-errors.php; the PHP side names it GTM_SERVER_SIDE_E2E_PHP_ERRORS_COOKIE. */
const PHP_ERRORS_COOKIE = 'gtm_e2e_php_errors';

/** Read by mu-plugins/record-option-writes.php; the PHP side names it GTM_SERVER_SIDE_E2E_OPTION_WRITES_COOKIE. */
const OPTION_WRITES_COOKIE = 'gtm_e2e_option_writes';

/** Read by the test plugins in mu-plugins/ behind the testPlugins fixture; each names its own on the PHP side. */
const FLAT_RATE_COOKIE = 'gtm_e2e_flat_rate';
const CONFIRMATION_PAGE_COOKIE = 'gtm_e2e_order_confirmation_page';
const NO_EMAIL_VERIFICATION_GRACE_COOKIE = 'gtm_e2e_no_email_verification_grace';
const CONSENT_PLATFORM_COOKIE = 'gtm_e2e_consent_platform';
const CMP_STAND_IN_COOKIE = 'gtm_e2e_cmp_stand_in';

/**
 * Whether a request belongs to the plugin: its own assets, or the admin-ajax
 * call behind `cart_state`. Other admin-ajax calls are not ours, and the sGTM /
 * loader host is not in the list: the store is configured with a placeholder
 * GTM container only.
 */
function isPluginRequest( request: Request, dir: string ): boolean {
	if ( request.url().includes( `/plugins/${ dir }/` ) ) {
		return true;
	}
	return (
		request.url().includes( '/wp-admin/admin-ajax.php' ) &&
		( request.postData() ?? '' ).includes( `action=${ CART_STATE_ACTION }` )
	);
}

/**
 * Whether a script belongs to the plugin: one of its files, or an inline
 * script, which is what the plugin prints into the page for its server-side
 * events. An inline script reports the page itself as its source.
 */
function isPluginScript( url: string, dir: string, pageUrl: string ): boolean {
	return url.includes( `/plugins/${ dir }/` ) || url === pageUrl;
}

/** The script URLs in an error's stack, in both Chrome stack-line formats. */
function stackUrls( stack: string | undefined ): string[] {
	return [ ...( stack ?? '' ).matchAll( /(https?:\/\/[^\s()]+?):\d+:\d+/g ) ].map( ( match ) => match[ 1 ] );
}

/**
 * Creates content for one test, and deletes it after the test, newest first:
 * a grouped product before the products it links, a subcategory before its
 * parent, a product before its tag.
 */
type Catalog = {
	/** A throwaway category; with `parent`, a subcategory of it. */
	createCategory: ( parent?: CreatedCategory ) => Promise< CreatedCategory >;
	/** A throwaway product tag. */
	createTag: () => Promise< CreatedTag >;
	/** A throwaway product in `category` only (see ProductOptions). */
	createProduct: ( category: CreatedCategory, options?: ProductOptions ) => Promise< CreatedProduct >;
	/** A throwaway page with the classic product loop (`[products]`) of `category`. */
	createClassicLoopPage: ( category: CreatedCategory ) => Promise< CreatedPage >;
	/** A throwaway page with the classic cart (`[woocommerce_cart]`). */
	createClassicCartPage: () => Promise< CreatedPage >;
	/** A throwaway page holding `content`, such as a shop's own thank-you page. */
	createPage: ( content: string ) => Promise< CreatedPage >;
	/** Changes a product this test created, the way the store admin would. */
	updateProduct: ( product: CreatedProduct, changes: ProductChanges ) => Promise< void >;
	/** A throwaway coupon taking `percent` % off the cart. */
	createCoupon: ( percent: string ) => Promise< CreatedCoupon >;
	/**
	 * A throwaway tax rate in a tax class of its own; a product created with
	 * `{ tax_class: rate.taxClass }` is taxed at it.
	 */
	createTaxRate: ( options: TaxRateOptions ) => Promise< CreatedTaxRate >;
	/**
	 * A throwaway customer account with a billing address, for a case that
	 * starts logged in (myAccountPage.logIn()); with `roles`, an account with
	 * those roles instead (see CustomerOptions). Deleted after the test with
	 * every order it placed, whatever email the checkout gave them.
	 */
	createCustomer: ( options?: CustomerOptions ) => Promise< CreatedCustomer >;
	/**
	 * A throwaway user with one role (`editor`, say), for a case about staff,
	 * who log in on wp-login.php (wpLoginPage.logIn()). Deleted after the test.
	 */
	createUser: ( role: string ) => Promise< CreatedUser >;
};

type OptionWrites = {
	/**
	 * Asserts the plugin wrote none of the settings
	 * mu-plugins/record-option-writes.php watches (Cookie Keeper) while
	 * serving this test's browser requests so far: the case's `wp option get`
	 * for a setting the test overrides, which lives in a cookie. A delete of a
	 * setting the database doesn't hold fires no hook, so it goes unseen.
	 */
	expectNone: () => Promise< void >;
};

type PhpErrors = {
	/**
	 * Asserts PHP reported no warning, notice or fatal error while serving
	 * this test's browser requests so far. Call it last, once the requests the
	 * case checks have been answered.
	 */
	expectNone: () => Promise< void >;
};

/**
 * The test plugins in mu-plugins/ that change the store for this test's
 * browser only, each through a cookie. Call them before the page they change.
 */
type TestPlugins = {
	/**
	 * Offers a flat rate shipping method at `cost` (`'5.00'`), not taxed
	 * (flat-rate-shipping.php). The baseline store has none, and a real one
	 * would make every other test's cart need shipping.
	 */
	flatRateShipping: ( cost: string ) => Promise< void >;
	/**
	 * Marks `page` as an order confirmation page through the plugin's
	 * `gtm_server_side_is_order_confirmation_page` filter, the way a shop with
	 * its own thank-you page does (order-confirmation-page.php).
	 */
	markOrderConfirmationPage: ( page: CreatedPage ) => Promise< void >;
	/**
	 * Ends WooCommerce's 10-minute grace period for guest orders, so a new
	 * session asks for the order's email at once, as it does for the link in
	 * the order email opened later (email-verification-grace.php).
	 */
	endEmailVerificationGrace: () => Promise< void >;
	/**
	 * Plays a consent platform restoring a stored choice: its consent commands
	 * are in the dataLayer before the plugin's consent script runs
	 * (consent-platform.php). `granted-then-denied` pushes a default grant of
	 * ad_storage and analytics_storage, then an update denying both.
	 */
	consentPlatform: ( choice: 'granted-then-denied' ) => Promise< void >;
	/**
	 * Plays a consent platform restoring the visitor's stored choice in
	 * wp_head, before the plugin's consent script (cmp-stand-in.php): a
	 * `granted` analytics_storage default, or a `granted-denied` default
	 * grant followed by an update denying both storages.
	 */
	cmpStandIn: ( choice: 'granted' | 'granted-denied' ) => Promise< void >;
};

/** Orders the guestBuyer fixture doesn't clean up, and what a case does to them as the store admin. */
type Orders = {
	setStatus: ( id: number, status: 'failed' | 'cancelled' ) => Promise< void >;
	/** Deletes an order with no guest buyer's email (one created in wp-admin) after the test. */
	deleteAfterTest: ( id: number ) => void;
};

/**
 * A JS error a known plugin defect raises, which a case lists under "Not
 * covered here" because another case, tagged known-defect, is about it.
 */
type KnownPageError = {
	/** The error's message, exactly as the browser reports it. */
	message: string;
	/**
	 * The Jira ticket of the defect. Once it is fixed the error stops, and the
	 * test fails naming the ticket, so the entry is removed.
	 */
	ticket: string;
};

/**
 * The loader cache: the identifier's random prefix and the encoded Web GTM ID
 * the plugin caches site-wide, in two transients that aren't keyed by the
 * identifier (mu-plugins/loader-cache.php).
 */
type LoaderCache = {
	/**
	 * Gives this test's browser a cache of its own, empty to begin with, as
	 * after the case's `wp transient delete`, and deleted after the test. A
	 * test that overrides the identifier with storeOptions() calls it first:
	 * the shared cache may hold another test's prefix, and a test clearing it
	 * would change the loader URL under the others. Called again after
	 * newSession(), it gives the new session the same cache: the site's is
	 * the same for every browser window.
	 */
	isolate: () => Promise< void >;
	/** The cached values, as `wp transient get` prints them: this test's own after isolate(), else the site's. */
	read: () => Promise< LoaderCacheValues >;
	/** Clears the cache read() reads, as `wp transient delete` does. */
	clear: () => Promise< void >;
};

type OutgoingHttp = {
	/**
	 * The HTTP requests WordPress sent while serving this test's browser
	 * requests so far, oldest first (mu-plugins/record-outgoing-http.php): a
	 * webhook, a Customer Match upload, a request for the custom loader. Not
	 * the ones cron or a requestUtils REST call sends: those carry no cookie.
	 */
	requests: () => Promise< OutgoingRequest[] >;
};

type SameOriginProxy = {
	/**
	 * GETs a path on this site, expecting the proxy to answer it with a 200.
	 * With `host`, on that host of a matrix site, on the store's port. With
	 * `origin`, as a page on that origin asks for it, cross-origin.
	 */
	get: ( path: string, options?: { host?: MatrixHost; origin?: string } ) => Promise< APIResponse >;
	/**
	 * What a script on the page open now reads from a GET of `path`, on
	 * `host` of a matrix site or on the main domain: the body, or undefined
	 * when the browser keeps the answer from it.
	 */
	readFromPage: ( path: string, options?: { host?: MatrixHost } ) => Promise< string | undefined >;
};

/**
 * Base test: @wordpress/e2e-test-utils-playwright's `test`, which already
 * carries the `admin`, `editor`, `pageUtils` and `requestUtils` fixtures.
 * None of those log the browser `page` itself into wp-admin, so storefront
 * specs stay anonymous by default.
 */
type ShopFixtures = {
	dataLayer: DataLayer;
	cartPage: CartPage;
	categoryPage: CategoryPage;
	productPage: ProductPage;
	checkoutPage: CheckoutPage;
	orderReceivedPage: OrderReceivedPage;
	classicLoopPage: ClassicLoopPage;
	classicCartPage: ClassicCartPage;
	homePage: HomePage;
	/** The GTM snippet behind the consent gate, and the gtm.js requests the page made since the test began. */
	gtmLoader: GtmLoader;
	miniCart: MiniCart;
	myAccountPage: MyAccountPage;
	shopPage: ShopPage;
	contentPage: ContentPage;
	adminNewOrderPage: AdminNewOrderPage;
	adminSettingsPage: AdminSettingsPage;
	pluginsPage: PluginsPage;
	productTagPage: ProductTagPage;
	productSearchPage: ProductSearchPage;
	storefrontPage: StorefrontPage;
	wpLoginPage: WpLoginPage;
	/**
	 * Overrides store settings for this test's browser only (see
	 * ./store-options.ts). Call it before the first page load; a later call
	 * adds to the earlier ones.
	 */
	storeOptions: ( options: StoreOptions ) => Promise< void >;
	/**
	 * Requests through the same-origin proxy, from this test's browser context
	 * so they carry its storeOptions() cookie (the standalone `request` fixture
	 * doesn't). Redirects are not followed, so a canonical redirect can't hide
	 * what the proxy did, and anything but a 200 fails the test.
	 */
	sameOriginProxy: SameOriginProxy;
	/** See LoaderCache. */
	loaderCache: LoaderCache;
	/**
	 * The case's `wp option get <name>`: the plugin's option as the database
	 * holds it, whatever storeOptions() overrides for the browser, or
	 * undefined when there is no such row (see readStoredOption()).
	 */
	storedOption: ( name: PluginOptionName ) => Promise< string | undefined >;
	/**
	 * `wp option get <name> --format=json` for an option stored as an array:
	 * as storedOption(), unserialized (see readStoredArrayOption()).
	 */
	storedArrayOption: ( name: PluginOptionName ) => Promise< StoredValue | undefined >;
	/** The autoload flag of one of the plugin's options (see readStoredOptionAutoload()). */
	storedOptionAutoload: ( name: PluginOptionName ) => Promise< string | undefined >;
	/** Every one of the plugin's options as storedOption() reads it, by name. */
	storedOptions: () => Promise< Record< PluginOptionName, string > >;
	/** See TestPlugins. */
	testPlugins: TestPlugins;
	/**
	 * Starts a new session in this test's browser, as a new private window
	 * would: the browser forgets its cookies, and with them the WooCommerce
	 * session and the storeOptions() and testPlugins cookies set so far. It
	 * keeps the phpErrors, optionWrites and outgoingHttp ones, which a spec
	 * can't set again.
	 */
	newSession: () => Promise< void >;
	/**
	 * Logs this test's browser in as the admin, with the cookies requestUtils
	 * already logged in with. The admin's WooCommerce session belongs to the
	 * user, not the browser, so it is shared with any other browser logged in
	 * as the admin. With `host`, the login holds on that host of a matrix
	 * site instead, since `localhost`'s cookies don't reach it.
	 */
	loginAsAdmin: ( options?: { host?: MatrixHost } ) => Promise< void >;
	/** See Orders. */
	orders: Orders;
	/**
	 * What PHP reported while serving this test's browser requests, recorded
	 * by mu-plugins/record-php-errors.php: debug.log is shared by every test
	 * running at the same time. Starts recording before the first page load.
	 */
	phpErrors: PhpErrors;
	/** See OptionWrites. Starts recording before the first page load. */
	optionWrites: OptionWrites;
	/** See OutgoingHttp. Starts recording before the first page load. */
	outgoingHttp: OutgoingHttp;
	/**
	 * Billing details for a guest checkout, unique to this test. The orders
	 * placed with them, and the account the checkout creates with them when
	 * the test asks for one, are deleted after the test.
	 */
	guestBuyer: BillingDetails;
	/**
	 * A shopper to register on My Account, with an email unique to this test.
	 * The account registered with it is deleted after the test.
	 */
	newCustomer: NewCustomer & {
		/** The ID of the account the browser registered with this email. */
		accountId: () => Promise< number >;
	};
	/**
	 * Content the named fixtures below don't cover: variable and grouped
	 * products, subcategories, tags, sets of products, coupons, tax rates,
	 * customers. Deleted after the test.
	 */
	catalog: Catalog;
	/** A throwaway product category, created before the test and deleted after. */
	category: CreatedCategory;
	/** A throwaway simple product in `category` at 20.00, created before the test and deleted after. */
	product: CreatedProduct;
	/** A throwaway simple product in `category`, regular 50.00 and on sale at 35.00. */
	saleProduct: CreatedProduct;
	/**
	 * Automatic: answers requests for gtm.js, and for the loaders on the sGTM
	 * URL the snippet specs store, with an empty script. The store is
	 * configured with a placeholder container, so the real one would only add
	 * a network dependency and a third-party script writing to the same
	 * window.dataLayer the specs assert on.
	 */
	stubGtm: void;
	/**
	 * Automatic: fails the test on an uncaught JS error or a `console.error`
	 * raised by the plugin's scripts (see isPluginScript()), or a failed request
	 * to the plugin (see isPluginRequest()). Errors from WooCommerce, the theme
	 * and other plugins don't count. Other failed loads are the store's and the
	 * theme's business, and so are requests Chrome cancels (`net::ERR_ABORTED`)
	 * when the page navigates away.
	 */
	pageErrors: void;
	/**
	 * Automatic for an exclusive test (EXCLUSIVE, ./exclusive.ts): reads the site-wide
	 * state it may change before the test, and puts it back after it
	 * (mu-plugins/site-state.php): the plugin's settings and what they derive
	 * (custom loader, loader cache), the rewrite rules, the active plugins, the
	 * plugin's cron events. Fails the test when what came back differs. Any
	 * other test changes none of it, so it does nothing there.
	 */
	siteState: void;
	/**
	 * A case's `wp option delete` for one of the plugin's options. Exclusive
	 * tests only: it changes what every page reads, and siteState puts it back.
	 */
	deleteStoredOption: ( name: PluginOptionName ) => Promise< void >;
	/**
	 * A case's `wp option update` for the plugin's options, without option
	 * hooks (see writeStoredOptions()). Multi-domain and exclusive tests only:
	 * it changes what every page reads, and siteState puts it back. The way a
	 * multi-domain test sets the toggle and the domain rows, since the
	 * storeOptions() cookie doesn't reach a matrix site's other hosts.
	 */
	writeStoredOptions: ( values: Partial< Record< PluginOptionName, OptionValue > > ) => Promise< void >;
	/**
	 * Stores one of the plugin's array options straight in the database, with
	 * no save hook (see writeStoredArrayOption()): a state the settings form
	 * can't reach by itself, such as a stored domain row its source plugin no
	 * longer lists. Exclusive and multi-domain tests only, whose siteState
	 * puts it back.
	 */
	writeStoredArrayOption: ( name: PluginOptionName, value: StoredArray ) => Promise< void >;
	/**
	 * Option: uncaught errors pageErrors lets through, set with `test.use()` for
	 * a case that lists a known defect's error under "Not covered here". Only
	 * an uncaught error from the plugin with exactly that message is let
	 * through; any other error from the plugin still fails the test, and so
	 * does a listed error that never happened: its defect looks fixed.
	 */
	knownPageErrors: KnownPageError[];
};

type WorkerFixtures = {
	/**
	 * The plugin's folder under wp-content/plugins, read from the site under
	 * test: it is not always the checkout directory wp-env names it after, for
	 * example when WP_BASE_URL points at another install.
	 */
	pluginDir: string;
};

export const test = base.extend< ShopFixtures, WorkerFixtures >( {
	pluginDir: [
		async ( { requestUtils }, use ) => {
			const plugin = findThisPlugin( await getInstalledPlugins( requestUtils ) );
			if ( ! plugin ) {
				throw new Error( `This plugin is not installed on the site under test. ${ RECREATE_ENVIRONMENT }` );
			}
			await use( plugin.plugin.split( '/' )[ 0 ] );
		},
		{ scope: 'worker' },
	],
	stubGtm: [
		async ( { page }, use ) => {
			// The sGTM URL the snippet specs store, `https://sgtm.example.test`,
			// doesn't resolve: answered the same way, so a page doesn't wait on DNS.
			await page.route( /^https:\/\/(www\.googletagmanager\.com|sgtm\.example\.test)\//, ( route ) =>
				route.fulfill( { status: 200, contentType: 'text/javascript', body: '' } )
			);
			await use();
		},
		{ auto: true },
	],
	knownPageErrors: [ [], { option: true } ],
	siteState: [
		async ( { requestUtils }, use, testInfo ) => {
			// A multi-domain test writes its settings to the database too: the
			// storeOptions() cookie doesn't reach a matrix site's other hosts.
			if ( ! testInfo.tags.includes( EXCLUSIVE.tag ) && ! testInfo.tags.includes( MULTI_DOMAIN.tag ) ) {
				await use();
				return;
			}
			const before = await readSiteState( requestUtils );
			await use();
			// After a failed test too, which may have stopped half-way.
			const after = await restoreSiteState( requestUtils, before );
			expect( after, 'The site state right after putting it back' ).toEqual( before );
		},
		{ auto: true },
	],
	pageErrors: [
		async ( { page, baseURL, pluginDir, knownPageErrors }, use ) => {
			const errors: string[] = [];
			const storeHost = baseURL ? new URL( baseURL ).host : undefined;
			const onLanguageDomain = () => new URL( page.url() ).host !== storeHost;
			// Only errors from the plugin's own scripts count: WooCommerce, the
			// theme and other plugins log their own (SCRIPT_DEBUG makes React
			// warn through console.error), and they change with every release.
			const seenKnown = new Set< string >();
			page.on( 'pageerror', ( error ) => {
				if ( ! stackUrls( error.stack ).some( ( url ) => isPluginScript( url, pluginDir, page.url() ) ) ) {
					return;
				}
				if ( knownPageErrors.some( ( known ) => known.message === error.message ) ) {
					seenKnown.add( error.message );
					return;
				}
				errors.push( error.message );
			} );
			// "Failed to load resource" lines are judged by URL below instead, and
			// so are CORS refusals on a matrix site's language domain
			// (fr.localhost): Chrome reports them as the page's own, and every
			// asset of core, WooCommerce and the theme still comes from the main
			// domain. On the store's own host a CORS refusal still counts.
			page.on( 'console', ( message ) => {
				if (
					message.type() === 'error' &&
					! message.text().startsWith( 'Failed to load resource' ) &&
					! ( onLanguageDomain() && message.text().includes( 'has been blocked by CORS policy' ) ) &&
					isPluginScript( message.location().url, pluginDir, page.url() )
				) {
					errors.push( message.text() );
				}
			} );
			page.on( 'response', ( response ) => {
				if ( response.status() >= 400 && isPluginRequest( response.request(), pluginDir ) ) {
					errors.push( `${ response.status() } ${ response.url() }` );
				}
			} );
			page.on( 'requestfailed', ( request ) => {
				// Chrome cancels requests still running when the page navigates away.
				const error = request.failure()?.errorText;
				if ( error !== 'net::ERR_ABORTED' && isPluginRequest( request, pluginDir ) ) {
					errors.push( `${ error } ${ request.url() }` );
				}
			} );
			await use();
			// Soft, so a known error that changed its message shows up in both lists.
			expect.soft( errors, 'JS errors and failed plugin requests on the page' ).toEqual( [] );
			const fixed = knownPageErrors.filter( ( known ) => ! seenKnown.has( known.message ) );
			expect(
				fixed,
				'Known errors that no longer happen: their defects look fixed, so remove them from knownPageErrors (and the known-defect tag from their cases)'
			).toEqual( [] );
		},
		{ auto: true },
	],
	deleteStoredOption: async ( { requestUtils }, use, testInfo ) => {
		await use( async ( name ) => {
			expect( testInfo.tags, 'deleteStoredOption() in a test without EXCLUSIVE' ).toContain( EXCLUSIVE.tag );
			await deleteStoredOption( requestUtils, name );
		} );
	},
	writeStoredOptions: async ( { requestUtils }, use, testInfo ) => {
		await use( async ( values ) => {
			expect(
				testInfo.tags.some( ( tag ) => tag === EXCLUSIVE.tag || tag === MULTI_DOMAIN.tag ),
				'writeStoredOptions() in a test without MULTI_DOMAIN or EXCLUSIVE'
			).toBe( true );
			await writeStoredOptions( requestUtils, values );
		} );
	},
	writeStoredArrayOption: async ( { requestUtils }, use, testInfo ) => {
		await use( async ( name, value ) => {
			expect(
				testInfo.tags.some( ( tag ) => tag === EXCLUSIVE.tag || tag === MULTI_DOMAIN.tag ),
				'writeStoredArrayOption() in a test without EXCLUSIVE or MULTI_DOMAIN'
			).toBe( true );
			await writeStoredArrayOption( requestUtils, name, value );
		} );
	},
	dataLayer: async ( { page }, use ) => {
		await use( new DataLayer( page ) );
	},
	cartPage: async ( { page }, use ) => {
		await use( new CartPage( page ) );
	},
	categoryPage: async ( { page }, use ) => {
		await use( new CategoryPage( page ) );
	},
	productPage: async ( { page }, use ) => {
		await use( new ProductPage( page ) );
	},
	checkoutPage: async ( { page }, use ) => {
		await use( new CheckoutPage( page ) );
	},
	orderReceivedPage: async ( { page }, use ) => {
		await use( new OrderReceivedPage( page ) );
	},
	classicLoopPage: async ( { page }, use ) => {
		await use( new ClassicLoopPage( page ) );
	},
	classicCartPage: async ( { page }, use ) => {
		await use( new ClassicCartPage( page ) );
	},
	homePage: async ( { page }, use ) => {
		await use( new HomePage( page ) );
	},
	gtmLoader: async ( { page }, use ) => {
		await use( new GtmLoader( page ) );
	},
	miniCart: async ( { page }, use ) => {
		await use( new MiniCart( page ) );
	},
	myAccountPage: async ( { page }, use ) => {
		await use( new MyAccountPage( page ) );
	},
	shopPage: async ( { page }, use ) => {
		await use( new ShopPage( page ) );
	},
	contentPage: async ( { page }, use ) => {
		await use( new ContentPage( page ) );
	},
	adminNewOrderPage: async ( { page }, use ) => {
		await use( new AdminNewOrderPage( page ) );
	},
	adminSettingsPage: async ( { page }, use, testInfo ) => {
		await use( new AdminSettingsPage( page, testInfo.tags.includes( EXCLUSIVE.tag ) ) );
	},
	pluginsPage: async ( { page }, use ) => {
		await use( new PluginsPage( page ) );
	},
	productTagPage: async ( { page }, use ) => {
		await use( new ProductTagPage( page ) );
	},
	productSearchPage: async ( { page }, use ) => {
		await use( new ProductSearchPage( page ) );
	},
	storefrontPage: async ( { page, baseURL }, use ) => {
		if ( ! baseURL ) {
			throw new Error( 'storefrontPage needs baseURL, which playwright.config.ts sets from WP_BASE_URL.' );
		}
		await use( new StorefrontPage( page, baseURL ) );
	},
	wpLoginPage: async ( { page }, use ) => {
		await use( new WpLoginPage( page ) );
	},
	storeOptions: async ( { page, baseURL }, use ) => {
		let options: StoreOptions = {};
		await use( async ( more ) => {
			options = { ...options, ...more };
			await page.context().addCookies( [
				{ name: STORE_OPTIONS_COOKIE, value: storeOptionsCookieValue( options ), url: baseURL },
			] );
		} );
	},
	testPlugins: async ( { page, baseURL }, use ) => {
		const setCookie = ( name: string, value: string ) =>
			page.context().addCookies( [ { name, value, url: baseURL } ] );
		await use( {
			flatRateShipping: ( cost ) => setCookie( FLAT_RATE_COOKIE, cost ),
			markOrderConfirmationPage: ( created ) => setCookie( CONFIRMATION_PAGE_COOKIE, String( created.id ) ),
			endEmailVerificationGrace: () => setCookie( NO_EMAIL_VERIFICATION_GRACE_COOKIE, '1' ),
			consentPlatform: ( choice ) => setCookie( CONSENT_PLATFORM_COOKIE, choice ),
			cmpStandIn: ( choice ) => setCookie( CMP_STAND_IN_COOKIE, choice ),
		} );
	},
	newSession: async ( { page }, use ) => {
		await use( async () => {
			const context = page.context();
			const kept = ( await context.cookies() ).filter( ( cookie ) =>
				[ PHP_ERRORS_COOKIE, OPTION_WRITES_COOKIE, OUTGOING_HTTP_COOKIE ].includes( cookie.name )
			);
			await context.clearCookies();
			await context.addCookies( kept );
		} );
	},
	loginAsAdmin: async ( { page, requestUtils }, use ) => {
		await use( async ( { host } = {} ) => {
			if ( ! requestUtils.storageState?.nonce ) {
				await requestUtils.setupRest();
			}
			const cookies = ( await requestUtils.request.storageState() ).cookies;
			await page.context().addCookies( host ? cookies.map( ( cookie ) => ( { ...cookie, domain: host } ) ) : cookies );
		} );
	},
	orders: async ( { requestUtils }, use ) => {
		const created: number[] = [];
		await use( {
			setStatus: ( id, status ) => setOrderStatus( requestUtils, id, status ),
			deleteAfterTest: ( id ) => {
				created.push( id );
			},
		} );
		await Promise.all( created.map( ( id ) => deleteOrder( requestUtils, id ) ) );
	},
	storedOption: async ( { requestUtils }, use ) => {
		await use( ( name ) => readStoredOption( requestUtils, name ) );
	},
	storedArrayOption: async ( { requestUtils }, use ) => {
		await use( ( name ) => readStoredArrayOption( requestUtils, name ) );
	},
	storedOptionAutoload: async ( { requestUtils }, use ) => {
		await use( ( name ) => readStoredOptionAutoload( requestUtils, name ) );
	},
	storedOptions: async ( { requestUtils }, use ) => {
		await use( () => readStoredOptions( requestUtils ) );
	},
	loaderCache: async ( { page, baseURL }, use ) => {
		let scope: string | undefined;
		await use( {
			isolate: async () => {
				scope ??= randomUUID();
				await page.context().addCookies( [ { name: LOADER_CACHE_COOKIE, value: scope, url: baseURL } ] );
			},
			read: () => readLoaderCache( page.request ),
			clear: () => clearLoaderCache( page.request ),
		} );
		// By the scope, not the browser's cookies, which newSession() may have
		// cleared: without the cookie this would clear the site's cache. A
		// request still on its way that renders a page (a missing image's 404
		// does) can write the copy again; nothing reads it, and the preflight
		// purges it next run.
		if ( scope ) {
			await clearLoaderCache( page.request, scope );
		}
	},
	sameOriginProxy: async ( { page, baseURL }, use ) => {
		const onHost = ( path: string, host?: MatrixHost ): string => {
			const url = new URL( path, baseURL );
			if ( host ) {
				url.hostname = host;
			}
			return url.toString();
		};
		await use( {
			get: async ( path, { host, origin } = {} ) => {
				const response = await page.request.get( onHost( path, host ), {
					maxRedirects: 0,
					headers: origin ? { origin } : {},
				} );
				expect(
					response.status(),
					`${ path } did not reach the proxy's upstream. Is same-origin set up, and did the test supply sameOriginApiKey? ${ RECREATE_ENVIRONMENT }`
				).toBe( 200 );
				return response;
			},
			readFromPage: async ( path, { host } = {} ) =>
				page.evaluate( async ( url ) => {
					try {
						return await ( await fetch( url ) ).text();
					} catch {
						return undefined;
					}
				}, onHost( path, host ) ),
		} );
	},
	phpErrors: async ( { page, baseURL, requestUtils }, use ) => {
		const token = randomUUID();
		const path = `/gtm-e2e/v1/php-errors/${ token }`;
		await page.context().addCookies( [ { name: PHP_ERRORS_COOKIE, value: token, url: baseURL } ] );
		const call = async ( method: 'GET' | 'DELETE' ): Promise< string[] > => {
			try {
				return await requestUtils.rest( { path, method } );
			} catch ( error ) {
				throw new Error(
					`Cannot read the PHP errors this test recorded: is mu-plugins/record-php-errors.php loaded? After a branch switch, restart the store: npm run env:e2e:stop && npm run env:e2e:start. ${ String( error ) }`
				);
			}
		};
		await use( {
			expectNone: async () => {
				expect( await call( 'GET' ), "PHP warnings, notices or fatal errors on this test's requests" ).toEqual( [] );
			},
		} );
		await call( 'DELETE' );
	},
	optionWrites: async ( { page, baseURL, requestUtils }, use ) => {
		const token = randomUUID();
		const path = `/gtm-e2e/v1/option-writes/${ token }`;
		await page.context().addCookies( [ { name: OPTION_WRITES_COOKIE, value: token, url: baseURL } ] );
		const call = async ( method: 'GET' | 'DELETE' ): Promise< string[] > => {
			try {
				return await requestUtils.rest( { path, method } );
			} catch ( error ) {
				throw new Error(
					`Cannot read the option writes this test recorded: is mu-plugins/record-option-writes.php loaded? After a branch switch, restart the store: npm run env:e2e:stop && npm run env:e2e:start. ${ String( error ) }`
				);
			}
		};
		await use( {
			expectNone: async () => {
				expect( await call( 'GET' ), "writes to the watched settings on this test's requests" ).toEqual( [] );
			},
		} );
		await call( 'DELETE' );
	},
	outgoingHttp: async ( { page, baseURL, requestUtils }, use ) => {
		const token = randomUUID();
		await page.context().addCookies( [ { name: OUTGOING_HTTP_COOKIE, value: token, url: baseURL } ] );
		await use( { requests: () => readOutgoingHttp( requestUtils, token ) } );
		await deleteOutgoingHttp( requestUtils, token );
	},
	guestBuyer: async ( { requestUtils }, use ) => {
		const buyer = buildGuestBuyer();
		await use( buyer );
		// The checkout creates a guest's orders, not REST, so catalog never
		// hears of them: they are found by the buyer's email.
		await deleteOrdersOf( requestUtils, buyer.email );
		await deleteAccountsOf( requestUtils, buyer.email );
	},
	newCustomer: async ( { requestUtils }, use ) => {
		const customer = buildNewCustomer();
		await use( { ...customer, accountId: () => findAccountId( requestUtils, customer.email ) } );
		// The browser registers the account, not REST: found by its email.
		await deleteAccountsOf( requestUtils, customer.email );
	},
	catalog: async ( { requestUtils }, use ) => {
		const deletions: Array< () => Promise< void > > = [];
		await use( {
			createCategory: async ( parent ) => {
				const created = await createCategory( requestUtils, parent );
				deletions.push( () => deleteCategory( requestUtils, created.id ) );
				return created;
			},
			createTag: async () => {
				const created = await createTag( requestUtils );
				deletions.push( () => deleteTag( requestUtils, created.id ) );
				return created;
			},
			createProduct: async ( category, options ) => {
				const created = await createProduct( requestUtils, category, options );
				deletions.push( () => deleteProduct( requestUtils, created.id ) );
				return created;
			},
			createClassicLoopPage: async ( category ) => {
				const created = await createClassicLoopPage( requestUtils, category );
				deletions.push( () => deletePage( requestUtils, created.id ) );
				return created;
			},
			createClassicCartPage: async () => {
				const created = await createClassicCartPage( requestUtils );
				deletions.push( () => deletePage( requestUtils, created.id ) );
				return created;
			},
			createPage: async ( content ) => {
				const created = await createPage( requestUtils, content );
				deletions.push( () => deletePage( requestUtils, created.id ) );
				return created;
			},
			updateProduct: ( product, changes ) => updateProduct( requestUtils, product, changes ),
			createCoupon: async ( percent ) => {
				const created = await createCoupon( requestUtils, percent );
				deletions.push( () => deleteCoupon( requestUtils, created.id ) );
				return created;
			},
			createTaxRate: async ( options ) => {
				const created = await createTaxRate( requestUtils, options );
				deletions.push( () => deleteTaxRate( requestUtils, created ) );
				return created;
			},
			createCustomer: async ( options ) => {
				const created = await createCustomer( requestUtils, options );
				deletions.push( async () => {
					await deleteOrdersOfCustomer( requestUtils, created.id );
					await deleteAccount( requestUtils, created.id );
				} );
				return created;
			},
			createUser: async ( role ) => {
				const created = await createUser( requestUtils, role );
				deletions.push( () => deleteAccount( requestUtils, created.id ) );
				return created;
			},
		} );
		// One at a time, newest first: what was created later may depend on
		// what came before it. A failed deletion doesn't stop the rest; the
		// first error is rethrown once they have all run.
		const errors: unknown[] = [];
		for ( const deletion of deletions.reverse() ) {
			await deletion().catch( ( error: unknown ) => errors.push( error ) );
		}
		if ( errors.length ) {
			throw errors[ 0 ];
		}
	},
	category: async ( { catalog }, use ) => {
		await use( await catalog.createCategory() );
	},
	product: async ( { catalog, category }, use ) => {
		await use( await catalog.createProduct( category ) );
	},
	saleProduct: async ( { catalog, category }, use ) => {
		await use( await catalog.createProduct( category, { regular_price: '50.00', sale_price: '35.00' } ) );
	},
} );

export { expect };
