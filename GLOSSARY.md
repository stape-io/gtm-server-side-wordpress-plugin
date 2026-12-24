# GTM Server Side for WordPress

The WordPress plugin that loads a merchant's Google Tag Manager setup, web and
server-side, on their site and fills the WooCommerce dataLayer.

## Language

### GTM setup

**Web GTM ID**:
The ID of the web GTM container the visitor's browser loads, in the form
`GTM-XXXXXXX`.
_Avoid_: Web Google Tag Manager ID, web container ID, GTM ID

**Server GTM container URL**:
The URL of the merchant's server-side GTM container, from which the web GTM
script and hits are served.
_Avoid_: web container URL, server URL, sGTM URL

**Stape container ID**:
The Stape identifier of the merchant's server GTM container hosted on Stape; it
turns on the custom loader.
_Avoid_: Stape container identifier, GTM Container Identifier, identifier

**Custom loader**:
The disguised GTM loader script that Stape builds for one Stape container ID, used
in place of Google's standard `gtm.js` to improve tracking accuracy.
_Avoid_: customer loader

### Consent

**Marketing consent**:
The visitor's consent to marketing cookies: Google Consent Mode's `ad_storage`
is granted. On a page without an `ad_storage` value, consent to Purpose 1 of its
IAB TCF banner stands in for it; a page with neither gets `_sbp` as before, once
GTM has run.
"Wait for marketing consent" makes `_sbp` wait for this consent; it is one
setting for the whole site, not part of a domain's setup.
_Avoid_: ad consent, cookie consent

**Consent reader**:
The script in the page's head that reads the visitor's marketing consent and
sets or deletes `_sbp` by it, while "Wait for marketing consent" is in effect.
All Stape CMS plugins share it.
_Avoid_: consent script, consent gate

**Consent gate**:
The script that holds GTM back with the placement "Load GTM with consent" until
the visitor grants `ad_storage` or `analytics_storage`. While the consent reader
is on the page, it also waits for `_sbp`, 1.5 seconds at most.
_Avoid_: consent loader, consent script

### Same Origin

**Same Origin**:
The mode where the site's own host serves the GTM loader by forwarding it from
the Stape container, so GTM loads first-party.
_Avoid_: proxy, reverse proxy (for the feature as a whole)

**Proxy path**:
The path on the site's own host where Same Origin answers, such as `/gtm`.
_Avoid_: same-origin path, Same-origin proxy path

### Multiple domains

**Main domain**:
The domain of the site's Site Address (its home URL). Its settings are the
default setup.
_Avoid_: primary domain, home domain

**Default setup**:
The General tab's Web GTM ID, Server GTM container URL, Stape container ID and
Cookie Keeper from before multiple domains. The main domain and every host
without a filled row of its own get it. Shown as the DEFAULT row.
_Avoid_: default row (for the settings), global setup

**Listed domain**:
A domain in the domains table, other than the main domain, taken from a
source.
_Avoid_: language domain (for the table's entries), market

**Domain row**:
A listed domain's settings. An empty row has every field empty and gives the
default setup; a filled row has any field set and uses only its own fields.
_Avoid_: domain setup, domain settings

**Source**:
The multilingual plugin a listed domain comes from: WPML, Polylang or
TranslatePress.
_Avoid_: provider, integration

**Left its source**:
Said of a listed domain that its source no longer lists. It keeps its row
until the admin deletes it.
_Avoid_: orphaned, removed domain

**Current domain**:
The host a page builds its Same Origin URL and its `_sbp` cookie domain from.
When the browser would reject a cookie for it (a host with no filled row
outside home_url()'s host), the cookie goes to the visitor's own host instead.
_Avoid_: request host (for this), active domain

### Testing

**Matrix site**:
An e2e WordPress site started with one multilingual plugin active and its
language domains on `*.localhost` hosts. Only the multi-domain specs run on it.
