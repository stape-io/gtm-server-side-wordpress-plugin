import { EXCLUSIVE } from './exclusive';

/**
 * The details of a multi-domain test: one that runs only on a matrix site,
 * where a multilingual plugin serves its languages on their own hosts (see
 * Matrix sites in README.md). The tag is what selects it: the matrix job runs
 * only tagged tests (`npm run test:e2e:multi-domain`), and the regular run
 * leaves them out (`npm run test:e2e`), since the regular store serves no
 * language on another host.
 */
export const MULTI_DOMAIN = { tag: '@multi-domain' } as const;

/**
 * The hosts a matrix site answers on, besides `localhost`, its main domain.
 * Chromium resolves every `*.localhost` name to the loopback address, so none
 * needs a hosts-file entry, and WordPress gets the name as `HTTP_HOST`.
 * `fr` and `de` are language domains of the multilingual plugin
 * (bin/wp-env-configure-multi-domain.sh); `www.fr` is fr's `www.` spelling,
 * and `other` is listed nowhere.
 */
export const MATRIX_HOSTS = {
	fr: 'fr.localhost',
	de: 'de.localhost',
	wwwFr: 'www.fr.localhost',
	other: 'other.localhost',
} as const;

export type MatrixHost = ( typeof MATRIX_HOSTS )[ keyof typeof MATRIX_HOSTS ];

/** The fields of a domain row the admin fills in, as the domains table posts them. */
export type DomainRowField = 'web_container_id' | 'web_container_url' | 'web_identifier' | 'cookie_keeper';

/**
 * The General tab's form fields for the domain row of `host`
 * (`gtm_server_side_domains[<host>][<field>]`), for
 * AdminSettingsPage.submitGeneralTab().
 */
export function domainRowFields( host: string, fields: Partial< Record< DomainRowField, string > > ): Record< string, string > {
	return Object.fromEntries( Object.entries( fields ).map( ( [ field, value ] ) => [ `gtm_server_side_domains[${ host }][${ field }]`, value ] ) );
}

/**
 * A stored domain row with every field empty, from the matrix site's plugin
 * (`MULTI_DOMAIN_SOURCE`), the row a listed domain gets until it is filled.
 */
export function emptyDomainRow(): Record< 'source' | DomainRowField, string | undefined > {
	return { source: process.env.MULTI_DOMAIN_SOURCE, web_container_id: '', web_container_url: '', web_identifier: '', cookie_keeper: '' };
}

/**
 * The details of a multi-domain test that saves the settings in wp-admin: a
 * multi-domain test (above) that is also exclusive (EXCLUSIVE, ./exclusive.ts),
 * since AdminSettingsPage saves only in a test that carries EXCLUSIVE's tag.
 */
export const MULTI_DOMAIN_EXCLUSIVE: { tag: string[]; lock: typeof EXCLUSIVE.lock } = {
	tag: [ MULTI_DOMAIN.tag, EXCLUSIVE.tag ],
	lock: EXCLUSIVE.lock,
};

/** What the settings page calls each multilingual plugin a matrix site can run. */
const SOURCE_LABELS = {
	polylang: 'Polylang',
	translatepress: 'TranslatePress',
	wpml: 'WPML',
} as const;

/**
 * The name the settings page gives the matrix site's multilingual plugin
 * ("Polylang"), from `MULTI_DOMAIN_SOURCE`, which CI sets per matrix entry.
 */
export function multiDomainSourceLabel(): string {
	const source = process.env.MULTI_DOMAIN_SOURCE;
	if ( ! source || ! ( source in SOURCE_LABELS ) ) {
		throw new Error(
			`Set MULTI_DOMAIN_SOURCE to the matrix site's plugin (${ Object.keys( SOURCE_LABELS ).join( ', ' ) }); got "${ source ?? '' }".`
		);
	}
	return SOURCE_LABELS[ source as keyof typeof SOURCE_LABELS ];
}

/** The slug requestUtils gives each multilingual plugin a matrix site can run. */
const SOURCE_PLUGINS = {
	polylang: 'polylang',
	translatepress: 'translatepress-multilingual',
	wpml: 'wpml-multilingual-cms',
} as const;

/**
 * The matrix site's multilingual plugin as `requestUtils.deactivatePlugin()`
 * names it, from `MULTI_DOMAIN_SOURCE`. A test that deactivates it makes every
 * domain it listed leave it; siteState activates it again afterwards.
 */
export function multiDomainSourcePlugin(): string {
	multiDomainSourceLabel();
	return SOURCE_PLUGINS[ process.env.MULTI_DOMAIN_SOURCE as keyof typeof SOURCE_PLUGINS ];
}
