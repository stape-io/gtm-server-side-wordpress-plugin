=== Plugin Name ===
Contributors: gtmserver,bukashk0zzz
Tags: google tag manager, google tag manager server side, gtm, gtm server side, tag manager, tagmanager, analytics, google, serverside, server-side, gtag
Requires at least: 5.2.0
Tested up to: 7.1.0
Stable tag: 2.4.0
License: GPLv2 or later
License URI: http://www.gnu.org/licenses/gpl-2.0.html

Google Tag Manager Server Side Integration Made Easy

== Description ==

If you are looking for the easiest way to implement server-side tracking on your WordPress website, the GTM Server Side plugin by stape.io is the best solution. It helps to easily modify the gtm script with the tagging server URL, adds a custom loader, and sends data layer events and webhooks.


GTM Server Side plugin by stape.io features:

* Add web Google Tag Manager script on every website page.
* Work with any other WP plugin that inserts gtm script on the website.
* Adds custom loader, which makes Google Tag Manager and Google Analytics tracking invisible to ad blockers and other tracking prevention mechanisms.
* Sends events to GTM server side without any JS library and optimizes page speed.
* Adds e-commerce Data Layer events.
* Adds user data to Data Layer events.
* Sends webhooks.
* Provides the possibility to manage dynamic generation of data layer fields.
* Native Same Origin proxy.

Benefits of GTM Server Side plugin by stape.io:

* Increase cookies lifetime when using a custom domain for server Google Tag Manager container.
* Increases the accuracy of tracking when the custom loader is enabled.
* Simplifies the process of adding GTM script on the website and delivering e-commerce and user data.

== Installation ==

1. Unzip and upload the "gtm-server-side" to the "/wp-content/plugins/" directory.
2. Activate the plugin through the "Plugins" menu in WordPress.
3. Go to "Settings / GTM Server Side" and enter your GTM Server Side URL and set additional options.

== Frequently Asked Questions ==

= What is Google Tag Manager? =

Please refer to the official <a href="https://marketingplatform.google.com/about/tag-manager/">Google Tag Manager Documentation</a>.

= What is Google Tag Manager Server Side? =

Please refer to the technical description of <a href="https://stape.io/blog/what-is-google-tag-manager-server-side-tracking">Google Tag Manager Server Side</a>.

= Where I can get GTM Server Side URL? =

Please refer to blog post <a href="https://stape.io/blog/how-to-set-up-google-tag-manager-server-side-container">how to set up Google Tag Manager Server Side Container</a>.

= Does the plugin support WooCommerce =

Yes, please refer to the blog post on how to setup <a href="https://stape.io/blog/how-to-add-google-analytics-and-facebook-pixels-to-wordpress-using-google-tag-manager-server-container">server side Tagging For WordPress with WooCommerce</a>.

= How do I keep customer data out of shared page caches? =

Return `true` from the `gtm_server_side_is_page_cached` filter on every page your site may serve to multiple visitors, including the request that fills the cache. The default is `false`. The plugin keeps the GTM loader and catalog events, omits login state, user data and cart state, and skips visitor-specific footer events on those pages.

Purge existing cached pages after enabling the filter. Keep cart, checkout, account and order confirmation pages out of shared caches, as WooCommerce and other plugins may still render customer details.

= Can I integrate Facebook Conversion API with Google Tag Manager server side? =

Yes. <a href="https://stape.io/blog/how-to-set-up-facebook-conversion-api">How to Setup Facebook Conversion API</a>.

= Does the plugin clear page caches after I change a domain's settings? =

When you save a change to "Use multiple domains" or to a domain row, the plugin clears the page cache of WP Super Cache, WP Rocket, LiteSpeed Cache and W3 Total Cache, whichever are active, so every domain serves its new setup. A save that changes only the DEFAULT row clears nothing. Three cases need you:

* Cloudflare: the plugin never purges Cloudflare, because the Cloudflare plugin can only purge your whole zone. If Cloudflare caches your pages (APO or a Cache Everything rule), purge it by hand after you change a domain row. One exception: when WP Rocket's own Cloudflare add-on is connected and your zone has a Cache Everything page rule, WP Rocket purges your whole Cloudflare zone each time its cache is cleared, this purge included.
* W3 Total Cache: with Page Cache on, it redirects every domain other than your Site Address to that address, so a language domain never shows its own setup. Turn on "Cache alias hostnames" under Performance > Page Cache > Advanced and list your language domains in "Additional home URLs".
* WP Rocket: it caches a domain only when it has a config file for it in `wp-content/wp-rocket-config/`. It writes those for your Site Address and for the language domains of the translation plugins it supports. A domain without one still gets its own setup, but uncached; to cache it, add its config file with WP Rocket's `rocket_config_files_path` filter.

== Screenshots ==

1. General plugin settings.
2. Data Layer settings.
3. Webhooks settings.
4. Menu item in the settings panel.

== Changelog ==

= 2.4.0 =
* New (Beta): "Use multiple domains" on the General tab. A site that serves languages on their own domains through WPML, Polylang or TranslatePress can give each domain its own Web GTM ID, Server GTM container URL, Stape container ID and Cookie Keeper. Domains are listed automatically from the multilingual plugin. Off by default; a domain left empty, and every domain while the setting is off, keeps the site's main setup.
* New: with multiple domains on, each domain gets its own custom loader, disguised GTM ID and identifier, and its _sbp cookie on its own domain. A loader error shows in that domain's row only.
* New: with Same Origin on, GTM loads through the proxy path on every listed domain, and the domains table tests the proxy on each domain.
* New: placement "Update existing web GTM script" (GTM4WP) uses the visitor's domain setup.
* New: after a multiple-domains change, the plugin purges WP Super Cache, WP Rocket, LiteSpeed Cache and W3 Total Cache, so no domain keeps a cached page with another domain's snippet. The Cloudflare zone is not purged.
* Same Origin is no longer marked Beta.
* Fixed the Same Origin proxy path answering 404, so GTM did not load, after Same Origin was saved for the first time on a site. Until now it took a second save or re-saving the permalinks.

= 2.3.12 =
* New: a view_item event is pushed when the shopper picks a variation on a variable product page, with the chosen variation as the item.
* New: login_state is added to the data layer on every page.
* New: the Cart and Mini-Cart blocks now send remove_from_cart, and add_to_cart / remove_from_cart on quantity changes, with ecommerce.value.
* New: view_cart sends the cart total as ecommerce.value. cart_total and cart_state are unchanged.
* Fixed new_customer being true for every guest purchase. A guest with an earlier order under the same billing email is now reported as a returning customer, in both the data layer and the purchase webhook.
* Fixed remove_from_cart in the classic cart sending item_id as a number and no ecommerce.value.
* Fixed item_variant being blank for a variation added with an "Any" attribute in view_cart, begin_checkout and purchase. It now reports the value the shopper chose.
* Fixed add_to_cart reporting the parent product instead of the chosen variation when a theme or plugin adds a variable product over AJAX.
* Fixed add_to_cart being sent twice on themes that add to cart over AJAX by posting the product form to the product page, such as Blocksy.
* Fixed add_to_cart not being sent from the product page when a side-cart plugin, such as FunnelKit Cart, replaces WooCommerce's add to cart with its own AJAX handler.
* Fixed data layer events throwing "dataLayer is not defined" when no GTM snippet is printed (placement "Disable", excluded roles). The plugin now creates dataLayer before its pushes, so with placement "Disable" a GTM container loaded later receives these events, and their counts go up.
* Fixed sign_up being lost after registration on wp-login.php. It is now pushed on the first storefront page after registering.
* Fixed "Load GTM with consent" not loading GTM for returning visitors who had already consented when the consent tool restores stored consent early (e.g. CookieYes). GTM now loads by the latest consent state.
* Fixed "Load GTM with consent" saving an empty Web GTM ID. The ID is now required for this placement; a store that saved it empty must enter it on its next save.
* Fixed "Decorate dataLayer event name" turning back on after the plugin is deactivated and reactivated. Saved settings are kept.

= 2.3.11 =
* Security: hardened the same-origin proxy so it only forwards requests to the configured Stape container. Thanks to Joep van Antwerpen for the responsible disclosure, coordinated by WPScan.
* Fixed same-origin sites loading no GTM when the custom loader could not be fetched from Stape (an API error, a timeout, or a proxy path saved with a trailing slash, which the API rejects). They now fall back to the standard GTM snippet from googletagmanager.com, the trailing slash is no longer sent to the API, and the same-origin settings show a warning with the reason until the loader is fetched.
* Fixed the same-origin proxy dropping the trailing slash of the requested path. WordPress trims it before the proxy sees the request, and the container treats /fps/<id>/ and /fps/<id> as different URLs, so first-party Google tag requests failed with 400.

= 2.3.10 =
* Removed the end-to-end test tooling (tests/, bin/, the wp-env and Playwright/Vitest configs) that 2.3.9 accidentally shipped in the plugin package. None of it was loaded by the plugin; the package is back to runtime files only.

= 2.3.9 =
* Fixed the purchase event firing for checkouts that never completed. It was printed in the footer of whatever page rendered after the order was created, with no status check, so a declined card sent a full-value purchase. It now fires only on the order confirmation page, either the order received endpoint or a custom thank you page that runs woocommerce_thankyou (CartFlows, FunnelKit, Elementor), and never for failed or cancelled orders. Unpaid orders still count: cash on delivery and bank transfer are unpaid at that point and are real sales. Stores whose confirmation page does neither can correct the check with the gtm_server_side_is_order_confirmation_page filter.
* Fixed add_to_cart not being tracked when the add loads a page: AJAX add to cart turned off, a ?add-to-cart= link, or a single product form that submits normally. The click-time push was lost with the page, so the added item is now stored in the WooCommerce session and pushed on the next page render. Adds over AJAX or the Store API keep pushing at click time. Themes that AJAX-ify these links or forms are covered by the added_to_cart event. Grouped products in the "Add to Cart with Options" block are tracked too.
* Fixed add_to_cart being lost on WooCommerce Blocks "Add to cart" buttons when the click landed on the button's inner label instead of the button itself.

= 2.3.8 =
* Fixed the same-origin proxy reaching the container without the visitor's IP address, which made analytics report every visitor from the server's own location. The proxy turns a browser request into a server-to-server one, so the visitor's address is now resolved from the incoming request and restated upstream in X-Forwarded-For and X-Real-IP. Forwarding headers are trusted for that lookup by default; sites that terminate connections directly can opt out with the gtm_server_side_trust_proxy_client_ip filter, and gtm_server_side_same_origin_client_ip overrides the resolved address outright.

= 2.3.7 =
* Fixed the same-origin service worker returning a 404. The tag container registers it from a proxied iframe, using a ".js" URL built at runtime that the web server answers from its static file handler before WordPress can proxy it. The registration now goes out as ".load", like the loader already does.

= 2.3.6 =
* Fixed a JavaScript error ("item is not iterable") that broke the add_to_cart data layer event when adding a grouped product to the cart.
* Tested up to WordPress 7.1.0

= 2.3.5 =
* Fixed the same-origin loader rewrite so that only the proxied loader URL is changed from ".js" to ".load", leaving the gtm.js bootstrap event name and third-party URLs untouched.
* The ".js" to ".load" rewrite is now applied to every generated loader snippet, including the ones refreshed by cron.
* Fixed same-origin proxy responses that set more than one cookie: repeated Set-Cookie headers are no longer merged into a single malformed header.

= 2.3.4 =
* Fixed a "Cannot modify header information" warning caused by the cookie keeper running on WP-Cron and WP-CLI requests.

= 2.3.3 =
* Added a proxy status check that confirms the server_container_url to use in web GTM once the same-origin proxy path is verified.
* Same-origin settings are now validated before saving: the proxy path must start with "/" and the container API key must match the expected format.

= 2.3.2 =
* Extended item_brand sources in Advanced parameters: all product taxonomies are now selectable.

= 2.3.1 =
* Fixed HTML entity serialization in product item_name and item_category fields for Data Layer ecommerce events and webhook item payloads.

= 2.3.0 =
* Introduction of Same Origin functionality.

= 2.2.0 =
* Introduction of Dynamic Data Layer configuration.

= 2.1.48 =
* Fixed purchase event.

= 2.1.47 =
* Fixed "gtm_server_side_order_id" cookie.
* Added EU endpoint for custom loader.

= 2.1.46 =
* Tested up to WordPress 7.0.0

= 2.1.45 =
* Exclude GTM from loading for specific WordPress user roles.

= 2.1.44 =
* Added Consent-Based GTM Injection.

= 2.1.43 =
* Customer loader creation via API is enabled.

= 2.1.42 =
* Added customer loader via API.
* Fixed "gtm_server_side_state_cart_data" ajax request.

= 2.1.41 =
* Tested up to WordPress 6.9.0

= 2.1.40 =
* Added "cart_state" to DataLayer

= 2.1.39 =
* Rename "product" to "accountType"
* Added some cookies to the purchase webhook list

= 2.1.38 =
* Added "select_item" event

= 2.1.37 =
* Fix: submit button

= 2.1.36 =
* Added imageUrl field to dataLayer
* Added header "x-stape-app-version"

= 2.1.35 =
* Fix tab Customer Match

= 2.1.34 =
* Fix tab Customer Match

= 2.1.33 =
* Add description for tab Customer Match

= 2.1.32 =
* Added "Customer Match" settings
* Fix: new_customer value

= 2.1.31 =
* Request parameters have been changed

= 2.1.30 =
* Added discount for order item

= 2.1.29 =
* Tested up to WordPress 6.8.0

= 2.1.28 =
* Tested up to WordPress 6.8.0

= 2.1.27 =
* Tested up to WordPress 6.7.1

= 2.1.26 =
* Send discount amount in webhook

= 2.1.25 =
* Removed "Stape Analytics support" setting

= 2.1.24 =
* Added Order paid completed webhook
* Added cart_hash key to webhooks

= 2.1.23 =
* Fix purchase event

= 2.1.22 =
* Tested up to WordPress 6.7

= 2.1.21 =
* Fix purchase event
* Removed iframe code
* Fix remove product from cart

= 2.1.20 =
* Change JS code
* Added option "Stape Analytics support"

= 2.1.19 =
* Added "view_item_list" event
* "ecomm_pagetype" key added to dataLayer
* Added Order paid webhook

= 2.1.18 =
* Added sending _ga_* cookies to webhook for a new order

= 2.1.17 =
* Tested up to WordPress 6.6

= 2.1.16 =
* Hidden option "Update existing web GTM script"

= 2.1.15 =
* Removing empty field fields user_data before sending event

= 2.1.14 =
* Added sending - Decorate dataLayer event name

= 2.1.13 =
* Custom loader update

= 2.1.12 =
* Add more cookies to the list of cookies that are sent to the server

= 2.1.11 =
* Tested up to WordPress 6.4.2

= 2.1.10 =
* Changed validation for field - Server GTM container URL

= 2.1.9 =
* Tested up to WordPress 6.4

= 2.1.8 =
* Changed settings text

= 2.1.7 =
* Tested up to WordPress 6.3

= 2.1.6 =
* Fix session bug
* Added sending cookies
* Add events: view_cart, remove_from_cart

= 2.1.5 =
* Fix bug with versions numbers

= 2.1.4 =
* Fix bug on webhooks tab

= 2.1.3 =
* Settings field "GTM server container URL" is not required

= 2.1.2 =
* Added support for WordPress 6.2

= 2.1.1 =
* Fix user data on purchase event

= 2.1.0 =
* Added setting "Cookie Keeper"

= 2.0.2 =
* Updated description and screenshots

= 2.0.1 =
* Updated description and screenshots

= 2.0.0 =
* Changed plugin settings page. Added two new tabs - Data Layer and Webhooks.
* Added integration with WooCommerce plugin.
* Data Layer tab. Added the ability to track e-commerce events for the Data Layer - Login, SignUp, ViewItem, AddToCart, BeginCheckout. Including user data.
* Webhooks tab. Added the ability to send Purchase or Refund data to a third-party URL.

= 1.1.4 =
* Added support for WordPress 6.1

= 1.1.3 =
* Added support for WordPress 6.0

= 1.1.2 =
* Improve security

= 1.1.1 =
* Added support for WordPress 5.9

= 1.1.0 =
* Added support of Stape custom loader.

= 1.0.5 =
* Update regarding Gtm Server to Stape rename.

= 1.0.4 =
* Fixed issues regarding GTM SS debugger

= 1.0.3 =
* Added support for WordPress 5.7
* Added more links to how to setup instructions

= 1.0.2 =
* Added ecommerce events

= 1.0.1 =
* Assets and texts update.

= 1.0.0 =
* Init release.
