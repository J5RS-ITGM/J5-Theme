<?php
/**
 * J5 Rewards: cart and checkout (WC_REWARDS_CONTRACT_1 sections 3, 4 and 6).
 * See j5-rewards.php for the overview and store decisions.
 *
 * What the customer picks lives in the WC session "j5rw":
 *   points  points to use as dollars off (0 = none)
 *   ship    use points for free shipping
 *   credit  store credit to use, in dollars
 * The cart works out what actually applies on every calculation (j5rw_state()):
 *   j5-points  virtual fixed_cart coupon, points as dollars off, capped at max_pct of the
 *              items points may pay for (no_redeem products and reward items left out)
 *   j5-tier    virtual percent coupon, the tier's percent_off ("Gold member savings (5%)")
 *   standard shipping rates at 0 for ship points or a tier perk (never with body armor)
 *   "Store credit" negative fee, not taxable, pays items, shipping and tax
 *   reward items: price 0 (free) or percent off, one unit, points held while in the cart
 *
 * @package j5-theme
 */

if ( ! defined( 'ABSPATH' ) ) exit;

const J5RW_POINTS_CODE = 'j5-points';
const J5RW_TIER_CODE   = 'j5-tier';

/* -------------------------------------------------------------------------
 * 1. State
 * ---------------------------------------------------------------------- */

function j5rw_session() {
	$s = function_exists( 'WC' ) && WC()->session ? WC()->session->get( 'j5rw' ) : null;
	return array_merge( array( 'points' => 0, 'ship' => false, 'credit' => 0.0, 'mc' => false ), is_array( $s ) ? $s : array() );
}

function j5rw_session_set( $s ) {
	if ( function_exists( 'WC' ) && WC()->session ) WC()->session->set( 'j5rw', $s );
}

/** Current request's worked-out state. */
function j5rw_state( $set = null ) {
	static $st = null;
	if ( null !== $set ) $st = $set;
	return $st ?: array( 'on' => false );
}

function j5rw_is_redeemable_product( $pid, $vid = 0 ) {
	$no = j5rw_rules()['rules']['no_redeem_wc_product_ids'];
	return ! in_array( (int) $pid, $no, true ) && ! ( $vid && in_array( (int) $vid, $no, true ) );
}

/** Does the cart hold anything that never ships free (body armor)? */
function j5rw_free_ship_allowed( $cart ) {
	$ok = true;
	if ( function_exists( 'j5_product_excluded_from_free_ship' ) ) {
		foreach ( $cart->get_cart() as $it ) {
			if ( j5_product_excluded_from_free_ship( $it['product_id'] ) ) { $ok = false; break; }
		}
	}
	return (bool) apply_filters( 'j5rw_free_ship_allowed', $ok, $cart );
}

/**
 * Points for free shipping is for tiers without a free shipping perk of their own (Base, Silver).
 * A tier with free_ship "always" or "over" never sees it (Gold, Platinum get free shipping already).
 */
function j5rw_ship_points_tier_ok( $tier ) {
	$ok = ! $tier || 'none' === ( $tier['free_ship'] ?? 'none' ) || '' === (string) ( $tier['free_ship'] ?? '' );
	return (bool) apply_filters( 'j5rw_ship_points_tier_ok', $ok, $tier );
}

/** Points held by reward items in the cart. */
function j5rw_held_points( $cart ) {
	$n = 0;
	foreach ( $cart->get_cart() as $it ) { if ( ! empty( $it['j5_reward']['points'] ) ) $n += (int) $it['j5_reward']['points']; }
	return $n;
}

/** Why points can't be used on this cart ('' = they can). */
function j5rw_block_reason( $cart, $member_on = false ) {
	$r       = j5rw_rules()['rules'];
	$applied = $cart->get_applied_coupons();
	$deal = $bundle = false;
	$typed = (bool) $member_on; // the member coupon counts as a coupon (ADDENDUM_1 section 4)
	foreach ( $applied as $c ) {
		$c = wc_format_coupon_code( $c );
		if ( 'j5-member' === $c ) continue;
		if ( 0 === strpos( $c, 'j5-deal-' ) ) $deal = true;
		elseif ( function_exists( 'j5_is_auto_coupon' ) && ! j5_is_auto_coupon( $c ) ) $typed = true;
	}
	foreach ( $cart->get_cart() as $it ) { if ( ! empty( $it['j5_bundle'] ) ) $bundle = true; }
	if ( $deal && empty( $r['redeem_with_deal'] ) ) return 'Points can\'t be used on an order with a deal applied.';
	if ( $bundle && empty( $r['redeem_with_bundle'] ) ) return 'Points can\'t be used on an order with a bundle in the cart.';
	if ( $typed && empty( $r['redeem_with_coupon'] ) ) return 'Points can\'t be used together with a coupon.';
	return '';
}

/** Work out everything for this cart. Runs after deals (30) and bundles (25). */
add_action( 'woocommerce_before_calculate_totals', function ( $cart ) {
	static $busy = false;
	if ( $busy || ! $cart instanceof WC_Cart || ( is_admin() && ! wp_doing_ajax() ) ) return;
	$busy = true;
	$uid  = get_current_user_id();
	$st   = array( 'on' => false );
	$applied = array_values( array_filter( $cart->get_applied_coupons(), function ( $c ) {
		$c = wc_format_coupon_code( $c );
		return J5RW_POINTS_CODE !== $c && J5RW_TIER_CODE !== $c && 'j5-member' !== $c;
	} ) );

	// A typed "Individual use only" coupon: no points or tier discount on top (J5-EXCLUSIVE-1).
	$exclusive = function_exists( 'j5_cart_has_exclusive_coupon' ) && j5_cart_has_exclusive_coupon( $cart );
	if ( $uid && j5rw_enabled() ) {
		$rules  = j5rw_rules();
		$red    = $rules['redeem'];
		$sess   = j5rw_session();
		$bal    = j5rw_points( $uid );
		$held   = j5rw_held_points( $cart );
		$avail  = max( 0, $bal - $held );
		// Member coupon (ADDENDUM_1 section 4): only when chosen; never with a store coupon code; larger of it and the tier's percent_off.
		$tier_now = j5rw_user_tier( $uid );
		$mc       = function_exists( 'j5rw_member_coupon' ) ? j5rw_member_coupon( $uid ) : null;
		$mc_on    = false;
		$mc_note  = '';
		if ( $mc && $mc['available'] && ! empty( $sess['mc'] ) ) {
			$has_code = $exclusive;
			foreach ( $applied as $c ) { if ( function_exists( 'j5_is_auto_coupon' ) && ! j5_is_auto_coupon( $c ) ) $has_code = true; }
			if ( $has_code ) {
				$mc_note = 'The member coupon can\'t be combined with a coupon code.';
			} elseif ( (float) ( $tier_now['percent_off'] ?? 0 ) >= $mc['pct'] ) {
				$mc_note = 'Your ' . wc_format_localized_decimal( (float) $tier_now['percent_off'] ) . '% member savings is already larger, so your coupon is saved for later.';
			} else {
				$mc_on     = true;
				$applied[] = 'j5-member';
			}
		}
		$block  = j5rw_block_reason( $cart, $mc_on );
		$elig   = 0.0;
		$items  = 0.0;
		foreach ( $cart->get_cart() as $it ) {
			$line   = (float) $it['data']->get_price() * (int) $it['quantity'];
			$items += $line;
			if ( empty( $it['j5_reward'] ) && j5rw_is_redeemable_product( $it['product_id'], $it['variation_id'] ?? 0 ) ) $elig += $line;
		}
		$st = array(
			'on' => true, 'uid' => $uid, 'balance' => $bal, 'held' => $held, 'available' => $avail, 'block' => $block,
			'eligible' => $elig, 'items' => $items, 'points_used' => 0, 'dollars' => 0.0, 'ship_free' => false,
			'ship_by' => '', 'ship_points' => 0, 'credit_balance' => j5rw_credit( $uid ), 'tier' => j5rw_user_tier( $uid ),
			'ship_allowed' => j5rw_free_ship_allowed( $cart ),
			'mc' => $mc, 'mc_pct' => $mc_on ? $mc['pct'] : 0, 'mc_key' => $mc_on ? $mc['key'] : '', 'mc_note' => $mc_note,
		);
		// Points as dollars off.
		$want = (int) $sess['points'];
		if ( $exclusive && '' === $block ) { $block = 'Points can\'t be used together with this coupon.'; $st['block'] = $block; }
		if ( ! empty( $red['dollars_on'] ) && $want > 0 && '' === $block && $want >= (int) $red['min_points'] ) {
			$want    = min( $want, $avail );
			$cap     = round( $elig * min( 100, max( 0, (float) $red['max_pct'] ) ) / 100, 2 );
			$dollars = min( j5rw_points_value( $want ), $cap );
			if ( $dollars > 0 && $want >= (int) $red['min_points'] ) {
				$st['dollars']     = $dollars;
				$st['points_used'] = min( $want, j5rw_points_for_value( $dollars ) );
				$applied[]         = J5RW_POINTS_CODE;
			}
		}
		// Tier perks.
		$t = $st['tier'];
		if ( $t && (float) ( $t['percent_off'] ?? 0 ) > 0 && ! $exclusive && ! $mc_on ) {
			$typed = false;
			foreach ( $applied as $c ) { if ( 'j5-member' !== $c && function_exists( 'j5_is_auto_coupon' ) && ! j5_is_auto_coupon( $c ) ) $typed = true; }
			if ( ! $typed || ! empty( $rules['rules']['redeem_with_coupon'] ) ) $applied[] = J5RW_TIER_CODE;
		}
		if ( $t && $st['ship_allowed'] && ( 'always' === ( $t['free_ship'] ?? 'none' ) || ( 'over' === ( $t['free_ship'] ?? '' ) && $items > (float) ( $t['free_ship_over'] ?? 0 ) ) ) ) {
			$st['ship_free'] = true;
			$st['ship_by']   = 'tier';
		}
		// Points for free shipping.
		$st['ship_points_ok'] = j5rw_ship_points_tier_ok( $t );
		if ( ! $st['ship_free'] && ! empty( $red['ship_on'] ) && ! empty( $sess['ship'] ) && '' === $block && $st['ship_allowed'] && $st['ship_points_ok']
			&& $avail - $st['points_used'] >= (int) $red['ship_points'] ) {
			$st['ship_free']   = true;
			$st['ship_by']     = 'points';
			$st['ship_points'] = (int) $red['ship_points'];
		}
	}
	j5rw_state( $st );
	$cart->set_applied_coupons( array_values( array_unique( $applied ) ) );
	$busy = false;
}, 40 );

/* -------------------------------------------------------------------------
 * 2. Coupons: j5-points and j5-tier
 * ---------------------------------------------------------------------- */

add_filter( 'woocommerce_get_shop_coupon_data', function ( $data, $code ) {
	$code = wc_format_coupon_code( (string) $code );
	$st   = j5rw_state();
	if ( J5RW_POINTS_CODE === $code ) {
		return array( 'discount_type' => 'fixed_cart', 'amount' => (float) ( $st['dollars'] ?? 0 ), 'individual_use' => false, 'usage_limit' => 0, 'description' => 'Rewards points' );
	}
	if ( J5RW_TIER_CODE === $code ) {
		return array( 'discount_type' => 'percent', 'amount' => (float) ( $st['tier']['percent_off'] ?? 0 ), 'individual_use' => false, 'usage_limit' => 0, 'description' => 'Member savings' );
	}
	return $data;
}, 10, 2 );

add_filter( 'woocommerce_coupon_is_valid_for_product', function ( $valid, $product, $coupon, $values ) {
	$code = wc_format_coupon_code( $coupon->get_code() );
	if ( J5RW_POINTS_CODE !== $code && J5RW_TIER_CODE !== $code ) return $valid;
	if ( is_array( $values ) && ! empty( $values['j5_reward'] ) ) return false;
	$pid = $product->get_parent_id() ?: $product->get_id();
	return j5rw_is_redeemable_product( $pid, $product->get_parent_id() ? $product->get_id() : 0 );
}, 20, 4 );

add_filter( 'woocommerce_cart_totals_coupon_label', function ( $label, $coupon ) {
	$code = wc_format_coupon_code( $coupon->get_code() );
	if ( J5RW_POINTS_CODE === $code ) return 'Rewards points (' . number_format_i18n( (int) ( j5rw_state()['points_used'] ?? 0 ) ) . ')';
	if ( J5RW_TIER_CODE === $code ) {
		$t = j5rw_state()['tier'] ?? null;
		return ( $t ? $t['name'] : 'Member' ) . ' member savings (' . wc_format_localized_decimal( (float) ( $t['percent_off'] ?? 0 ) ) . '%)';
	}
	return $label;
}, 20, 2 );

add_filter( 'woocommerce_cart_totals_coupon_html', function ( $html, $coupon, $amount_html ) {
	$code = wc_format_coupon_code( $coupon->get_code() );
	return ( J5RW_POINTS_CODE === $code || J5RW_TIER_CODE === $code ) ? $amount_html : $html;
}, 20, 3 );

/** Coupon lines on the order keep their names. */
add_action( 'woocommerce_checkout_create_order_coupon_item', function ( $item, $code ) {
	$code = wc_format_coupon_code( $code );
	$st   = j5rw_state();
	if ( J5RW_POINTS_CODE === $code ) $item->add_meta_data( '_j5rw_label', 'Rewards points (' . number_format_i18n( (int) ( $st['points_used'] ?? 0 ) ) . ')', true );
	if ( J5RW_TIER_CODE === $code && ! empty( $st['tier'] ) ) $item->add_meta_data( '_j5rw_label', $st['tier']['name'] . ' member savings (' . wc_format_localized_decimal( (float) $st['tier']['percent_off'] ) . '%)', true );
}, 10, 2 );

add_filter( 'j5od_coupon_label', function ( $label, $item ) {
	$l = (string) $item->get_meta( '_j5rw_label' );
	return '' !== $l ? $l : $label;
}, 10, 2 );

/* -------------------------------------------------------------------------
 * 3. Free standard shipping (points or tier perk)
 * ---------------------------------------------------------------------- */

/** Standard ground = every rate except the expedited one (unless ship_methods is "all"). */
function j5rw_is_standard_rate( $rate ) {
	if ( 'all' === j5rw_rules()['redeem']['ship_methods'] && 'points' === ( j5rw_state()['ship_by'] ?? '' ) ) return true;
	$id = (string) $rate->get_id();
	$std = ! preg_match( '/expedited|2nd|second|next[_-]?day|overnight|priority/i', $id . ' ' . $rate->get_label() )
		&& 'local_pickup' !== $rate->get_method_id();
	return (bool) apply_filters( 'j5rw_is_standard_rate', $std, $rate );
}

/** Bust the rate cache when the free flag changes. */
add_filter( 'woocommerce_cart_shipping_packages', function ( $packages ) {
	$st = j5rw_state();
	foreach ( $packages as $i => $p ) $packages[ $i ]['j5rw_ship'] = ! empty( $st['ship_free'] ) ? $st['ship_by'] : '';
	return $packages;
} );

add_filter( 'woocommerce_package_rates', function ( $rates, $package ) {
	$by = $package['j5rw_ship'] ?? '';
	if ( '' === $by ) return $rates;
	foreach ( $rates as $id => $rate ) {
		if ( ! j5rw_is_standard_rate( $rate ) || (float) $rate->get_cost() <= 0 ) continue;
		$rate->add_meta_data( '_j5rw_orig_cost', (string) $rate->get_cost() );
		$rate->set_cost( 0 );
		$rate->set_taxes( array_map( function () { return 0; }, (array) $rate->get_taxes() ) );
		$rate->set_label( $rate->get_label() . ( 'tier' === $by ? ' (Free, Member Perk)' : ' (Free With Points)' ) );
		$rate->add_meta_data( '_j5rw_free', $by );
		$rates[ $id ] = $rate;
	}
	return $rates;
}, 50, 2 );

/* -------------------------------------------------------------------------
 * 4. Store credit (negative fee, not taxable)
 * ---------------------------------------------------------------------- */

add_action( 'woocommerce_cart_calculate_fees', function ( $cart ) {
	$st = j5rw_state();
	if ( empty( $st['on'] ) || empty( j5rw_rules()['redeem']['credit_on'] ) ) return;
	$want = round( (float) j5rw_session()['credit'], 2 );
	if ( $want <= 0 ) return;
	$due = (float) $cart->get_cart_contents_total() + (float) $cart->get_cart_contents_tax() + (float) $cart->get_shipping_total() + (float) $cart->get_shipping_tax();
	$amt = round( min( $want, (float) $st['credit_balance'], max( 0, $due ) ), 2 );
	if ( $amt <= 0 ) return;
	$cart->add_fee( 'Store credit', -$amt, false );
	$st['credit_used'] = $amt;
	j5rw_state( $st );
}, 50 );

/** What this cart uses (read at checkout by j5-rewards-orders.php). */
function j5rw_cart_usage() {
	$st = j5rw_state();
	if ( empty( $st['on'] ) ) return array();
	$ship = 0;
	if ( 'points' === ( $st['ship_by'] ?? '' ) && function_exists( 'WC' ) && WC()->session ) {
		// Spend ship points only when the chosen rate is one we made free.
		foreach ( (array) WC()->shipping()->get_packages() as $i => $pkg ) {
			$chosen = WC()->session->get( 'chosen_shipping_methods' )[ $i ] ?? '';
			if ( isset( $pkg['rates'][ $chosen ] ) && 'points' === ( $pkg['rates'][ $chosen ]->get_meta_data()['_j5rw_free'] ?? '' ) ) $ship = (int) $st['ship_points'];
		}
	}
	return array( 'points' => (int) $st['points_used'], 'ship_points' => $ship, 'credit' => (float) ( $st['credit_used'] ?? 0 ) );
}

/** Last check before the order: the balance still covers what's being used. */
add_action( 'woocommerce_after_checkout_validation', function ( $data, $errors ) {
	$st = j5rw_state();
	if ( empty( $st['on'] ) ) return;
	$u = j5rw_cart_usage();
	if ( (int) $u['points'] + (int) $u['ship_points'] + (int) $st['held'] > j5rw_points( $st['uid'] ) ) {
		$errors->add( 'j5rw', 'Your points balance changed. Please review the points on this order and try again.' );
	}
	if ( (float) $u['credit'] > j5rw_credit( $st['uid'] ) + 0.001 ) {
		$errors->add( 'j5rw', 'Your store credit changed. Please review it and try again.' );
	}
}, 20, 2 );

/* -------------------------------------------------------------------------
 * 5. Reward items (contract 3: one unit, free or percent off, points held in cart)
 * ---------------------------------------------------------------------- */

function j5rw_reward_rule( $key ) {
	foreach ( j5rw_rules()['products'] as $r ) { if ( (string) $r['key'] === (string) $key ) return $r; }
	return null;
}

function j5rw_requested_reward( $product_id ) {
	if ( empty( $_REQUEST['j5_reward'] ) ) return null;
	$r = j5rw_reward_rule( sanitize_text_field( wp_unslash( $_REQUEST['j5_reward'] ) ) );
	return ( $r && (int) $r['wc_product_id'] === (int) $product_id ) ? $r : null;
}

add_filter( 'woocommerce_add_to_cart_validation', function ( $ok, $product_id ) {
	if ( empty( $_REQUEST['j5_reward'] ) ) return $ok;
	$r = j5rw_requested_reward( $product_id );
	if ( ! $r || ! is_user_logged_in() || ! j5rw_enabled() ) { wc_add_notice( 'That reward isn\'t available.', 'error' ); return false; }
	$avail = j5rw_points( get_current_user_id() ) - ( WC()->cart ? j5rw_held_points( WC()->cart ) : 0 );
	if ( $avail < (int) $r['points'] ) { wc_add_notice( 'You need ' . number_format_i18n( (int) $r['points'] ) . ' points for this reward.', 'error' ); return false; }
	return $ok;
}, 30, 2 );

add_filter( 'woocommerce_add_to_cart_quantity', function ( $qty, $product_id ) {
	return j5rw_requested_reward( $product_id ) ? 1 : $qty;
}, 30, 2 );

add_filter( 'woocommerce_add_cart_item_data', function ( $data, $product_id ) {
	$r = j5rw_requested_reward( $product_id );
	if ( $r && is_user_logged_in() ) {
		$data['j5_reward'] = array( 'key' => (string) $r['key'], 'points' => (int) $r['points'], 'mode' => (string) $r['mode'], 'pct' => (float) ( $r['percent_off'] ?? 0 ), 'u' => wp_generate_uuid4() );
	}
	return $data;
}, 30, 2 );

add_filter( 'woocommerce_get_cart_item_from_session', function ( $item, $values ) {
	if ( isset( $values['j5_reward'] ) ) $item['j5_reward'] = $values['j5_reward'];
	return $item;
}, 20, 2 );

/** Drop reward items the customer can no longer cover (signed out, balance went down). */
add_action( 'woocommerce_cart_loaded_from_session', function ( $cart ) {
	$uid   = get_current_user_id();
	$avail = $uid && j5rw_enabled() ? j5rw_points( $uid ) : 0;
	foreach ( $cart->get_cart() as $k => $it ) {
		if ( empty( $it['j5_reward'] ) ) continue;
		$r = j5rw_reward_rule( $it['j5_reward']['key'] );
		if ( ! $r || $avail < (int) $it['j5_reward']['points'] ) {
			unset( $cart->cart_contents[ $k ] );
			wc_add_notice( 'A reward item was removed from your cart because your points no longer cover it.', 'notice' );
			continue;
		}
		$avail -= (int) $it['j5_reward']['points'];
	}
}, 30 );

add_action( 'woocommerce_before_calculate_totals', function ( $cart ) {
	foreach ( $cart->get_cart() as $it ) {
		if ( empty( $it['j5_reward'] ) ) continue;
		$base = (float) $it['data']->get_regular_price() ?: (float) $it['data']->get_price();
		$it['data']->set_price( 'percent_off' === $it['j5_reward']['mode'] ? round( $base * ( 1 - min( 100, (float) $it['j5_reward']['pct'] ) / 100 ), 2 ) : 0 );
	}
}, 1 );

add_filter( 'woocommerce_cart_item_quantity', function ( $html, $key, $item ) {
	return empty( $item['j5_reward'] ) ? $html : '<span class="j5-reward-qty">1</span>';
}, 30, 3 );

add_filter( 'woocommerce_get_item_data', function ( $data, $item ) {
	if ( ! empty( $item['j5_reward'] ) ) $data[] = array( 'key' => 'Reward', 'value' => number_format_i18n( (int) $item['j5_reward']['points'] ) . ' points' );
	return $data;
}, 36, 2 );

add_action( 'woocommerce_checkout_create_order_line_item', function ( $line, $key, $values ) {
	if ( empty( $values['j5_reward'] ) ) return;
	$line->add_meta_data( '_j5_reward_key', (string) $values['j5_reward']['key'], true );
	$line->add_meta_data( '_j5_reward_points', (int) $values['j5_reward']['points'], true );
	$line->add_meta_data( 'Reward', number_format_i18n( (int) $values['j5_reward']['points'] ) . ' points', true );
}, 40, 3 );

/** Free shipping rate tag carried to the order. */
add_action( 'woocommerce_checkout_create_order_shipping_item', function ( $item, $package_key, $package ) {
	$by = $package['j5rw_ship'] ?? '';
	if ( '' !== $by && (float) $item->get_total() <= 0 ) $item->add_meta_data( '_j5rw_free', $by, true );
}, 10, 3 );

/* -------------------------------------------------------------------------
 * 6. Customer controls (wc-ajax=j5rw_set) and the cart / checkout panel
 * ---------------------------------------------------------------------- */

add_action( 'wc_ajax_j5rw_set', function () {
	check_ajax_referer( 'j5rw', 'nonce' );
	if ( ! is_user_logged_in() ) wp_send_json_error( array( 'message' => 'Sign in to use rewards.' ) );
	$s = j5rw_session();
	if ( isset( $_POST['points'] ) ) $s['points'] = max( 0, absint( $_POST['points'] ) );
	if ( isset( $_POST['ship'] ) )   $s['ship']   = '1' === (string) $_POST['ship'];
	if ( isset( $_POST['credit'] ) ) $s['credit'] = max( 0, round( (float) wp_unslash( $_POST['credit'] ), 2 ) );
	if ( isset( $_POST['mc'] ) )     $s['mc']     = '1' === (string) $_POST['mc'];
	$red = j5rw_rules()['redeem'];
	if ( $s['points'] > 0 && $s['points'] < (int) $red['min_points'] ) {
		wp_send_json_error( array( 'message' => 'Use at least ' . number_format_i18n( (int) $red['min_points'] ) . ' points.' ) );
	}
	j5rw_session_set( $s );
	wp_send_json_success();
} );

/** Points the current cart would earn (display only; the order is worked out at checkout). */
function j5rw_cart_earn_estimate( $cart ) {
	$lines = array();
	foreach ( $cart->get_cart() as $k => $it ) {
		$lines[ $k ] = array(
			'pid' => (int) $it['product_id'], 'vid' => (int) ( $it['variation_id'] ?? 0 ), 'qty' => (int) $it['quantity'],
			'subtotal' => (float) ( $it['line_subtotal'] ?? 0 ), 'total' => (float) ( $it['line_total'] ?? 0 ),
			'discounted' => (float) ( $it['line_subtotal'] ?? 0 ) > (float) ( $it['line_total'] ?? 0 ) + 0.004 || ! empty( $it['j5_reward'] ) || ! empty( $it['j5_bundle'] ),
			'gift'       => j5rw_is_gift_card( $it['data'] ),
		);
	}
	$uid = get_current_user_id();
	return j5rw_points_for_lines( j5rw_rules(), $lines, wp_date( 'Y-m-d' ), $uid ? j5rw_tier_mult( $uid ) : 1.0 )['points'];
}

function j5rw_render_cart_panel() {
	if ( ! j5rw_enabled() || ! WC()->cart || WC()->cart->is_empty() ) return;
	$earn = j5rw_cart_earn_estimate( WC()->cart );
	if ( ! is_user_logged_in() ) {
		if ( $earn > 0 ) echo '<div class="j5rw-panel j5rw-panel--guest"><p><strong>Earn ' . esc_html( number_format_i18n( $earn ) ) . ' points</strong> on this order with a J5 account. <a href="' . esc_url( wc_get_page_permalink( 'myaccount' ) ) . '">Sign in or create one</a>.</p></div>';
		return;
	}
	$st   = j5rw_state();
	$red  = j5rw_rules()['redeem'];
	$sess = j5rw_session();
	wp_enqueue_script( 'j5-rewards', get_stylesheet_directory_uri() . '/assets/js/j5-rewards.js', array( 'jquery' ), filemtime( get_stylesheet_directory() . '/assets/js/j5-rewards.js' ), true );
	wp_localize_script( 'j5-rewards', 'j5rwCfg', array( 'url' => WC_AJAX::get_endpoint( 'j5rw_set' ), 'nonce' => wp_create_nonce( 'j5rw' ) ) );
	$avail = (int) ( $st['available'] ?? 0 );
	?>
	<div class="j5rw-panel" data-j5rw>
		<div class="j5rw-panel__head">
			<span class="j5rw-panel__title">Rewards</span>
			<span class="j5rw-panel__bal"><?php echo esc_html( number_format_i18n( $avail ) ); ?> points available<?php if ( (float) ( $st['credit_balance'] ?? 0 ) > 0 ) echo ' · ' . wp_kses_post( wc_price( $st['credit_balance'] ) ) . ' store credit'; ?></span>
		</div>
		<?php if ( $earn > 0 ) : ?><p class="j5rw-panel__earn">This order earns <strong><?php echo esc_html( number_format_i18n( $earn ) ); ?> points</strong>.</p><?php endif; ?>
		<?php if ( ! empty( $st['block'] ) ) : ?><p class="j5rw-panel__note"><?php echo esc_html( $st['block'] ); ?></p><?php endif; ?>

		<?php if ( ! empty( $red['dollars_on'] ) && empty( $st['block'] ) && $avail >= (int) $red['min_points'] ) : ?>
			<div class="j5rw-row">
				<label for="j5rw-points">Use points <span class="j5rw-hint">(100 = <?php echo wp_kses_post( wc_price( (float) $red['value_per_100'] ) ); ?>, min <?php echo esc_html( number_format_i18n( (int) $red['min_points'] ) ); ?>, up to <?php echo esc_html( wc_format_localized_decimal( (float) $red['max_pct'] ) ); ?>% of items)</span></label>
				<div class="j5rw-row__ctl">
					<input type="number" id="j5rw-points" min="0" step="100" max="<?php echo esc_attr( $avail ); ?>" value="<?php echo esc_attr( (int) $sess['points'] ?: '' ); ?>" placeholder="<?php echo esc_attr( (int) $red['min_points'] ); ?>">
					<button type="button" class="j5rw-btn" data-j5rw-set="points">Apply</button>
					<?php if ( (int) $sess['points'] > 0 ) : ?><button type="button" class="j5rw-link" data-j5rw-clear="points">Remove</button><?php endif; ?>
				</div>
				<?php if ( ! empty( $st['points_used'] ) && (int) $st['points_used'] < (int) $sess['points'] ) : ?><p class="j5rw-hint">Capped: <?php echo esc_html( number_format_i18n( (int) $st['points_used'] ) ); ?> points used on this order.</p><?php endif; ?>
			</div>
		<?php endif; ?>

		<?php if ( ! empty( $red['ship_on'] ) && 'tier' !== ( $st['ship_by'] ?? '' ) && ! empty( $st['ship_points_ok'] ) ) : ?>
			<div class="j5rw-row">
				<?php if ( empty( $st['ship_allowed'] ) ) : ?>
					<p class="j5rw-hint">Free shipping with points isn't available on orders with body armor.</p>
				<?php elseif ( empty( $st['block'] ) && $avail >= (int) $red['ship_points'] ) : ?>
					<label class="j5rw-check"><input type="checkbox" data-j5rw-toggle="ship" <?php checked( ! empty( $sess['ship'] ) ); ?>> Free standard shipping for <?php echo esc_html( number_format_i18n( (int) $red['ship_points'] ) ); ?> points</label>
				<?php endif; ?>
			</div>
		<?php elseif ( 'tier' === ( $st['ship_by'] ?? '' ) ) : ?>
			<p class="j5rw-panel__earn">Free standard shipping: <?php echo esc_html( $st['tier']['name'] ); ?> member perk.</p>
		<?php endif; ?>

		<?php if ( ! empty( $st['mc'] ) ) : $mc = $st['mc']; ?>
			<div class="j5rw-row">
				<?php if ( $mc['available'] ) : ?>
					<label class="j5rw-check"><input type="checkbox" data-j5rw-toggle="mc" <?php checked( ! empty( $sess['mc'] ) ); ?>> Use my <?php echo esc_html( wc_format_localized_decimal( $mc['pct'] ) ); ?>% member coupon <span class="j5rw-hint">(one order <?php echo esc_html( j5rw_period_name( $mc['period'] ) ); ?>)</span></label>
					<?php if ( ! empty( $st['mc_note'] ) ) : ?><p class="j5rw-hint"><?php echo esc_html( $st['mc_note'] ); ?></p><?php endif; ?>
				<?php else : ?>
					<p class="j5rw-hint">Your <?php echo esc_html( wc_format_localized_decimal( $mc['pct'] ) ); ?>% member coupon is used for <?php echo esc_html( j5rw_period_name( $mc['period'] ) ); ?>.</p>
				<?php endif; ?>
			</div>
		<?php endif; ?>

		<?php if ( ! empty( $red['credit_on'] ) && (float) ( $st['credit_balance'] ?? 0 ) > 0 ) : ?>
			<div class="j5rw-row">
				<label for="j5rw-credit">Use store credit <span class="j5rw-hint">(<?php echo wp_kses_post( wc_price( $st['credit_balance'] ) ); ?> available, pays shipping and tax too)</span></label>
				<div class="j5rw-row__ctl">
					<input type="number" id="j5rw-credit" min="0" step="0.01" max="<?php echo esc_attr( $st['credit_balance'] ); ?>" value="<?php echo esc_attr( (float) $sess['credit'] ?: '' ); ?>">
					<button type="button" class="j5rw-btn" data-j5rw-set="credit">Apply</button>
					<?php if ( (float) $sess['credit'] > 0 ) : ?><button type="button" class="j5rw-link" data-j5rw-clear="credit">Remove</button><?php endif; ?>
				</div>
			</div>
		<?php endif; ?>
		<p class="j5rw-msg" role="status" aria-live="polite"></p>
	</div>
	<?php
}
add_action( 'woocommerce_after_cart_table', 'j5rw_render_cart_panel', 20 );
add_action( 'woocommerce_review_order_before_payment', 'j5rw_render_cart_panel', 5 );
