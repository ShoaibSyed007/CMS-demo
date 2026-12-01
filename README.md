# CMS-demo

Senior CMS Developer technical assessment — a Shopify Online Store 2.0 bundle
builder and a standalone WordPress services pricing calculator.

> **Proprietary — All Rights Reserved.**
> Copyright © 2026 Syed Shoaib Akhtar.
> This code is published for assessment review only. You may read it. You may
> **not** copy, reuse, modify, redistribute or incorporate any part of it into
> another project, commercial or otherwise, without prior written permission.
> See [LICENSE](LICENSE) for the full terms and for the third-party exception
> that applies to the Shopify Skeleton theme files.

---

## Demo links

| Platform | Link | Notes |
|---|---|---|
| **WordPress** | https://smartoatmeal.s2-tastewp.com/ | The calculator is on the home page. No login needed. |
| **Shopify** | https://ropstam-cms-demo.myshopify.com/pages/bundle | Development store — **storefront password required**, supplied separately in the submission email. |

The Shopify store is a Shopify development store, which gates the storefront
behind a password by default. The password is not committed to this repository.

Both demo sites are temporary sandboxes. If a link has lapsed by the time you
read this, both parts install from source in a few minutes using the
instructions below.

---

## Requirements

| | Needs | Why |
|---|---|---|
| Shopify | Shopify CLI, an Online Store 2.0 compatible store | Push and preview the theme |
| WordPress | WordPress 6.0+, PHP 7.4+ | The plugin itself |
| WordPress | **WooCommerce** (optional) | Only for checkout. Without it the calculator still prices and totals; the Buy now button is simply not rendered. |

No build step, no package manager, no JavaScript framework, and no CSS
framework. Both deliverables are plain Liquid/PHP, vanilla JavaScript and
hand-written CSS.

---

## Contents

| Path | What it is |
|---|---|
| [`shopify/`](shopify/) | Shopify theme containing the **bundle builder** section |
| [`wordpress/services-calculator/`](wordpress/services-calculator/) | Standalone **Services Pricing Calculator** WordPress plugin |
| [`wordpress/demo-data/`](wordpress/demo-data/) | WordPress import file with six example services |

Both deliverables share one design rule: **money is handled only in integer
cents.** Prices are converted to cents server-side, summed as integers in
JavaScript, and divided by 100 exactly once — at the moment they are formatted
for display. No running total ever touches a floating point number.

---

## 1. Shopify — Bundle Builder

A native Online Store 2.0 section that lets a customer assemble a three-part
bundle and add all three items to the cart in a single request.

### Files

| File | Role |
|---|---|
| `shopify/sections/bundle-builder.liquid` | Markup and `{% schema %}` |
| `shopify/assets/bundle-builder.js` | `<bundle-builder>` custom element |
| `shopify/assets/bundle-builder.css` | Scoped styles |
| `shopify/templates/page.bundle-builder.liquid` | Alternate page template that renders the section |
| `shopify/locales/en.default*.json` | Translation keys (additive) |

### How it works

The merchant picks three collections in the theme editor, one per bundle group,
and writes a heading for each. The section queries each collection, renders its
products as a radio group, and offers a `<select>` of variants for any product
with more than one. The customer picks exactly one available variant per group;
the running total updates immediately.

**Cart integration.** One `POST` to `/cart/add.js` carrying all three variants,
each with shared line item properties:

```json
{ "items": [
  { "id": 68213216182365, "quantity": 1,
    "properties": { "_bundle_id": "d6578590-…", "_bundle_name": "Build your bundle" } },
  { "id": 68213215527005, "quantity": 1, "properties": { "…same _bundle_id…" } },
  { "id": 68213215723613, "quantity": 1, "properties": { "…same _bundle_id…" } }
]}
```

`_bundle_id` is a fresh UUID per add, shared across the three items so they can
be recognised as one bundle downstream.

**Availability** is read from Liquid's `variant.available`, which Shopify
derives from inventory tracking, inventory policy and quantity. Untracked
inventory and "continue selling when out of stock" variants stay purchasable;
a tracked variant at zero with a deny policy is disabled at both the product
and the option level, and the variant picker defaults to the first *available*
variant rather than the first one.

**Money.** `shop.money_format` is passed to the client and a JavaScript
formatter mirrors the `money` filter, so the live total formats identically to
the server-rendered prices. Verified end to end: a bundle displaying
`$2,379.85` produced a cart whose `total_price` was exactly `237985` cents.

**Theme editor lifecycle.** The custom element owns every listener, bound with
an `AbortController` signal, so `disconnectedCallback` is the entire teardown.
Section reloads cannot stack listeners, and an in-flight cart request is
aborted rather than resolving against detached DOM.

### Architecture notes

This theme is Shopify's **Skeleton theme**, which is block-first and whose
`AGENTS.md` forbids a `sections/` directory. The assessment required a section,
so one was added; every other convention was kept — assets live in `assets/`
(no `{% stylesheet %}` / `{% javascript %}`), all user-facing strings go through
`{{ '…' | t }}`, storefront URLs use `routes.*`, and `.theme-check.yml` remains
a pristine `extends: theme-check:recommended` with zero overrides.

No `presets` are declared: the theme has no JSON templates, so the section is
rendered statically from a `.liquid` template. Its settings are editable in the
theme editor, but it cannot be added, removed or reordered there.

### Install and test

```bash
cd shopify
shopify theme check
shopify theme dev --store your-store.myshopify.com
```

Then, in the admin: create a page, set its **Theme template** to
`page.bundle-builder`, and configure the three collections and headings in the
theme editor.

> **Pushing overwrites editor settings.** `shopify theme push` replaces the
> remote `config/settings_data.json`, which wipes any section configuration made
> in the theme editor. The committed `settings_data.json` holds the current
> configuration so a push restores it. If you change settings in the editor,
> pull before you push:
>
> ```bash
> shopify theme pull --only config/settings_data.json
> ```

Verify the line item properties after adding a bundle:

```js
fetch('/cart.js').then(r => r.json()).then(c => console.table(
  c.items.map(i => ({ id: i.variant_id, qty: i.quantity,
                      bundle: i.properties._bundle_id }))))
```

---

## 2. WordPress — Services Pricing Calculator

A plugin with no third-party dependencies that registers a Services post type
and renders an interactive pricing calculator through a shortcode, optionally
handing off to WooCommerce checkout.

### Files

| File | Role |
|---|---|
| `services-calculator.php` | Plugin header, constants, bootstrap, activation hooks |
| `includes/class-post-type.php` | `services` custom post type |
| `includes/class-meta-fields.php` | `base_price` / `delivery_time_days` meta, admin meta box |
| `includes/class-shortcode.php` | Assets, `WP_Query`, add-ons, rendering |
| `includes/class-admin-page.php` | The **Services → How It Works** reference screen |
| `includes/class-woocommerce.php` | Cart and checkout bridge |
| `assets/css/calculator.css` | Scoped front-end styles |
| `assets/css/admin.css` | Styles for the reference screen |
| `assets/js/calculator.js` | Vanilla JS calculator |

Everything lives under the `Ropstam\ServicesCalculator` namespace, with an
`rspc_` / `RSPC_` prefix for hooks, filters and CSS classes.

### How it works

**Post type.** `services`, public, `show_in_rest`, supporting title, editor,
thumbnail and excerpt.

**Metadata.** `base_price` (non-negative decimal) and `delivery_time_days`
(non-negative integer), both registered with `register_post_meta()` and exposed
to REST. The admin meta box verifies a nonce, checks `edit_post` capability,
skips autosaves and revisions, and sanitises every value — non-numeric input,
negatives and arrays all collapse safely rather than corrupting stored data.
Clearing a field deletes the meta so `get_post_meta()` falls back to the
registered default.

**Listing.** A secondary `WP_Query` fetches exactly three published services
ordered by `modified DESC`, with `no_found_rows` and term caching disabled,
followed by `wp_reset_postdata()`. The main query is never touched.

**Calculator.** Services are radio buttons — exactly one, stated in the
interface. Add-ons are checkboxes — any number — defined in a filterable array
with their own cent price and delivery-day modifier, kept entirely separate
from the service base price. Add-ons that shorten delivery never push the
estimate below one day.

**Layout.** Two columns: service selection on the left, a sticky panel on the
right holding the add-ons, a quantity control, the running total and the
checkout button. It collapses to one column below a 600px container.

Width comes from the theme rather than being hard-coded. The `align` attribute
applies the theme's own alignment class, because block themes commonly
constrain content to 650px, which is too narrow for two columns:

```
[services_calculator]                 wide    — the theme's wide width (default)
[services_calculator align="full"]    full    — spans the window
[services_calculator align="content"] content — the normal text column
```

**Assets** are registered on `wp_enqueue_scripts` and enqueued only when
`has_shortcode()` finds the tag in singular content, with a second idempotent
enqueue inside the shortcode callback covering widgets, blocks and template
calls. Registration and enqueueing are both guarded against duplication. The
admin stylesheet loads only on the reference screen.

**Reference screen.** **Services → How It Works** documents the shortcode, the
fields, the pricing rules and the filters. Its status panel, add-on table and
"showing right now" list are generated from live data, so they stay accurate
when a site filters the add-ons or the query.

### WooCommerce checkout

Optional. With WooCommerce active the panel gains a **Buy now** button that
adds the configuration to the cart and redirects to checkout, without a reload.

The browser posts **only identifiers** — service ID, add-on IDs, quantity and a
nonce. The server looks up the service meta and the add-on catalogue and
**recalculates the price itself**, so a tampered request cannot set its own
price. A single hidden virtual product, *Service booking*, carries the line;
its price is replaced per cart item through
`woocommerce_before_calculate_totals`. The chosen service, add-ons and delivery
estimate appear on the cart and checkout lines and are persisted onto the order
item.

Requests go to WooCommerce's own AJAX endpoint (`?wc-ajax=rspc_add_to_cart`),
which guarantees the cart is loaded — `admin-ajax.php` does not. The bridge
binds on `plugins_loaded`, because plugins load alphabetically and
`services-calculator` would otherwise initialise before WooCommerce exists.

Without WooCommerce nothing breaks: no button is rendered, no endpoint is
exposed, and administrators alone see a short notice explaining why.

### Filters

| Filter | Purpose |
|---|---|
| `rspc_post_type_args` | Post type registration arguments |
| `rspc_addons` | The add-on list and its pricing |
| `rspc_currency_settings` | Symbol, position, decimals and separators |
| `rspc_query_args` | The `WP_Query` arguments |

### Install and test

1. Copy `wordpress/services-calculator/` into `wp-content/plugins/` — or zip
   that folder and use **Plugins → Add New → Upload Plugin**. The zip must be
   rooted at `services-calculator/`, and on Windows build it with a tool that
   writes forward-slash paths; `Compress-Archive` writes backslashes, which
   WordPress unpacks into broken filenames.
2. Activate the plugin.
3. Optionally import the demo content:
   **Tools → Import → WordPress**, upload
   [`wordpress/demo-data/services-demo-data.xml`](wordpress/demo-data/services-demo-data.xml),
   and tick *Download and import file attachments*. Activate the plugin first,
   or the importer skips the posts because the post type does not exist yet.
   It adds six services, including a decimal price, a five-figure price and one
   with no delivery time, to exercise the edge cases.
4. Place the shortcode on a page:

```
[services_calculator]
[services_calculator heading="Choose your package" align="full"]
```

5. For checkout, activate WooCommerce and complete its setup wizard far enough
   to have a currency and a payment method. Deactivating and reactivating this
   plugin afterwards creates the *Service booking* carrier product; it is also
   created on demand at the first checkout.

Then check: both meta fields persist and reject bad input, the three most
recently modified services appear, updating a service moves it to the front,
the total and delivery estimate react to every selection, quantity multiplies
the total, the empty state renders when no services exist, the layout stacks
on a narrow screen, and — with WooCommerce — Buy now reaches checkout with the
service, add-ons and delivery shown on the line item.

---

## Verification

| Check | Result |
|---|---|
| Shopify Theme Check | 28 files, **0 offenses** |
| Shopify section + cart logic | 23 automated checks pass |
| Shopify cart round-trip | Verified on a live store — cart `total_price` matched the displayed total exactly |
| PHP syntax (8.2) | All 6 files lint clean |
| WordPress calculator logic | 17 automated checks pass |
| WordPress rendered markup | 14 automated checks pass |
| WordPress layout and checkout | 12 automated checks pass |
| WordPress live install | Verified on the demo site — totals, add-ons, quantity and delivery correct, no console errors |
| CSS | Parses clean |

The automated suites render the real Liquid and execute the real plugin PHP,
then drive the resulting markup with the real asset JavaScript in a DOM. They
cover integer-cent totals across several currency formats, inventory-driven
availability, the cart payload shape, error and loading states, repeated
clicks, section reloads, bfcache restores and the accessibility contract.

### Known limitations

- **No completed WooCommerce order.** The request the browser sends, the
  validation, and every failure path are covered by tests and verified against
  the live endpoint. A full purchase — price override, cart display, order meta
  — has not been run end to end.
- **Shopify demo stock.** Most products in the bundle collections on the demo
  store are out of stock, so each group offers a single choice. That is the
  correct behaviour for the data, not a fault.
- **Shopify editor settings.** `shopify theme push` overwrites the remote
  `config/settings_data.json`. The committed copy holds the section
  configuration; pull before pushing if settings were changed in the editor.

- **Overlapping collections.** If the same product is reachable from two bundle
  groups, the payload carries that variant twice and Shopify's cart merges the
  quantities, so the bundle lands as two line items rather than three.
- **Cart count.** The Skeleton theme renders `cart.item_count` server-side and
  ships no cart JavaScript, so the header badge updates on navigation rather
  than immediately. The section dispatches a `bundle-builder:added` event on
  `document` for themes that want to react.
- **Subscription products.** A product requiring a selling plan cannot be added
  without a `selling_plan` id; the cart API rejects it and the section surfaces
  the error rather than preventing the selection up front.

---

## Licence

See [LICENSE](LICENSE). In short: **All Rights Reserved** over the original
work in this repository.

The files under `shopify/` other than the bundle builder are Shopify's
**Skeleton theme**, used under the terms in `shopify/LICENSE.md`
(© 2018–present Shopify Inc.). Those terms are Shopify's, not mine, and are
unaffected by the licence above.
