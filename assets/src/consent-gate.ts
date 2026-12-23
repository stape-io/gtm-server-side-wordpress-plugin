/**
 * Holds GTM back until the visitor consents.
 *
 * PHP prints the GTM snippet as `<script type="text/plain" id="custom-loader">`,
 * which no browser runs, and prints this script before it. The snippet runs once
 * the consent commands in the dataLayer grant `ad_storage` or
 * `analytics_storage`. As in Google's own merge of these commands, the last
 * value of each key wins.
 */

const LOADER_ID = 'custom-loader';

export const MAX_COOKIE_WAIT_MS = 1500;

type ConsentKey = 'ad_storage' | 'analytics_storage';

type ConsentCommand = [ 'consent', 'default' | 'update', { [ key in ConsentKey ]?: string } ];

/** What `assets/js/consent-reader.js` leaves on the page while "Wait for marketing consent" is ticked. */
export interface ConsentReader {
	/** Calls back once the request for `_sbp` is over, or at once when none is needed. */
	whenSettled( callback: () => void ): void;
}

export interface GateWindow {
	document: Document;
	setTimeout( callback: () => void, delay: number ): unknown;
	dataLayer?: unknown[];
	gtmServerSideConsentReader?: ConsentReader;
}

function isConsentCommand( entry: unknown ): entry is ConsentCommand {
	const command = entry as ConsentCommand | undefined;

	return (
		!! command &&
		'consent' === command[ 0 ] &&
		( 'default' === command[ 1 ] || 'update' === command[ 1 ] ) &&
		!! command[ 2 ] &&
		'object' === typeof command[ 2 ]
	);
}

/** A browser runs a script element only when it is inserted, so changing the type alone is not enough. */
function runLoader( document: Document ): void {
	const held = document.getElementById( LOADER_ID ) as HTMLScriptElement | null;

	if ( ! held || 'text/plain' !== held.type ) {
		return;
	}

	held.type = 'text/javascript';
	if ( held.parentNode ) {
		held.parentNode.replaceChild( held.cloneNode( true ), held );
	}
}

interface CookieWait {
	isOver: boolean;
	isAllThatHoldsGtm: boolean;
}

export function holdGtmUntilConsent( options: { window: GateWindow; gtmVariable: 'dataLayer' } ): void {
	const page = options.window;
	const dataLayer = ( page[ options.gtmVariable ] = page[ options.gtmVariable ] || [] );
	const pushToDataLayer = dataLayer.push;
	const consent: { [ key in ConsentKey ]?: string } = {};
	let isStarted = false;
	let isWaitingForPage = false;
	let cookieWait: CookieWait | null = null;

	function startCookieWait( reader: ConsentReader ): void {
		const thisWait: CookieWait = { isOver: false, isAllThatHoldsGtm: false };
		function endWait(): void {
			thisWait.isOver = true;
			startGtmIfAllowed();
		}

		cookieWait = thisWait;
		page.setTimeout( endWait, MAX_COOKIE_WAIT_MS );
		try {
			reader.whenSettled( endWait );
		} catch ( error ) {
			endWait();
		}
	}

	function record( entry: unknown ): void {
		if ( ! isConsentCommand( entry ) ) {
			return;
		}

		// A consent tool's late default is not the visitor's refusal, and without the wait it would come after GTM's start.
		const isTooLateForAds = 'default' === entry[ 1 ] && !! cookieWait && cookieWait.isAllThatHoldsGtm;
		if ( ! isTooLateForAds ) {
			consent.ad_storage = entry[ 2 ].ad_storage || consent.ad_storage;
		}
		consent.analytics_storage = entry[ 2 ].analytics_storage || consent.analytics_storage;
	}

	function startGtmIfAllowed(): void {
		if ( isStarted ) {
			return;
		}

		if ( 'granted' !== consent.ad_storage ) {
			cookieWait = null;
			if ( 'granted' !== consent.analytics_storage ) {
				return;
			}
		} else if ( ! cookieWait && page.gtmServerSideConsentReader ) {
			startCookieWait( page.gtmServerSideConsentReader );
		}

		if ( ! page.document.getElementById( LOADER_ID ) ) {
			// A consent tool can restore a stored grant in the head, before the loader is parsed.
			if ( 'loading' === page.document.readyState && ! isWaitingForPage ) {
				isWaitingForPage = true;
				page.document.addEventListener( 'DOMContentLoaded', startGtmIfAllowed );
			}
			return;
		}

		if ( cookieWait && ! cookieWait.isOver ) {
			cookieWait.isAllThatHoldsGtm = true;
			return;
		}

		isStarted = true;
		runLoader( page.document );
	}

	for ( let index = 0; index < dataLayer.length; index++ ) {
		record( dataLayer[ index ] );
	}
	dataLayer.push = function ( ...entries: unknown[] ): number {
		const length = pushToDataLayer.apply( dataLayer, entries );

		entries.forEach( record );
		startGtmIfAllowed();

		return length;
	};
	startGtmIfAllowed();
}
