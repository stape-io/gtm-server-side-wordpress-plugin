import { expect, type Page } from '@playwright/test';

/** wp-admin's Settings → Permalinks screen, for a browser logged in as the admin (loginAsAdmin()). */
export class PermalinksPage {
	/** `exclusive`: the test is an exclusive one (EXCLUSIVE, fixtures/exclusive.ts), the only kind that may save (see save()). */
	constructor(
		private readonly page: Page,
		private readonly exclusive: boolean
	) {}

	async goto(): Promise< void > {
		await this.page.goto( '/wp-admin/options-permalink.php' );
	}

	/**
	 * Clicks "Save Changes" without changing anything, which flushes the
	 * stored rewrite rules every page reads; waits for WordPress's notice.
	 * Exclusive-only, like the plugin's settings; the siteState fixture puts
	 * the rules back after the test.
	 */
	async save(): Promise< void > {
		if ( ! this.exclusive ) {
			throw new Error( 'Saving the permalinks changes every page: mark the test with EXCLUSIVE (fixtures/exclusive.ts).' );
		}
		await this.page.getByRole( 'button', { name: 'Save Changes' } ).click();
		await expect( this.page.getByText( 'Permalink structure updated.' ) ).toBeVisible();
	}
}
