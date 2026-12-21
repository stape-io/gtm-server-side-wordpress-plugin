import { expect, test } from '../../fixtures';
import { MATRIX_HOSTS, MULTI_DOMAIN } from '../../fixtures/multi-domain';

test( 'A language domain serves its language on its own host @T6a7388d3', MULTI_DOMAIN, async ( { storefrontPage } ) => {
	await storefrontPage.goto( '/', { host: MATRIX_HOSTS.fr } );
	expect( await storefrontPage.language() ).toBe( 'fr-FR' );

	// The main domain keeps the default language, so French above came from
	// the host and not from a site-wide setting.
	await storefrontPage.goto( '/' );
	expect( await storefrontPage.language() ).toBe( 'en-US' );
} );
