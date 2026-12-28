import { expect, type Locator, type Page } from '@playwright/test';

/** The plugin's settings page in wp-admin, for a browser logged in as the admin (loginAsAdmin()). */
export class AdminSettingsPage {
	/** `exclusive`: the test is an exclusive one (EXCLUSIVE, fixtures/exclusive.ts), the only kind that may save (see save()). */
	constructor(
		private readonly page: Page,
		private readonly exclusive: boolean
	) {}

	/** Opens the settings on the tab `tab` names in its URL; General has none. */
	async goto( tab: 'general' | 'data-layer' ): Promise< void > {
		const query = tab === 'general' ? '' : `&tab=${ tab }`;
		await this.page.goto( `/wp-admin/options-general.php?page=gtm-server-side-admin-settings${ query }` );
	}

	/**
	 * Clicks "Save Changes" and waits for the settings page it reloads into.
	 * The save writes the database every page reads, so only an exclusive test
	 * may make it; the siteState fixture puts it back after the test.
	 */
	async save(): Promise< void > {
		this.requireExclusive();
		await this.saveButton.click();
		await this.page.waitForURL( /[?&]settings-updated=true/ );
	}

	/**
	 * Clicks "Save Changes" where the tab's script should block the save, and
	 * returns whether the page reloaded. The script blocks it on the click
	 * itself; a form it lets through navigates, which the click waits to
	 * start, so the marker set before it is gone. A save that goes through
	 * writes the database, so this is exclusive-only too.
	 */
	async clickSave(): Promise< boolean > {
		this.requireExclusive();
		await this.page.evaluate( () => {
			( window as SamePageMarker ).gtmE2eSamePage = true;
			// Leaving a field shows its message, which moves the button: a click
			// that blurred it on the way down would be released elsewhere.
			( document.activeElement as HTMLElement | null )?.blur();
		} );
		await this.saveButton.click();
		return ! ( await this.page.evaluate( () => ( window as SamePageMarker ).gtmE2eSamePage === true ) );
	}

	/**
	 * The message the tab's validation (jQuery Validate) shows for the field
	 * with id `fieldId`, where the plugin's admin script places it: right
	 * after the field, or in the message line under the role list for
	 * "Exclude GTM for user roles". Hidden once the field is valid.
	 */
	validationError( fieldId: string ): Locator {
		// jQuery Validate's error is a label with no role, tied to its field
		// only by `for`; the places are the admin script's errorPlacement.
		const place =
			fieldId === 'gtm_server_side_gtm_exclude_roles'
				? '.js-gtm-server-side-gtm-exclude-roles-message >'
				: `#${ fieldId } +`;
		return this.page.locator( `${ place } label.error[for="${ fieldId }"]` );
	}

	/**
	 * Runs the tab's validation on one field, as the cases'
	 * `jQuery( '#<id>' ).valid()` in the console does: shows or hides its
	 * message, and returns whether the value passes.
	 */
	async isValid( field: Locator ): Promise< boolean > {
		return field.evaluate( ( element ) => ( window as unknown as { jQuery: JQueryValid } ).jQuery( element ).valid() );
	}

	/**
	 * Saves the General tab with `changes` applied to its form, straight to
	 * the server: a field set to a string is posted with that value (added if
	 * the form has no such field), one set to null is left out, as an
	 * unticked checkbox is. The tab's own script is skipped, so this tests
	 * what the server accepts. Waits for the page the save reloads into, which
	 * shows its notices (settingsError()).
	 */
	async submitGeneralTab( changes: Record< string, string | null > ): Promise< void > {
		this.requireExclusive();
		await this.page.evaluate( ( fields ) => {
			const form = document.querySelector< HTMLFormElement >( 'form[action="options.php"]' );
			if ( ! form ) {
				throw new Error( 'No settings form on the page.' );
			}
			for ( const [ name, value ] of Object.entries( fields ) ) {
				form.querySelectorAll( `[name="${ CSS.escape( name ) }"]` ).forEach( ( field ) => field.remove() );
				if ( value !== null ) {
					const input = document.createElement( 'input' );
					input.type = 'hidden';
					input.name = name;
					input.value = value;
					form.append( input );
				}
			}
			HTMLFormElement.prototype.submit.call( form );
		}, changes );
		// A second save waits for its own page too: wp-admin drops settings-updated from the URL as each page loads.
		await this.page.waitForURL( /[?&]settings-updated=true/ );
	}

	/**
	 * The error notices WordPress shows after a save for `setting`, as their
	 * text, in order.
	 */
	async settingErrors( setting: string ): Promise< string[] > {
		// WordPress renders a notice's setting only in its id, `setting-error-<code>`; the codes start with the setting.
		const notices = this.page.locator( `.notice-error[id^="setting-error-${ setting }"]` );
		return ( await notices.allTextContents() ).map( ( text ) => text.replace( /\s*Dismiss this notice\.\s*$/, '' ).trim() );
	}

	private requireExclusive(): void {
		if ( ! this.exclusive ) {
			throw new Error( 'Saving the settings changes every page: mark the test with EXCLUSIVE (fixtures/exclusive.ts).' );
		}
	}

	private get saveButton(): Locator {
		return this.page.getByRole( 'button', { name: 'Save Changes' } );
	}

	/** The notice WordPress shows after a save. */
	get savedNotice(): Locator {
		return this.page.getByText( 'Settings saved.' );
	}

	// The settings' fields have no label element, and their table has
	// role=presentation, so no role or label names them. Their ids are the
	// options they save, which the plugin's admin script finds them by too.

	/** Data Layer tab: "Add ecommerce Data Layer events". */
	get ecommerceCheckbox(): Locator {
		// eslint-disable-next-line playwright/no-raw-locators -- no accessible name (see above); the id is the option the field saves.
		return this.page.locator( '#gtm_server_side_data_layer_ecommerce' );
	}

	/** Data Layer tab: "Add user data to Data Layer events". */
	get userDataCheckbox(): Locator {
		// eslint-disable-next-line playwright/no-raw-locators -- no accessible name (see above); the id is the option the field saves.
		return this.page.locator( '#gtm_server_side_data_layer_user_data' );
	}

	/** Data Layer tab: "Decorate dataLayer event name". */
	get decorateEventNameCheckbox(): Locator {
		// eslint-disable-next-line playwright/no-raw-locators -- no accessible name (see above); the id is the option the field saves.
		return this.page.locator( '#gtm_server_side_data_layer_custom_event_name' );
	}

	/** General tab: the "Load GTM with consent" placement. */
	get gtmConsentPlacement(): Locator {
		// eslint-disable-next-line playwright/no-raw-locators -- no accessible name (see above); the id is the option and value the field saves.
		return this.page.locator( '#gtm_server_side_placement-gtm_consent' );
	}

	/** General tab: "Web Google Tag Manager ID". */
	get webContainerIdInput(): Locator {
		// eslint-disable-next-line playwright/no-raw-locators -- no accessible name (see above); the id is the option the field saves.
		return this.page.locator( '#gtm_server_side_web_container_id' );
	}

	/** General tab: the same-origin proxy's "Proxy path", shown while the proxy is on. */
	get sameOriginPathInput(): Locator {
		// eslint-disable-next-line playwright/no-raw-locators -- no accessible name (see above); the id is the option the field saves.
		return this.page.locator( '#gtm_server_side_same_origin_path' );
	}

	/** General tab: the same-origin proxy's "Container API key", shown while the proxy is on. */
	get sameOriginApiKeyInput(): Locator {
		// eslint-disable-next-line playwright/no-raw-locators -- no accessible name (see above); the id is the option the field saves.
		return this.page.locator( '#gtm_server_side_same_origin_api_key' );
	}

	/** General tab: "Server GTM container URL", shown while the same-origin proxy is off. */
	get webContainerUrlInput(): Locator {
		// eslint-disable-next-line playwright/no-raw-locators -- no accessible name (see above); the id is the option the field saves.
		return this.page.locator( '#gtm_server_side_web_container_url' );
	}

	/** General tab: "Stape container identifier", shown while the same-origin proxy is off. */
	get webIdentifierInput(): Locator {
		// eslint-disable-next-line playwright/no-raw-locators -- no accessible name (see above); the id is the option the field saves.
		return this.page.locator( '#gtm_server_side_web_identifier' );
	}

	/** General tab: "Cookie Keeper", shown while the same-origin proxy is off. */
	get cookieKeeperCheckbox(): Locator {
		// eslint-disable-next-line playwright/no-raw-locators -- no accessible name (see above); the id is the option the field saves.
		return this.page.locator( '#gtm_server_side_cookie_keeper' );
	}

	/** General tab: "Exclude GTM for user roles". */
	get excludeRolesCheckbox(): Locator {
		// eslint-disable-next-line playwright/no-raw-locators -- no accessible name (see above); the id is the option the field saves.
		return this.page.locator( '#gtm_server_side_gtm_exclude_roles' );
	}

	/** General tab: the role list under "Exclude GTM for user roles", shown while it is ticked. */
	get excludedRolesList(): Locator {
		// eslint-disable-next-line playwright/no-raw-locators -- the list has no role or name; its js- class is the hook the plugin's admin script shows and hides it by.
		return this.page.locator( '.js-gtm-server-side-gtm-exclude-roles-block' );
	}

	/**
	 * Empties "Stape container identifier" with Backspace, key by key, as a
	 * user does: the tab's script follows the field on keyup only.
	 */
	async clearWebIdentifierWithKeyboard(): Promise< void > {
		const length = ( await this.webIdentifierInput.inputValue() ).length;
		// press() focuses the field with the caret before its text, where
		// Backspace deletes nothing. On a Mac, End may scroll the page instead.
		await this.webIdentifierInput.press( 'ControlOrMeta+a' );
		await this.webIdentifierInput.press( 'ArrowRight' );
		for ( let key = 0; key < length; key++ ) {
			await this.webIdentifierInput.press( 'Backspace' );
		}
		await expect( this.webIdentifierInput ).toHaveValue( '' );
	}

	/** One role's checkbox in the list, by the role's name ("Editor"). */
	excludedRoleCheckbox( name: string ): Locator {
		return this.excludedRolesList.getByRole( 'checkbox', { name, exact: true } );
	}

	/** The roles the list offers, in its order, with whether each is ticked. */
	async excludedRoleOptions(): Promise< Array< { role: string; checked: boolean } > > {
		const options = [];
		for ( const checkbox of await this.excludedRolesList.getByRole( 'checkbox' ).all() ) {
			options.push( {
				// The label wraps the checkbox, so its text is the role's name.
				role: ( await checkbox.evaluate( ( element ) => element.closest( 'label' )?.textContent ?? '' ) ).trim(),
				checked: await checkbox.isChecked(),
			} );
		}
		return options;
	}

	/** General tab: the "Use multiple domains" switch's checkbox, under its switch. */
	get multiDomainsCheckbox(): Locator {
		return this.page.getByRole( 'checkbox', { name: 'Use multiple domains', exact: true } );
	}

	/** General tab: the title of the "Use multiple domains" card, with its label. */
	get multiDomainsTitle(): Locator {
		return this.page.getByText( /^\s*Use multiple domains\b/ );
	}

	/** General tab: the domains table "Use multiple domains" shows while it is on. */
	get domainsTable(): Locator {
		return this.page.getByRole( 'table', { name: 'Domains' } );
	}

	/**
	 * General tab: the pill next to "Use multiple domains" that counts the
	 * domains found in the multilingual plugin ("2 domains found in Polylang").
	 */
	get domainsFoundPill(): Locator {
		return this.page.getByText( /\bfound in\b/ );
	}

	/** The domains table's column headers the admin sees, in order. */
	get domainColumns(): Locator {
		return this.domainsTable.getByRole( 'columnheader' );
	}

	/**
	 * The domains table's row headers, one per domain in order: the domain's
	 * name, then its badge, as the row shows them.
	 */
	get domainRowHeaders(): Locator {
		return this.domainsTable.getByRole( 'rowheader' );
	}

	/**
	 * The default domain's row's fields: the General tab's Web GTM ID, Server
	 * GTM container URL, Stape container identifier and Cookie Keeper, which
	 * move into that row while "Use multiple domains" is on.
	 */
	get defaultDomainRowFields(): Locator {
		// eslint-disable-next-line playwright/no-raw-locators -- no accessible name (see above); the ids are the options the fields save.
		return this.domainsTable.getByRole( 'row', { name: /\bDEFAULT\b/ } ).locator(
			'#gtm_server_side_web_container_id, #gtm_server_side_web_container_url, #gtm_server_side_web_identifier, #gtm_server_side_cookie_keeper'
		);
	}

	/** One listed domain's row of the domains table, by its host. */
	domainRow( host: string ): Locator {
		return this.domainsTable.getByRole( 'row' ).filter( { has: this.page.getByText( host, { exact: true } ) } );
	}

	/** A text field of a listed domain's row, by its column ("Web GTM ID"). */
	domainField( host: string, column: 'Web GTM ID' | 'Server GTM container URL' | 'Stape container ID' ): Locator {
		return this.domainRow( host ).getByRole( 'textbox', { name: `${ column } for ${ host }` } );
	}

	/** A listed domain's Cookie Keeper checkbox. */
	domainCookieKeeper( host: string ): Locator {
		return this.domainRow( host ).getByRole( 'checkbox', { name: `Cookie Keeper for ${ host }` } );
	}

	/** The validation messages a listed domain's row shows, in its column order. */
	domainRowErrors( host: string ): Locator {
		// eslint-disable-next-line playwright/no-raw-locators -- jQuery Validate's message is a label with no role, placed in the row by the admin script.
		return this.domainRow( host ).locator( 'label.error:visible' );
	}

	/**
	 * Why a listed domain's custom loader could not be fetched, shown under its
	 * Stape container ID, or under its Web GTM ID with the same-origin proxy on.
	 */
	domainLoaderError( host: string, column: 'Stape container ID' | 'Web GTM ID' = 'Stape container ID' ): Locator {
		return this.domainRow( host )
			.getByRole( 'cell' )
			.filter( { has: this.page.getByRole( 'textbox', { name: `${ column } for ${ host }` } ) } )
			.getByText( /Custom loader not fetched/ );
	}

	/** Whether the Proxy path answers on a domain, in its row's Same Origin cell: "Connected" or "Connection failed". */
	domainSameOriginTest( host: string ): Locator {
		return this.domainRow( host ).getByRole( 'status', { name: `Same Origin test for ${ host }` } );
	}

	/** The Same Origin card's button that tests the Proxy path, on the card and in every row of the domains table. */
	get testConnectionButton(): Locator {
		return this.page.getByRole( 'button', { name: 'Test connection' } );
	}

	/** What the Same Origin card's own test reports next to its button. */
	get testConnectionMessage(): Locator {
		// eslint-disable-next-line playwright/no-raw-locators -- the message has no role or name; its js- class is the hook the plugin's admin script writes it by.
		return this.page.locator( '.js-gtm-server-side-same-origin-message' );
	}

	/**
	 * Makes the Proxy path's test fail on every domain, as if no host
	 * answered it, until the returned function is called.
	 */
	async blockSameOriginTests(): Promise< () => Promise< void > > {
		const isTest = ( url: URL ): boolean => url.searchParams.has( 'test-uid' );
		await this.page.route( isTest, ( route ) => route.abort() );
		return () => this.page.unroute( isTest );
	}

	/** Makes `host` answer the Proxy path's test with 204 No Content, as a server that drops the body would. */
	async answerSameOriginTestsWithNoContent( host: string ): Promise< void > {
		await this.page.route(
			( url ) => url.hostname === host && url.searchParams.has( 'test-uid' ),
			( route ) => route.fulfill( { status: 204, headers: { 'Access-Control-Allow-Origin': '*' } } )
		);
	}

	/** The Delete buttons of the domains table, one per domain that left its source plugin. */
	get domainDeleteButtons(): Locator {
		return this.domainsTable.getByRole( 'button', { name: /^Delete\b/ } );
	}

	/** A listed domain's Delete button, which only a domain that left its source plugin has. */
	domainDeleteButton( host: string ): Locator {
		return this.domainRow( host ).getByRole( 'button', { name: `Delete ${ host }` } );
	}

	/** A listed domain's row header: its host and, once it left its source plugin, "No longer in <plugin>" and Delete. */
	domainRowHeader( host: string ): Locator {
		return this.domainRow( host ).getByRole( 'rowheader' );
	}

	/**
	 * Clicks a listed domain's Delete and waits for its row to leave the
	 * table. A confirmation dialog would be dismissed, as Playwright does with
	 * any dialog, and keep the row, so this fails if Delete asks first.
	 */
	async deleteDomain( host: string ): Promise< void > {
		await this.domainDeleteButton( host ).click();
		await expect( this.domainRow( host ) ).toHaveCount( 0 );
	}

	/** General tab: turns "Use multiple domains" on or off; on shows the domains table. */
	async setMultipleDomains( on: boolean ): Promise< void > {
		if ( ( await this.multiDomainsCheckbox.isChecked() ) !== on ) {
			// eslint-disable-next-line playwright/no-raw-locators -- the switch covering the checkbox is its label, which has no text to find it by.
			await this.page.locator( 'label[for="gtm_server_side_multi_domain_enable"]' ).click();
		}
		await expect( this.multiDomainsCheckbox ).toBeChecked( { checked: on } );
		await expect( this.domainsTable ).toBeVisible( { visible: on } );
	}

	/**
	 * General tab: turns the "Same-origin proxy" switch on or off. Off, the
	 * tab shows the sGTM URL, identifier and Cookie Keeper rows again.
	 */
	async setSameOriginProxy( on: boolean ): Promise< void > {
		// eslint-disable-next-line playwright/no-raw-locators -- no accessible name (see above); the id is the option the field saves.
		const checkbox = this.page.locator( '#gtm_server_side_same_origin_enable' );
		// The checkbox is a 1px transparent input under its switch, the label
		// the user clicks, which takes the click.
		if ( ( await checkbox.isChecked() ) !== on ) {
			// eslint-disable-next-line playwright/no-raw-locators -- the switch has no text or accessible name; it is the label of the field above.
			await this.page.locator( 'label[for="gtm_server_side_same_origin_enable"]' ).click();
		}
		await expect( checkbox ).toBeChecked( { checked: on } );
		await expect( this.webContainerUrlInput ).toBeVisible( { visible: ! on } );
	}
}

/** What clickSave() leaves on the page's window until it reloads. */
type SamePageMarker = Window & { gtmE2eSamePage?: boolean };

/** jQuery with the jQuery Validate plugin the settings page loads. */
type JQueryValid = ( element: Element ) => { valid: () => boolean };
