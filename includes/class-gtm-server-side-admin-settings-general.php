<?php
/**
 * Admin settings, tab: General.
 *
 * @package    GTM_Server_Side
 * @subpackage GTM_Server_Side/includes
 * @since      2.0.0
 */

defined( 'ABSPATH' ) || exit;

/**
 * Admin settings, tab: General.
 */
class GTM_Server_Side_Admin_Settings_General {
	/**
	 * Id of the block that holds the "Wait for marketing consent" option.
	 */
	const WAIT_FOR_CONSENT_BLOCK = 'gtm-server-side-wait-for-marketing-consent';

	/**
	 * Tab.
	 *
	 * @return void
	 */
	public static function tab() {

		$placement = GTM_Server_Side_Helpers::get_option( GTM_SERVER_SIDE_FIELD_PLACEMENT );
		add_settings_section(
			GTM_SERVER_SIDE_ADMIN_GROUP_GENERAL,
			__( 'General', 'gtm-server-side' ),
			function() use ( $placement ) {
				if ( GTM_SERVER_SIDE_FIELD_PLACEMENT_VALUE_PLUGIN === $placement ) {
					echo '<input
						type="hidden"
						id="' . esc_attr( GTM_SERVER_SIDE_FIELD_PLACEMENT . '-' . GTM_SERVER_SIDE_FIELD_PLACEMENT_VALUE_PLUGIN ) . '"
						name="' . esc_attr( GTM_SERVER_SIDE_FIELD_PLACEMENT ) . '"
						value="' . esc_attr( GTM_SERVER_SIDE_FIELD_PLACEMENT_VALUE_PLUGIN ) . '">';
				}

				self::render_same_origin_card();
				self::render_multi_domain_card();
			},
			GTM_SERVER_SIDE_ADMIN_SLUG
		);

		register_setting(
			GTM_SERVER_SIDE_ADMIN_GROUP,
			GTM_SERVER_SIDE_FIELD_PLACEMENT,
			array(
				'sanitize_callback' => function( $value ) {
					$allows = array(
						GTM_SERVER_SIDE_FIELD_PLACEMENT_VALUE_CODE,
						GTM_SERVER_SIDE_FIELD_PLACEMENT_VALUE_PLUGIN,
						GTM_SERVER_SIDE_FIELD_PLACEMENT_VALUE_DISABLE,
						GTM_SERVER_SIDE_FIELD_PLACEMENT_VALUE_GTM_CONSENT,
					);
					return in_array( $value, $allows, true ) ? $value : GTM_SERVER_SIDE_FIELD_PLACEMENT_VALUE_CODE;
				},
			)
		);

		$field_placement    = GTM_SERVER_SIDE_FIELD_PLACEMENT . '-tmp';
		$allowed_placements = array(
			GTM_SERVER_SIDE_FIELD_PLACEMENT_VALUE_CODE,
			GTM_SERVER_SIDE_FIELD_PLACEMENT_VALUE_DISABLE,
			GTM_SERVER_SIDE_FIELD_PLACEMENT_VALUE_GTM_CONSENT,
		);
		if ( in_array( $placement, $allowed_placements, true ) ) {
			$field_placement = GTM_SERVER_SIDE_FIELD_PLACEMENT;
		}

		add_settings_field(
			GTM_SERVER_SIDE_FIELD_PLACEMENT . '-' . GTM_SERVER_SIDE_FIELD_PLACEMENT_VALUE_CODE,
			__( 'Add web GTM script onto every page of your website', 'gtm-server-side' ),
			function() use ( $placement, $field_placement ) {
				echo '<input
					type="radio"
					id="' . esc_attr( GTM_SERVER_SIDE_FIELD_PLACEMENT . '-' . GTM_SERVER_SIDE_FIELD_PLACEMENT_VALUE_CODE ) . '"
					class="js-' . esc_attr( GTM_SERVER_SIDE_FIELD_PLACEMENT ) . '"
					name="' . esc_attr( $field_placement ) . '"
					' . checked( $placement, GTM_SERVER_SIDE_FIELD_PLACEMENT_VALUE_CODE, false ) . '
					value="' . esc_attr( GTM_SERVER_SIDE_FIELD_PLACEMENT_VALUE_CODE ) . '">';
				esc_html_e( 'Select this option if you want to embed the web GTM snippet code onto every page of your website.', 'gtm-server-side' );
			},
			GTM_SERVER_SIDE_ADMIN_SLUG,
			GTM_SERVER_SIDE_ADMIN_GROUP_GENERAL
		);
		/* phpcs:ignore Squiz.Commenting.BlockComment.NoCapital *
		add_settings_field(
			GTM_SERVER_SIDE_FIELD_PLACEMENT . '-' . GTM_SERVER_SIDE_FIELD_PLACEMENT_VALUE_PLUGIN,
			__( 'Update existing web GTM script', 'gtm-server-side' ),
			function() use ( $placement ) {
				echo '<input
					type="radio"
					id="' . esc_attr( GTM_SERVER_SIDE_FIELD_PLACEMENT . '-' . GTM_SERVER_SIDE_FIELD_PLACEMENT_VALUE_PLUGIN ) . '"
					class="js-' . esc_attr( GTM_SERVER_SIDE_FIELD_PLACEMENT ) . '"
					name="' . esc_attr( GTM_SERVER_SIDE_FIELD_PLACEMENT ) . '"
					' . checked( $placement, GTM_SERVER_SIDE_FIELD_PLACEMENT_VALUE_PLUGIN, false ) . '
					' . ( GTM_Server_Side_Helpers::is_plugin_gtm4wp_enabled() ? '' : 'disabled' ) . '
					value="' . esc_attr( GTM_SERVER_SIDE_FIELD_PLACEMENT_VALUE_PLUGIN ) . '">';
				esc_html_e( 'Use this option if you require or have already inserted the web GTM container code manually or through another plugin. In this case GTM Server Side plugin will not add web GTM code onto your website, it will only modify the existing GTM code. This selection becomes available only if the web GTM script has been successfully found on your website.', 'gtm-server-side' );
			},
			GTM_SERVER_SIDE_ADMIN_SLUG,
			GTM_SERVER_SIDE_ADMIN_GROUP_GENERAL
		);
		/**/
		add_settings_field(
			GTM_SERVER_SIDE_FIELD_PLACEMENT . '-' . GTM_SERVER_SIDE_FIELD_PLACEMENT_VALUE_GTM_CONSENT,
			__( 'Load GTM with consent', 'gtm-server-side' ),
			function() use ( $placement, $field_placement ) {
				echo '<input
					type="radio"
					id="' . esc_attr( GTM_SERVER_SIDE_FIELD_PLACEMENT . '-' . GTM_SERVER_SIDE_FIELD_PLACEMENT_VALUE_GTM_CONSENT ) . '"
					class="js-' . esc_attr( GTM_SERVER_SIDE_FIELD_PLACEMENT ) . '"
					name="' . esc_attr( $field_placement ) . '"
					' . checked( $placement, GTM_SERVER_SIDE_FIELD_PLACEMENT_VALUE_GTM_CONSENT, false ) . '
					value="' . esc_attr( GTM_SERVER_SIDE_FIELD_PLACEMENT_VALUE_GTM_CONSENT ) . '">';
					esc_html_e( 'Select this option if you want GTM not to execute until the visitor consent management platform (CMP) grants ad_storage or analytics_storage consent.', 'gtm-server-side' );
			},
			GTM_SERVER_SIDE_ADMIN_SLUG,
			GTM_SERVER_SIDE_ADMIN_GROUP_GENERAL
		);

		register_setting(
			GTM_SERVER_SIDE_ADMIN_GROUP,
			GTM_SERVER_SIDE_FIELD_GTM_EXCLUDE_ROLES,
			array(
				'sanitize_callback' => 'GTM_Server_Side_Helpers::sanitize_bool',
			)
		);
		register_setting(
			GTM_SERVER_SIDE_ADMIN_GROUP,
			GTM_SERVER_SIDE_FIELD_GTM_EXCLUDE_LIST_ROLES,
			array(
				'sanitize_callback' => function( $value ) {
					if ( ! is_array( $value ) ) {
						return array();
					}
					return array_map( 'sanitize_key', $value );
				},
			)
		);
		add_settings_field(
			GTM_SERVER_SIDE_FIELD_GTM_EXCLUDE_ROLES,
			__( 'Exclude GTM for user roles', 'gtm-server-side' ),
			function() {
				echo '<div class="gtm-server-side-gtm-exclude-roles">';
				echo '<input
					type="checkbox"
					id="' . esc_attr( GTM_SERVER_SIDE_FIELD_GTM_EXCLUDE_ROLES ) . '"
					class="js-' . esc_attr( GTM_SERVER_SIDE_FIELD_GTM_EXCLUDE_ROLES ) . '"
					name="' . esc_attr( GTM_SERVER_SIDE_FIELD_GTM_EXCLUDE_ROLES ) . '"
					' . checked( GTM_Server_Side_Helpers::get_option( GTM_SERVER_SIDE_FIELD_GTM_EXCLUDE_ROLES ), GTM_SERVER_SIDE_FIELD_VALUE_YES, false ) . '
					value="yes">';
					esc_html_e( 'Select this option to prevent GTM from loading for specific logged-in user roles.', 'gtm-server-side' );

				if ( function_exists( 'wp_roles' ) ) {
					$roles         = wp_roles()->roles;
					$exclude_roles = GTM_Server_Side_Helpers::get_gtm_exclude_list_roles();

					echo '<div class="js-gtm-server-side-gtm-exclude-roles-block">';
					foreach ( $roles as $role_key => $role ) {
						echo '<br><label><input
							type="checkbox"
							class="js-' . esc_attr( GTM_SERVER_SIDE_FIELD_GTM_EXCLUDE_LIST_ROLES ) . '"
							name="' . esc_attr( GTM_SERVER_SIDE_FIELD_GTM_EXCLUDE_LIST_ROLES ) . '[]"
							' . checked( in_array( $role_key, $exclude_roles, true ), true, false ) . '
							value="' . esc_attr( $role_key ) . '"
						> ' . esc_html( $role['name'] ) . '</label>';
					}
					echo '</div>';
				}
				echo '<span class="js-gtm-server-side-gtm-exclude-roles-message"></span>';
				echo '</div>';
			},
			GTM_SERVER_SIDE_ADMIN_SLUG,
			GTM_SERVER_SIDE_ADMIN_GROUP_GENERAL
		);

		add_settings_field(
			GTM_SERVER_SIDE_FIELD_PLACEMENT . '-' . GTM_SERVER_SIDE_FIELD_PLACEMENT_VALUE_DISABLE,
			__( 'Disable', 'gtm-server-side' ),
			function() use ( $placement, $field_placement ) {
				echo '<input
					type="radio"
					id="' . esc_attr( GTM_SERVER_SIDE_FIELD_PLACEMENT . '-' . GTM_SERVER_SIDE_FIELD_PLACEMENT_VALUE_DISABLE ) . '"
					class="js-' . esc_attr( GTM_SERVER_SIDE_FIELD_PLACEMENT ) . '"
					name="' . esc_attr( $field_placement ) . '"
					' . checked( $placement, GTM_SERVER_SIDE_FIELD_PLACEMENT_VALUE_DISABLE, false ) . '
					value="' . esc_attr( GTM_SERVER_SIDE_FIELD_PLACEMENT_VALUE_DISABLE ) . '">';
					esc_html_e( 'Use this option if you do not want to insert web GTM snippet code onto your website.', 'gtm-server-side' );
			},
			GTM_SERVER_SIDE_ADMIN_SLUG,
			GTM_SERVER_SIDE_ADMIN_GROUP_GENERAL
		);

		register_setting(
			GTM_SERVER_SIDE_ADMIN_GROUP,
			GTM_SERVER_SIDE_FIELD_WEB_CONTAINER_ID,
			array(
				'sanitize_callback' => function( $value ) {
					$placements_with_gtm = array(
						GTM_SERVER_SIDE_FIELD_PLACEMENT_VALUE_CODE,
						GTM_SERVER_SIDE_FIELD_PLACEMENT_VALUE_PLUGIN,
						GTM_SERVER_SIDE_FIELD_PLACEMENT_VALUE_GTM_CONSENT,
					);
					// options.php saves in registration order, so this is the placement submitted with the ID.
					$placement = GTM_Server_Side_Helpers::get_option_container_placement();
					if ( '' === trim( (string) $value ) && in_array( $placement, $placements_with_gtm, true ) ) {
						add_settings_error(
							GTM_SERVER_SIDE_FIELD_WEB_CONTAINER_ID,
							'gtm_server_side_web_container_id_required',
							__( 'Web Google Tag Manager ID: This field is required.', 'gtm-server-side' )
						);
						return GTM_Server_Side_Helpers::get_raw_gtm_container_id();
					}
					return $value;
				},
			)
		);
		add_settings_field(
			GTM_SERVER_SIDE_FIELD_WEB_CONTAINER_ID,
			__( 'Web Google Tag Manager ID', 'gtm-server-side' ),
			function() {
				echo '<input
					type="text"
					id="' . esc_attr( GTM_SERVER_SIDE_FIELD_WEB_CONTAINER_ID ) . '"
					name="' . esc_attr( GTM_SERVER_SIDE_FIELD_WEB_CONTAINER_ID ) . '"
					pattern="GTM-.*"
					value="' . esc_attr( GTM_Server_Side_Helpers::get_option( GTM_SERVER_SIDE_FIELD_WEB_CONTAINER_ID ) ) . '">';
				echo '<br>';
				esc_html_e( 'Enter the WEB Google Tag Manager ID, should be formatted as "GTM-XXXXXX".', 'gtm-server-side' ); //phpcs:ignore WordPress.Security.EscapeOutput.UnsafePrintingFunction
			},
			GTM_SERVER_SIDE_ADMIN_SLUG,
			GTM_SERVER_SIDE_ADMIN_GROUP_GENERAL,
			array( 'class' => 'js-gtm-server-side-web-container-id-row js-gtm-server-side-per-domain-field' )
		);

		register_setting(
			GTM_SERVER_SIDE_ADMIN_GROUP,
			GTM_SERVER_SIDE_FIELD_SAME_ORIGIN_ENABLE,
			array(
				'sanitize_callback' => 'GTM_Server_Side_Helpers::sanitize_bool',
			)
		);

		register_setting( GTM_SERVER_SIDE_ADMIN_GROUP, GTM_SERVER_SIDE_FIELD_WEB_CONTAINER_URL );
		add_settings_field(
			GTM_SERVER_SIDE_FIELD_WEB_CONTAINER_URL,
			__( 'Server GTM container URL', 'gtm-server-side' ),
			function() {
				echo '<input
					type="text"
					pattern="https://.*"
					id="' . esc_attr( GTM_SERVER_SIDE_FIELD_WEB_CONTAINER_URL ) . '"
					name="' . esc_attr( GTM_SERVER_SIDE_FIELD_WEB_CONTAINER_URL ) . '"
					value="' . esc_attr( GTM_Server_Side_Helpers::get_option( GTM_SERVER_SIDE_FIELD_WEB_CONTAINER_URL ) ) . '">';
				echo '<br>';
				printf(
					__( 'If you use <a href="%s" target="_blank">stape.io sGTM hosting</a> you can find sGTM container URL following <a href="%s" target="_blank">this guide</a>. Otherwise you can find sGTM container URL in the <a href="%s" target="_blank">container settings</a>.', 'gtm-server-side' ), // phpcs:ignore
					'https://stape.io/gtm-server-hosting',
					'https://help.stape.io/hc/en-us/articles/6080905799453-Find-server-container-URL-for-sGTM-container',
					'https://developers.google.com/tag-platform/tag-manager/server-side/app-engine-setup#4_add_the_server_url_to_google_tag_manager'
				);
			},
			GTM_SERVER_SIDE_ADMIN_SLUG,
			GTM_SERVER_SIDE_ADMIN_GROUP_GENERAL,
			array( 'class' => 'js-gtm-server-side-alternative-scenario js-gtm-server-side-per-domain-field' )
		);

		register_setting( GTM_SERVER_SIDE_ADMIN_GROUP, GTM_SERVER_SIDE_FIELD_WEB_IDENTIFIER );
		add_settings_field(
			GTM_SERVER_SIDE_FIELD_WEB_IDENTIFIER,
			__( 'Stape container identifier', 'gtm-server-side' ),
			function() {
				echo '<input
					type="text"
					id="' . esc_attr( GTM_SERVER_SIDE_FIELD_WEB_IDENTIFIER ) . '"
					class="js-' . esc_attr( GTM_SERVER_SIDE_FIELD_WEB_IDENTIFIER ) . '"
					name="' . esc_attr( GTM_SERVER_SIDE_FIELD_WEB_IDENTIFIER ) . '"
					value="' . esc_attr( GTM_Server_Side_Helpers::get_option( GTM_SERVER_SIDE_FIELD_WEB_IDENTIFIER ) ) . '">';
				echo '<br>';
				printf(
					__( 'Follow <a href="%s" target="_blank">this guide</a> to find stape container identifier. Stape container identifier is used to activate <a href="%s" target="_blank">custom loader</a> for your web Google Tag Manager script. Custom loader helps to improve the <a href="%s" target="_blank">accuracy of conversion tracking</a>. This feature is available only if you use <a href="%s" target="_blank">stape.io sGTM hosting</a> and enabled <a href="%s" target="_blank">Custom Loader power up</a>.','gtm-server-side' ), //phpcs:ignore
					'https://help.stape.io/hc/en-us/articles/9697466601373-How-to-find-the-Stape-container-identifier',
					'https://stape.io/solutions/custom-gtm-loader',
					'https://stape.io/blog/avoiding-google-tag-manager-blocking-by-adblockers',
					'https://stape.io/gtm-server-hosting',
					'https://help.stape.io/hc/en-us/articles/6080917962397-Set-up-custom-web-GTM-loader',
				);
			},
			GTM_SERVER_SIDE_ADMIN_SLUG,
			GTM_SERVER_SIDE_ADMIN_GROUP_GENERAL,
			array( 'class' => 'js-gtm-server-side-alternative-scenario js-gtm-server-side-per-domain-field' )
		);

		register_setting(
			GTM_SERVER_SIDE_ADMIN_GROUP,
			GTM_SERVER_SIDE_FIELD_SAME_ORIGIN_PATH,
			array(
				'sanitize_callback' => 'GTM_Server_Side_Helpers::sanitize_same_origin_path',
			)
		);

		register_setting(
			GTM_SERVER_SIDE_ADMIN_GROUP,
			GTM_SERVER_SIDE_FIELD_SAME_ORIGIN_API_KEY,
			array(
				'sanitize_callback' => 'sanitize_text_field',
			)
		);

		GTM_Server_Side_Domain_Rows::register_settings();

		register_setting(
			GTM_SERVER_SIDE_ADMIN_GROUP,
			GTM_SERVER_SIDE_FIELD_COOKIE_KEEPER,
			array(
				'sanitize_callback' => 'GTM_Server_Side_Helpers::sanitize_bool',
			)
		);
		register_setting(
			GTM_SERVER_SIDE_ADMIN_GROUP,
			GTM_SERVER_SIDE_FIELD_WAIT_FOR_MARKETING_CONSENT,
			array(
				'sanitize_callback' => 'GTM_Server_Side_Helpers::sanitize_bool',
			)
		);
		add_settings_field(
			GTM_SERVER_SIDE_FIELD_COOKIE_KEEPER,
			__( 'Cookie Keeper', 'gtm-server-side' ),
			function() {
				echo '<input
					type="checkbox"
					id="' . esc_attr( GTM_SERVER_SIDE_FIELD_COOKIE_KEEPER ) . '"
					name="' . esc_attr( GTM_SERVER_SIDE_FIELD_COOKIE_KEEPER ) . '"
					' . checked( GTM_Server_Side_Helpers::get_option( GTM_SERVER_SIDE_FIELD_COOKIE_KEEPER ), GTM_SERVER_SIDE_FIELD_VALUE_YES, false ) . '
					value="yes">';
				echo '<br>';
				printf(
					__( 'Cookie Keeper is used to <a href="%s" target="_blank">prolong cookie lifetime</a> in Safari and other browsers with ITP. This option available only if you use <a href="%s" target="_blank">stape.io sGTM hosting</a> and set up <a href="%s" target="_blank">Cookie Keeper power up</a>.', 'gtm-server-side' ), //phpcs:ignore
					'https://stape.io/blog/increase-first-party-cookie-lifetime-set-by-a-third-party-ip',
					'https://stape.io/gtm-server-hosting',
					'https://stape.io/blog/increase-first-party-cookie-lifetime-set-by-a-third-party-ip#how-cookie-keeper-works'
				);
				self::render_wait_for_marketing_consent();
			},
			GTM_SERVER_SIDE_ADMIN_SLUG,
			GTM_SERVER_SIDE_ADMIN_GROUP_GENERAL,
			array( 'class' => 'js-gtm-server-side-alternative-scenario js-gtm-server-side-per-domain-field' )
		);
	}

	/**
	 * Render the "Wait for marketing consent" option of Cookie Keeper. The admin
	 * script moves it under the domains table while "Use multiple domains" is on.
	 *
	 * @return void
	 */
	private static function render_wait_for_marketing_consent() {
		$field = GTM_SERVER_SIDE_FIELD_WAIT_FOR_MARKETING_CONSENT;
		?>
		<div id="<?php echo esc_attr( self::WAIT_FOR_CONSENT_BLOCK ); ?>">
			<label>
				<input
					type="checkbox"
					id="<?php echo esc_attr( $field ); ?>"
					name="<?php echo esc_attr( $field ); ?>"
					<?php checked( GTM_Server_Side_Helpers::get_option( $field ), GTM_SERVER_SIDE_FIELD_VALUE_YES ); ?>
					value="yes">
				<?php esc_html_e( 'Wait for marketing consent', 'gtm-server-side' ); ?>
			</label>
			<p class="description">
				<?php
				echo wp_kses(
					sprintf(
						/* translators: %s: URL of the Stape CMP documentation. */
						__( 'Set the Cookie Keeper cookie (_sbp) only after Google Consent Mode grants ad_storage. If the visitor denies or withdraws this consent, _sbp is deleted. Needs a consent banner (CMP) that sends Google Consent Mode, for example <a href="%s" target="_blank">Stape CMP</a> with Google Consent Mode v2 turned on. On pages without Google Consent Mode, _sbp is set as before.', 'gtm-server-side' ),
						'https://stape.io/helpdesk/documentation/consent-management-platform-overview'
					),
					array(
						'a' => array(
							'href'   => array(),
							'target' => array(),
						),
					)
				);
				?>
			</p>
		</div>
		<?php
	}

	/**
	 * Render the same-origin proxy card shown at the top of the General tab.
	 *
	 * @return void
	 */
	public static function render_same_origin_card() {
		$toggle_id = GTM_SERVER_SIDE_FIELD_SAME_ORIGIN_ENABLE;
		?>
		<div class="gtm-so-card">
			<table class="form-table gtm-so-card-table" role="presentation">
				<tbody>
					<tr class="gtm-so-toggle-row">
						<th scope="row">
							<?php esc_html_e( 'Same-origin proxy', 'gtm-server-side' ); ?>
						</th>
						<td>
							<span class="gtm-so-toggle-wrap">
								<input
									type="checkbox"
									class="gtm-so-input"
									id="<?php echo esc_attr( $toggle_id ); ?>"
									name="<?php echo esc_attr( $toggle_id ); ?>"
									<?php checked( GTM_Server_Side_Helpers::get_option( $toggle_id ), GTM_SERVER_SIDE_FIELD_VALUE_YES ); ?>
									aria-label="<?php esc_attr_e( 'Use the same-origin proxy', 'gtm-server-side' ); ?>"
									value="yes">
								<label class="gtm-so-switch" for="<?php echo esc_attr( $toggle_id ); ?>"><span class="gtm-so-slider"></span></label>
								<span class="gtm-so-state"></span>
							</span>
							<p class="gtm-so-desc">
								<?php
								echo wp_kses(
									__( 'The GTM loader is served from Stape through <strong>your own WordPress server</strong>, so it loads first-party. The proxying runs on infrastructure you control, and its load scales with your traffic.', 'gtm-server-side' ),
									array( 'strong' => array() )
								);
								?>
							</p>
						</td>
					</tr>
					<tr class="gtm-so-webid-anchor" style="display:none"><td></td></tr>
					<tr class="gtm-server-side-same-origin-field">
						<th scope="row"><?php esc_html_e( 'Proxy path', 'gtm-server-side' ); ?></th>
						<td>
							<input
								type="text"
								id="<?php echo esc_attr( GTM_SERVER_SIDE_FIELD_SAME_ORIGIN_PATH ); ?>"
								name="<?php echo esc_attr( GTM_SERVER_SIDE_FIELD_SAME_ORIGIN_PATH ); ?>"
								pattern="/.+"
								value="<?php echo esc_attr( GTM_Server_Side_Helpers::get_option( GTM_SERVER_SIDE_FIELD_SAME_ORIGIN_PATH ) ); ?>">
							<button type="button" class="button js-gtm-server-side-test-same-origin" disabled><?php esc_html_e( 'Test connection', 'gtm-server-side' ); ?></button>
							<span class="js-gtm-server-side-same-origin-message"></span>
							<br>
							<?php esc_html_e( 'The path on this domain that requests are proxied through. Must start with a slash. Save settings before testing.', 'gtm-server-side' ); ?>
							<?php if ( GTM_Server_Side_Helpers::is_same_origin_path_active() ) : ?>
							<div class="gtm-so-status js-gtm-so-status" aria-live="polite">
								<p class="gtm-so-checking js-gtm-so-checking">
									<span class="spinner is-active"></span>
									<?php esc_html_e( 'Checking proxy status…', 'gtm-server-side' ); ?>
								</p>
								<div class="gtm-so-notice js-gtm-so-notice" hidden>
									<?php
									$same_origin_url_html = sprintf(
										'<span class="gtm-copy"><code>%1$s</code><button type="button" class="copy-button js-gtm-copy" aria-label="%2$s"><span class="dashicons dashicons-admin-page" aria-hidden="true"></span><span class="copy-tooltip" aria-hidden="true">%3$s</span></button></span>',
										esc_html( GTM_Server_Side_Helpers::get_same_origin_url() ),
										esc_attr__( 'Copy URL to clipboard', 'gtm-server-side' ),
										esc_html__( 'Copied!', 'gtm-server-side' )
									);
									echo wp_kses(
										sprintf(
											__( '%s is now configured as reverse proxy for your Stape container. You can now use it as <code>server_container_url</code> in your web GTM.', 'gtm-server-side' ),
											$same_origin_url_html
										),
										array(
											'code'   => array(),
											'span'   => array(
												'class'       => array(),
												'aria-hidden' => array(),
											),
											'button' => array(
												'type'       => array(),
												'class'      => array(),
												'aria-label' => array(),
											),
										)
									);
									?>
								</div>
							</div>
							<?php endif; ?>
							<?php if ( GTM_Server_Side_Helpers::has_same_origin_settings() && ! GTM_Server_Side_Helpers::has_gtm_custom_loader_from_api() ) : ?>
							<div class="notice notice-warning inline gtm-so-loader-error">
								<p>
									<?php esc_html_e( 'The GTM loader could not be fetched from Stape, so GTM loads from googletagmanager.com instead of the proxy path. The plugin retries every 3 hours.', 'gtm-server-side' ); ?>
									<?php $loader_error = GTM_Server_Side_Helpers::get_gtm_custom_loader_error(); ?>
									<?php if ( '' !== $loader_error ) : ?>
									<br>
									<?php
									/* translators: %s: error returned when fetching the loader. */
									echo esc_html( sprintf( __( 'Reason: %s', 'gtm-server-side' ), $loader_error ) );
									?>
									<?php endif; ?>
								</p>
							</div>
							<?php endif; ?>
						</td>
					</tr>
					<tr class="gtm-server-side-same-origin-field">
						<th scope="row"><?php esc_html_e( 'Container API key', 'gtm-server-side' ); ?></th>
						<td>
							<input
								type="text"
								id="<?php echo esc_attr( GTM_SERVER_SIDE_FIELD_SAME_ORIGIN_API_KEY ); ?>"
								name="<?php echo esc_attr( GTM_SERVER_SIDE_FIELD_SAME_ORIGIN_API_KEY ); ?>"
								value="<?php echo esc_attr( GTM_Server_Side_Helpers::get_option( GTM_SERVER_SIDE_FIELD_SAME_ORIGIN_API_KEY ) ); ?>">
							<br>
							<?php
							echo wp_kses(
								__( 'Paste your container API key, found under <a href="https://app.stape.io" target="_blank">Stape container settings</a> — <strong>not the container identifier</strong>.', 'gtm-server-side' ),
								array(
									'a'      => array(
										'href'   => array(),
										'target' => array(),
									),
									'strong' => array(),
								)
							);
							?>
						</td>
					</tr>
				</tbody>
			</table>
		</div>
		<?php
	}

	/**
	 * Render the "Use multiple domains" card, right under the same-origin card.
	 *
	 * @return void
	 */
	public static function render_multi_domain_card() {
		$toggle_id = GTM_SERVER_SIDE_FIELD_MULTI_DOMAIN_ENABLE;
		$rows      = GTM_Server_Side_Domain_Rows::listed();
		ksort( $rows );
		// Another domain's answer is readable from here only while the toggle is stored.
		$can_test        = GTM_Server_Side_Helpers::is_same_origin_path_active() && GTM_SERVER_SIDE_FIELD_VALUE_YES === GTM_Server_Side_Helpers::get_option( $toggle_id );
		$same_origin_url = $can_test ? self::stored_same_origin_url() : '';
		$main_domain     = GTM_Server_Side_Domain_Rows::main_domain();
		?>
		<div class="gtm-so-card gtm-md-card">
			<table class="form-table gtm-so-card-table" role="presentation">
				<tbody>
					<tr class="gtm-so-toggle-row">
						<th scope="row">
							<?php esc_html_e( 'Use multiple domains', 'gtm-server-side' ); ?>
							<span class="gtm-label-beta"><?php esc_html_e( 'Beta', 'gtm-server-side' ); ?></span>
						</th>
						<td>
							<span class="gtm-so-toggle-wrap">
								<input
									type="checkbox"
									class="gtm-so-input"
									id="<?php echo esc_attr( $toggle_id ); ?>"
									name="<?php echo esc_attr( $toggle_id ); ?>"
									aria-label="<?php esc_attr_e( 'Use multiple domains', 'gtm-server-side' ); ?>"
									<?php checked( GTM_Server_Side_Helpers::get_option( $toggle_id ), GTM_SERVER_SIDE_FIELD_VALUE_YES ); ?>
									value="yes">
								<label class="gtm-so-switch" for="<?php echo esc_attr( $toggle_id ); ?>"><span class="gtm-so-slider"></span></label>
								<span class="gtm-so-state"></span>
								<span class="gtm-md-pill"><?php echo esc_html( self::domains_found_text( $rows ) ); ?></span>
							</span>
							<p class="gtm-so-desc">
								<?php esc_html_e( 'Configure GTM separately for each domain. Domains are listed automatically from WPML, Polylang or TranslatePress. When off, all domains use the default setup.', 'gtm-server-side' ); ?>
							</p>
						</td>
					</tr>
				</tbody>
			</table>
			<div class="gtm-md-domains">
				<table class="widefat gtm-md-table" aria-label="<?php esc_attr_e( 'Domains', 'gtm-server-side' ); ?>">
					<thead>
						<tr>
							<th scope="col"><?php esc_html_e( 'Domain', 'gtm-server-side' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Web GTM ID', 'gtm-server-side' ); ?></th>
							<th scope="col" class="gtm-md-col-direct"><?php esc_html_e( 'Server GTM container URL', 'gtm-server-side' ); ?></th>
							<th scope="col" class="gtm-md-col-direct"><?php esc_html_e( 'Stape container ID', 'gtm-server-side' ); ?></th>
							<th scope="col" class="gtm-md-col-direct">
								<?php esc_html_e( 'Cookie Keeper', 'gtm-server-side' ); ?>
								<span class="dashicons dashicons-info-outline gtm-md-info" title="<?php esc_attr_e( 'Needs the domain\'s own Server GTM container URL and Stape container ID.', 'gtm-server-side' ); ?>"></span>
							</th>
							<th scope="col" class="gtm-md-col-same-origin"><?php esc_html_e( 'Same Origin', 'gtm-server-side' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<tr class="gtm-md-row-default">
							<th scope="row">
								<span class="gtm-md-domain"><?php echo esc_html( $main_domain ); ?></span>
								<span class="gtm-md-badge"><?php esc_html_e( 'DEFAULT', 'gtm-server-side' ); ?></span>
							</th>
							<td class="js-gtm-md-default-slot" data-field="<?php echo esc_attr( GTM_SERVER_SIDE_FIELD_WEB_CONTAINER_ID ); ?>" data-placeholder="GTM-XXXXXXX"></td>
							<td class="gtm-md-col-direct js-gtm-md-default-slot" data-field="<?php echo esc_attr( GTM_SERVER_SIDE_FIELD_WEB_CONTAINER_URL ); ?>" data-placeholder="https://sgtm.example.fr"></td>
							<td class="gtm-md-col-direct js-gtm-md-default-slot" data-field="<?php echo esc_attr( GTM_SERVER_SIDE_FIELD_WEB_IDENTIFIER ); ?>" data-placeholder="<?php esc_attr_e( 'Stape container ID', 'gtm-server-side' ); ?>"></td>
							<td class="gtm-md-col-direct js-gtm-md-default-slot" data-field="<?php echo esc_attr( GTM_SERVER_SIDE_FIELD_COOKIE_KEEPER ); ?>"></td>
							<?php self::render_same_origin_cell( $main_domain, '' === $same_origin_url ? '' : GTM_Server_Side_Domain_Rows::url_on( $main_domain, $same_origin_url ) ); ?>
						</tr>
						<?php foreach ( $rows as $host => $row ) : ?>
							<?php self::render_domain_row( $host, $row, '' === $same_origin_url ? '' : GTM_Server_Side_Domain_Rows::url_on( $host, $same_origin_url ) ); ?>
						<?php endforeach; ?>
					</tbody>
				</table>
				<p class="description"><?php esc_html_e( 'Not set up: this domain falls back to the default setup.', 'gtm-server-side' ); ?></p>
				<p class="description"><?php esc_html_e( 'Cookie Keeper: extends first-party cookie lifetime for this domain. Requires Stape Cookie Keeper power-up, and the domain\'s own server URL and Stape container ID.', 'gtm-server-side' ); ?></p>
				<div class="js-gtm-server-side-alternative-scenario js-gtm-md-default-slot" data-field="<?php echo esc_attr( self::WAIT_FOR_CONSENT_BLOCK ); ?>"></div>
			</div>
		</div>
		<?php
	}

	/**
	 * The Same Origin URL on the main domain, from the stored Site Address:
	 * home_url() may be filtered by a multilingual plugin to another host,
	 * scheme or port. The scheme follows wp-admin's, as home_url()'s does.
	 *
	 * @return string
	 */
	private static function stored_same_origin_url() {
		$home = untrailingslashit( (string) get_option( 'home' ) );
		return set_url_scheme( $home . GTM_Server_Side_Helpers::get_same_origin_path(), is_ssl() ? 'https' : (string) wp_parse_url( $home, PHP_URL_SCHEME ) );
	}

	/**
	 * Render one listed domain's row of the domains table.
	 *
	 * @param string $host            The row's host.
	 * @param array  $row             The row, from GTM_Server_Side_Domain_Rows::listed().
	 * @param string $same_origin_url The Same Origin URL on the row's host, empty while it can't be tested.
	 * @return void
	 */
	private static function render_domain_row( $host, $row, $same_origin_url ) {
		$name        = GTM_SERVER_SIDE_FIELD_DOMAINS . '[' . $host . ']';
		$has_left    = GTM_Server_Side_Domain_Rows::has_left_source( $host );
		$same_origin = GTM_Server_Side_Helpers::is_enable_same_origin();
		?>
		<tr class="js-gtm-md-row">
			<th scope="row">
				<span class="gtm-md-domain"><?php echo esc_html( $host ); ?></span>
				<?php if ( $has_left ) : ?>
					<span class="gtm-md-note gtm-md-note-left">
						<?php
						/* translators: %s: the multilingual plugin the domain came from, such as WPML. */
						echo esc_html( sprintf( __( 'No longer in %s', 'gtm-server-side' ), self::source_label( $row['source'] ) ) );
						?>
					</span>
					<button
						type="button"
						class="button-link button-link-delete gtm-md-delete js-gtm-md-delete"
						data-name="<?php echo esc_attr( $name . '[' . GTM_Server_Side_Domain_Rows::DELETE_FIELD . ']' ); ?>"
						<?php /* translators: %s: domain. */ ?>
						aria-label="<?php echo esc_attr( sprintf( __( 'Delete %s', 'gtm-server-side' ), $host ) ); ?>"><?php esc_html_e( 'Delete', 'gtm-server-side' ); ?></button>
				<?php endif; ?>
			</th>
			<td>
				<input
					type="text"
					class="js-gtm-md-field js-gtm-md-web-container-id"
					name="<?php echo esc_attr( $name . '[web_container_id]' ); ?>"
					<?php /* translators: %s: domain. */ ?>
					aria-label="<?php echo esc_attr( sprintf( __( 'Web GTM ID for %s', 'gtm-server-side' ), $host ) ); ?>"
					placeholder="GTM-XXXXXXX"
					value="<?php echo esc_attr( $row['web_container_id'] ); ?>">
				<?php foreach ( GTM_Server_Side_Domain_Rows::errors_for( $host ) as $message ) : ?>
					<p class="error gtm-md-row-error"><?php echo esc_html( $message ); ?></p>
				<?php endforeach; ?>
				<?php
				// Same Origin hides the Stape container ID column, whose cell shows the error otherwise.
				if ( $same_origin ) {
					self::render_loader_error( $host );
				}
				?>
			</td>
			<td class="gtm-md-col-direct">
				<input
					type="text"
					class="js-gtm-md-field js-gtm-md-web-container-url"
					name="<?php echo esc_attr( $name . '[web_container_url]' ); ?>"
					<?php /* translators: %s: domain. */ ?>
					aria-label="<?php echo esc_attr( sprintf( __( 'Server GTM container URL for %s', 'gtm-server-side' ), $host ) ); ?>"
					placeholder="https://sgtm.example.fr"
					value="<?php echo esc_attr( $row['web_container_url'] ); ?>">
			</td>
			<td class="gtm-md-col-direct">
				<input
					type="text"
					class="js-gtm-md-field js-gtm-md-web-identifier"
					name="<?php echo esc_attr( $name . '[web_identifier]' ); ?>"
					<?php /* translators: %s: domain. */ ?>
					aria-label="<?php echo esc_attr( sprintf( __( 'Stape container ID for %s', 'gtm-server-side' ), $host ) ); ?>"
					placeholder="<?php esc_attr_e( 'Stape container ID', 'gtm-server-side' ); ?>"
					value="<?php echo esc_attr( $row['web_identifier'] ); ?>">
				<?php
				if ( ! $same_origin ) {
					self::render_loader_error( $host );
				}
				?>
			</td>
			<td class="gtm-md-col-direct">
				<input
					type="checkbox"
					class="js-gtm-md-field js-gtm-md-cookie-keeper"
					name="<?php echo esc_attr( $name . '[cookie_keeper]' ); ?>"
					<?php /* translators: %s: domain. */ ?>
					aria-label="<?php echo esc_attr( sprintf( __( 'Cookie Keeper for %s', 'gtm-server-side' ), $host ) ); ?>"
					<?php checked( $row['cookie_keeper'], GTM_SERVER_SIDE_FIELD_VALUE_YES ); ?>
					value="yes">
			</td>
			<?php self::render_same_origin_cell( $host, $same_origin_url ); ?>
		</tr>
		<?php
	}

	/**
	 * Render a row's Same Origin cell: whether the Proxy path answers on the
	 * row's domain, which the admin script tests from the browser.
	 *
	 * @param string $host The row's host.
	 * @param string $url  The Same Origin URL on that host, empty while it can't be tested.
	 * @return void
	 */
	private static function render_same_origin_cell( $host, $url ) {
		?>
		<td class="gtm-md-col-same-origin">
			<span
				role="status"
				class="js-gtm-md-same-origin"
				<?php /* translators: %s: domain. */ ?>
				aria-label="<?php echo esc_attr( sprintf( __( 'Same Origin test for %s', 'gtm-server-side' ), $host ) ); ?>"
				data-url="<?php echo esc_attr( $url ); ?>"
				data-checking="<?php esc_attr_e( 'Checking…', 'gtm-server-side' ); ?>"
				data-passed="<?php esc_attr_e( 'Connected', 'gtm-server-side' ); ?>"
				data-failed="<?php esc_attr_e( 'Connection failed', 'gtm-server-side' ); ?>"><?php esc_html_e( 'Save settings to test', 'gtm-server-side' ); ?></span>
		</td>
		<?php
	}

	/**
	 * Render why a row's custom loader could not be fetched, if it could not.
	 *
	 * @param string $host The row's host.
	 * @return void
	 */
	private static function render_loader_error( $host ) {
		$loader_error = GTM_Server_Side_Domain_Loaders::error_for( $host );
		if ( '' === $loader_error ) {
			return;
		}
		?>
		<p class="error gtm-md-row-error gtm-md-loader-error">
			<?php
			/* translators: %s: error returned when fetching the loader. */
			echo esc_html( sprintf( __( 'Custom loader not fetched, retried every 3 hours: %s', 'gtm-server-side' ), $loader_error ) );
			?>
		</p>
		<?php
	}

	/**
	 * What the multilingual plugin a domain comes from is called.
	 *
	 * @param string $source wpml, polylang or translatepress.
	 * @return string
	 */
	private static function source_label( $source ) {
		$labels = array(
			'wpml'           => 'WPML',
			'polylang'       => 'Polylang',
			'translatepress' => 'TranslatePress',
		);
		return $labels[ $source ] ?? $source;
	}

	/**
	 * The pill next to the toggle: how many domains the source plugins list
	 * now, and which. A domain that left its source is not counted.
	 *
	 * @param array $rows The listed domains, from GTM_Server_Side_Domain_Rows::listed().
	 * @return string
	 */
	private static function domains_found_text( $rows ) {
		$rows = array_filter(
			$rows,
			function ( $host ) {
				return ! GTM_Server_Side_Domain_Rows::has_left_source( $host );
			},
			ARRAY_FILTER_USE_KEY
		);
		if ( ! $rows ) {
			return __( 'No domains found in WPML, Polylang or TranslatePress', 'gtm-server-side' );
		}
		$sources = array_unique( array_map( array( __CLASS__, 'source_label' ), wp_list_pluck( $rows, 'source' ) ) );
		return sprintf(
			/* translators: 1: number of domains, 2: the multilingual plugins they come from, such as WPML. */
			_n( '%1$d domain found in %2$s', '%1$d domains found in %2$s', count( $rows ), 'gtm-server-side' ),
			count( $rows ),
			implode( ', ', $sources )
		);
	}
}
