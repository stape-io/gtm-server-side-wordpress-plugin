import { readFileSync } from 'node:fs';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

const READER = readFileSync( new URL( '../js/consent-reader.js', import.meta.url ), 'utf8' );
const GRANTED_IN_US = [ 'consent', 'default', { ad_storage: 'granted', region: [ 'US' ] } ];
const DENIED_EVERYWHERE = [ 'consent', 'default', { ad_storage: 'denied' } ];

function openPage( { entries = [] as unknown[], window: globals = {} as object } = {} ) {
	const cookies = new Set<string>();
	const stored = new Map<string, string>();
	const document = {
		readyState: 'complete',
		get cookie() {
			return Array.from( cookies, ( name ) => `${ name }=id` ).join( '; ' );
		},
		set cookie( expired: string ) {
			cookies.delete( expired.split( '=' )[ 0 ] );
		},
	};
	const localStorage = {
		getItem: ( key: string ) => stored.get( key ) ?? null,
		setItem: ( key: string, value: string ) => stored.set( key, value ),
		removeItem: ( key: string ) => stored.delete( key ),
	};
	const window = { dataLayer: entries, ...globals } as { dataLayer: unknown[]; google_tag_data?: object };
	const write = vi.fn( ( done: () => void ) => {
		cookies.add( '_sbp' );
		done();
	} );
	new Function( 'window', 'document', 'localStorage', 'config', `${ READER }\nstapeConsentReader( config );` )( window, document, localStorage, { write } );

	return { window, write, hasSbp: () => cookies.has( '_sbp' ) };
}

function googleConsentState( adStorage: object ) {
	return { ics: { addListener: () => undefined, usedDefault: true, entries: { ad_storage: adStorage } } };
}

describe( 'the consent reader and a default for named regions', () => {
	beforeEach( () => {
		vi.useFakeTimers();
	} );
	afterEach( () => {
		vi.useRealTimers();
	} );

	it( 'sets no _sbp while a TCF banner is open', () => {
		const openBanner = ( _command: string, _version: number, listener: ( report: object ) => void ) => listener( { eventStatus: 'cmpuishown', gdprApplies: true } );
		const page = openPage( { entries: [ GRANTED_IN_US ], window: { __tcfapi: openBanner, google_tag_manager: {} } } );

		vi.advanceTimersByTime( 10_000 );

		expect( page.write ).not.toHaveBeenCalled();
	} );

	it( 'sets no _sbp before GTM has run', () => {
		const page = openPage( { entries: [ GRANTED_IN_US ] } );

		vi.advanceTimersByTime( 10_000 );

		expect( page.write ).not.toHaveBeenCalled();
	} );

	it( 'sets _sbp once Google finds the visitor inside the region', () => {
		const page = openPage( { entries: [ GRANTED_IN_US ] } );
		vi.advanceTimersByTime( 500 );
		expect( page.write ).not.toHaveBeenCalled();

		page.window.google_tag_data = googleConsentState( { default: true } );
		page.window.dataLayer.push( { event: 'gtm.js' } );
		vi.advanceTimersByTime( 1 );

		expect( page.hasSbp() ).toBe( true );
	} );

	it( 'outside the region sets _sbp after the wait, and a later denying default deletes it', () => {
		const page = openPage( { entries: [ GRANTED_IN_US ], window: { google_tag_manager: {} } } );
		vi.advanceTimersByTime( 500 );
		page.window.google_tag_data = googleConsentState( {} );
		vi.advanceTimersByTime( 1_499 );
		expect( page.write ).not.toHaveBeenCalled();
		vi.advanceTimersByTime( 10 );
		expect( page.hasSbp() ).toBe( true );

		page.window.google_tag_data = googleConsentState( { default: false } );
		page.window.dataLayer.push( DENIED_EVERYWHERE );
		vi.advanceTimersByTime( 1 );

		expect( page.hasSbp() ).toBe( false );
	} );

	it( 'still takes a denial for named regions as a denial when Google reports no state', () => {
		const deniedInCalifornia = [ 'consent', 'default', { ad_storage: 'denied', region: [ 'US-CA' ] } ];
		const page = openPage( { entries: [ deniedInCalifornia ], window: { google_tag_manager: {} } } );

		vi.advanceTimersByTime( 10_000 );

		expect( page.write ).not.toHaveBeenCalled();
	} );

	it( 'sets _sbp at once when another default grants it everywhere', () => {
		const page = openPage( { entries: [ GRANTED_IN_US, [ 'consent', 'default', { ad_storage: 'granted' } ] ] } );

		vi.advanceTimersByTime( 1 );

		expect( page.write ).toHaveBeenCalledOnce();
	} );
} );
