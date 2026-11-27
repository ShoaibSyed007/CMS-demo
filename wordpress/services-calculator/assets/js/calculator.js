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
		status: '[data-rspc-status]'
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
			announcement: '%1$s selected. Total %2$s. Estimated delivery %3$s.'
		}
	};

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
			status: root.querySelector( SELECTORS.status )
		};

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
			var totalCents = serviceCents + addonCents;

			if ( totalCents < 0 ) {
				totalCents = 0;
			}

			if ( nodes.total ) {
				nodes.total.textContent = formatPrice( totalCents, currency );
			}

			if ( nodes.addonsTotal ) {
				nodes.addonsTotal.textContent = formatPrice( addonCents, currency );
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

			if ( target.matches( SELECTORS.service ) || target.matches( SELECTORS.addon ) ) {
				update( true );
			}
		} );

		instances.push( update );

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
