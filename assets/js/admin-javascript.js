/**
 * Admin js file.
 *
 * @package GTM_Server_Side
 */

jQuery( document ).ready(
	function () {
		// Validate.
		const formGtmServerSide = jQuery( '.js-form-gtm-server-side' ).validate(
			{
				rules: {
					gtm_server_side_web_container_id: {
						webContainerId: true
					},
					gtm_server_side_web_container_url: {
						webContainerUrl: true
					},
					gtm_server_side_webhooks_container_url: {
						required: true,
						url: true,
						webhooksContainerUrl: true,
					},
					gtm_server_side_gtm_exclude_roles: {
						gtmExcludeRoles: true
					},
					gtm_server_side_same_origin_path: {
						sameOriginPath: true
					},
					gtm_server_side_same_origin_api_key: {
						sameOriginApiKey: true
					}
				},
				errorPlacement: function(error, element) {
					const sameOriginFields = [ 'gtm_server_side_same_origin_path', 'gtm_server_side_same_origin_api_key' ];

					if ( element.attr( 'name' ) === 'gtm_server_side_gtm_exclude_roles' ) {
						jQuery( '.js-gtm-server-side-gtm-exclude-roles-message' ).empty().append( error );
					} else if ( sameOriginFields.indexOf( element.attr( 'name' ) ) !== -1 ) {
						// Own line under the control, above the field description.
						error.insertAfter( element.closest( 'td' ).children( 'br' ).first() );
					} else {
						error.insertAfter( element );
					}
				}
			}
		);

		// Add validate rules.
		jQuery.validator.addMethod(
			'webContainerId',
			function( value, element ) {
				if ( ! value ) {
					return true;
				}
				return value && /^GTM-.+$/.test( value );
			},
			'Container id must be in GTM-XXXXXX format'
		);
		jQuery.validator.addMethod(
			'webContainerUrl',
			function( value, element ) {
				if ( ! value ) {
					return true;
				}
				return /^https:\/\/[\w\-\.]+(\/[\w\-\.]+)*$/.test( value );
			},
			'URL must be entered with https:// and without slashes at the end'
		);
		jQuery.validator.addMethod(
			'webhooksContainerUrl',
			function( value, element ) {
				if ( ! value ) {
					return true;
				}

				const isPurchaseChecked   = jQuery( '#gtm_server_side_webhooks_purchase' ).is( ':checked' );
				const isProcessingChecked = jQuery( '#gtm_server_side_webhooks_processing' ).is( ':checked' );
				const isCompletedChecked  = jQuery( '#gtm_server_side_webhooks_completed' ).is( ':checked' );
				const isRefundChecked     = jQuery( '#gtm_server_side_webhooks_refund' ).is( ':checked' );

				return isPurchaseChecked || isProcessingChecked || isCompletedChecked || isRefundChecked;
			},
			'Select one or more webhooks'
		);
		jQuery.validator.addMethod(
			'gtmExcludeRoles',
			function( value, element ) {
				if ( value !== 'yes' ) {
					return true;
				}

				return jQuery( '.js-gtm_server_side_gtm_exclude_list_roles:checked' ).length > 0;
			},
			'Select at least one role'
		);
		jQuery.validator.addMethod(
			'sameOriginPath',
			function( value, element ) {
				if ( ! jQuery( '#gtm_server_side_same_origin_enable' ).is( ':checked' ) ) {
					return true;
				}

				return /^\/+[^\/\s]\S*$/.test( value.trim() );
			},
			'Enter the path requests are proxied through, starting with "/" (e.g. /gtm)'
		);
		jQuery.validator.addMethod(
			'sameOriginApiKey',
			function( value, element ) {
				if ( ! jQuery( '#gtm_server_side_same_origin_enable' ).is( ':checked' ) ) {
					return true;
				}

				return /^[A-Za-z0-9.-]+:[A-Za-z0-9.-]+:[^:\s]+(:[A-Za-z0-9.-]+)?$/.test( value.trim() );
			},
			'Container API key must be colon-separated, as copied from Stape container settings'
		);

		jQuery.validator.addMethod(
			'domainFilledNeedsWebContainerId',
			function( value, element ) {
				return '' !== value.trim() || ! pluginGtmServerSide.isDomainRowFilled( jQuery( element ).closest( '.js-gtm-md-row' ) );
			},
			'A domain with its own setup needs a Web GTM ID.'
		);
		jQuery.validator.addMethod(
			'domainWebIdentifierNeedsUrl',
			function( value, element ) {
				if ( '' === value.trim() ) {
					return true;
				}
				return '' !== jQuery( element ).closest( '.js-gtm-md-row' ).find( '.js-gtm-md-web-container-url' ).val().trim();
			},
			'A Stape container ID needs this domain\'s own Server GTM container URL.'
		);
		jQuery.validator.addClassRules(
			{
				'js-gtm-md-web-container-id': {
					domainFilledNeedsWebContainerId: true,
					webContainerId: true,
				},
				'js-gtm-md-web-container-url': {
					webContainerUrl: true,
				},
				'js-gtm-md-web-identifier': {
					domainWebIdentifierNeedsUrl: true,
				},
			}
		);

		// Tab "General".
		pluginGtmServerSide.changeContainerId();
		pluginGtmServerSide.validateContainerIdByPlacementPlugin(); // tmp.
		jQuery( '.js-gtm_server_side_placement' ).on(
			'click',
			function() {
				pluginGtmServerSide.changeFieldPlacement(); // tmp.
				pluginGtmServerSide.changeContainerId();
			}
		);
		pluginGtmServerSide.changeWebIdentifier();
		jQuery( '.js-gtm_server_side_web_identifier' ).on(
			'keyup',
			function() {
				pluginGtmServerSide.changeWebIdentifier();
			}
		);

		if ( jQuery( '#gtm_server_side_same_origin_enable' ).length ) {
			pluginGtmServerSide.initSameOrigin();
			pluginGtmServerSide.testSameOrigin( true );
			jQuery( '#gtm_server_side_same_origin_enable' ).on(
				'click',
				function() {
					pluginGtmServerSide.initSameOrigin();
					pluginGtmServerSide.changeWebIdentifier();
				}
			);
			jQuery( '#gtm_server_side_same_origin_path' ).on(
				'input',
				function() {
					pluginGtmServerSide.updateSameOriginTestState();
				}
			);
			jQuery( document ).on(
				'click',
				'.js-gtm-server-side-test-same-origin',
				function( e ) {
					e.preventDefault();
					pluginGtmServerSide.testSameOrigin( false );
					pluginGtmServerSide.testDomainRows();
				}
			);
		}

		if ( jQuery( '#gtm_server_side_multi_domain_enable' ).length ) {
			pluginGtmServerSide.initMultiDomain();
			pluginGtmServerSide.testDomainRows();
			jQuery( '.js-gtm-md-row' ).each(
				function() {
					pluginGtmServerSide.updateDomainRow( jQuery( this ) );
				}
			);
			jQuery( document ).on(
				'input change',
				'.js-gtm-md-field',
				function() {
					pluginGtmServerSide.updateDomainRow( jQuery( this ).closest( '.js-gtm-md-row' ) );
				}
			);
			jQuery( '#gtm_server_side_multi_domain_enable' ).on(
				'click',
				function() {
					pluginGtmServerSide.initMultiDomain();
				}
			);
			jQuery( document ).on(
				'click',
				'.js-gtm-md-delete',
				function() {
					pluginGtmServerSide.deleteDomainRow( jQuery( this ) );
				}
			);
		}

		pluginGtmServerSide.initCopyToClipboard();

		pluginGtmServerSide.changeExcludeGtmUserRoles();
		jQuery( '.js-gtm_server_side_gtm_exclude_roles' ).on(
			'click',
			pluginGtmServerSide.changeExcludeGtmUserRoles
		);
		// ----------

		// Tab "Data Layer".
		pluginGtmServerSide.initTabDataLayer();
		jQuery( '#gtm_server_side_data_layer_ecommerce' ).click(
			function() {
				pluginGtmServerSide.initTabDataLayer();
			}
		);

		// Advanced parameters — activate native WP postbox toggle.
		const $advParams = jQuery( '#gtm-adv-params' );
		if ( $advParams.length ) {
			if ( typeof postboxes !== 'undefined' ) {
				postboxes.add_postbox_toggles( pagenow );
				const $sortable = jQuery( '#normal-sortables' );
				if ( $sortable.sortable( 'instance' ) ) {
					$sortable.sortable(
						'option',
						'cancel',
						$sortable.sortable( 'option', 'cancel' ) + ', #gtm-adv-params'
					);
				}

				// Collapse by default once, then keep user-driven state.
				if ( typeof getUserSetting === 'function' && typeof setUserSetting === 'function' ) {
					const wasDefaultApplied = getUserSetting( 'gtm_adv_params_default_closed' );
					if ( ! wasDefaultApplied ) {
						$advParams.addClass( 'closed' );
						postboxes.save_state( pagenow );
						setUserSetting( 'gtm_adv_params_default_closed', '1' );
					}
				} else {
					$advParams.addClass( 'closed' );
				}
			}

			// Meta key reveal on type change.
			$advParams.on( 'change', '.gtm-point-type-select', function () {
				const $row = jQuery( this ).closest( '.gtm-data-point-row' );
				$row.find( '.gtm-meta-key' ).toggleClass( 'is-visible', 'custom' === jQuery( this ).val() );
				pluginGtmServerSide.updateAdvPreview( jQuery( this ).closest( '.gtm-adv-section' ) );
			} );

			// Add data point.
			$advParams.on( 'click', '.gtm-add-data-point', function () {
				const $section   = jQuery( this ).closest( '.gtm-adv-section' );
				const $container = $section.find( '.gtm-data-points-container' );
				const $rows      = $container.find( '.gtm-data-point-row' );
				const limit      = $section.data( 'points-limit' );
				const newIndex   = $rows.length;
				const $addBtn    = $container.find( '.gtm-add-data-point' ).detach();
				const $clone     = $rows.last().clone();

				$clone.find( '[name]' ).each( function () {
					jQuery( this ).attr( 'name', jQuery( this ).attr( 'name' ).replace(
						/\[points\]\[\d+\]/,
						'[points][' + newIndex + ']'
					) );
				} );
				$clone.find( 'select' ).prop( 'selectedIndex', 0 );
				$clone.find( 'input[type=text]' ).val( '' );
				$clone.find( '.gtm-meta-key' ).removeClass( 'is-visible' );
				$container.append( $clone ).append( $addBtn );

				$section.find( '.gtm-add-data-point' ).prop( 'disabled', $container.find( '.gtm-data-point-row' ).length >= limit );
				$container.find( '.gtm-remove-point' ).removeClass( 'is-hidden' );
				$section.find( '.gtm-separator-row' ).removeClass( 'is-hidden' );
				pluginGtmServerSide.updateAdvPreview( $section );
			} );

			// Remove data point.
			$advParams.on( 'click', '.gtm-remove-point', function () {
				const $section   = jQuery( this ).closest( '.gtm-adv-section' );
				const $container = $section.find( '.gtm-data-points-container' );
				if ( $container.find( '.gtm-data-point-row' ).length <= 1 ) {
					return;
				}
				jQuery( this ).closest( '.gtm-data-point-row' ).remove();
				$container.find( '.gtm-data-point-row' ).each( function ( i ) {
					jQuery( this ).find( '[name]' ).each( function () {
						jQuery( this ).attr( 'name', jQuery( this ).attr( 'name' ).replace(
							/\[points\]\[\d+\]/,
							'[points][' + i + ']'
						) );
					} );
				} );
				$section.find( '.gtm-add-data-point' ).prop( 'disabled', false );
				if ( $container.find( '.gtm-data-point-row' ).length === 1 ) {
					$container.find( '.gtm-remove-point' ).addClass( 'is-hidden' );
					$section.find( '.gtm-separator-row' ).addClass( 'is-hidden' );
				}
				pluginGtmServerSide.updateAdvPreview( $section );
			} );

			// Live preview on prefix / separator change.
			$advParams.on( 'input', '.gtm-prefix-input, .gtm-separator-input', function () {
				pluginGtmServerSide.updateAdvPreview( jQuery( this ).closest( '.gtm-adv-section' ) );
			} );

			// Reset to defaults.
			$advParams.on( 'click', '.gtm-reset-to-defaults', function () {
				$advParams.find( '.gtm-adv-section' ).each( function () {
					const $section    = jQuery( this );
					const $container  = $section.find( '.gtm-data-points-container' );
					const defaultType = $section.data( 'default-point' );

					$container.find( '.gtm-data-point-row' ).not( ':first' ).remove();
					const $firstRow = $container.find( '.gtm-data-point-row' );
					$firstRow.find( '.gtm-point-type-select' ).val( defaultType );
					$firstRow.find( '.gtm-meta-key' ).val( '' ).removeClass( 'is-visible' );
					$firstRow.find( '.gtm-remove-point' ).addClass( 'is-hidden' );

					$section.find( '.gtm-prefix-input' ).val( '' );
					$section.find( '.gtm-separator-input' ).val( '' );
					$section.find( '.gtm-separator-row' ).addClass( 'is-hidden' );
					$section.find( '.gtm-add-data-point' ).prop( 'disabled', false );

					pluginGtmServerSide.updateAdvPreview( $section );
				} );
			} );

			// Initial state.
			$advParams.find( '.gtm-adv-section' ).each( function () {
				const $section   = jQuery( this );
				const $container = $section.find( '.gtm-data-points-container' );
				const limit      = $section.data( 'points-limit' );
				$section.find( '.gtm-add-data-point' ).prop( 'disabled', $container.find( '.gtm-data-point-row' ).length >= limit );
				pluginGtmServerSide.updateAdvPreview( $section );
			} );
		}
		// ----------

		// Tab "Webhooks".
		pluginGtmServerSide.initTabWebhooks();
		jQuery( '#gtm_server_side_webhooks_enable' ).click(
			function() {
				pluginGtmServerSide.initTabWebhooks();
			}
		);

		jQuery( '.js-send-test-webhooks' ).on(
			'click',
			function( e ){
				e.preventDefault();

				formGtmServerSide.element( "#gtm_server_side_webhooks_container_url" );
				const $elMessage = jQuery( '.js-ajax-message' );
				$elMessage.html( '<i>' + $elMessage.data( 'message-loading' ) + '</i>' );

				jQuery.post(
					varGtmServerSide.ajax,
					{
						action: 'gtm_server_side_webhook_test',
						security: varGtmServerSide.security,
					},
					function ( response ) {
						if ( ! response.success ) {
							$elMessage.html( '<span class="error">' + response.data.message + '</span>' );
							return false;
						}
						$elMessage.html( '<span class="success">' + response.data.message + '</span>' );
					}
				);
			}
		);
		// ----------

		// Tab "Customer Match".
		pluginGtmServerSide.initTabCustomerMatch();
		jQuery( '#gtm_server_side_field_cust_match_user_share_email, #gtm_server_side_field_cust_match_user_share_phone' ).on(
			'click',
			pluginGtmServerSide.initTabCustomerMatch
		);

		const $backfill         = jQuery( '#gtm_server_side_field_cust_match_backfill' );
		const isBackfillChecked = $backfill.is( ':checked' );
		$backfill.on(
			'click',
			function() {
				if ( true === isBackfillChecked ) {
					jQuery( '#gtm-server-side-btn-submit' ).prop( 'disabled', jQuery( this ).is( ':checked' ) );
				}
			}
		);
		jQuery( '.js-gtm-server-side-backfill-btn-abort-backfill' ).on(
			'click',
			function( e ) {
				e.preventDefault();

				jQuery( '#gtm_server_side_field_cust_match_backfill' ).prop( 'checked', false );
				jQuery( '#gtm-server-side-btn-submit' ).prop( 'disabled', false ).click();
			}
		);

		const idsForSubmitEnabled = [
			'#gtm_server_side_field_cust_match_container_api_key',
			'#gtm_server_side_field_cust_match_gads_oper_cust_id',
			'#gtm_server_side_field_cust_match_gads_login_cust_id',
			'#gtm_server_side_field_cust_match_consent',
			'#gtm_server_side_field_cust_match_user_share_email',
			'#gtm_server_side_field_cust_match_user_share_phone',
			'#gtm_server_side_field_cust_match_user_share_address',
		];

		jQuery( idsForSubmitEnabled.join( ',' ) ).on(
			'change keyup',
			function() {
				jQuery( '#gtm-server-side-btn-submit' ).prop( 'disabled', false );
			}
		);
		// ----------
	}
);

const pluginGtmServerSide = {
	initTabDataLayer: function() {
		const $elUserData = jQuery( '#gtm_server_side_data_layer_user_data' );
		if ( false === jQuery( '#gtm_server_side_data_layer_ecommerce' ).is( ':checked' ) ) {
			$elUserData
				.prop( 'checked', false )
				.prop( 'disabled', true );
		} else {
			$elUserData.prop( 'disabled', false );
		}
	},

	initTabWebhooks: function() {
		const $elContainerUrl = jQuery( '#gtm_server_side_webhooks_container_url' );
		const $elPurchase     = jQuery( '#gtm_server_side_webhooks_purchase' );
		const $elRefund       = jQuery( '#gtm_server_side_webhooks_refund' );
		const $btnTest        = jQuery( '.js-send-test-webhooks' );

		if ( false === jQuery( '#gtm_server_side_webhooks_enable' ).is( ':checked' ) ) {
			$elContainerUrl.prop( 'disabled', true );
			$elPurchase.prop( 'checked', false )
				.prop( 'disabled', true );
			$elRefund.prop( 'checked', false )
				.prop( 'disabled', true );
			$btnTest.prop( 'disabled', true );
		} else {
			$elContainerUrl.prop( 'disabled', false );
			$elPurchase.prop( 'disabled', false );
			$elRefund.prop( 'disabled', false );
			$btnTest.prop( 'disabled', false );
		}
	},

	initTabCustomerMatch: function() {
		const isShareEmailChecked = jQuery( '#gtm_server_side_field_cust_match_user_share_email' ).is( ':checked' );
		const isSharePhoneChecked = jQuery( '#gtm_server_side_field_cust_match_user_share_phone' ).is( ':checked' );
		const $shareAddress       = jQuery( '#gtm_server_side_field_cust_match_user_share_address' );

		if ( isShareEmailChecked && isSharePhoneChecked ) {
			$shareAddress.prop( 'disabled', false );
		} else {
			$shareAddress
				.prop( 'checked', false )
				.prop( 'disabled', true );
		}
	},

	changeContainerId: function() {
		const val   = jQuery( '.js-gtm_server_side_placement:checked' ).val();
		const $elCI = jQuery( '#gtm_server_side_web_container_id' );

		if ( [ 'code', 'plugin', 'gtm_consent' ].includes( val ) ) {
			$elCI.rules(
				'add',
				{
					required: true,
				}
			);
		} else {
			$elCI.rules( 'remove', 'required' );
		}
	},

	changeExcludeGtmUserRoles: function() {
		const excludeRolesValue = jQuery( '.js-gtm_server_side_gtm_exclude_roles:checked' ).val();
		const $block            = jQuery( '.js-gtm-server-side-gtm-exclude-roles-block' );

		if ( 'yes' === excludeRolesValue ) {
			$block.show();
		} else {
			$block.hide();
		}
	},

	changeWebIdentifier: function() {
		const $elWebIdentifier = jQuery( '#gtm_server_side_web_identifier' );
		if ( 0 === $elWebIdentifier.length ) {
			return;
		}

		const isSameOrigin = jQuery( '#gtm_server_side_same_origin_enable' ).is( ':checked' );
		const $elApiKey    = jQuery( '#gtm_server_side_same_origin_api_key' );
		const $source      = ( isSameOrigin && $elApiKey.length ) ? $elApiKey : $elWebIdentifier;

		this.changeWebIdentifierCheckboxState( $source, jQuery( '#gtm_server_side_cookie_keeper' ) );
	},

	changeWebIdentifierCheckboxState: function( $elWebIdentifier, $el ) {
		if ( 0 === $elWebIdentifier.val().length ) {
			$el
				.prop( 'checked', false )
				.prop( 'disabled', true );
		} else {
			$el.prop( 'disabled', false );
		}
	},

	changeFieldPlacement: function() {
		const $placementPlugin = jQuery( 'input[type=hidden]#gtm_server_side_placement-plugin' );
		if ( ! $placementPlugin.length ) {
			return;
		}

		const name = 'gtm_server_side_placement';
		$placementPlugin.attr( 'name', name + '-tmp' );

		jQuery( '.js-gtm_server_side_placement' ).each(
			function() {
				jQuery( this ).attr( 'name', name );
			}
		);
	},

	validateContainerIdByPlacementPlugin: function() {
		const $placementPlugin = jQuery( 'input[type=hidden]#gtm_server_side_placement-plugin' );
		if ( ! $placementPlugin.length ) {
			return;
		}

		if ( 'plugin' === $placementPlugin.val() ) {
			jQuery( '#gtm_server_side_web_container_id' ).rules(
				'add',
				{
					required: true,
				}
			);
		}
	},

	/**
	 * Recompute and display the Result preview for a builder or source section.
	 *
	 * @param {jQuery} $section The .gtm-adv-section element.
	 */
	updateAdvPreview: function( $section ) {
		const $preview = $section.find( '.gtm-result-preview' );
		if ( ! $preview.length ) {
			return;
		}

		const exampleValues = {
			parent_id:    '1530',
			product_id:   '1602',
			sku:          'C33S020636',
			gtin:         '12345678',
			custom:       'customValue',
		};

		const prefix    = $section.find( '.gtm-prefix-input' ).val() || '';
		const separator = $section.find( '.gtm-separator-input' ).val() || '';
		const parts     = [];

		$section.find( '.gtm-point-type-select' ).each( function() {
			const type  = jQuery( this ).val();
			const value = exampleValues[ type ] || '';
			if ( value !== '' ) {
				parts.push( value );
			}
		} );

		$preview.text( prefix + parts.join( separator ) || '\u2014' );
	},

	/**
	 * Follow a domain row's fields: its Cookie Keeper can be ticked only with
	 * the row's own Server GTM container URL and Stape container ID, and its
	 * status reads "Own setup" once any field is filled.
	 *
	 * @param {jQuery} $row The row, `.js-gtm-md-row`.
	 * @return {void}
	 */
	updateDomainRow: function( $row ) {
		const hasUrl        = '' !== $row.find( '.js-gtm-md-web-container-url' ).val().trim();
		const hasIdentifier = '' !== $row.find( '.js-gtm-md-web-identifier' ).val().trim();
		const $cookieKeeper = $row.find( '.js-gtm-md-cookie-keeper' );

		if ( hasUrl && hasIdentifier ) {
			$cookieKeeper.prop( 'disabled', false );
		} else {
			$cookieKeeper.prop( 'checked', false ).prop( 'disabled', true );
		}

		const $status = $row.find( '.js-gtm-md-status' );
		$status.text( $status.data( this.isDomainRowFilled( $row ) ? 'filled' : 'empty' ) );
	},

	/**
	 * Take a domain that left its source plugin out of the table, without
	 * asking: the form then posts only the row's delete marker, and the save
	 * removes the row. Nothing is stored until the admin saves.
	 *
	 * @param {jQuery} $button The row's Delete button, `.js-gtm-md-delete`.
	 * @return {void}
	 */
	deleteDomainRow: function( $button ) {
		const $row = $button.closest( '.js-gtm-md-row' );
		$row.closest( 'form' ).append(
			jQuery( '<input type="hidden" value="yes">' ).attr( 'name', $button.data( 'name' ) )
		);
		$row.remove();
	},

	/**
	 * Whether a domain row has its own setup: any of its fields is filled.
	 *
	 * @param {jQuery} $row The row, `.js-gtm-md-row`.
	 * @return {boolean}
	 */
	isDomainRowFilled: function( $row ) {
		let isFilled = false;
		$row.find( '.js-gtm-md-field' ).each(
			function() {
				const $field = jQuery( this );
				if ( $field.is( ':checkbox' ) ? $field.is( ':checked' ) : '' !== $field.val().trim() ) {
					isFilled = true;
				}
			}
		);
		return isFilled;
	},

	/**
	 * Move the default setup's four fields into the DEFAULT row of the domains
	 * table while "Use multiple domains" is on, and back into the form while
	 * it is off, each with its validation message. The fields keep their
	 * names, so the form posts them as today.
	 *
	 * @return {void}
	 */
	initMultiDomain: function() {
		const isOn = jQuery( '#gtm_server_side_multi_domain_enable' ).is( ':checked' );

		jQuery( '.js-gtm-md-default-slot' ).each(
			function() {
				const $slot  = jQuery( this );
				const field  = $slot.data( 'field' );
				const $field = jQuery( '#' + field );
				if ( ! $field.length ) {
					return;
				}

				let $origin = jQuery( '.js-gtm-md-origin[data-field="' + field + '"]' );
				if ( ! $origin.length ) {
					$origin = jQuery( '<span class="js-gtm-md-origin" hidden></span>' ).attr( 'data-field', field );
					$field.before( $origin );
				}

				const $error = jQuery( 'label.error[for="' + field + '"]' );
				if ( isOn ) {
					$slot.append( $field );
					if ( $slot.data( 'placeholder' ) ) {
						$field.attr( 'placeholder', $slot.data( 'placeholder' ) );
					}
				} else {
					$origin.after( $field );
					$field.removeAttr( 'placeholder' );
				}
				$field.after( $error );
			}
		);
	},

	/**
	 * Position the Web GTM ID field for the current same-origin state.
	 *
	 * @return {void}
	 */
	initSameOrigin: function() {
		const isSameOrigin = jQuery( '#gtm_server_side_same_origin_enable' ).is( ':checked' );
		const $webIdRow    = jQuery( '.js-gtm-server-side-web-container-id-row' );

		if ( $webIdRow.length ) {
			if ( isSameOrigin ) {
				$webIdRow.insertAfter( jQuery( '.gtm-so-webid-anchor' ) );
			} else {
				$webIdRow.insertAfter( jQuery( '#gtm_server_side_placement-disable' ).closest( 'tr' ) );
			}
		}

		this.updateSameOriginTestState();
	},

	/**
	 * Enable the "Test connection" button only when the saved path matches
	 * the current input value (i.e. settings have been saved).
	 *
	 * @return {void}
	 */
	updateSameOriginTestState: function() {
		if ( 'undefined' === typeof varGtmServerSide ) {
			return;
		}
		const savedPath = varGtmServerSide.same_origin_path || '';
		const currPath  = jQuery( '#gtm_server_side_same_origin_path' ).val() || '';
		const $testBtn  = jQuery( '.js-gtm-server-side-test-same-origin' );
		$testBtn.prop( 'disabled', savedPath !== currPath || '' === savedPath );
	},

	/**
	 * Test the same-origin proxy connection by sending a browser-side GET
	 * request with a random uid and verifying the plain-text echo response.
	 *
	 * The result resolves the proxy status block (spinner -> confirmation
	 * notice, or removed on failure). When triggered by the "Test connection"
	 * button it additionally reports next to that button.
	 *
	 * @param {boolean} isAuto Run as the automatic status check on page load.
	 * @return {void}
	 */
	testSameOrigin: function( isAuto ) {
		const $status  = jQuery( '.js-gtm-so-status' );
		const $message = jQuery( '.js-gtm-server-side-same-origin-message' );

		if ( isAuto && ! $status.length ) {
			return;
		}

		if ( 'undefined' === typeof varGtmServerSide || ! varGtmServerSide.same_origin_url ) {
			$status.remove();
			return;
		}

		const uid = Date.now().toString( 36 );

		const done = function( isOk, message ) {
			if ( isOk ) {
				$status.find( '.js-gtm-so-checking' ).remove();
				$status.find( '.js-gtm-so-notice' ).prop( 'hidden', false );
			} else {
				$status.remove();
			}

			if ( ! isAuto ) {
				$message.html( message );
			}
		};

		if ( ! isAuto ) {
			$message.html( '<i>Testing&hellip;</i>' );
		}

		jQuery.ajax( {
			url:     varGtmServerSide.same_origin_url,
			method:  'GET',
			data:    { 'test-uid': uid },
			success: function( response ) {
				const isOk = String( response ).trim() === uid;
				done(
					isOk,
					isOk
						? '<span class="success">Connection successful!</span>'
						: '<span class="error">Connection failed: unexpected response.</span>'
				);
			},
			error: function() {
				done( false, '<span class="error">Connection failed.</span>' );
			}
		} );
	},

	/**
	 * Test the Proxy path on the domain of every row of the domains table and
	 * show each result in the row's Same Origin cell. Other domains' requests
	 * are cross-origin, so this stays a plain GET the browser sends without a
	 * preflight.
	 *
	 * @return {void}
	 */
	testDomainRows: function() {
		jQuery( '.js-gtm-md-same-origin' ).each(
			function() {
				const $result = jQuery( this );
				const url     = $result.data( 'url' );
				if ( ! url ) {
					return;
				}

				const previous = $result.data( 'request' );
				if ( previous ) {
					previous.abort();
				}

				const uid  = Date.now().toString( 36 );
				const show = function( isOk ) {
					$result
						.toggleClass( 'success', isOk )
						.toggleClass( 'error', ! isOk )
						.text( $result.data( isOk ? 'passed' : 'failed' ) );
				};

				$result.removeClass( 'success error' ).text( $result.data( 'checking' ) );
				$result.data(
					'request',
					jQuery.ajax( {
						url:      url,
						method:   'GET',
						data:     { 'test-uid': uid },
						dataType: 'text',
						timeout:  15000,
						success:  function( response ) {
							show( String( response ).trim() === uid );
						},
						error:    function( request, status ) {
							// A test that a newer one replaced has nothing to show.
							if ( 'abort' !== status ) {
								show( false );
							}
						}
					} )
				);
			}
		);
	},

	/**
	 * Wire every `.gtm-copy` control on the page, using the clipboard.js
	 * library bundled with WordPress.
	 *
	 * The selector form of ClipboardJS delegates from the document, so controls
	 * revealed later — such as the proxy URL, which appears once the status
	 * check resolves — keep working without re-initialising.
	 *
	 * @return {void}
	 */
	initCopyToClipboard: function() {
		if ( 'undefined' === typeof ClipboardJS ) {
			return;
		}

		const clipboard = new ClipboardJS(
			'.js-gtm-copy',
			{
				text: function( trigger ) {
					return jQuery( trigger ).closest( '.gtm-copy' ).find( 'code' ).first().text();
				}
			}
		);

		clipboard.on(
			'success',
			function( event ) {
				const $button = jQuery( event.trigger );
				$button.addClass( 'is-copied' );
				setTimeout(
					function() {
						$button.removeClass( 'is-copied' );
					},
					2000
				);

				if ( window.wp && window.wp.a11y ) {
					window.wp.a11y.speak( 'Copied to clipboard.' );
				}

				event.clearSelection();
			}
		);
	},
};
