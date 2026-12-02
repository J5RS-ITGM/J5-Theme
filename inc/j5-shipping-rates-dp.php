<?php
/**
 * Shipping rates pushed by the dealer portal + the J5 shipping method that charges them
 * (J5-SHIP-RATES-1, 2026-11-09).
 *
 * Contract: claude/dp-shipping-restrictions-contract.md + the DP addendum (settings keys,
 * class_charges / default_class / oversize_class added 2026-11-09).
 *
 *   PUT /wp-json/j5/v1/shipping-rates   full replace of { settings, rules }
 *   GET /wp-json/j5/v1/shipping-rates   live settings + rules + hash + version
 *   Auth: X-J5-Hub-Secret = J5_HUB_DEFS_SECRET.
 *
 * Shipping method "J5 Shipping (dealer portal)" (id j5_dp_shipping) produces ONE shipping line.
 * It changes nothing until it is added to a shipping zone in WooCommerce > Settings > Shipping.
 * Until then the existing flat_rate / Advanced Shipping methods keep charging as today.
 *
 * Checkout math (j5_rates_quote()):
 *   Per cart item, matching rate rules decide its role. Precedence: free > flat > surcharge;
 *   exclude_free applies regardless.
 *     free      : item leaves the calculation (no source, no class charge, never blocks free shipping)
 *     flat      : item counts toward the flat override (highest matching amount replaces the base),
 *                 adds no source fee and no class charge
 *     surcharge : each matching rule's amount is added once per cart
 *   Base, from the remaining ("normal") items, by settings.mode:
 *     flat : settings.flat
 *     fee  : first + extra_fee for each additional ship-from class
 *     each : class_charges summed over the distinct ship-from classes
 *   Ship-from class = the item's WC shipping class, or default_class when it has none.
 *   The oversize class is not a ship-from source: its class charge is added once on top in
 *   every mode. A cart with only oversize items is charged as one default_class source.
 *   Free shipping (free_enabled, subtotal after coupons >= free_min, no exclude_free item, and
 *   no oversize item when free_excludes_oversize) zeroes the base; surcharges and the oversize
 *   charge still apply.
 *
 * Distance zones + weight add ons (J5-SHIP-ZONES-1, 2026-12-01, WC_SHIPPING_VERIFY_HANDOFF_1 section 3):
 *   settings.zones_enabled / zones / weight_addons are stored, returned on GET, and priced HERE,
 *   inside j5_dp_shipping. No WooCommerce zone per tier and no Flat Rate method is involved.
 *   Zone: the one whose states contain the destination (US state code; PR, GU, VI, AS, MP match as
 *   a country or as a US state). No match, or zones off: the standard calculation above.
 *     flat : zone rate in place of settings.flat
 *     fee  : zone rate in place of settings.first; each extra source still adds extra_fee
 *     each : class charges as usual, plus ( zone rate - default_class charge ); the base never
 *            goes below 0. A cart from the default source alone pays the zone rate.
 *   Free shipping in a matching zone uses that zone's free_enabled / free_min.
 *   No category is blocked from free shipping by this code (handoff section 3.6): body armor, like
 *   anything else, is kept off free shipping only by a DP rate rule with effect exclude_free.
 *   Weight add on (zones_enabled and weight_addons not empty, any zone and the no-zone case):
 *   weight in lb of the items still in the calculation picks ONE add on (highest over_lb the
 *   weight is strictly greater than), added after base, surcharges and oversize. Items with no
 *   weight count as 0 lb. Not added when the order ships free, when a flat rule set the base, or
 *   when every item left the calculation through a free rule.
 *
 * Checkout rules (J5-SHIP-RULES-1, 2026-12-01, handoff section 3.7): settings.checkout_rules holds
 * Eric's switches from the DP. Every default is what this file did before the switch existed, so a
 * payload without them prices the same. See j5_rates_checkout_rules() for the list. Surcharge rules
 * carry basis cart | item | qty. settings.promo feeds the header and home page free shipping text
 * (inc/j5-free-shipping.php); settings.restriction_message replaces the blocked-destination wording
 * (inc/j5-shipping-restrictions.php).
 *
 * @package J5 Theme
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

const J5_RATES_DP_OPTION = 'j5_shipping_rates_dp';

function j5_rates_dp_stored() {
	$s = get_option( J5_RATES_DP_OPTION, array() );
	return is_array( $s ) ? $s : array();
}

/** "14.95" -> 14.95; null/'' -> null; anything else -> false. */
function j5_rates_money( $v ) {
	if ( null === $v || '' === $v ) {
		return null;
	}
	if ( is_int( $v ) || is_float( $v ) ) {
		$v = (string) $v;
	}
	if ( ! is_string( $v ) || ! preg_match( '/^\d{1,6}(\.\d{1,2})?$/', trim( $v ) ) ) {
		return false;
	}
	return round( (float) $v, 2 );
}

/** Money back out as the DP's decimal string. */
function j5_rates_money_str( $f ) {
	return null === $f ? null : number_format( (float) $f, 2, '.', '' );
}

/**
 * Checkout rule switches with their defaults (the behavior before the switches existed).
 *   free_waives_oversize     a free order pays no oversize charge
 *   free_waives_surcharges   a free order pays no surcharge rules
 *   weight_on_free           the weight add on is charged on an order that ships free
 *   weight_on_flat           the weight add on is added when a flat rule is in play
 *   weight_stack             every band passed is added, not only the highest
 *   free_items_count_weight  items matched by a free rule count toward the weight
 *   free_items_count_minimum their value counts toward the free shipping subtotal (default true)
 *   flat_adds_to_zone        a flat rule is added to the base (zone or standard) and does not replace it
 */
function j5_rates_checkout_rules( $settings ) {
	$defaults = array(
		'free_waives_oversize'     => false,
		'free_waives_surcharges'   => false,
		'weight_on_free'           => false,
		'weight_on_flat'           => false,
		'weight_stack'             => false,
		'free_items_count_weight'  => false,
		'free_items_count_minimum' => true,
		'flat_adds_to_zone'        => false,
	);
	$in  = isset( $settings['checkout_rules'] ) && is_array( $settings['checkout_rules'] ) ? $settings['checkout_rules'] : array();
	$out = array();
	foreach ( $defaults as $k => $d ) {
		$out[ $k ] = array_key_exists( $k, $in ) && null !== $in[ $k ] ? (bool) $in[ $k ] : $d;
	}
	return $out;
}

/**
 * Validate a pushed rates body. Returns [ settings, rules, warnings ] or WP_Error (400).
 */
function j5_rates_dp_validate( $body ) {
	if ( ! is_array( $body ) || ! isset( $body['settings'] ) || ! is_array( $body['settings'] ) || ! isset( $body['rules'] ) || ! is_array( $body['rules'] ) ) {
		return new WP_Error( 'j5_rates_invalid', 'Shipping rates not saved: expected {"source","version","settings":{...},"rules":[...]}.', array( 'status' => 400 ) );
	}
	$bad      = array();
	$warnings = array();
	$in       = $body['settings'];

	$mode = (string) ( $in['mode'] ?? '' );
	if ( ! in_array( $mode, array( 'flat', 'fee', 'each' ), true ) ) {
		$bad[] = 'settings.mode must be flat, fee or each (got "' . $mode . '")';
	}
	$money = array();
	foreach ( array( 'flat', 'first', 'extra_fee', 'free_min' ) as $k ) {
		$m = j5_rates_money( $in[ $k ] ?? null );
		if ( false === $m ) {
			$bad[] = 'settings.' . $k . ' is not a decimal like "14.95"';
			$m     = null;
		}
		$money[ $k ] = $m;
	}
	$free_enabled = ! empty( $in['free_enabled'] );
	if ( 'flat' === $mode && null === $money['flat'] ) {
		$bad[] = 'settings.flat is required when mode is flat';
	}
	if ( 'fee' === $mode && null === $money['first'] ) {
		$bad[] = 'settings.first is required when mode is fee';
	}
	if ( $free_enabled && null === $money['free_min'] ) {
		$bad[] = 'settings.free_min is required when free_enabled is true';
	}

	$charges = array();
	foreach ( (array) ( $in['class_charges'] ?? array() ) as $slug => $amt ) {
		$slug = sanitize_title( (string) $slug );
		$m    = j5_rates_money( $amt );
		if ( '' === $slug ) { continue; }
		if ( false === $m ) {
			$bad[] = 'settings.class_charges.' . $slug . ' is not a decimal like "14.95"';
			continue;
		}
		if ( ! get_term_by( 'slug', $slug, 'product_shipping_class' ) ) {
			$warnings[] = 'class_charges: shipping class "' . $slug . '" is not on the store yet';
		}
		$charges[ $slug ] = j5_rates_money_str( $m );
	}
	ksort( $charges );
	$default_class  = sanitize_title( (string) ( $in['default_class'] ?? '' ) );
	$oversize_class = sanitize_title( (string) ( $in['oversize_class'] ?? '' ) );
	if ( 'each' === $mode ) {
		if ( '' === $default_class || null === ( $charges[ $default_class ] ?? null ) ) {
			$bad[] = 'mode each needs default_class with a charge in class_charges';
		}
		foreach ( $charges as $slug => $c ) {
			if ( null === $c && $slug !== $oversize_class ) {
				$warnings[] = 'class_charges.' . $slug . ' is empty: items in that class are charged the default_class amount';
			}
		}
	}
	if ( '' !== $oversize_class && null === ( $charges[ $oversize_class ] ?? null ) ) {
		$warnings[] = 'oversize_class "' . $oversize_class . '" has no charge in class_charges: no oversize charge will be added';
	}

	// J5-SHIP-ZONES-1: distance zones and weight add ons, priced in j5_rates_quote().
	$zones       = array();
	$zone_states = array();
	foreach ( (array) ( $in['zones'] ?? array() ) as $i => $z ) {
		if ( ! is_array( $z ) ) {
			$bad[] = 'settings.zones ' . ( $i + 1 ) . ' is not an object';
			continue;
		}
		$zname  = sanitize_text_field( (string) ( $z['name'] ?? '' ) );
		$zlabel = '' !== $zname ? 'zone "' . $zname . '"' : 'settings.zones ' . ( $i + 1 );
		$zrate  = j5_rates_money( $z['rate'] ?? null );
		$zfree  = j5_rates_money( $z['free_min'] ?? null );
		if ( false === $zrate ) {
			$bad[] = $zlabel . ': rate is not a decimal like "14.95"';
			$zrate = null;
		}
		if ( false === $zfree ) {
			$bad[] = $zlabel . ': free_min is not a decimal like "14.95"';
			$zfree = null;
		}
		if ( null === $zrate ) {
			$bad[] = $zlabel . ': rate is required';
		}
		if ( ! empty( $z['free_enabled'] ) && null === $zfree ) {
			$bad[] = $zlabel . ': free_min is required when free_enabled is true';
		}
		$states = array();
		foreach ( (array) ( $z['states'] ?? array() ) as $st ) {
			$st = strtoupper( preg_replace( '/[^A-Za-z]/', '', (string) $st ) );
			if ( '' !== $st ) {
				$states[] = $st;
			}
		}
		foreach ( $states as $st ) {
			if ( isset( $zone_states[ $st ] ) ) {
				$warnings[] = 'state ' . $st . ' is in more than one zone: "' . $zone_states[ $st ] . '" is used';
			} else {
				$zone_states[ $st ] = $zname;
			}
		}
		$zones[] = array(
			'key'          => preg_replace( '/[^A-Za-z0-9_\-]/', '', (string) ( $z['key'] ?? '' ) ),
			'name'         => $zname,
			'states'       => array_values( array_unique( $states ) ),
			'rate'         => j5_rates_money_str( $zrate ),
			'free_enabled' => ! empty( $z['free_enabled'] ),
			'free_min'     => j5_rates_money_str( $zfree ),
		);
	}
	$addons = array();
	foreach ( (array) ( $in['weight_addons'] ?? array() ) as $i => $a ) {
		$over = is_array( $a ) ? ( $a['over_lb'] ?? null ) : null;
		$amt  = is_array( $a ) ? j5_rates_money( $a['amount'] ?? null ) : false;
		if ( ! is_numeric( $over ) || (float) $over < 0 || null === $amt || false === $amt ) {
			$bad[] = 'settings.weight_addons ' . ( $i + 1 ) . ' needs over_lb (a number, 0 or more) and an amount like "8.00"';
			continue;
		}
		$addons[] = array( 'over_lb' => (float) $over + 0, 'amount' => j5_rates_money_str( $amt ) );
	}
	usort( $addons, function ( $x, $y ) { return $x['over_lb'] <=> $y['over_lb']; } );
	foreach ( $addons as $k => $a ) {
		// 20.0 -> 20 so the stored value reads the way the DP sent it.
		$addons[ $k ]['over_lb'] = floor( $a['over_lb'] ) == $a['over_lb'] ? (int) $a['over_lb'] : $a['over_lb'];
	}

	// J5-SHIP-RULES-1: checkout rule switches, promo text and the blocked-destination message.
	$cr_in = $in['checkout_rules'] ?? array();
	if ( ! is_array( $cr_in ) ) {
		$bad[] = 'settings.checkout_rules must be an object';
		$cr_in = array();
	}
	foreach ( $cr_in as $k => $val ) {
		if ( null !== $val && ! is_bool( $val ) ) {
			$bad[] = 'settings.checkout_rules.' . sanitize_key( (string) $k ) . ' must be true or false';
		}
	}
	$checkout_rules = j5_rates_checkout_rules( array( 'checkout_rules' => $cr_in ) );

	$promo = null;
	if ( isset( $in['promo'] ) ) {
		if ( ! is_array( $in['promo'] ) ) {
			$bad[] = 'settings.promo must be an object or null';
		} else {
			$pamt = j5_rates_money( $in['promo']['amount'] ?? null );
			if ( false === $pamt ) {
				$bad[] = 'settings.promo.amount is not a decimal like "299.00"';
				$pamt  = null;
			}
			$ptext = function ( $v ) {
				$v = is_string( $v ) ? trim( sanitize_text_field( $v ) ) : '';
				return '' !== $v ? $v : null;
			};
			$promo = array(
				'header' => $ptext( $in['promo']['header'] ?? null ),
				'home'   => $ptext( $in['promo']['home'] ?? null ),
				'amount' => j5_rates_money_str( $pamt ),
			);
		}
	}
	$restriction_message = isset( $in['restriction_message'] ) && is_string( $in['restriction_message'] ) ? trim( sanitize_textarea_field( $in['restriction_message'] ) ) : '';

	$settings = array(
		'mode'                   => $mode,
		'flat'                   => j5_rates_money_str( $money['flat'] ),
		'first'                  => j5_rates_money_str( $money['first'] ),
		'extra_fee'              => j5_rates_money_str( $money['extra_fee'] ),
		'free_enabled'           => $free_enabled,
		'free_min'               => j5_rates_money_str( $money['free_min'] ),
		'free_excludes_oversize' => ! empty( $in['free_excludes_oversize'] ),
		'checkout_label'         => isset( $in['checkout_label'] ) && '' !== trim( (string) $in['checkout_label'] ) ? sanitize_text_field( (string) $in['checkout_label'] ) : null,
		'class_charges'          => $charges,
		'default_class'          => '' !== $default_class ? $default_class : null,
		'oversize_class'         => '' !== $oversize_class ? $oversize_class : null,
		'zones_enabled'          => ! empty( $in['zones_enabled'] ),
		'zones'                  => $zones,
		'weight_addons'          => $addons,
		'checkout_rules'         => $checkout_rules,
		'promo'                  => $promo,
		'restriction_message'    => '' !== $restriction_message ? $restriction_message : null,
	);

	$rules = array();
	foreach ( $body['rules'] as $i => $r ) {
		if ( ! is_array( $r ) ) {
			$bad[] = 'rate rule ' . ( $i + 1 ) . ' is not an object';
			continue;
		}
		if ( isset( $r['active'] ) && ! $r['active'] ) {
			continue;
		}
		$label  = sanitize_text_field( (string) ( $r['label'] ?? '' ) );
		$name   = '' !== $label ? '"' . $label . '"' : 'rate rule ' . ( $i + 1 );
		$t      = j5_ship_dp_validate_targets( $r, $name, $bad, $warnings );
		$effect = (string) ( $r['effect'] ?? '' );
		$amount = null;
		$basis  = null;
		if ( 'surcharge' === $effect ) {
			$basis = isset( $r['basis'] ) && null !== $r['basis'] && '' !== $r['basis'] ? (string) $r['basis'] : 'cart';
			if ( ! in_array( $basis, array( 'cart', 'item', 'qty' ), true ) ) {
				$bad[] = $name . ': basis must be cart, item or qty';
				$basis = 'cart';
			}
		}
		if ( ! in_array( $effect, array( 'surcharge', 'flat', 'exclude_free', 'free' ), true ) ) {
			$bad[] = $name . ': effect must be surcharge, flat, exclude_free or free';
		} elseif ( in_array( $effect, array( 'surcharge', 'flat' ), true ) ) {
			$m = j5_rates_money( $r['amount'] ?? null );
			if ( null === $m || false === $m ) {
				$bad[] = $name . ': ' . $effect . ' needs an amount like "14.95"';
			} else {
				$amount = j5_rates_money_str( $m );
			}
		}
		$rules[] = array(
			'id'         => preg_replace( '/[^A-Za-z0-9_\-]/', '', (string) ( $r['id'] ?? '' ) ),
			'label'      => $label,
			'categories' => $t['categories'],
			'tags'       => $t['tags'],
			'skus'       => $t['skus'],
			'effect'     => $effect,
			'amount'     => $amount,
			'basis'      => $basis,
		);
	}

	if ( $bad ) {
		return new WP_Error( 'j5_rates_invalid', 'Shipping rates not saved. Fix these and push again: ' . implode( '; ', array_values( array_unique( $bad ) ) ), array( 'status' => 400 ) );
	}
	return array( $settings, $rules, $warnings );
}

/** Stored rate rules resolved to ids for the matcher. */
function j5_rates_dp_rules_resolved() {
	static $cache = null;
	if ( null !== $cache ) {
		return $cache;
	}
	$cache   = array();
	$missing = array();
	foreach ( (array) ( j5_rates_dp_stored()['rules'] ?? array() ) as $r ) {
		$cache[] = array_merge( j5_ship_dp_resolve_targets( $r, $missing ), array(
			'id'     => (string) ( $r['id'] ?? '' ),
			'label'  => (string) ( $r['label'] ?? '' ),
			'effect' => (string) ( $r['effect'] ?? '' ),
			'amount' => null === ( $r['amount'] ?? null ) ? null : (float) $r['amount'],
			'basis'  => in_array( (string) ( $r['basis'] ?? '' ), array( 'item', 'qty' ), true ) ? (string) $r['basis'] : 'cart',
		) );
	}
	$GLOBALS['j5_rates_dp_missing'] = array_values( array_unique( $missing ) );
	return $cache;
}

/**
 * The checkout math. Pure apart from the rule matcher, so it can be previewed and tested.
 *
 * @param array $items    each [ 'product_id', 'variation_id', 'class' (slug or ''), 'line_total',
 *                        'weight_lb' (line weight, 0 when unknown), 'qty' (units, 1 when unknown) ]
 * @param array $settings stored settings
 * @param array $rules    resolved rate rules
 * @param array $dest     [ 'country' => 'US', 'state' => 'IL' ] for zones; empty = no zone
 * @return array|null [ 'cost' => float, 'label' => string, 'lines' => [ why ] ], null when no rate can be given
 */
function j5_rates_quote( $items, $settings, $rules, $dest = array() ) {
	if ( empty( $settings['mode'] ) || ! $items ) {
		return null;
	}
	$zone      = j5_rates_zone_for( $settings, (string) ( $dest['country'] ?? '' ), (string) ( $dest['state'] ?? '' ) );
	$cr        = j5_rates_checkout_rules( $settings );
	$weight_lb = 0.0;
	$only_free = true; // every item left through a free rule
	$charges  = (array) ( $settings['class_charges'] ?? array() );
	$default  = (string) ( $settings['default_class'] ?? '' );
	$oversize = (string) ( $settings['oversize_class'] ?? '' );
	$subtotal = 0.0;
	$sources  = array();
	$flat_amt = null;
	$sur      = array(); // rule id => amount, once per cart
	$excl     = false;
	$has_over = false;
	$has_norm = false;
	$why      = array();

	foreach ( $items as $it ) {
		$matched = array();
		foreach ( $rules as $r ) {
			if ( j5_ship_item_matches( $it, $r ) ) {
				$matched[] = $r;
			}
		}
		$effects = array_column( $matched, 'effect' );
		if ( in_array( 'exclude_free', $effects, true ) ) {
			$excl = true;
		}
		if ( in_array( 'free', $effects, true ) ) {
			if ( $cr['free_items_count_minimum'] ) {
				$subtotal += (float) ( $it['line_total'] ?? 0 );
			}
			if ( $cr['free_items_count_weight'] ) {
				$weight_lb += max( 0.0, (float) ( $it['weight_lb'] ?? 0 ) );
			}
			continue;
		}
		$only_free  = false;
		$subtotal  += (float) ( $it['line_total'] ?? 0 );
		$weight_lb += max( 0.0, (float) ( $it['weight_lb'] ?? 0 ) );
		if ( in_array( 'flat', $effects, true ) ) {
			foreach ( $matched as $r ) {
				if ( 'flat' === $r['effect'] ) {
					$flat_amt = null === $flat_amt ? $r['amount'] : max( $flat_amt, $r['amount'] );
				}
			}
			continue;
		}
		foreach ( $matched as $r ) {
			if ( 'surcharge' === $r['effect'] ) {
				$k     = $r['id'] . '|' . $r['label'];
				$basis = (string) ( $r['basis'] ?? 'cart' );
				if ( 'item' === $basis ) {
					$sur[ $k ] = ( $sur[ $k ] ?? 0.0 ) + (float) $r['amount']; // once per matching cart line
				} elseif ( 'qty' === $basis ) {
					$sur[ $k ] = ( $sur[ $k ] ?? 0.0 ) + (float) $r['amount'] * max( 1, (int) ( $it['qty'] ?? 1 ) ); // once per unit
				} else {
					$sur[ $k ] = (float) $r['amount']; // once per cart
				}
			}
		}
		$class = '' !== (string) ( $it['class'] ?? '' ) ? (string) $it['class'] : $default;
		if ( '' !== $oversize && $class === $oversize ) {
			$has_over = true;
			continue;
		}
		$has_norm         = true;
		$sources[ $class ] = true;
	}
	if ( $has_over && ! $has_norm ) {
		$sources[ $default ] = true; // oversize only: still pays one base source
		$has_norm            = true;
	}
	$flat_adds = $cr['flat_adds_to_zone'] && null !== $flat_amt;
	if ( $flat_adds && ! $has_norm ) {
		$sources[ $default ] = true; // flat items only, flat added on top: the base is one default source
		$has_norm            = true;
	}

	$mode = $settings['mode'];
	$base = 0.0;
	if ( null !== $flat_amt && ! $flat_adds ) {
		$base  = (float) $flat_amt;
		$why[] = 'flat rule ' . j5_rates_money_str( $base );
	} elseif ( $has_norm ) {
		$zrate = $zone ? (float) $zone['rate'] : null;
		if ( $zone ) {
			$why[] = 'zone ' . $zone['name'];
		}
		if ( 'flat' === $mode ) {
			$base  = null !== $zrate ? $zrate : (float) $settings['flat'];
			$why[] = 'flat ' . j5_rates_money_str( $base );
		} elseif ( 'fee' === $mode ) {
			$n     = count( $sources );
			$base  = ( null !== $zrate ? $zrate : (float) $settings['first'] ) + max( 0, $n - 1 ) * (float) ( $settings['extra_fee'] ?? 0 );
			$why[] = 'fee: ' . $n . ' source(s) ' . j5_rates_money_str( $base );
		} else {
			foreach ( array_keys( $sources ) as $cls ) {
				$c = $charges[ $cls ] ?? null;
				if ( null === $c ) {
					$c = $charges[ $default ] ?? null;
				}
				if ( null === $c ) {
					return null; // no charge for this class and no default: offer no rate rather than undercharge
				}
				$base += (float) $c;
				$why[] = $cls . ' ' . j5_rates_money_str( $c );
			}
			if ( null !== $zrate ) {
				// One default-source cart pays the zone rate; other class charges keep their own offsets.
				$adj   = $zrate - (float) ( $charges[ $default ] ?? 0 );
				$base  = max( 0.0, $base + $adj );
				$why[] = 'zone adjustment ' . ( $adj < 0 ? '-' : '' ) . j5_rates_money_str( abs( $adj ) );
			}
		}
	}

	if ( $flat_adds ) {
		$base += (float) $flat_amt;
		$why[] = 'flat rule added ' . j5_rates_money_str( $flat_amt );
	}

	// A matching zone brings its own free shipping switch and minimum.
	$free_on  = $zone ? ! empty( $zone['free_enabled'] ) : ! empty( $settings['free_enabled'] );
	$free_min = $zone ? ( $zone['free_min'] ?? null ) : ( $settings['free_min'] ?? null );
	$free     = $free_on && null !== $free_min
		&& round( $subtotal, 2 ) >= (float) $free_min
		&& ! $excl
		&& ! ( ! empty( $settings['free_excludes_oversize'] ) && $has_over );
	if ( $free && $base > 0 ) {
		$why[] = 'free shipping (subtotal ' . j5_rates_money_str( $subtotal ) . ')';
		$base  = 0.0;
	}

	$cost = $base;
	if ( ! ( $free && $cr['free_waives_surcharges'] ) ) {
		foreach ( $sur as $k => $amt ) {
			$cost += $amt;
			$why[] = 'surcharge ' . substr( $k, strpos( $k, '|' ) + 1 ) . ' ' . j5_rates_money_str( $amt );
		}
	}
	if ( $has_over && null !== ( $charges[ $oversize ] ?? null ) && ! ( $free && $cr['free_waives_oversize'] ) ) {
		$cost += (float) $charges[ $oversize ];
		$why[] = 'oversize ' . j5_rates_money_str( $charges[ $oversize ] );
	}
	// Weight add on: last. By default only on a normally priced order; the switches open it up.
	$weigh = ! empty( $settings['zones_enabled'] ) && ! empty( $settings['weight_addons'] )
		&& ( ! $free || $cr['weight_on_free'] )
		&& ( null === $flat_amt || $cr['weight_on_flat'] )
		&& ( ! $only_free || $cr['free_items_count_weight'] );
	if ( $weigh ) {
		$add = j5_rates_weight_addon_amount( $weight_lb, $settings['weight_addons'], $cr['weight_stack'] );
		if ( $add > 0 ) {
			$cost += $add;
			$why[] = 'weight add on ' . j5_rates_money_str( $add ) . ' (' . round( $weight_lb, 2 ) . ' lb)';
		}
	}
	return array(
		'cost'  => round( $cost, 2 ),
		'label' => ! empty( $settings['checkout_label'] ) ? $settings['checkout_label'] : 'Shipping',
		'lines' => $why,
	);
}

/** Cart package -> items for j5_rates_quote(). */
function j5_rates_package_items( $package ) {
	$items = array();
	foreach ( (array) ( $package['contents'] ?? array() ) as $it ) {
		$p = isset( $it['data'] ) && $it['data'] instanceof WC_Product ? $it['data'] : null;
		if ( ! $p || ! $p->needs_shipping() ) {
			continue;
		}
		$items[] = array(
			'product_id'   => (int) ( $it['product_id'] ?? 0 ),
			'variation_id' => (int) ( $it['variation_id'] ?? 0 ),
			'class'        => (string) $p->get_shipping_class(),
			'line_total'   => (float) ( $it['line_total'] ?? 0 ),
			'weight_lb'    => j5_rates_product_weight_lb( $p ) * max( 0, (float) ( $it['quantity'] ?? 0 ) ),
			'qty'          => max( 1, (int) ( $it['quantity'] ?? 1 ) ),
		);
	}
	return $items;
}

/**
 * Quote any list of SKUs without a cart, for checking against the current shipping on the server.
 * Changes nothing and needs no zone:
 *   j5_rates_preview( array( 'HES-4400-L' => 1, 'SAM-SPLINT' => 2 ), array( 'country' => 'US', 'state' => 'IL' ) )
 * Pass $settings to try a payload that has not been pushed yet (rules still come from the store).
 */
function j5_rates_preview( $skus, $dest = array(), $settings = null ) {
	$items = array();
	foreach ( (array) $skus as $sku => $qty ) {
		$id = j5_ship_dp_sku_id( $sku );
		$p  = $id ? wc_get_product( $id ) : null;
		if ( ! $p ) {
			return 'Unknown SKU ' . $sku;
		}
		$qty     = max( 1, (int) $qty );
		$parent  = $p->get_parent_id() ? $p->get_parent_id() : $p->get_id();
		$items[] = array(
			'product_id'   => $parent,
			'variation_id' => $p->get_parent_id() ? $p->get_id() : 0,
			'class'        => (string) $p->get_shipping_class(),
			'line_total'   => (float) $p->get_price() * $qty,
			'weight_lb'    => j5_rates_product_weight_lb( $p ) * $qty,
			'qty'          => $qty,
		);
	}
	return j5_rates_quote( $items, is_array( $settings ) ? $settings : (array) ( j5_rates_dp_stored()['settings'] ?? array() ), j5_rates_dp_rules_resolved(), (array) $dest );
}

/* ---------------------------------------------------------------- zones + weight add ons (J5-SHIP-ZONES-1) */

/**
 * The ONE add on for a package weight: the entry with the highest over_lb that the weight is
 * strictly greater than. Add ons do not stack. Pure, so it can be tested.
 *
 * @param float $weight_lb
 * @param array $addons each [ 'over_lb' => number, 'amount' => "8.00" ]
 * @param bool  $stack  true: add every band the weight is strictly greater than
 * @return float 0.0 when no band applies
 */
function j5_rates_weight_addon_amount( $weight_lb, $addons, $stack = false ) {
	$best_over = null;
	$amount    = 0.0;
	$total     = 0.0;
	foreach ( (array) $addons as $a ) {
		if ( ! is_array( $a ) || ! isset( $a['over_lb'], $a['amount'] ) || ! is_numeric( $a['over_lb'] ) ) {
			continue;
		}
		$over = (float) $a['over_lb'];
		if ( (float) $weight_lb > $over ) {
			$total += (float) $a['amount'];
			if ( null === $best_over || $over > $best_over ) {
				$best_over = $over;
				$amount    = (float) $a['amount'];
			}
		}
	}
	return round( $stack ? $total : $amount, 2 );
}

/**
 * One unit's weight in pounds. No weight (none of its own and none from the parent) is 0 lb:
 * it never causes an add on and never blocks checkout.
 */
function j5_rates_product_weight_lb( $product ) {
	$w = $product instanceof WC_Product ? $product->get_weight() : ''; // a variation falls back to its parent's weight
	if ( ! is_numeric( $w ) || (float) $w <= 0 ) {
		return 0.0;
	}
	return (float) wc_get_weight( (float) $w, 'lbs' );
}

/**
 * The DP zone for a destination, or null (zones off, no match, or outside the US).
 * PR, GU, VI, AS and MP match whether they arrive as the country or as a US state.
 */
function j5_rates_zone_for( $settings, $country, $state ) {
	if ( empty( $settings['zones_enabled'] ) || empty( $settings['zones'] ) || ! is_array( $settings['zones'] ) ) {
		return null;
	}
	$country = strtoupper( trim( (string) $country ) );
	$state   = strtoupper( trim( (string) $state ) );
	if ( in_array( $country, array( 'PR', 'GU', 'VI', 'AS', 'MP' ), true ) ) {
		$code = $country;
	} elseif ( 'US' === $country || '' === $country ) {
		$code = $state;
	} else {
		return null;
	}
	if ( '' === $code ) {
		return null;
	}
	foreach ( $settings['zones'] as $z ) {
		if ( is_array( $z ) && null !== ( $z['rate'] ?? null ) && in_array( $code, (array) ( $z['states'] ?? array() ), true ) ) {
			return $z;
		}
	}
	return null;
}

/* ---------------------------------------------------------------- REST */

add_action( 'rest_api_init', function () {
	if ( ! function_exists( 'j5_hub_defs_permission' ) ) {
		return;
	}
	register_rest_route( 'j5/v1', '/shipping-rates', array(
		array(
			'methods'             => 'PUT',
			'permission_callback' => 'j5_hub_defs_permission',
			'callback'            => function ( WP_REST_Request $request ) {
				$body = $request->get_json_params();
				$v    = j5_rates_dp_validate( $body );
				if ( is_wp_error( $v ) ) {
					return $v;
				}
				list( $settings, $rules, $warnings ) = $v;
				update_option( J5_RATES_DP_OPTION, array(
					'source'    => sanitize_key( (string) ( $body['source'] ?? 'dp' ) ),
					'version'   => sanitize_text_field( (string) ( $body['version'] ?? '' ) ),
					'stored_at' => gmdate( 'Y-m-d\TH:i:s\Z' ),
					'settings'  => $settings,
					'rules'     => $rules,
				), true );
				// Cached shipping quotes would keep the old prices until the cart changes.
				if ( class_exists( 'WC_Cache_Helper' ) ) {
					WC_Cache_Helper::get_transient_version( 'shipping', true );
				}
				$res = rest_ensure_response( array( 'ok' => true, 'rules' => count( $rules ), 'warnings' => $warnings, 'hash' => j5_ship_dp_hash( array( 'settings' => $settings, 'rules' => array_values( $rules ) ) ) ) );
				$res->header( 'Cache-Control', 'no-store, private' );
				return $res;
			},
		),
		array(
			'methods'             => 'GET',
			'permission_callback' => 'j5_hub_defs_permission',
			'callback'            => function () {
				$s        = j5_rates_dp_stored();
				$settings = (array) ( $s['settings'] ?? array() );
				$rules    = array_values( (array) ( $s['rules'] ?? array() ) );
				$res      = rest_ensure_response( array( 'settings' => $settings, 'rules' => $rules, 'hash' => j5_ship_dp_hash( array( 'settings' => $settings, 'rules' => $rules ) ), 'version' => (string) ( $s['version'] ?? '' ), 'source' => (string) ( $s['source'] ?? '' ) ) );
				$res->header( 'Cache-Control', 'no-store, private' );
				return $res;
			},
		),
	) );
} );

/* ---------------------------------------------------------------- shipping method */

add_action( 'woocommerce_shipping_init', function () {
	if ( class_exists( 'J5_DP_Shipping_Method' ) || ! class_exists( 'WC_Shipping_Method' ) ) {
		return;
	}
	class J5_DP_Shipping_Method extends WC_Shipping_Method {
		public function __construct( $instance_id = 0 ) {
			$this->id                 = 'j5_dp_shipping';
			$this->instance_id        = absint( $instance_id );
			$this->method_title       = 'J5 Shipping (dealer portal)';
			$this->method_description = 'One shipping line priced by the rates and rules pushed from the dealer portal (/wp-json/j5/v1/shipping-rates). Edit prices in the dealer portal, not here.';
			$this->supports           = array( 'shipping-zones', 'instance-settings' );
			$this->instance_form_fields = array();
			$this->title              = 'J5 Shipping';
			$this->init_settings();
			$this->enabled = 'yes';
		}

		public function calculate_shipping( $package = array() ) {
			$stored = j5_rates_dp_stored();
			if ( empty( $stored['settings']['mode'] ) ) {
				return; // nothing pushed yet: offer no rate rather than $0
			}
			$q = j5_rates_quote( j5_rates_package_items( $package ), $stored['settings'], j5_rates_dp_rules_resolved(), (array) ( $package['destination'] ?? array() ) );
			if ( ! $q ) {
				return;
			}
			$this->add_rate( array(
				'id'        => $this->get_rate_id(),
				'label'     => $q['label'],
				'cost'      => $q['cost'],
				'package'   => $package,
				'meta_data' => array( '_j5_rate_breakdown' => implode( '; ', $q['lines'] ) ),
			) );
		}
	}
} );

add_filter( 'woocommerce_shipping_methods', function ( $methods ) {
	if ( class_exists( 'J5_DP_Shipping_Method' ) ) {
		$methods['j5_dp_shipping'] = 'J5_DP_Shipping_Method';
	}
	return $methods;
} );
