import type { CDPSession, Cookie, Page, Request, Response } from '@playwright/test';
import type { MatrixHost } from '../fixtures/multi-domain';

/**
 * Any storefront page, opened by its path, for a case about what every page
 * prints into its head whatever it shows (the GTM snippet): home, shop, a
 * product, cart, My Account, search, a 404.
 */
export class StorefrontPage {
	/** The page goto() opened, as the server sent it. */
	private landing: Response | null = null;

	/** The DevTools protocol session emulateUserAgent() opened, kept for the rest of the test. */
	private devTools: CDPSession | null = null;

	/** Every request the browser made since goto() started, in order. */
	private requests: Request[] = [];

	constructor(
		private readonly page: Page,
		private readonly baseURL: string
	) {
		// Reset when goto() starts, not when the new page commits: Playwright can
		// report the head's script requests before the main frame's navigation.
		page.on( 'request', ( request ) => this.requests.push( request ) );
	}

	/**
	 * Opens `path` (`/`, `/?s=…`, a product's permalink) and waits for its
	 * load event. A 404 page opens like any other. With `host`, opens it on
	 * that host of a matrix site, on the store's port, instead of the store's
	 * own host.
	 */
	async goto( path: string, { host }: { host?: MatrixHost } = {} ): Promise< void > {
		this.requests = [];
		this.landing = await this.page.goto( host ? this.onHost( host, path ) : path );
	}

	/** The page's language as `<html lang>` gives it (`fr-FR`): the locale WordPress served it in. */
	async language(): Promise< string > {
		return this.page.evaluate( () => document.documentElement.lang );
	}

	/** Reloads the page goto() opened, as the browser's reload button does; source() and requestedUrls() are the reload's. */
	async reload(): Promise< void > {
		this.requests = [];
		this.landing = await this.page.reload();
	}

	/**
	 * The `Set-Cookie` headers for `name` the server sent with the page goto()
	 * or reload() opened, as `curl -D -` prints them after `Set-Cookie: `.
	 */
	async setCookieHeaders( name: string ): Promise< string[] > {
		if ( ! this.landing ) {
			throw new Error( 'Call goto() first: setCookieHeaders() reads the response of the page it opens.' );
		}
		return ( await this.landing.headersArray() )
			.filter( ( header ) => header.name.toLowerCase() === 'set-cookie' )
			.map( ( header ) => header.value )
			.filter( ( value ) => value.startsWith( `${ name }=` ) );
	}

	/**
	 * The browser's cookie `name` for the store, as DevTools → Application →
	 * Cookies shows it. With `host`, the cookie the browser sends to that host
	 * of a matrix site instead.
	 */
	async cookie( name: string, { host }: { host?: MatrixHost } = {} ): Promise< Cookie | undefined > {
		const url = host ? this.onHost( host, '/' ) : this.baseURL;
		return ( await this.page.context().cookies( url ) ).find( ( cookie ) => cookie.name === name );
	}

	/** Gives the browser cookie `name` the value `value` for the store, as editing it in DevTools → Application → Cookies does. */
	async setCookie( name: string, value: string ): Promise< void > {
		await this.page.context().addCookies( [ { name, value, url: this.baseURL } ] );
	}

	/**
	 * Sends `userAgent` from now on, in the header and as navigator.userAgent,
	 * as DevTools → Network conditions → User agent does: for the rest of the
	 * test, across navigations, until it is called again.
	 */
	async emulateUserAgent( userAgent: string ): Promise< void > {
		this.devTools ??= await this.page.context().newCDPSession( this.page );
		await this.devTools.send( 'Emulation.setUserAgentOverride', { userAgent } );
	}

	/** The HTML of the page goto() opened, as View Source shows it: before any script ran. */
	async source(): Promise< string > {
		if ( ! this.landing ) {
			throw new Error( 'Call goto() first: source() is the HTML of the page it opens.' );
		}
		return this.landing.text();
	}

	/** A global a script on the page set (`snipApiLoader`), as the DevTools console reads `window.<name>`. */
	async windowValue( name: string ): Promise< unknown > {
		return this.page.evaluate( ( key ) => ( window as unknown as Record< string, unknown > )[ key ], name );
	}

	/**
	 * The `type` of the element with id `id` (`custom-loader`, the GTM
	 * snippet's script in consent mode), as the DevTools console reads
	 * `document.getElementById( id ).type`; `undefined` if there is no such script.
	 */
	async scriptType( id: string ): Promise< string | undefined > {
		return this.page.evaluate( ( elementId ) => {
			const element = document.getElementById( elementId );
			return element instanceof HTMLScriptElement ? element.type : undefined;
		}, id );
	}

	/**
	 * Runs `gtag( ...args )` in the DevTools console, defining gtag first the
	 * way the cases do, since the page has none:
	 * `function gtag(){ dataLayer.push(arguments); }`. So the push is an
	 * `arguments` object, as a real gtag's is, not an array.
	 */
	async gtag( ...args: unknown[] ): Promise< void > {
		await this.page.evaluate( ( gtagArgs ) => {
			const w = window as unknown as { dataLayer: unknown[] };
			function gtag( ..._: unknown[] ) {
				// eslint-disable-next-line prefer-rest-params -- gtag pushes its arguments object, which the consent script reads.
				w.dataLayer.push( arguments );
			}
			gtag( ...gtagArgs );
		}, args );
	}

	/** Runs `dataLayer.push( entry )` in the DevTools console: a plain array or object, not gtag's `arguments`. */
	async pushToDataLayer( entry: unknown ): Promise< void > {
		await this.page.evaluate( ( pushed ) => {
			( window as unknown as { dataLayer: unknown[] } ).dataLayer.push( pushed );
		}, entry );
	}

	/** Holds back every request whose URL contains `filter` until the returned function is called. */
	async holdRequests( filter: string ): Promise< () => void > {
		let letThrough = () => {};
		const held = new Promise< void >( ( resolve ) => {
			letThrough = resolve;
		} );
		await this.page.route(
			( url ) => url.href.includes( filter ),
			async ( route ) => {
				await held;
				await route.continue();
			}
		);
		return letThrough;
	}

	/** Stops the timers the page sets from now on, which only runTimersFor() then moves. Earlier ones keep real time. */
	async pauseTimers(): Promise< void > {
		await this.page.clock.install();
		await this.page.clock.pauseAt( Date.now() + 60_000 );
	}

	async runTimersFor( milliseconds: number ): Promise< void > {
		await this.page.clock.runFor( milliseconds );
	}

	/**
	 * The URLs the page goto() opened requested that contain `filter`, as
	 * DevTools → Network lists them with that filter. A snapshot: the scripts
	 * the head inserts are requested before the load event goto() waits for.
	 * A script inserted later (GTM released by a consent push) adds its
	 * request when it is made, so a spec polls for that one.
	 */
	requestedUrls( filter: string ): string[] {
		return this.requests.map( ( request ) => request.url() ).filter( ( url ) => url.includes( filter ) );
	}

	/**
	 * The answer to the first request the page goto() opened made whose URL
	 * contains `filter`, as DevTools → Network shows it: URL, status, headers
	 * (lower-cased names) and body.
	 */
	async responseTo( filter: string ): Promise< { url: string; status: number; headers: Record< string, string >; body: string } > {
		const request = this.requests.find( ( candidate ) => candidate.url().includes( filter ) );
		const response = await request?.response();
		if ( ! response ) {
			throw new Error( `The page made no request containing ${ filter } that was answered.` );
		}
		return { url: response.url(), status: response.status(), headers: response.headers(), body: await response.text() };
	}

	/**
	 * What a script on the page open now reads from a GET of `path`, as
	 * `await ( await fetch( url ) ).text()` in the DevTools console: on the
	 * main domain, or on `host` of a matrix site. `undefined` when the
	 * browser keeps the answer from the page, as it does one from another
	 * origin that doesn't allow it.
	 */
	async fetchText( path: string, { host }: { host?: MatrixHost } = {} ): Promise< string | undefined > {
		return this.page.evaluate(
			async ( url ) => {
				try {
					return await ( await fetch( url ) ).text();
				} catch {
					return undefined;
				}
			},
			host ? this.onHost( host, path ) : new URL( path, this.baseURL ).toString()
		);
	}

	private onHost( host: MatrixHost, path: string ): string {
		const url = new URL( path, this.baseURL );
		url.hostname = host;
		return url.toString();
	}
}
