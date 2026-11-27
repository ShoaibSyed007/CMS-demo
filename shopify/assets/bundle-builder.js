/*
 * Bundle builder — sections/bundle-builder.liquid
 *
 * One custom element per section instance. The element owns every listener,
 * so the theme editor section lifecycle needs no explicit wiring: a section
 * reload tears the old element out of the DOM (disconnectedCallback aborts its
 * listeners and any in-flight request) and upgrades the replacement element
 * (connectedCallback re-binds). The module itself is evaluated once per page,
 * which keeps listeners from stacking up across reloads.
 *
 * Money is handled exclusively in integer cents. Division by 100 happens only
 * inside formatMoney, at render time, so no running total ever touches a float.
 */

const SELECTORS = {
  group: "[data-bundle-group]",
  product: "[data-bundle-product]",
  radio: "[data-bundle-product-radio]",
  variantSelect: "[data-bundle-variant-select]",
  productPrice: "[data-bundle-product-price]",
  total: "[data-bundle-total]",
  submit: "[data-bundle-submit]",
  submitText: "[data-bundle-submit-text]",
  status: "[data-bundle-status]",
  error: "[data-bundle-error]",
  strings: "[data-bundle-strings]",
};

const FALLBACK_STRINGS = {
  progress: "[[count]] of [[total]] products selected.",
  ready: "Bundle complete. Total [[price]].",
  adding: "Adding your bundle to the cart.",
  added: "Bundle added to your cart.",
  adding_label: "Adding…",
  error_incomplete: "Select one product from each group before adding the bundle.",
  error_unavailable: "One of the selected options is no longer available. Please choose another.",
  error_generic: "The bundle could not be added to your cart. Please try again.",
};

/*
 * Mirrors Shopify's `money` filter on the client using the shop's own
 * `money_format`, so the total matches the server-rendered prices. The format
 * string decides both the precision and the separators.
 */
const MONEY_PLACEHOLDER = /\{\{\s*(\w+)\s*\}\}/;

const MONEY_RULES = {
  amount: { precision: 2, thousands: ",", decimal: "." },
  amount_no_decimals: { precision: 0, thousands: ",", decimal: "." },
  amount_with_comma_separator: { precision: 2, thousands: ".", decimal: "," },
  amount_no_decimals_with_comma_separator: { precision: 0, thousands: ".", decimal: "," },
  amount_with_apostrophe_separator: { precision: 2, thousands: "'", decimal: "." },
  amount_with_space_separator: { precision: 2, thousands: " ", decimal: "," },
  amount_no_decimals_with_space_separator: { precision: 0, thousands: " ", decimal: "," },
  amount_with_period_and_space_separator: { precision: 2, thousands: " ", decimal: "." },
};

function formatMoney(cents, format) {
  if (!Number.isFinite(cents)) {
    return "";
  }

  const pattern = format ? format.match(MONEY_PLACEHOLDER) : null;
  const rule = MONEY_RULES[pattern ? pattern[1] : "amount"] ?? MONEY_RULES.amount;

  const sign = cents < 0 ? "-" : "";
  const absolute = Math.abs(Math.round(cents));
  const units = String(Math.floor(absolute / 100));
  const remainder = String(absolute % 100).padStart(2, "0");

  const grouped = units.replace(/\B(?=(\d{3})+(?!\d))/g, rule.thousands);
  const amount =
    rule.precision > 0 ? `${sign}${grouped}${rule.decimal}${remainder}` : `${sign}${grouped}`;

  return pattern ? format.replace(MONEY_PLACEHOLDER, amount) : amount;
}

function interpolate(template, values) {
  return String(template).replace(/\[\[(\w+)\]\]/g, (match, token) =>
    Object.hasOwn(values, token) ? String(values[token]) : match,
  );
}

/* Shopify variant ids and prices are integers; anything else is a bad read. */
function toInteger(value) {
  const parsed = Number.parseInt(value, 10);
  return Number.isSafeInteger(parsed) ? parsed : null;
}

function bundleId(sectionId) {
  if (globalThis.crypto?.randomUUID) {
    return globalThis.crypto.randomUUID();
  }

  return `${sectionId}-${Date.now()}-${Math.random().toString(36).slice(2, 10)}`;
}

class BundleBuilder extends HTMLElement {
  #listeners = null;
  #request = null;
  #pending = false;
  #strings = FALLBACK_STRINGS;
  #defaultSubmitLabel = "";

  connectedCallback() {
    this.#strings = this.#readStrings();
    this.#listeners = new AbortController();

    const { signal } = this.#listeners;

    /*
     * Delegated on the root: `change` bubbles from both the radios and the
     * variant selects, and `click` from the submit button, so adding or
     * removing products never adds or removes a listener.
     */
    this.addEventListener("change", this.#onChange, { signal });
    this.addEventListener("click", this.#onClick, { signal });

    const submitText = this.querySelector(SELECTORS.submitText);
    this.#defaultSubmitLabel = submitText ? submitText.textContent.trim() : "";

    this.#render({ announce: false });
  }

  disconnectedCallback() {
    this.#listeners?.abort();
    this.#listeners = null;

    /* A section reload mid-request must not resolve against a detached DOM. */
    this.#request?.abort();
    this.#request = null;
    this.#pending = false;
  }

  get #isReady() {
    return this.dataset.ready === "true";
  }

  get #groupTotal() {
    return toInteger(this.dataset.groupTotal) ?? 0;
  }

  #readStrings() {
    const script = this.querySelector(SELECTORS.strings);

    if (!script) {
      return FALLBACK_STRINGS;
    }

    try {
      return { ...FALLBACK_STRINGS, ...JSON.parse(script.textContent) };
    } catch {
      return FALLBACK_STRINGS;
    }
  }

  #onChange = (event) => {
    const radio = event.target.closest(SELECTORS.radio);

    if (radio) {
      this.#render({ announce: true });
      return;
    }

    const select = event.target.closest(SELECTORS.variantSelect);

    if (!select) {
      return;
    }

    const item = select.closest(SELECTORS.product);
    const option = select.selectedOptions[0];
    const price = item?.querySelector(SELECTORS.productPrice);

    /*
     * `money_format` is merchant-controlled and may contain markup, which is
     * why the formatted price is carried as a pre-rendered string.
     */
    if (price && option?.dataset.variantPriceFormatted) {
      price.innerHTML = option.dataset.variantPriceFormatted;
    }

    /* Picking a variant implies picking the product it belongs to. */
    const ownRadio = item?.querySelector(SELECTORS.radio);

    if (ownRadio && !ownRadio.disabled && !ownRadio.checked) {
      ownRadio.checked = true;
    }

    this.#render({ announce: true });
  };

  #onClick = (event) => {
    if (!event.target.closest(SELECTORS.submit)) {
      return;
    }

    event.preventDefault();
    this.#addBundle();
  };

  /*
   * Resolves one group to the variant the customer has chosen, or null when the
   * group has no valid selection. Disabled radios and disabled options are
   * treated as no selection, so a sold-out option can never reach the cart.
   */
  #selectionFor(group) {
    const radio = group.querySelector(`${SELECTORS.radio}:checked`);

    if (!radio || radio.disabled) {
      return null;
    }

    const item = radio.closest(SELECTORS.product);

    if (!item) {
      return null;
    }

    const select = item.querySelector(SELECTORS.variantSelect);
    const title = item.dataset.productTitle ?? "";

    if (select) {
      const option = select.selectedOptions[0];

      if (!option || option.disabled || select.disabled) {
        return null;
      }

      const id = toInteger(option.value);
      const price = toInteger(option.dataset.variantPrice);

      return id === null || price === null ? null : { id, price, title };
    }

    const id = toInteger(item.dataset.variantId);
    const price = toInteger(item.dataset.variantPrice);

    return id === null || price === null ? null : { id, price, title };
  }

  #selections() {
    return Array.from(this.querySelectorAll(SELECTORS.group), (group) =>
      this.#selectionFor(group),
    );
  }

  #render({ announce }) {
    const selections = this.#selections();
    const chosen = selections.filter(Boolean);

    /* Integer cents throughout; the only division happens in formatMoney. */
    const totalCents = chosen.reduce((sum, selection) => sum + selection.price, 0);
    const total = this.querySelector(SELECTORS.total);

    if (total) {
      total.innerHTML = formatMoney(totalCents, this.dataset.moneyFormat);
    }

    const complete = this.#isReady && chosen.length === this.#groupTotal;
    const submit = this.querySelector(SELECTORS.submit);

    if (submit && !this.#pending) {
      submit.disabled = !complete;
    }

    if (!announce) {
      return;
    }

    this.#clearError();

    if (complete) {
      this.#setStatus(
        interpolate(this.#strings.ready, {
          price: formatMoney(totalCents, this.dataset.moneyFormat).replace(/<[^>]*>/g, ""),
        }),
      );
      return;
    }

    this.#setStatus(
      interpolate(this.#strings.progress, {
        count: chosen.length,
        total: this.#groupTotal,
      }),
    );
  }

  #setStatus(message) {
    const status = this.querySelector(SELECTORS.status);

    if (status) {
      status.textContent = message;
    }
  }

  #showError(message) {
    const error = this.querySelector(SELECTORS.error);

    if (error) {
      error.textContent = message;
      error.hidden = false;
    }
  }

  #clearError() {
    const error = this.querySelector(SELECTORS.error);

    if (error) {
      error.textContent = "";
      error.hidden = true;
    }
  }

  #setBusy(busy) {
    const submit = this.querySelector(SELECTORS.submit);
    const submitText = this.querySelector(SELECTORS.submitText);

    this.#pending = busy;

    if (submit) {
      submit.disabled = busy;
      submit.setAttribute("aria-busy", busy ? "true" : "false");
    }

    if (submitText) {
      submitText.textContent = busy ? this.#strings.adding_label : this.#defaultSubmitLabel;
    }
  }

  async #addBundle() {
    /* Repeated clicks while a request is open are ignored, not queued. */
    if (this.#pending) {
      return;
    }

    const selections = this.#selections();
    const chosen = selections.filter(Boolean);

    if (!this.#isReady || chosen.length !== this.#groupTotal) {
      /*
       * A group that holds a checked radio but resolves to no selection means
       * the chosen variant went unavailable, which is a different fix for the
       * customer than simply not having chosen yet.
       */
      const stale = Array.from(this.querySelectorAll(SELECTORS.group)).some(
        (group, index) =>
          selections[index] === null && group.querySelector(`${SELECTORS.radio}:checked`),
      );

      this.#setStatus("");
      this.#showError(
        stale ? this.#strings.error_unavailable : this.#strings.error_incomplete,
      );
      return;
    }

    const id = bundleId(this.dataset.sectionId ?? "bundle");
    const properties = {
      _bundle_id: id,
      _bundle_name: this.dataset.bundleName ?? "",
    };

    this.#setBusy(true);
    this.#clearError();
    this.#setStatus(this.#strings.adding);

    this.#request = new AbortController();

    try {
      const response = await fetch(this.dataset.cartAddUrl, {
        method: "POST",
        headers: {
          "Content-Type": "application/json",
          Accept: "application/json",
        },
        body: JSON.stringify({
          items: chosen.map((selection) => ({
            id: selection.id,
            quantity: 1,
            properties,
          })),
        }),
        signal: this.#request.signal,
      });

      const payload = await response.json().catch(() => null);

      /*
       * A theme editor section reload can replace this element between the
       * request resolving and this point; the replacement renders the fresh
       * cart, so there is nothing left to report here.
       */
      if (!this.isConnected) {
        return;
      }

      if (!response.ok) {
        /* Cart API errors carry `description`, or `message` for 4xx shapes. */
        throw new Error(
          payload?.description || payload?.message || this.#strings.error_generic,
        );
      }

      this.#setStatus(this.#strings.added);

      /* Lets the rest of the theme (cart count, drawer) react to the add. */
      document.dispatchEvent(
        new CustomEvent("bundle-builder:added", {
          detail: { bundleId: id, bundleName: properties._bundle_name, cart: payload },
        }),
      );
    } catch (error) {
      if (error.name === "AbortError") {
        return;
      }

      this.#setStatus("");
      this.#showError(error.message || this.#strings.error_generic);
    } finally {
      this.#request = null;

      /* Skipped when a section reload disconnected the element mid-request. */
      if (this.isConnected) {
        this.#setBusy(false);
        this.#render({ announce: false });
      }
    }
  }
}

if (!customElements.get("bundle-builder")) {
  customElements.define("bundle-builder", BundleBuilder);
}
