# Multiple domains

With "Use multiple domains" on, a shopper on a listed domain with a filled
row gets that row's GTM container on every page of the journey, and a shopper
on the main domain, or on a domain whose row is empty, gets the default setup.
The proof is one shopper journey on `localhost` and the same journey on
`fr.localhost` of the Polylang matrix site, each loading only its own Web GTM
ID from its own Server GTM container URL.

## Sub-features

- `md-main` the main domain keeps the default setup through view item, add to
  cart and purchase.
- `md-filled-row` `fr.localhost` with a filled row loads that row's Web GTM ID
  from its Server GTM container URL on the product page, the cart add, the
  checkout and order received.
- `md-empty-row` a listed domain with an empty row (`de.localhost` below, once
  its row is emptied) gets the default setup. The e2e spec
  `multi-domain-snippet` covers it and the other hosts page by page.

## How to get to it (user POV)

- The admin turns on "Use multiple domains" on the General tab and fills the
  fr row. Here WP-CLI writes the same options.
- The shopper opens the shop on `fr.localhost`, adds a product and orders it.

## Driving it with journey.mjs

Preconditions:

- The Polylang matrix site runs from this checkout
  (`npm run env:e2e:polylang:start`, on another port through
  `.wp-env.e2e.polylang.override.json` when 8889 is taken), and
  `VERIFY_SITE=polylang .claude/skills/verify/scripts/doctor.sh` passes,
  `fr.localhost` included.
- The toggle and two filled rows, each on a server URL of its own (the URLs
  don't resolve; the request is the proof):

  ```bash
  W() { npx wp-env --config=.wp-env.e2e.polylang.json run cli wp "$@"; }
  W option update gtm_server_side_multi_domain_enable yes
  W option update gtm_server_side_domains '{"fr.localhost":{"source":"polylang","web_container_id":"GTM-FRVRFY1","web_container_url":"https://sgtm.fr.example.test","web_identifier":"","cookie_keeper":""},"de.localhost":{"source":"polylang","web_container_id":"GTM-DEVRFY1","web_container_url":"https://sgtm.de.example.test","web_identifier":"","cookie_keeper":""}}' --format=json
  ```

- A product: `VERIFY_SITE=polylang .claude/skills/verify/scripts/product.sh create "E2E verify MD Mug $RANDOM" 20`;
  note its id and slug.

Runs (`WP_BASE_URL` is the site's port):

- **Main domain.**
  `node .claude/skills/verify/scripts/journey.mjs md-main goto=/product/<slug>/ expect=view_item 'request=gtm.js?id=GTM-TESTID' 'click=css:form.cart > button:/add to cart/i' expect=add_to_cart quiet=2000 count=add_to_cart=1 goto=/checkout/ 'fill=Email address=<email>' 'fill=First name=E2E' 'fill=Last name=Verify' 'fill=/^Address$/=1 Test St' 'fill=City=San Francisco' 'fill=ZIP Code=94105' 'click=radio:Cash on delivery' 'click=button:Place order' expect=purchase 'request=gtm.js?id=GTM-TESTID' quiet=2000 count=purchase=1`
- **fr.localhost.** `host=fr.localhost` first, then the product page, the cart
  add through WooCommerce's add-to-cart link, the checkout, and the order
  placed over the Store API from that page (see Gotchas):
  `node .claude/skills/verify/scripts/journey.mjs md-fr host=fr.localhost goto=/product/<slug>/ expect=view_item 'request=sgtm.fr.example.test/gtm.js?id=GTM-FRVRFY1' 'goto=/?add-to-cart=<id>' expect=add_to_cart quiet=2000 count=add_to_cart=1 goto=/checkout/ expect=begin_checkout "eval=<place order script>" expect=purchase quiet=2000 count=purchase=1 eval=location.href`,
  where the place order script is
  `(async()=>{const a={first_name:'E2E',last_name:'Verify',address_1:'1 Test St',city:'San Francisco',state:'CA',postcode:'94105',country:'US'};const c=await fetch('/wp-json/wc/store/v1/cart');const r=await fetch('/wp-json/wc/store/v1/checkout',{method:'POST',headers:{'Content-Type':'application/json',Nonce:c.headers.get('nonce')},body:JSON.stringify({billing_address:{...a,email:'<email>'},shipping_address:a,payment_method:'cod'})});const j=await r.json();const u=new URL(j.payment_result.redirect_url);u.host=location.host;setTimeout(()=>{location.href=u.toString()},0);return j.order_id})()`.
- **Read the proof.** `requests.json` lists each request with the page it came
  from: every page on `localhost` requests
  `www.googletagmanager.com/gtm.js?id=GTM-TESTID` and nothing on
  `sgtm.*.example.test`; every page on `fr.localhost` requests
  `sgtm.fr.example.test/gtm.js?id=GTM-FRVRFY1` and nothing else. `pushes.json`
  holds `view_item`, `add_to_cart`, `begin_checkout` and `purchase` with each
  page's URL on its own host.
- **Side effect.** `W wc shop_order list --user=admin --fields=id,status,total`
  lists both orders, `processing`, at the price.

## Gotchas

- The product and WooCommerce's pages aren't translated (Polylang free has no
  WooCommerce integration), so links on `fr.localhost` point at `localhost`:
  the product page's add-to-cart form posts there, which leaves the domain.
  The `?add-to-cart=<id>` link, which a shop's classic button falls back to,
  stays on it.
- wp-env pins the site URL, so the Checkout block on `fr.localhost` sends its
  Store API calls to `localhost`, which Chromium refuses across origins
  ("Could not get a valid response from the server"). The order goes through
  the same endpoint from the page itself, as `placeOrderThroughStoreApi()` in
  the e2e suite does, and the browser then opens order received on
  `fr.localhost`. A live site serving its own Site Address per domain doesn't
  have this.
- The add-to-cart form reloads the product page on `localhost`, so
  `view_item` shows twice there, once per page load.
- Clean up: delete the orders and the product, then
  `W option delete gtm_server_side_multi_domain_enable` and
  `W option delete gtm_server_side_domains`.
