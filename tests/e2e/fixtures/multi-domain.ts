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
 * AdminSettingsPage.submitGeneralTab(). `delete` is what the row's Delete
 * posts.
 */
export function domainRowFields( host: string, fields: Partial< Record< DomainRowField | 'delete', string > > ): Record< string, string > {
	return Object.fromEntries( Object.entries( fields ).map( ( [ field, value ] ) => [ `gtm_server_side_domains[${ host }][${ field }]`, value ] ) );
}

/**
 * The General tab's field for deleting the domain row of `host`, as the
 * Delete link of a domain that left its source posts it, for
 * AdminSettingsPage.submitGeneralTab().
 */
export function deleteDomainRowField( host: string ): Record< string, string > {
	return { [ `gtm_server_side_domains[${ host }][delete]` ]: 'yes' };
}

/**
 * A stored domain row with every field empty, from the matrix site's plugin
 * (`MULTI_DOMAIN_SOURCE`), the row a listed domain gets until it is filled.
 */
export function emptyDomainRow(): Record< 'source' | DomainRowField, string > {
	return { source: process.env.MULTI_DOMAIN_SOURCE ?? '', web_container_id: '', web_container_url: '', web_identifier: '', cookie_keeper: '' };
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

/** What the settings page calls each multilingual plugin a matrix site can run, and its slug for requestUtils. */
const SOURCES = {
	polylang: { label: 'Polylang', plugin: 'polylang' },
	translatepress: { label: 'TranslatePress', plugin: 'translatepress-multilingual' },
	wpml: { label: 'WPML', plugin: 'wpml-multilingual-cms' },
} as const;

/** The matrix site's multilingual plugin, from `MULTI_DOMAIN_SOURCE`, which CI sets per matrix entry. */
function multiDomainSource(): ( typeof SOURCES )[ keyof typeof SOURCES ] {
	const source = process.env.MULTI_DOMAIN_SOURCE;
	if ( ! source || ! ( source in SOURCES ) ) {
		throw new Error(
			`Set MULTI_DOMAIN_SOURCE to the matrix site's plugin (${ Object.keys( SOURCES ).join( ', ' ) }); got "${ source ?? '' }".`
		);
	}
	return SOURCES[ source as keyof typeof SOURCES ];
}

/** The name the settings page gives the matrix site's multilingual plugin ("Polylang"). */
export function multiDomainSourceLabel(): string {
	return multiDomainSource().label;
}

/**
 * The matrix site's multilingual plugin as `requestUtils.deactivatePlugin()`
 * names it. A test that deactivates it makes every domain it listed leave it;
 * siteState activates it again afterwards.
 */
export function multiDomainSourcePlugin(): string {
	return multiDomainSource().plugin;
}

/**
 * A multilingual plugin other than the matrix site's (`MULTI_DOMAIN_SOURCE`),
 * so not active there: a stored row with it as its source has left it.
 */
export function inactiveMultiDomainSource(): { source: keyof typeof SOURCES; label: string } {
	const source = process.env.MULTI_DOMAIN_SOURCE === 'wpml' ? 'polylang' : 'wpml';
	return { source, label: SOURCES[ source ].label };
}
