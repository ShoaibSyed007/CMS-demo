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

## Contents

| Path | What it is |
|---|---|
| [`shopify/`](shopify/) | Shopify theme containing the **bundle builder** section |
| [`wordpress/services-calculator/`](wordpress/services-calculator/) | Standalone **Services Pricing Calculator** WordPress plugin |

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

A dependency-free plugin that registers a Services post type and renders an
interactive pricing calculator through a shortcode.

### Files

| File | Role |
|---|---|
| `services-calculator.php` | Plugin header, constants, bootstrap, activation hooks |
| `includes/class-post-type.php` | `services` custom post type |
| `includes/class-meta-fields.php` | `base_price` / `delivery_time_days` meta, admin meta box |
| `includes/class-shortcode.php` | Assets, `WP_Query`, add-ons, rendering |
| `assets/css/calculator.css` | Scoped styles |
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

**Assets** are registered on `wp_enqueue_scripts` and enqueued only when
`has_shortcode()` finds the tag in singular content, with a second idempotent
enqueue inside the shortcode callback covering widgets, blocks and template
calls. Registration and enqueueing are both guarded against duplication.

### Filters

| Filter | Purpose |
|---|---|
| `rspc_post_type_args` | Post type registration arguments |
| `rspc_addons` | The add-on list and its pricing |
| `rspc_currency_settings` | Symbol, position, decimals and separators |
| `rspc_query_args` | The `WP_Query` arguments |

### Install and test

Copy `wordpress/services-calculator/` into `wp-content/plugins/`, activate it,
then place the shortcode on a page:

```
[services_calculator]
[services_calculator heading="Choose your package"]
```

Create at least three services with a title, excerpt, featured image, base
price and delivery time. Then check: both meta fields persist, the three most
recently modified services appear, updating a service moves it to the front,
the total and delivery estimate react to every selection, the empty state
renders when no services exist, and the layout stacks below 782px.

---

## Verification

| Check | Result |
|---|---|
| Shopify Theme Check | 28 files, **0 offenses** |
| Shopify section + cart logic | 23 automated checks pass |
| Shopify cart round-trip | Verified on a live store — cart `total_price` matched the displayed total exactly |
| PHP syntax (8.2) | All 4 files lint clean |
| WordPress calculator logic | 17 automated checks pass |
| CSS | Parses clean |

The automated suites render the real Liquid and drive the real asset
JavaScript in a DOM, covering integer-cent totals across several currency
formats, inventory-driven availability, the cart payload shape, error and
loading states, repeated clicks, section reloads and the accessibility
contract.

### Known limitations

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
