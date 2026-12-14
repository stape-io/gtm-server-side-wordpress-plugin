import type { RequestUtils } from '@wordpress/e2e-test-utils-playwright';

/**
 * The site-wide state an exclusive test may change, read and put back through
 * mu-plugins/site-state.php: the plugin's options and transients, the rewrite
 * rules, the active plugins and the plugin's cron events. The siteState
 * fixture hands it back unchanged; readStoredOption() reads one option's
 * stored value from it.
 */
export type SiteState = {
	options: Record< string, [ value: string, autoload: string ] >;
	cron: Record< string, unknown >;
};

/** The options readStoredOption() can read: the plugin's, which the state covers. */
export type PluginOptionName = `gtm_server_side_${ string }`;

const PATH = '/gtm-e2e/v1/site-state';

async function call( requestUtils: RequestUtils, method: 'GET' | 'PUT', data?: SiteState ): Promise< SiteState > {
	try {
		return await requestUtils.rest( { path: PATH, method, data } );
	} catch ( error ) {
		throw new Error(
			`Cannot ${ method === 'GET' ? 'read' : 'restore' } the site state: is mu-plugins/site-state.php loaded? After a branch switch, restart the store: npm run env:e2e:stop && npm run env:e2e:start. ${ String( error ) }`
		);
	}
}

/** The state now. */
export function readSiteState( requestUtils: RequestUtils ): Promise< SiteState > {
	return call( requestUtils, 'GET' );
}

/**
 * One of the plugin's options as the database holds it (serialized, as
 * `wp option get` would print a string), or undefined when there is no such
 * row: `wp option get`'s "Could not get … Does it exist?". Only options the
 * state covers (`gtm_server_side_*`).
 */
export async function readStoredOption( requestUtils: RequestUtils, name: PluginOptionName ): Promise< string | undefined > {
	return ( await readSiteState( requestUtils ) ).options[ name ]?.[ 0 ];
}

/** Puts `state` back, and returns the state after it. */
export function restoreSiteState( requestUtils: RequestUtils, state: SiteState ): Promise< SiteState > {
	return call( requestUtils, 'PUT', state );
}

/**
 * Deletes one of the plugin's options from the database, as `wp option
 * delete` does: no delete_option hook runs. Changes what every page reads, so
 * for exclusive tests only, whose siteState puts it back.
 */
export async function deleteStoredOption( requestUtils: RequestUtils, name: PluginOptionName ): Promise< void > {
	const { options, cron } = await readSiteState( requestUtils );
	delete options[ name ];
	const after = await restoreSiteState( requestUtils, { options, cron } );
	if ( name in after.options ) {
		throw new Error( `${ name } is still stored after deleting it.` );
	}
}

/** A value writeStoredOptions() can store: a string, or an array of them keyed by strings, nested. */
export type OptionValue = string | { [ key: string ]: OptionValue };

/**
 * Stores the plugin's options as `wp option update` would, without running
 * any option hook: a string as it is, an array serialized. A new option is
 * autoloaded. Changes what every page reads, so for tests whose siteState
 * puts it back only.
 */
export async function writeStoredOptions( requestUtils: RequestUtils, values: Partial< Record< PluginOptionName, OptionValue > > ): Promise< void > {
	const { options, cron } = await readSiteState( requestUtils );
	for ( const [ name, value ] of Object.entries( values ) as [ PluginOptionName, OptionValue ][] ) {
		options[ name ] = [ typeof value === 'string' ? value : serialize( value ), options[ name ]?.[ 1 ] ?? 'on' ];
	}
	await restoreSiteState( requestUtils, { options, cron } );
}

/** The autoload flag of one of the plugin's options (`on`, `off`, `auto`, `yes`...), or undefined when there is no such row. */
export async function readStoredOptionAutoload( requestUtils: RequestUtils, name: PluginOptionName ): Promise< string | undefined > {
	return ( await readSiteState( requestUtils ) ).options[ name ]?.[ 1 ];
}

/**
 * The plugin's options as the database holds them, name => value
 * (serialized), without the transients the state also covers.
 */
export async function readStoredOptions( requestUtils: RequestUtils ): Promise< Record< PluginOptionName, string > > {
	const options: Record< PluginOptionName, string > = {};
	for ( const [ name, [ value ] ] of Object.entries( ( await readSiteState( requestUtils ) ).options ) ) {
		if ( name.startsWith( 'gtm_server_side_' ) ) {
			options[ name as PluginOptionName ] = value;
		}
	}
	return options;
}

/** An array option as writeStoredArrayOption() stores it: string keys, strings or arrays as values. */
export type StoredArray = { [ key: string ]: string | StoredArray };

/**
 * Stores one of the plugin's array options in the database, as
 * `wp option update <name> --format=json` would, but raw: no option hook runs,
 * so nothing the plugin derives on save (loaders, notices) follows. Keeps the
 * row's autoload flag, or autoloads a new one. Changes what every page reads,
 * so for tests whose siteState puts it back.
 */
export async function writeStoredArrayOption( requestUtils: RequestUtils, name: PluginOptionName, value: StoredArray ): Promise< void > {
	const { options, cron } = await readSiteState( requestUtils );
	options[ name ] = [ serialize( value ), options[ name ]?.[ 1 ] ?? 'on' ];
	await restoreSiteState( requestUtils, { options, cron } );
}

function serialize( value: string | StoredArray ): string {
	// Lengths in PHP's format count bytes.
	const text = ( string: string ): string => `s:${ Buffer.byteLength( string, 'utf8' ) }:"${ string }";`;
	if ( typeof value === 'string' ) {
		return text( value );
	}
	const entries = Object.entries( value );
	return `a:${ entries.length }:{${ entries.map( ( [ key, entry ] ) => text( key ) + serialize( entry ) ).join( '' ) }}`;
}

/** A value PHP's unserialize() gives for what the plugin stores: arrays become objects keyed as PHP keys them. */
export type StoredValue = string | number | boolean | null | { [ key: string ]: StoredValue };

/**
 * One of the plugin's array options as the database holds it, unserialized,
 * or undefined when there is no such row. Reads only what update_option()
 * writes for strings, numbers, booleans, null and arrays; an object or a
 * reference in the row fails.
 */
export async function readStoredArrayOption( requestUtils: RequestUtils, name: PluginOptionName ): Promise< StoredValue | undefined > {
	const raw = await readStoredOption( requestUtils, name );
	return raw === undefined ? undefined : unserialize( raw );
}

function unserialize( serialized: string ): StoredValue {
	// Lengths in PHP's format count bytes, so read the UTF-8 bytes.
	const bytes = Buffer.from( serialized, 'utf8' );
	let at = 0;
	const expectText = ( text: string ): void => {
		if ( bytes.toString( 'utf8', at, at + text.length ) !== text ) {
			throw new Error( `Unexpected serialized data at byte ${ at }: ${ serialized }` );
		}
		at += text.length;
	};
	const readUntil = ( end: string ): string => {
		const stop = bytes.indexOf( end, at );
		const text = bytes.toString( 'utf8', at, stop );
		at = stop + 1;
		return text;
	};
	const value = (): StoredValue => {
		const type = bytes.toString( 'utf8', at, at + 1 );
		at += 1;
		if ( type === 'N' ) {
			expectText( ';' );
			return null;
		}
		expectText( ':' );
		switch ( type ) {
			case 'b':
				return readUntil( ';' ) === '1';
			case 'i':
			case 'd':
				return Number( readUntil( ';' ) );
			case 's': {
				const length = Number( readUntil( ':' ) );
				expectText( '"' );
				const text = bytes.toString( 'utf8', at, at + length );
				at += length;
				expectText( '";' );
				return text;
			}
			case 'a': {
				const count = Number( readUntil( ':' ) );
				expectText( '{' );
				const entries: { [ key: string ]: StoredValue } = {};
				for ( let index = 0; index < count; index++ ) {
					const key = value();
					entries[ String( key ) ] = value();
				}
				expectText( '}' );
				return entries;
			}
			default:
				throw new Error( `Unsupported serialized type "${ type }" in: ${ serialized }` );
		}
	};
	return value();
}
