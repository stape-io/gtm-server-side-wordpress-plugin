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
