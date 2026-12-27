#!/usr/bin/env bash
#
# Runs inside the wp-env cli container (see bin/wp-env-setup.sh). Brings a
# freshly booted WordPress + WooCommerce to a state that's ready for manual
# poking or e2e tests: pretty permalinks, a usable store and this plugin's
# ecommerce data layer switched on. Every step is idempotent: wp-env runs it on
# each start, not just the first one.
#
# Seeds no products: e2e specs create and delete their own via the REST API
# (tests/e2e/api/products.ts).
#
# tests/e2e/setup/preflight.setup.ts checks what the specs depend on, so a
# setting added here that specs rely on belongs there too.
set -euo pipefail

# wp-env activates this plugin right after WooCommerce, but since WP-CLI 3.0
# that command can do nothing and still exit 0: it runs admin_init, where
# WooCommerce's redirect to its setup wizard ends the process. The redirect
# happens once, so activating again works. This script runs in the plugin's
# folder, whose name is the plugin's slug.
plugin="$( basename "$PWD" )"
echo "==> This plugin is active"
wp plugin activate "$plugin"
wp plugin is-active "$plugin"

# wp-env keeps the database when a config moves to a newer WordPress, and
# wp-admin then shows only the "Database Update Required" page.
echo "==> Database of this WordPress version"
wp core update-db

echo "==> Pretty permalinks (WooCommerce cart/checkout endpoints need them)"
wp rewrite structure '/%postname%/' --hard

echo "==> Block theme the specs are written against"
wp theme activate twentytwentyfive

echo "==> Skipping the WooCommerce setup wizard"
wp option update woocommerce_onboarding_profile '{"skipped":true}' --format=json
wp option update woocommerce_allow_tracking 'no'
wp option update woocommerce_show_marketplace_suggestions 'no'

echo "==> Taking the store out of 'Coming soon' mode (blocks anonymous visitors otherwise)"
wp option update woocommerce_coming_soon 'no'

echo "==> Base store settings (US store, USD)"
wp option update woocommerce_default_country 'US:CA'
wp option update woocommerce_currency 'USD'
wp option update woocommerce_store_address '123 Test St'
wp option update woocommerce_store_city 'San Francisco'
wp option update woocommerce_store_postcode '94105'

# WooCommerce's defaults, pinned: the classic loop's "Add to cart" then adds
# over wc-ajax and stays on the page, which the add_to_cart specs assert on.
echo "==> AJAX add to cart on archives, no redirect to the cart"
wp option update woocommerce_enable_ajax_add_to_cart 'yes'
wp option update woocommerce_cart_redirect_after_add 'no'

# WooCommerce's defaults, pinned: cart totals carry no tax, so a total is the
# sum of the lines. A spec about tax turns it on for its own browser; then a
# guest is taxed at the store's (US) address, and the cart shows each rate as a
# line of its own, apart from the net prices.
echo "==> Taxes off, prices entered without tax; how a taxed cart is shown"
wp option update woocommerce_calc_taxes 'no'
wp option update woocommerce_prices_include_tax 'no'
wp option update woocommerce_default_customer_address 'base'
wp option update woocommerce_tax_based_on 'shipping'
wp option update woocommerce_tax_display_cart 'excl'
wp option update woocommerce_tax_total_display 'itemized'

# WooCommerce's defaults, pinned: an account is registered with an email only,
# on My Account and at checkout, which the sign_up specs do.
echo "==> Generated usernames and passwords for new accounts"
wp option update woocommerce_registration_generate_username 'yes'
wp option update woocommerce_registration_generate_password 'yes'

# WooCommerce's default for a new store, pinned: the wp-admin order specs
# create orders on the HPOS screen (admin.php?page=wc-orders). Only warns when
# it is on already.
echo "==> Orders in WooCommerce's own tables (HPOS)"
wp wc hpos enable

echo "==> Enabling Cash on Delivery (lets e2e tests complete checkout without a real processor)"
wp option update woocommerce_cod_settings '{"enabled":"yes","title":"Cash on delivery","instructions":"Pay on delivery."}' --format=json

echo "==> Enabling this plugin's ecommerce data layer + a placeholder web GTM container"
wp option update gtm_server_side_data_layer_ecommerce 'yes'
wp option update gtm_server_side_placement 'code'
wp option update gtm_server_side_web_container_id 'GTM-TESTID'

# Set explicitly rather than relying on the plugin's activation-time default:
# it decides whether event names carry the `_stape` suffix and whether events
# ship a `cart_state` payload, which specs assert on.
wp option update gtm_server_side_data_layer_custom_event_name 'yes'

# Only in the e2e environment, where tests/e2e/mu-plugins is loaded. Enable and
# path only, so the proxy's rewrite rule exists (the flush persists it). No API
# key: without one no page changes and /metrics answers 404. A proxy spec
# supplies the key for its own requests through storeOptions(), and the key's
# ":test" TLD sends them to *.stape.test, which stub-same-origin-upstream.php
# answers.
if wp plugin list --status=must-use --field=name | grep -qx 'stub-same-origin-upstream'; then
	echo "==> Same-origin proxy path /metrics, no API key"
	wp option update gtm_server_side_same_origin_enable 'yes'
	wp option update gtm_server_side_same_origin_path '/metrics'
	wp rewrite flush --hard
fi

echo
echo "Ready: $( wp option get home )/shop/  (wp-admin: admin / password)"
