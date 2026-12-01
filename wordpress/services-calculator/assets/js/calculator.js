/**
 * Services Pricing Calculator — front end.
 *
 * Vanilla JavaScript, no dependencies, no globals: everything lives inside one
 * IIFE and each calculator instance owns a single delegated change listener.
 *
 * Money is handled exclusively in integer cents. Prices arrive from PHP in
 * `data-price-cents` attributes and the only division by 100 happens inside
 * formatPrice(), at render time, so no running total ever touches a float.
 */
(function () {
	'use strict';

	var SELECTORS = {
		root: '[data-rspc-calculator]',
		service: '[data-rspc-service]',
		addon: '[data-rspc-addon]',
		total: '[data-rspc-total]',
		addonsTotal: '[data-rspc-addons-total]',
		serviceName: '[data-rspc-service-name]',
		delivery: '[data-rspc-delivery]',
		status: '[data-rspc-status]',
		error: '[data-rspc-error]',
		quantity: '[data-rspc-qty]',
		quantityStep: '[data-rspc-qty-step]',
		buy: '[data-rspc-buy]',
		buyText: '[data-rspc-buy-text]'
	};

	var DEFAULTS = {
		currency: {
			symbol: '$',
			position: 'left',
			decimals: 2,
			decimal_sep: '.',
			thousand_sep: ','
		},
		i18n: {
			daysPlural: '%s days',
			daySingular: '1 day',
			noSelection: 'No service selected yet.',
			announcement: '%1$s selected. Total %2$s. Estimated delivery %3$s.',
			buying: 'Adding to your cart…',
			redirecting: 'Taking you to checkout…',
			errorSelect: 'Choose a service before continuing to checkout.',
			errorGeneric: 'We could not start your checkout. Please try again.'
		}
	};

	var MIN_QUANTITY = 1;
	var MAX_QUANTITY = 20;

	/**
	 * Merges the localized settings over the built-in defaults.
	 *
	 * @returns {Object} Settings object.
	 */
	function getSettings() {
		var localized = window.rspcSettings || {};

		return {
			currency: assign( {}, DEFAULTS.currency, localized.currency || {} ),
			i18n: assign( {}, DEFAULTS.i18n, localized.i18n || {} )
		};
	}

	/**
	 * Minimal Object.assign stand-in to keep the bundle dependency free.
	 *
	 * @param {Object} target Target object.
	 * @returns {Object} The target.
	 */
	function assign( target ) {
		for ( var i = 1; i < arguments.length; i++ ) {
			var source = arguments[ i ];

			for ( var key in source ) {
				if ( Object.prototype.hasOwnProperty.call( source, key ) ) {
					target[ key ] = source[ key ];
				}
			}
		}

		return target;
	}

	/**
	 * Reads an integer data attribute, falling back to 0 on anything invalid.
	 *
	 * @param {Element} element   Element to read.
	 * @param {string}  attribute Attribute name.
	 * @returns {number} Parsed integer.
	 */
	function intAttr( element, attribute ) {
		if ( ! element ) {
			return 0;
		}

		var parsed = parseInt( element.getAttribute( attribute ), 10 );

		return isNaN( parsed ) ? 0 : parsed;
	}

	/**
	 * Formats an integer cent amount using the site's currency settings.
	 *
	 * Mirrors the PHP formatter so the server-rendered prices and the live
	 * total always agree.
	 *
	 * @param {number} cents    Amount in cents.
	 * @param {Object} currency Currency settings.
	 * @returns {string} Formatted amount.
	 */
	function formatPrice( cents, currency ) {
		var value = Math.round( Number( cents ) || 0 );
		var negative = value < 0;
		var absolute = Math.abs( value );
		var decimals = currency.decimals;

		var units = String( Math.floor( absolute / 100 ) );
		var remainder = String( absolute % 100 );

		while ( remainder.length < 2 ) {
			remainder = '0' + remainder;
		}

		units = units.replace( /\B(?=(\d{3})+(?!\d))/g, currency.thousand_sep );

		var amount = decimals > 0 ? units + currency.decimal_sep + remainder : units;

		if ( negative ) {
			amount = '-' + amount;
		}

		return 'right' === currency.position
			? amount + currency.symbol
			: currency.symbol + amount;
	}

	/**
	 * Formats a whole number of days.
	 *
	 * @param {number} days Number of days.
	 * @param {Object} i18n Translation strings.
	 * @returns {string} Human readable duration.
	 */
	function formatDays( days, i18n ) {
		if ( 1 === days ) {
			return i18n.daySingular;
		}

		return i18n.daysPlural.replace( '%s', String( days ) );
	}

	/**
	 * Replaces printf-style placeholders used by the announcement string.
	 *
	 * @param {string} template Template containing %1$s style placeholders.
	 * @param {Array}  values   Replacement values, in order.
	 * @returns {string} Interpolated string.
	 */
	function sprintf( template, values ) {
		return String( template ).replace( /%(\d+)\$s/g, function ( match, position ) {
			var value = values[ parseInt( position, 10 ) - 1 ];

			return 'undefined' === typeof value ? match : String( value );
		} );
	}

	/**
	 * Live calculator instances, so a resync never re-binds listeners.
	 *
	 * @type {Array<Function>}
	 */
	var instances = [];

	/**
	 * Wires up a single calculator instance.
	 *
	 * @param {Element} root     Calculator root element.
	 * @param {Object}  settings Shared settings.
	 * @returns {void}
	 */
	function initCalculator( root, settings ) {
		// Guards against a second init if the markup is re-scanned.
		if ( root.hasAttribute( 'data-rspc-ready' ) ) {
			return;
		}

		root.setAttribute( 'data-rspc-ready', 'true' );

		var currency = settings.currency;
		var i18n = settings.i18n;

		var nodes = {
			total: root.querySelector( SELECTORS.total ),
			addonsTotal: root.querySelector( SELECTORS.addonsTotal ),
			serviceName: root.querySelector( SELECTORS.serviceName ),
			delivery: root.querySelector( SELECTORS.delivery ),
			status: root.querySelector( SELECTORS.status ),
			error: root.querySelector( SELECTORS.error ),
			quantity: root.querySelector( SELECTORS.quantity ),
			buy: root.querySelector( SELECTORS.buy ),
			buyText: root.querySelector( SELECTORS.buyText )
		};

		var pending = false;
		var defaultBuyLabel = nodes.buyText ? nodes.buyText.textContent : '';

		/**
		 * Reads the quantity field, clamped to the allowed range.
		 *
		 * @returns {number} A whole quantity of at least one.
		 */
		function readQuantity() {
			if ( ! nodes.quantity ) {
				return 1;
			}

			var value = parseInt( nodes.quantity.value, 10 );

			if ( isNaN( value ) || value < MIN_QUANTITY ) {
				value = MIN_QUANTITY;
			}

			var max = parseInt( nodes.quantity.getAttribute( 'max' ), 10 );

			if ( isNaN( max ) ) {
				max = MAX_QUANTITY;
			}

			if ( value > max ) {
				value = max;
			}

			return value;
		}

		/**
		 * Shows a message in the error region.
		 *
		 * @param {string} message Text to show.
		 * @returns {void}
		 */
		function showError( message ) {
			if ( ! nodes.error ) {
				return;
			}

			nodes.error.textContent = message;
			nodes.error.hidden = false;
		}

		/**
		 * Clears the error region.
		 *
		 * @returns {void}
		 */
		function clearError() {
			if ( ! nodes.error ) {
				return;
			}

			nodes.error.textContent = '';
			nodes.error.hidden = true;
		}

		/**
		 * Recalculates every derived value from the current selection.
		 *
		 * @param {boolean} announce Whether to update the live region.
		 * @returns {void}
		 */
		function update( announce ) {
			var service = root.querySelector( SELECTORS.service + ':checked' );
			var addons = root.querySelectorAll( SELECTORS.addon + ':checked' );

			var serviceCents = service ? intAttr( service, 'data-price-cents' ) : 0;
			var serviceDays = service ? intAttr( service, 'data-delivery-days' ) : 0;

			var addonCents = 0;
			var addonDays = 0;

			for ( var i = 0; i < addons.length; i++ ) {
				addonCents += intAttr( addons[ i ], 'data-price-cents' );
				addonDays += intAttr( addons[ i ], 'data-delivery-days' );
			}

			// Integer arithmetic throughout; formatting divides, nothing else.
			var quantity = readQuantity();
			var unitCents = serviceCents + addonCents;

			if ( unitCents < 0 ) {
				unitCents = 0;
			}

			var totalCents = unitCents * quantity;

			if ( nodes.quantity && String( quantity ) !== nodes.quantity.value ) {
				nodes.quantity.value = String( quantity );
			}

			if ( nodes.total ) {
				nodes.total.textContent = formatPrice( totalCents, currency );
			}

			if ( nodes.addonsTotal ) {
				nodes.addonsTotal.textContent = formatPrice( addonCents * quantity, currency );
			}

			/*
			 * Checkout needs a service; the button stays disabled until one is
			 * chosen, and stays disabled while a request is in flight.
			 */
			if ( nodes.buy && ! pending ) {
				nodes.buy.disabled = ! service;
			}

			var serviceLabel = service
				? service.getAttribute( 'data-service-name' ) || ''
				: '';

			if ( nodes.serviceName ) {
				nodes.serviceName.textContent = serviceLabel || '—';
			}

			// Add-ons may shorten delivery, but never below a single day.
			var deliveryDays = serviceDays + addonDays;
			var hasDelivery = Boolean( service ) && serviceDays > 0;

			if ( deliveryDays < 1 ) {
				deliveryDays = 1;
			}

			var deliveryLabel = hasDelivery ? formatDays( deliveryDays, i18n ) : '—';

			if ( nodes.delivery ) {
				nodes.delivery.textContent = deliveryLabel;
			}

			if ( ! announce || ! nodes.status ) {
				return;
			}

			if ( ! service ) {
				nodes.status.textContent = i18n.noSelection;

				return;
			}

			nodes.status.textContent = sprintf( i18n.announcement, [
				serviceLabel,
				formatPrice( totalCents, currency ),
				deliveryLabel
			] );
		}

		/*
		 * One delegated listener per instance: `change` bubbles from both the
		 * service radios and the add-on checkboxes, so adding or removing
		 * options never adds or removes a listener.
		 */
		root.addEventListener( 'change', function ( event ) {
			var target = event.target;

			if ( ! target || ! target.matches ) {
				return;
			}

			if (
				target.matches( SELECTORS.service ) ||
				target.matches( SELECTORS.addon ) ||
				target.matches( SELECTORS.quantity )
			) {
				clearError();
				update( true );
			}
		} );

		// Typing in the quantity field should update the total as it is typed.
		if ( nodes.quantity ) {
			nodes.quantity.addEventListener( 'input', function () {
				update( false );
			} );
		}

		/*
		 * A second delegated listener covers the quantity steppers and the
		 * checkout button, so neither needs a listener of its own.
		 */
		root.addEventListener( 'click', function ( event ) {
			var target = event.target;

			if ( ! target || ! target.closest ) {
				return;
			}

			var step = target.closest( SELECTORS.quantityStep );

			if ( step ) {
				event.preventDefault();

				var delta = parseInt( step.getAttribute( 'data-rspc-qty-step' ), 10 );

				if ( ! isNaN( delta ) && nodes.quantity ) {
					nodes.quantity.value = String( readQuantity() + delta );
					clearError();
					update( true );
				}

				return;
			}

			if ( target.closest( SELECTORS.buy ) ) {
				event.preventDefault();
				checkout();
			}
		} );

		/**
		 * Sends the configuration to WooCommerce and follows the checkout URL.
		 *
		 * Only identifiers are sent. The server recalculates the price from the
		 * service meta and the add-on definitions, so nothing here is trusted.
		 *
		 * @returns {void}
		 */
		function checkout() {
			// Repeated clicks while a request is open are ignored, not queued.
			if ( pending ) {
				return;
			}

			var endpoint = root.getAttribute( 'data-cart-endpoint' );
			var nonce = root.getAttribute( 'data-cart-nonce' );

			if ( ! endpoint || ! nonce ) {
				return;
			}

			var service = root.querySelector( SELECTORS.service + ':checked' );

			if ( ! service ) {
				showError( i18n.errorSelect );

				return;
			}

			var body = new FormData();
			body.append( 'nonce', nonce );
			body.append( 'service_id', service.value );
			body.append( 'quantity', String( readQuantity() ) );

			var chosen = root.querySelectorAll( SELECTORS.addon + ':checked' );

			for ( var i = 0; i < chosen.length; i++ ) {
				body.append( 'addons[]', chosen[ i ].value );
			}

			setPending( true );
			clearError();

			if ( nodes.status ) {
				nodes.status.textContent = i18n.buying;
			}

			fetch( endpoint, {
				method: 'POST',
				credentials: 'same-origin',
				body: body
			} )
				/*
				 * Read the body as text first. A misconfigured endpoint can
				 * answer 200 with an empty body, and calling json() on that
				 * rejects with "Unexpected end of JSON input", which would
				 * otherwise be shown to the customer verbatim.
				 */
				.then( function ( response ) {
					return response.text().then( function ( text ) {
						var payload = null;

						if ( text ) {
							try {
								payload = JSON.parse( text );
							} catch ( error ) {
								payload = null;
							}
						}

						return { ok: response.ok, status: response.status, payload: payload };
					} );
				} )
				.then( function ( result ) {
					var payload = result.payload;

					if (
						! result.ok ||
						! payload ||
						! payload.success ||
						! payload.data ||
						! payload.data.redirect
					) {
						var message =
							( payload && payload.data && payload.data.message ) ||
							i18n.errorGeneric;

						throw new Error( message );
					}

					if ( nodes.status ) {
						nodes.status.textContent = i18n.redirecting;
					}

					window.location.href = payload.data.redirect;
				} )
				.catch( function ( error ) {
					setPending( false );

					if ( nodes.status ) {
						nodes.status.textContent = '';
					}

					showError( ( error && error.message ) || i18n.errorGeneric );
					update( false );
				} );
		}

		/**
		 * Reflects the in-flight state on the checkout button.
		 *
		 * @param {boolean} busy Whether a request is open.
		 * @returns {void}
		 */
		function setPending( busy ) {
			pending = busy;

			if ( nodes.buy ) {
				nodes.buy.disabled = busy;
				nodes.buy.setAttribute( 'aria-busy', busy ? 'true' : 'false' );
			}

			if ( nodes.buyText ) {
				nodes.buyText.textContent = busy ? i18n.buying : defaultBuyLabel;
			}
		}

		/*
		 * After a successful checkout the page is navigating away, so the
		 * pending flag is deliberately left set to block a double submit. A
		 * bfcache restore brings that frozen state back, so the resync used on
		 * pageshow clears it rather than leaving the button stuck disabled.
		 */
		function resync() {
			setPending( false );
			clearError();
			update( false );
		}

		instances.push( resync );

		// Reflect any state the browser may have restored on this element.
		update( false );
	}

	/**
	 * Finds and initialises every calculator on the page.
	 *
	 * @returns {void}
	 */
	function init() {
		var roots = document.querySelectorAll( SELECTORS.root );

		if ( ! roots.length ) {
			return;
		}

		var settings = getSettings();

		for ( var i = 0; i < roots.length; i++ ) {
			initCalculator( roots[ i ], settings );
		}
	}

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', init, { once: true } );
	} else {
		init();
	}

	/*
	 * A bfcache restore brings back the form state the browser saved, which can
	 * differ from what the summary last showed. Resync through the existing
	 * instances rather than re-initialising, which would bind a second listener
	 * to every root.
	 */
	window.addEventListener( 'pageshow', function ( event ) {
		if ( ! event.persisted ) {
			return;
		}

		// Covers calculators added to the DOM after the initial pass, too.
		init();

		for ( var i = 0; i < instances.length; i++ ) {
			instances[ i ]( false );
		}
	} );
})();
