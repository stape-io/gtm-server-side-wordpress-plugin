import { EXCLUSIVE } from '../../fixtures/exclusive';
import { expect, test } from '../../fixtures';

/**
 * A site that never stored the same-origin settings: its first save stores
 * each option through add_option(), and the proxy path's rewrite rule has to
 * reach the stored rules all the same. The key's ":test" TLD sends the proxy
 * to the stub upstream (tests/e2e/mu-plugins/stub-same-origin-upstream.php),
 * which answers 200.
 */
test( 'The first General-tab save that turns the proxy on makes the proxy path reach the container at once @Tdb77c0fc', EXCLUSIVE, async ( {
	loginAsAdmin,
	deleteStoredOption,
	permalinksPage,
	adminSettingsPage,
	sameOriginProxy,
} ) => {
	await deleteStoredOption( 'gtm_server_side_same_origin_enable' );
	await deleteStoredOption( 'gtm_server_side_same_origin_path' );
	await deleteStoredOption( 'gtm_server_side_same_origin_api_key' );
	await loginAsAdmin();
	// The case's "rewrite rules flushed": saved again without the proxy's rule.
	await permalinksPage.goto();
	await permalinksPage.save();

	await adminSettingsPage.goto( 'general' );
	await adminSettingsPage.setSameOriginProxy( true );
	await adminSettingsPage.sameOriginPathInput.fill( '/metrics' );
	await adminSettingsPage.sameOriginApiKeyInput.fill( 'e2e:proxy:key:test' );
	await adminSettingsPage.save();

	const collect = await sameOriginProxy.get( '/metrics/g/collect?v=2' );
	expect( await collect.text() ).toBe( 'https://proxy.e2e.stape.test/g/collect?v=2' );
	const loader = await sameOriginProxy.get( '/metrics/abcdef.load?id=GTM-XXX' );
	expect( await loader.text() ).toBe( 'https://proxy.e2e.stape.test/abcdef.js?id=GTM-XXX' );
} );
