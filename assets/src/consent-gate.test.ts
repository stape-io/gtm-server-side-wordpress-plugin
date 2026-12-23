import { beforeEach, describe, expect, it, vi } from 'vitest';
import { holdGtmUntilConsent, MAX_COOKIE_WAIT_MS, type ConsentReader, type GateWindow } from './consent-gate';

const GRANTED = 'granted';
const DENIED = 'denied';

/** A page with the held GTM snippet: only what the gate touches. */
function fakePage( { entries = [] as unknown[], reader = undefined as ConsentReader | undefined, isParsed = true } = {} ) {
	let loader: unknown = null;
	let onParsed: () => void = () => undefined;
	const starts: string[] = [];
	const document = {
		readyState: isParsed ? 'complete' : 'loading',
		getElementById: ( id: string ) => ( 'custom-loader' === id ? loader : null ),
		addEventListener: ( _event: string, callback: () => void ) => {
			onParsed = callback;
		},
	};
	const parseLoader = () => {
		const held = {
			type: 'text/plain',
			cloneNode: () => ( { ...held } ),
			parentNode: {
				replaceChild: ( clone: { type: string } ) => {
					loader = clone;
					starts.push( clone.type );
				},
			},
		};
		loader = held;
	};
	if ( isParsed ) {
		parseLoader();
	}

	const window = {
		document,
		dataLayer: entries,
		gtmServerSideConsentReader: reader,
		setTimeout: ( callback: () => void, delay: number ) => setTimeout( callback, delay ),
	} as unknown as GateWindow;
	holdGtmUntilConsent( { window, gtmVariable: 'dataLayer' } );

	return {
		starts,
		dataLayer: entries,
		push: ( ...pushed: unknown[] ) => entries.push( ...pushed ),
		consent: ( command: 'default' | 'update', state: object ) => entries.push( [ 'consent', command, state ] ),
		parseLoader,
		finishParsing: () => {
			document.readyState = 'interactive';
			onParsed();
		},
	};
}

/** A reader whose request for `_sbp` ends when the test says so. */
function fakeReader() {
	const callbacks: Array<() => void> = [];

	return {
		whenSettled: vi.fn( ( callback: () => void ) => {
			callbacks.push( callback );
		} ),
		settle: () => callbacks.splice( 0 ).forEach( ( callback ) => callback() ),
	};
}

const STARTED_ONCE = [ 'text/javascript' ];

describe( 'the consent gate', () => {
	it.each( [ 'ad_storage', 'analytics_storage' ] )( 'starts GTM within the push that grants %s, once', ( key ) => {
		const page = fakePage();
		expect( page.starts ).toEqual( [] );

		page.consent( 'update', { [ key ]: GRANTED } );
		expect( page.starts ).toEqual( STARTED_ONCE );

		page.consent( 'update', { ad_storage: GRANTED, analytics_storage: GRANTED } );
		expect( page.starts ).toEqual( STARTED_ONCE );
	} );

	it( 'starts GTM at once on a grant given before the script', () => {
		expect( fakePage( { entries: [ [ 'consent', 'default', { ad_storage: GRANTED } ] ] } ).starts ).toEqual( STARTED_ONCE );
	} );

	it( 'reads the arguments object that gtag() pushes', () => {
		const page = fakePage();
		( function gtag( ..._args: unknown[] ) {
			// eslint-disable-next-line prefer-rest-params
			page.push( arguments );
		} )( 'consent', 'update', { ad_storage: GRANTED } );

		expect( page.starts ).toEqual( STARTED_ONCE );
	} );

	it( 'holds GTM on a refusal, and starts it on a later grant', () => {
		const page = fakePage();
		page.consent( 'update', { ad_storage: DENIED, analytics_storage: DENIED } );
		expect( page.starts ).toEqual( [] );

		page.consent( 'update', { analytics_storage: GRANTED } );
		expect( page.starts ).toEqual( STARTED_ONCE );
	} );

	it( 'holds GTM when a stored grant is followed by a refusal', () => {
		const page = fakePage( {
			entries: [
				[ 'consent', 'default', { ad_storage: GRANTED } ],
				[ 'consent', 'update', { ad_storage: DENIED } ],
			],
		} );

		expect( page.starts ).toEqual( [] );
	} );

	it( 'judges a push of several entries by its last state', () => {
		const page = fakePage();
		page.push( [ 'consent', 'update', { ad_storage: GRANTED } ], [ 'consent', 'update', { ad_storage: DENIED } ] );

		expect( page.starts ).toEqual( [] );
	} );

	it.each( [
		[ 'other consent keys', [ 'consent', 'update', { ad_user_data: GRANTED, functionality_storage: GRANTED } ] ],
		[ 'another consent command', [ 'consent', 'set', { ad_storage: GRANTED } ] ],
		[ 'a consent command without a state', [ 'consent', 'update' ] ],
		[ 'an event', { event: 'consent', ad_storage: GRANTED } ],
		[ 'an empty entry', null ],
	] )( 'holds GTM on %s', ( _label, entry ) => {
		const page = fakePage();
		page.push( entry );

		expect( page.starts ).toEqual( [] );
	} );

	it( 'keeps the dataLayer working: entries stay, and push returns the length', () => {
		const page = fakePage( { entries: [ 'first' ] } );

		expect( page.push( 'second', 'third' ) ).toBe( 3 );
		expect( [ ...page.dataLayer ] ).toEqual( [ 'first', 'second', 'third' ] );
	} );

	it( 'waits for the rest of the page when the grant comes before the loader is parsed', () => {
		const page = fakePage( { entries: [ [ 'consent', 'default', { ad_storage: GRANTED } ] ], isParsed: false } );
		page.parseLoader();
		expect( page.starts ).toEqual( [] );

		page.finishParsing();
		expect( page.starts ).toEqual( STARTED_ONCE );
	} );
} );

describe( 'the consent gate with "Wait for marketing consent" on', () => {
	beforeEach( () => {
		vi.useFakeTimers();
		return () => vi.useRealTimers();
	} );

	it( 'starts GTM once the request for _sbp is over', () => {
		const reader = fakeReader();
		const page = fakePage( { reader } );
		page.consent( 'update', { ad_storage: GRANTED } );
		page.push( { event: 'another' } );
		expect( reader.whenSettled ).toHaveBeenCalledTimes( 1 );
		expect( page.starts ).toEqual( [] );

		reader.settle();
		expect( page.starts ).toEqual( STARTED_ONCE );

		vi.advanceTimersByTime( MAX_COOKIE_WAIT_MS );
		expect( page.starts ).toEqual( STARTED_ONCE );
	} );

	it( 'starts GTM after 1.5 seconds when the request gets no answer', () => {
		const page = fakePage( { reader: fakeReader() } );
		page.consent( 'update', { ad_storage: GRANTED } );

		vi.advanceTimersByTime( 1499 );
		expect( page.starts ).toEqual( [] );
		vi.advanceTimersByTime( 1 );
		expect( page.starts ).toEqual( STARTED_ONCE );
	} );

	it( 'counts the 1.5 seconds from the grant, also when the loader is parsed later', () => {
		const page = fakePage( { reader: fakeReader(), entries: [ [ 'consent', 'default', { ad_storage: GRANTED } ] ], isParsed: false } );
		vi.advanceTimersByTime( MAX_COOKIE_WAIT_MS );
		page.parseLoader();
		expect( page.starts ).toEqual( [] );

		page.finishParsing();
		expect( page.starts ).toEqual( STARTED_ONCE );
	} );

	it( 'starts GTM at once when the visitor already has _sbp', () => {
		const page = fakePage( { reader: { whenSettled: ( callback ) => callback() } } );
		page.consent( 'update', { ad_storage: GRANTED } );

		expect( page.starts ).toEqual( STARTED_ONCE );
	} );

	it( 'starts GTM at once when the reader fails', () => {
		const page = fakePage( {
			reader: {
				whenSettled: () => {
					throw new Error( 'no cookies here' );
				},
			},
		} );
		page.consent( 'update', { ad_storage: GRANTED } );

		expect( page.starts ).toEqual( STARTED_ONCE );
	} );

	it( 'does not wait when only analytics_storage is granted', () => {
		const reader = fakeReader();
		const page = fakePage( { reader } );
		page.consent( 'update', { ad_storage: DENIED, analytics_storage: GRANTED } );

		expect( page.starts ).toEqual( STARTED_ONCE );
		expect( reader.whenSettled ).not.toHaveBeenCalled();
	} );

	it( 'holds GTM when an update denies during the wait, and waits anew after the next grant', () => {
		const reader = fakeReader();
		const page = fakePage( { reader } );
		page.consent( 'update', { ad_storage: GRANTED } );
		vi.advanceTimersByTime( 1000 );
		page.consent( 'update', { ad_storage: DENIED } );
		reader.settle();
		vi.advanceTimersByTime( MAX_COOKIE_WAIT_MS );
		expect( page.starts ).toEqual( [] );

		page.consent( 'update', { ad_storage: GRANTED } );
		vi.advanceTimersByTime( 1499 );
		expect( page.starts ).toEqual( [] );
		vi.advanceTimersByTime( 1 );
		expect( page.starts ).toEqual( STARTED_ONCE );
	} );

	it( 'starts GTM although a denying default arrives during the wait', () => {
		const reader = fakeReader();
		const page = fakePage( { reader } );
		page.consent( 'update', { ad_storage: GRANTED } );
		page.consent( 'default', { ad_storage: DENIED, analytics_storage: DENIED } );
		expect( page.starts ).toEqual( [] );

		reader.settle();
		expect( page.starts ).toEqual( STARTED_ONCE );
	} );

	it( 'holds GTM when that default arrives before the loader is parsed, as without the wait', () => {
		const reader = fakeReader();
		const page = fakePage( { reader, entries: [ [ 'consent', 'default', { ad_storage: GRANTED } ] ], isParsed: false } );
		page.consent( 'default', { ad_storage: DENIED } );
		page.parseLoader();
		page.finishParsing();
		reader.settle();
		vi.advanceTimersByTime( MAX_COOKIE_WAIT_MS );

		expect( page.starts ).toEqual( [] );
	} );
} );
