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

/** A multi-domain test that is also exclusive (EXCLUSIVE, ./exclusive.ts). */
export const MULTI_DOMAIN_EXCLUSIVE = { tag: [ MULTI_DOMAIN.tag, EXCLUSIVE.tag ], lock: EXCLUSIVE.lock };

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
