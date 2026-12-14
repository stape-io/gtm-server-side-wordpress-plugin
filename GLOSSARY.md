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

### Same Origin

**Same Origin**:
The mode where the site's own host serves the GTM loader by forwarding it from
the Stape container, so GTM loads first-party.
_Avoid_: proxy, reverse proxy (for the feature as a whole)

**Proxy path**:
The path on the site's own host where Same Origin answers, such as `/gtm`.
_Avoid_: same-origin path, Same-origin proxy path

### Testing

**Matrix site**:
An e2e WordPress site started with one multilingual plugin active and its
language domains on `*.localhost` hosts. Only the multi-domain specs run on it.
