<?php
/**
 * J5 Deals from the dealer portal (WC_DEALS_BUNDLES_CONTRACT_1, 2026-12-10).
 *
 *   PUT /wp-json/j5/v1/deals   full replace of deals + bundles (X-J5-Hub-Secret)
 *   GET /wp-json/j5/v1/deals   what the store holds + when it arrived
 *
 * Stored as received in option j5_deals_dp. Bundles from the same feed are synced
 * to store products by inc/j5-bundles.php (j5bd_sync()).
 *
 * HOW A DEAL IS APPLIED
 *   Each live deal that earns a reward in the cart becomes an auto-applied virtual
 *   coupon "j5-deal-<id>" (same mechanics as factory order savings): no Remove link,
 *   named "Deal: <name>" in the cart, checkout, order, emails and receipts
 *   (inc/j5-order-discounts.php). A coupon only lowers line totals, so each reward
 *   line keeps subtotal = regular price and total = what was charged (contract 5.2);
 *   a free item is a line with total 0.00. No fee lines.
 *
 *   Reward count: per_purchase -> floor(qualifying units / buy.qty) capped at
 *   limit_per_order (0 or less = no cap); otherwise 1 per order. Rewards go to the
 *   lowest priced eligible units first, and a unit used to qualify is never also
 *   rewarded (solved per unit, so "buy 1 get 1" on the same item needs 2 in cart).
 *
 *   Stacking (contract 3): when a deal flag is false and the other discount touches
 *   the same reward units, the customer gets whichever single discount is larger on
 *   those units; the loser is zeroed on those units only (other units of the line
 *   keep it). Sources: verification = every typed coupon (contract: a manually
 *   entered coupon follows this flag); factory_order = factory order savings and
 *   in production savings (half the factory rate); age_discount = ArmorSync plate
 *   age discount; other_deals = any other deal.
 *   A typed coupon marked "Individual use only" switches deals off, same as the
 *   other automatic savings (J5-EXCLUSIVE-1).
 *
 *   Early access (WC_REWARDS_CONTRACT_1 4): a deal with tier_key is given and
 *   shown only to signed in customers in that rewards tier or higher.
 *
 * ORDER (contract 5): line meta _j5_deal_id on each rewarded line; order meta
 * _j5_deals = [{"id":1,"amount":"72.25"}] (amounts from the order's coupon lines).
 *
 * @package j5-theme
 */

if ( ! defined( 'ABSPATH' ) ) exit;

const J5DL_OPTION = 'j5_deals_dp';
const J5DL_PREFIX = 'j5-deal-';

/* -------------------------------------------------------------------------
 * 1. Feed
 * ---------------------------------------------------------------------- */

add_action( 'rest_api_init', function () {
	register_rest_route( 'j5/v1', '/deals', array(
		array( 'methods' => 'PUT', 'permission_callback' => 'j5_hub_defs_permission', 'callback' => 'j5dl_put' ),
		array( 'methods' => 'GET', 'permission_callback' => 'j5_hub_defs_permission', 'callback' => 'j5dl_get' ),
	) );
} );

function j5dl_put( WP_REST_Request $request ) {
	$body = $request->get_json_params();
	if ( ! is_array( $body ) || ! isset( $body['deals'] ) || ! is_array( $body['deals'] ) ) {
		return new WP_REST_Response( array( 'ok' => false, 'error' => 'Expected {"deals": [...], "bundles": [...]}.' ), 400 );
	}
	$types = array( 'percent', 'amount', 'fixed', 'free' );
	foreach ( $body['deals'] as $i => $d ) {
		if ( ! is_array( $d ) || ! isset( $d['id'] ) || '' === (string) $d['id'] ) {
			return new WP_REST_Response( array( 'ok' => false, 'error' => "Deal {$i}: id is required." ), 400 );
		}
		$t = isset( $d['reward']['type'] ) ? (string) $d['reward']['type'] : '';
		if ( ! in_array( $t, $types, true ) ) {
			return new WP_REST_Response( array( 'ok' => false, 'error' => "Deal {$d['id']}: reward.type must be one of " . implode( ', ', $types ) . '.' ), 400 );
		}
		if ( 'free' !== $t && ( ! isset( $d['reward']['value'] ) || ! is_numeric( $d['reward']['value'] ) ) ) {
			return new WP_REST_Response( array( 'ok' => false, 'error' => "Deal {$d['id']}: reward.value must be a number." ), 400 );
		}
		if ( isset( $d['get']['mode'] ) && ! in_array( $d['get']['mode'], array( 'one', 'all' ), true ) ) {
			return new WP_REST_Response( array( 'ok' => false, 'error' => "Deal {$d['id']}: get.mode must be one or all." ), 400 );
		}
		if ( empty( $d['buy']['products'] ) || empty( $d['get']['products'] ) ) {
			return new WP_REST_Response( array( 'ok' => false, 'error' => "Deal {$d['id']}: buy.products and get.products are required." ), 400 );
		}
	}
	if ( isset( $body['bundles'] ) && ! is_array( $body['bundles'] ) ) {
		return new WP_REST_Response( array( 'ok' => false, 'error' => 'bundles must be a list.' ), 400 );
	}
	// Bundles first: a bad bundle rejects the whole push before anything is stored.
	$bundles = isset( $body['bundles'] ) ? $body['bundles'] : array();
	if ( function_exists( 'j5bd_validate' ) ) {
		$err = j5bd_validate( $bundles );
		if ( $err ) return new WP_REST_Response( array( 'ok' => false, 'error' => $err ), 400 );
	}
	update_option( J5DL_OPTION, array( 'received_at' => gmdate( 'c' ), 'feed' => $body ), true );
	j5dl_feed( true );
	$sync = function_exists( 'j5bd_sync' ) ? j5bd_sync( $bundles ) : array();

	$unmatched = array();
	foreach ( $body['deals'] as $d ) {
		foreach ( array( 'buy', 'get' ) as $side ) {
			foreach ( (array) $d[ $side ]['products'] as $p ) {
				foreach ( (array) ( $p['variants'] ?? array() ) as $v ) {
					if ( ! j5dl_variant_exists( $p, $v ) ) $unmatched[] = (string) ( $v['sku'] ?? '' );
				}
			}
		}
	}
	return rest_ensure_response( array(
		'ok'           => true,
		'deals'        => count( $body['deals'] ),
		'bundles'      => $sync,
		'unmatched'    => array_values( array_unique( array_filter( $unmatched ) ) ),
	) );
}

function j5dl_get() {
	$s = get_option( J5DL_OPTION, array() );
	return rest_ensure_response( array( 'ok' => true, 'received_at' => $s['received_at'] ?? null, 'feed' => $s['feed'] ?? null ) );
}

/** Stored feed. */
function j5dl_feed( $reset = false ) {
	static $f = null;
	if ( $reset ) { $f = null; return null; }
	if ( null === $f ) {
		$s = get_option( J5DL_OPTION, array() );
		$f = isset( $s['feed'] ) && is_array( $s['feed'] ) ? $s['feed'] : array();
	}
	return $f;
}

function j5dl_deal_by_id( $id ) {
	foreach ( (array) ( j5dl_feed()['deals'] ?? array() ) as $d ) {
		if ( (string) $d['id'] === (string) $id ) return j5dl_norm( $d );
	}
	return null;
}

function j5dl_variant_exists( $p, $v ) {
	if ( ! empty( $v['wc_variation_id'] ) && get_post( (int) $v['wc_variation_id'] ) ) return true;
	if ( ! empty( $p['wc_product_id'] ) && empty( $v['wc_variation_id'] ) && get_post( (int) $p['wc_product_id'] ) ) return true;
	return ! empty( $v['sku'] ) && wc_get_product_id_by_sku( (string) $v['sku'] );
}

/* -------------------------------------------------------------------------
 * 2. Which deals are live for this visitor
 * ---------------------------------------------------------------------- */

function j5dl_today() {
	return function_exists( 'wp_date' ) ? wp_date( 'Y-m-d' ) : date_i18n( 'Y-m-d' );
}

function j5dl_is_live( $d, $today = null ) {
	$today = $today ?: j5dl_today();
	if ( ! empty( $d['starts_on'] ) && $today < (string) $d['starts_on'] ) return false;
	if ( ! empty( $d['ends_on'] ) && $today > (string) $d['ends_on'] ) return false;
	if ( ! empty( $d['tier_key'] ) ) {
		if ( ! function_exists( 'j5rw_user_reaches_tier' ) || ! j5rw_user_reaches_tier( get_current_user_id(), (string) $d['tier_key'] ) ) return false;
	}
	return true;
}

/**
 * Fill in what a pre-addendum feed doesn't send (WC_DEALS_BUNDLES_CONTRACT_ADDENDUM_1 section 1):
 * get.mode "one", qty 1 per get product, display {popup false, cart true, checkout true}, tier_key null.
 */
function j5dl_norm( $d ) {
	if ( ! is_array( $d ) ) return $d;
	$d['get']['mode'] = in_array( $d['get']['mode'] ?? '', array( 'one', 'all' ), true ) ? $d['get']['mode'] : 'one';
	foreach ( (array) ( $d['get']['products'] ?? array() ) as $i => $p ) {
		$d['get']['products'][ $i ]['qty'] = max( 1, (int) ( $p['qty'] ?? 1 ) );
	}
	$disp         = isset( $d['display'] ) && is_array( $d['display'] ) ? $d['display'] : array();
	$d['display'] = array(
		'popup'    => ! empty( $disp['popup'] ),
		'cart'     => array_key_exists( 'cart', $disp ) ? ! empty( $disp['cart'] ) : true,
		'checkout' => array_key_exists( 'checkout', $disp ) ? ! empty( $disp['checkout'] ) : true,
	);
	$d['tier_key'] = isset( $d['tier_key'] ) && '' !== (string) $d['tier_key'] ? (string) $d['tier_key'] : null;
	return $d;
}

function j5dl_live_deals() {
	$out = array();
	foreach ( (array) ( j5dl_feed()['deals'] ?? array() ) as $d ) {
		$d = j5dl_norm( $d );
		if ( is_array( $d ) && j5dl_is_live( $d ) ) $out[] = $d;
	}
	return $out;
}

/* -------------------------------------------------------------------------
 * 3. Matching a cart line (contract 2: variation id, else product id, else SKU)
 * ---------------------------------------------------------------------- */

/** Does a cart line (product id / variation id / sku) match one product entry of a side? */
function j5dl_line_matches_product( $pid, $vid, $sku, $p ) {
	$sku = strtolower( (string) $sku );
	foreach ( (array) ( $p['variants'] ?? array() ) as $v ) {
		$vsku = strtolower( (string) ( $v['sku'] ?? '' ) );
		if ( $vid ) {
			if ( ! empty( $v['wc_variation_id'] ) ) {
				if ( (int) $v['wc_variation_id'] === (int) $vid ) return true;
				continue;
			}
			if ( '' !== $vsku && $vsku === $sku ) return true;
			continue;
		}
		// Simple product line: the one entry is the product itself.
		if ( ! empty( $p['wc_product_id'] ) && empty( $v['wc_variation_id'] ) ) {
			if ( (int) $p['wc_product_id'] === (int) $pid ) return true;
			continue;
		}
		if ( '' !== $vsku && $vsku === $sku ) return true;
	}
	return false;
}

function j5dl_line_matches_side( $pid, $vid, $sku, $side ) {
	foreach ( (array) ( $side['products'] ?? array() ) as $p ) {
		if ( j5dl_line_matches_product( $pid, $vid, $sku, $p ) ) return true;
	}
	return false;
}

/** Product id (parent) present on a side of a deal? (product page display) */
function j5dl_side_has_product( $side, $product_id ) {
	foreach ( (array) ( $side['products'] ?? array() ) as $p ) {
		if ( ! empty( $p['wc_product_id'] ) && (int) $p['wc_product_id'] === (int) $product_id ) return true;
		foreach ( (array) ( $p['variants'] ?? array() ) as $v ) {
			if ( ! empty( $v['wc_variation_id'] ) && (int) wp_get_post_parent_id( (int) $v['wc_variation_id'] ) === (int) $product_id ) return true;
		}
	}
	return false;
}

/* -------------------------------------------------------------------------
 * 4. The engine (pure: arrays in, arrays out, so it can be tested without WC)
 * ---------------------------------------------------------------------- */

/** Discount on one unit at $price for a reward. */
function j5dl_unit_discount( $reward, $price ) {
	$price = max( 0, (float) $price );
	$val   = isset( $reward['value'] ) ? (float) $reward['value'] : 0;
	switch ( $reward['type'] ?? '' ) {
		case 'percent': return round( $price * min( 100, max( 0, $val ) ) / 100, 2 );
		case 'amount':  return round( min( $price, max( 0, $val ) ), 2 );
		case 'fixed':   return round( max( 0, $price - max( 0, $val ) ), 2 ); // sells for value, never above its price
		case 'free':    return round( $price, 2 );
	}
	return 0.0;
}

/**
 * Rewards for one deal.
 *
 * @param array $deal
 * @param array $lines key => array( pid, vid, sku, qty, price, excluded(bool) )
 * @return array key => array( 'units' => n, 'amount' => float )  (empty when nothing earned)
 */
function j5dl_compute_deal( $deal, $lines ) {
	if ( 'all' === ( $deal['get']['mode'] ?? 'one' ) ) return j5dl_compute_kit( $deal, $lines );
	$units = array();
	$buy_n = 0;
	foreach ( $lines as $key => $l ) {
		if ( ! empty( $l['excluded'] ) ) continue;
		$is_buy = j5dl_line_matches_side( $l['pid'], $l['vid'], $l['sku'], $deal['buy'] );
		$is_get = j5dl_line_matches_side( $l['pid'], $l['vid'], $l['sku'], $deal['get'] );
		if ( ! $is_buy && ! $is_get ) continue;
		for ( $i = 0; $i < min( 500, (int) $l['qty'] ); $i++ ) {
			$units[] = array( 'key' => $key, 'price' => (float) $l['price'], 'buy' => $is_buy, 'get' => $is_get );
		}
		if ( $is_buy ) $buy_n += min( 500, (int) $l['qty'] );
	}
	$need = max( 1, (int) ( $deal['buy']['qty'] ?? 1 ) );
	if ( $buy_n < $need ) return array();
	$cap = (int) ( $deal['limit_per_order'] ?? 0 );
	$max = ! empty( $deal['per_purchase'] ) ? intdiv( $buy_n, $need ) : 1;
	if ( $cap > 0 ) $max = min( $max, $cap );

	// Reward candidates, lowest price first.
	$gets = array();
	foreach ( $units as $i => $u ) { if ( $u['get'] ) $gets[] = $i; }
	usort( $gets, function ( $a, $b ) use ( $units ) { return $units[ $a ]['price'] <=> $units[ $b ]['price'] ?: $a <=> $b; } );

	for ( $r = min( $max, count( $gets ) ); $r >= 1; $r-- ) {
		$picked = array_slice( $gets, 0, $r );
		$left   = 0;
		foreach ( $units as $i => $u ) { if ( $u['buy'] && ! in_array( $i, $picked, true ) ) $left++; }
		if ( $left < $r * $need ) continue; // a unit used to qualify cannot also be the reward
		$out = array();
		foreach ( $picked as $i ) {
			$k = $units[ $i ]['key'];
			if ( ! isset( $out[ $k ] ) ) $out[ $k ] = array( 'units' => 0, 'amount' => 0.0 );
			$out[ $k ]['units']++;
			$out[ $k ]['amount'] += j5dl_unit_discount( $deal['reward'], $units[ $i ]['price'] );
		}
		foreach ( $out as $k => $o ) { $out[ $k ]['amount'] = round( $o['amount'], 2 ); }
		return $out;
	}
	return array();
}

/** Index of the first get product a line matches, or -1. */
function j5dl_get_index( $pid, $vid, $sku, $deal ) {
	foreach ( (array) ( $deal['get']['products'] ?? array() ) as $i => $p ) {
		if ( j5dl_line_matches_product( $pid, $vid, $sku, $p ) ) return $i;
	}
	return -1;
}

/** Rewards (kits) the cart's qualifying units earn, before looking at what reward items are in the cart. */
function j5dl_earned_count( $deal, $lines ) {
	$buy_n = 0;
	foreach ( $lines as $l ) {
		if ( empty( $l['excluded'] ) && j5dl_line_matches_side( $l['pid'], $l['vid'], $l['sku'], $deal['buy'] ) ) $buy_n += (int) $l['qty'];
	}
	$need = max( 1, (int) ( $deal['buy']['qty'] ?? 1 ) );
	if ( $buy_n < $need ) return 0;
	$max = ! empty( $deal['per_purchase'] ) ? intdiv( $buy_n, $need ) : 1;
	$cap = (int) ( $deal['limit_per_order'] ?? 0 );
	return $cap > 0 ? min( $max, $cap ) : $max;
}

/**
 * Kit deal (get.mode "all", ADDENDUM_1 section 2): each earned kit gives qty units of EVERY get
 * product at the reward price, lowest priced units first. limit_per_order counts kits. A kit item
 * missing from the cart (removed, out of stock) simply isn't discounted; the rest still is.
 */
function j5dl_compute_kit( $deal, $lines ) {
	$units = array();
	$buy_n = 0;
	foreach ( $lines as $key => $l ) {
		if ( ! empty( $l['excluded'] ) ) continue;
		$is_buy = j5dl_line_matches_side( $l['pid'], $l['vid'], $l['sku'], $deal['buy'] );
		$gi     = j5dl_get_index( $l['pid'], $l['vid'], $l['sku'], $deal );
		if ( ! $is_buy && $gi < 0 ) continue;
		for ( $i = 0; $i < min( 500, (int) $l['qty'] ); $i++ ) $units[] = array( 'key' => $key, 'price' => (float) $l['price'], 'buy' => $is_buy, 'gi' => $gi );
		if ( $is_buy ) $buy_n += min( 500, (int) $l['qty'] );
	}
	$need = max( 1, (int) ( $deal['buy']['qty'] ?? 1 ) );
	$k    = j5dl_earned_count( $deal, $lines );
	for ( ; $k >= 1; $k-- ) {
		$picked = array();
		foreach ( (array) $deal['get']['products'] as $gi => $p ) {
			$cand = array();
			foreach ( $units as $i => $u ) { if ( $u['gi'] === $gi ) $cand[] = $i; }
			usort( $cand, function ( $a, $b ) use ( $units ) { return $units[ $a ]['price'] <=> $units[ $b ]['price'] ?: $a <=> $b; } );
			$picked = array_merge( $picked, array_slice( $cand, 0, $k * max( 1, (int) ( $p['qty'] ?? 1 ) ) ) );
		}
		$left = 0;
		foreach ( $units as $i => $u ) { if ( $u['buy'] && ! in_array( $i, $picked, true ) ) $left++; }
		if ( $left < $k * $need ) continue; // a unit used to qualify cannot also be in the kit
		$out = array();
		foreach ( $picked as $i ) {
			$kk = $units[ $i ]['key'];
			if ( ! isset( $out[ $kk ] ) ) $out[ $kk ] = array( 'units' => 0, 'amount' => 0.0 );
			$out[ $kk ]['units']++;
			$out[ $kk ]['amount'] += j5dl_unit_discount( $deal['reward'], $units[ $i ]['price'] );
		}
		foreach ( $out as $kk => $o ) $out[ $kk ]['amount'] = round( $o['amount'], 2 );
		return $out;
	}
	return array();
}

/**
 * Plan for the whole cart with stacking.
 *
 * @param array $deals live deals
 * @param array $lines key => array( pid, vid, sku, qty, price, excluded, others => array( source => array( code => amount on the whole line ) ) )
 *                     sources: verification | factory_order | age_discount
 * @return array( 'deals' => id => array( name, lines => key => amount ), 'keep' => key => code => fraction kept, 'line_deal' => key => id )
 */
function j5dl_plan( $deals, $lines ) {
	$plan = array( 'deals' => array(), 'keep' => array(), 'line_deal' => array() );
	$by_line = array(); // key => list of array( id, units, amount, other_deals )
	foreach ( $deals as $d ) {
		foreach ( j5dl_compute_deal( $d, $lines ) as $key => $r ) {
			if ( $r['amount'] <= 0 ) continue;
			$by_line[ $key ][] = array( 'id' => (string) $d['id'], 'units' => $r['units'], 'amount' => $r['amount'], 'deal' => $d );
		}
	}
	foreach ( $by_line as $key => $cands ) {
		// Deals that refuse other deals: keep the single largest when any of them refuses.
		usort( $cands, function ( $a, $b ) { return $b['amount'] <=> $a['amount']; } );
		$kept = array();
		foreach ( $cands as $c ) {
			$blocked = false;
			foreach ( $kept as $k ) {
				if ( empty( $k['deal']['stacks']['other_deals'] ) || empty( $c['deal']['stacks']['other_deals'] ) ) { $blocked = true; break; }
			}
			if ( ! $blocked ) $kept[] = $c;
		}
		$qty = max( 1, (int) $lines[ $key ]['qty'] );
		foreach ( $kept as $c ) {
			$f   = min( 1, $c['units'] / $qty ); // share of the line this deal touches
			$win = true;
			$suppress = array();
			foreach ( (array) ( $lines[ $key ]['others'] ?? array() ) as $source => $codes ) {
				if ( ! empty( $c['deal']['stacks'][ $source ] ) ) continue; // stacks: both apply
				foreach ( $codes as $code => $line_amt ) {
					$o = (float) $line_amt * $f;
					if ( $o <= 0 ) continue;
					if ( $o >= $c['amount'] ) { $win = false; break 2; }
					$suppress[ $code ] = true;
				}
			}
			if ( ! $win ) continue; // the other discount is larger: no deal on this line
			foreach ( $suppress as $code => $_ ) {
				$plan['keep'][ $key ][ $code ] = isset( $plan['keep'][ $key ][ $code ] ) ? min( $plan['keep'][ $key ][ $code ], 1 - $f ) : 1 - $f;
			}
			$id = $c['id'];
			if ( ! isset( $plan['deals'][ $id ] ) ) $plan['deals'][ $id ] = array( 'name' => (string) ( $c['deal']['name'] ?? '' ), 'lines' => array() );
			$plan['deals'][ $id ]['lines'][ $key ] = $c['amount'];
			$plan['line_deal'][ $key ][] = $id;
		}
	}
	return $plan;
}

/* -------------------------------------------------------------------------
 * 5. Cart wiring
 * ---------------------------------------------------------------------- */

function j5dl_is_code( $c ) {
	$code = $c instanceof WC_Coupon ? $c->get_code() : (string) $c;
	return 0 === strpos( wc_format_coupon_code( $code ), J5DL_PREFIX );
}
function j5dl_code_id( $c ) {
	$code = $c instanceof WC_Coupon ? $c->get_code() : (string) $c;
	return substr( wc_format_coupon_code( $code ), strlen( J5DL_PREFIX ) );
}

/** Codes the store applies by itself (never "typed"). */
function j5_auto_coupon_codes() {
	return apply_filters( 'j5_auto_coupon_codes', array( 'factory-order-savings', 'in-production-savings', 'plate-age-discount', 'in-stock-plate-savings' ) );
}
function j5_is_auto_coupon( $code ) {
	$code = wc_format_coupon_code( (string) $code );
	if ( in_array( $code, j5_auto_coupon_codes(), true ) ) return true;
	return (bool) preg_match( '/^(j5-deal-|j5-bundle-|j5-points$|j5-tier$)/', $code );
}

/** Current plan (set in before_calculate_totals). */
function j5dl_current_plan( $set = null ) {
	static $plan = array( 'deals' => array(), 'keep' => array(), 'line_deal' => array() );
	if ( null !== $set ) $plan = $set;
	return $plan;
}

/** Estimated discount of a typed coupon on a whole cart line. */
function j5dl_typed_coupon_line_amount( $coupon, $item, $cart_subtotal ) {
	if ( ! $coupon->is_valid_for_product( $item['data'], $item ) ) return 0.0;
	$line = (float) $item['data']->get_price() * (int) $item['quantity'];
	switch ( $coupon->get_discount_type() ) {
		case 'percent':       return $line * (float) $coupon->get_amount() / 100;
		case 'fixed_product': return min( $line, (float) $coupon->get_amount() * (int) $item['quantity'] );
		case 'fixed_cart':    return $cart_subtotal > 0 ? min( $line, (float) $coupon->get_amount() * $line / $cart_subtotal ) : 0;
	}
	return 0.0;
}

/** Cart lines in engine form. */
function j5dl_cart_lines( $cart ) {
	$applied = $cart->get_applied_coupons();
	$sub     = 0;
	foreach ( $cart->get_cart() as $it ) { $sub += (float) $it['data']->get_price() * (int) $it['quantity']; }
	$typed = array();
	foreach ( $applied as $code ) {
		if ( j5_is_auto_coupon( $code ) ) continue;
		$c = new WC_Coupon( $code );
		if ( $c->get_id() || $c->get_virtual() ) $typed[ wc_format_coupon_code( $code ) ] = $c;
	}
	$lines = array();
	foreach ( $cart->get_cart() as $key => $it ) {
		$p    = $it['data'];
		$line = (float) $p->get_price() * (int) $it['quantity'];
		$others = array();
		foreach ( $typed as $code => $c ) {
			$a = j5dl_typed_coupon_line_amount( $c, $it, $sub );
			if ( $a > 0 ) $others['verification'][ $code ] = $a;
		}
		if ( empty( $it['j5_as'] ) && in_array( 'factory-order-savings', $applied, true ) && function_exists( 'j5fs_pct' ) && j5fs_pct( $p ) > 0 ) {
			$others['factory_order']['factory-order-savings'] = $line * j5fs_pct( $p ) / 100;
		} elseif ( empty( $it['j5_as'] ) && in_array( 'in-production-savings', $applied, true ) && function_exists( 'j5ip_pct' ) && j5ip_pct( $p ) > 0 ) {
			$others['factory_order']['in-production-savings'] = $line * j5ip_pct( $p ) / 100;
		}
		if ( ! empty( $it['j5_as']['discount_pct'] ) && in_array( 'plate-age-discount', $applied, true ) ) {
			$others['age_discount']['plate-age-discount'] = $line * (int) $it['j5_as']['discount_pct'] / 100;
		}
		$excluded = ! empty( $it['j5_reward'] ) // rewards product redeemed with points
			|| ( ! empty( $it['j5_bundle'] ) && empty( $it['j5_bundle']['stacks']['deals'] ) );
		$lines[ $key ] = array(
			'pid'      => (int) $it['product_id'],
			'vid'      => (int) ( $it['variation_id'] ?? 0 ),
			'sku'      => (string) $p->get_sku(),
			'qty'      => (int) $it['quantity'],
			'price'    => (float) $p->get_price(),
			'excluded' => $excluded,
			'others'   => $others,
		);
	}
	return $lines;
}

/** Build the plan and apply / remove the deal coupons. After the other automatic savings (priority 5). */
add_action( 'woocommerce_before_calculate_totals', function ( $cart ) {
	static $busy = false;
	if ( $busy || ! $cart instanceof WC_Cart ) return;
	if ( is_admin() && ! wp_doing_ajax() ) return;
	$busy = true;
	$live = j5dl_live_deals();
	$plan = ( $live && ! ( function_exists( 'j5_cart_has_exclusive_coupon' ) && j5_cart_has_exclusive_coupon( $cart ) ) )
		? j5dl_plan( $live, j5dl_cart_lines( $cart ) )
		: array( 'deals' => array(), 'keep' => array(), 'line_deal' => array() );
	j5dl_current_plan( $plan );
	$want = array();
	foreach ( $plan['deals'] as $id => $_ ) { $want[] = J5DL_PREFIX . sanitize_title( $id ); }
	$applied = array_values( array_filter( $cart->get_applied_coupons(), function ( $c ) { return ! j5dl_is_code( $c ); } ) );
	$cart->set_applied_coupons( array_merge( $applied, $want ) );
	$busy = false;
}, 30 );

add_filter( 'woocommerce_get_shop_coupon_data', function ( $data, $code ) {
	if ( ! j5dl_is_code( $code ) ) return $data;
	return array( 'discount_type' => 'percent', 'amount' => 1, 'individual_use' => false, 'usage_limit' => 0, 'description' => 'Deal' );
}, 10, 2 );

add_filter( 'woocommerce_coupon_is_valid_for_product', function ( $valid, $product, $coupon, $values ) {
	if ( ! j5dl_is_code( $coupon ) ) return $valid;
	$plan = j5dl_current_plan();
	$id   = j5dl_code_id( $coupon );
	$key  = is_array( $values ) && isset( $values['key'] ) ? $values['key'] : '';
	foreach ( $plan['deals'] as $did => $d ) {
		if ( sanitize_title( $did ) === $id && isset( $d['lines'][ $key ] ) ) return true;
	}
	return false;
}, 20, 4 );

/** Deal coupons: the planned amount. Every other coupon: zeroed share where a deal won (keep map). */
add_filter( 'woocommerce_coupon_get_discount_amount', function ( $discount, $discounting_amount, $cart_item, $single, $coupon ) {
	$plan = j5dl_current_plan();
	$key  = is_array( $cart_item ) && isset( $cart_item['key'] ) ? $cart_item['key'] : '';
	if ( j5dl_is_code( $coupon ) ) {
		$id = j5dl_code_id( $coupon );
		foreach ( $plan['deals'] as $did => $d ) {
			if ( sanitize_title( $did ) === $id && isset( $d['lines'][ $key ] ) ) return min( (float) $discounting_amount, (float) $d['lines'][ $key ] );
		}
		return 0;
	}
	$code = wc_format_coupon_code( $coupon->get_code() );
	if ( $key && isset( $plan['keep'][ $key ][ $code ] ) ) {
		return (float) $discount * max( 0, (float) $plan['keep'][ $key ][ $code ] );
	}
	return $discount;
}, 99, 5 );

add_filter( 'woocommerce_cart_totals_coupon_label', function ( $label, $coupon ) {
	if ( ! j5dl_is_code( $coupon ) ) return $label;
	$d = j5dl_deal_by_slug( j5dl_code_id( $coupon ) );
	return 'Deal: ' . ( $d ? $d['name'] : 'Savings' );
}, 20, 2 );

add_filter( 'woocommerce_cart_totals_coupon_html', function ( $html, $coupon, $amount_html ) {
	return j5dl_is_code( $coupon ) ? $amount_html : $html;
}, 20, 3 );

/** Removing a deal coupon by hand is not a thing; WC's "Coupon removed" path just re-adds. */
add_filter( 'woocommerce_coupon_message', function ( $msg, $code, $coupon ) {
	return ( $coupon instanceof WC_Coupon && j5dl_is_code( $coupon ) ) ? '' : $msg;
}, 10, 3 );

function j5dl_deal_by_slug( $slug ) {
	foreach ( (array) ( j5dl_feed()['deals'] ?? array() ) as $d ) {
		if ( sanitize_title( (string) $d['id'] ) === (string) $slug ) return j5dl_norm( $d );
	}
	return null;
}

/** Line note in cart / checkout. */
add_filter( 'woocommerce_get_item_data', function ( $data, $item ) {
	$plan = j5dl_current_plan();
	$key  = $item['key'] ?? '';
	foreach ( (array) ( $plan['line_deal'][ $key ] ?? array() ) as $id ) {
		$data[] = array( 'key' => 'Deal', 'value' => esc_html( $plan['deals'][ $id ]['name'] ) );
	}
	return $data;
}, 35, 2 );

/* -------------------------------------------------------------------------
 * 6. Order (contract 5)
 * ---------------------------------------------------------------------- */

add_action( 'woocommerce_checkout_create_order_line_item', function ( $line_item, $cart_item_key ) {
	$plan = j5dl_current_plan();
	$ids  = (array) ( $plan['line_deal'][ $cart_item_key ] ?? array() );
	if ( ! $ids ) return;
	$line_item->add_meta_data( '_j5_deal_id', 1 === count( $ids ) ? (int) $ids[0] : implode( ',', $ids ), true );
	$parts = array();
	foreach ( $ids as $id ) {
		$amt     = (float) $plan['deals'][ $id ]['lines'][ $cart_item_key ];
		$parts[] = 'Deal: ' . $plan['deals'][ $id ]['name'] . ' (-' . html_entity_decode( wp_strip_all_tags( wc_price( $amt ) ), ENT_QUOTES, 'UTF-8' ) . ')';
	}
	$prev = $line_item->get_meta( 'Savings' );
	$line_item->update_meta_data( 'Savings', ( $prev ? $prev . '; ' : '' ) . implode( '; ', $parts ) );
}, 40, 2 );

/** Coupon line carries the deal name so the order row reads "Deal: <name>" forever. */
add_action( 'woocommerce_checkout_create_order_coupon_item', function ( $item, $code, $coupon ) {
	if ( ! j5dl_is_code( $code ) ) return;
	$d = j5dl_deal_by_slug( j5dl_code_id( $code ) );
	$item->add_meta_data( '_j5_deal_id', $d ? (string) $d['id'] : j5dl_code_id( $code ), true );
	$item->add_meta_data( '_j5_deal_name', $d ? (string) $d['name'] : '', true );
}, 10, 3 );

/** _j5_deals = [{"id":1,"amount":"72.25"}], from the coupon lines. */
add_action( 'woocommerce_checkout_create_order', function ( $order ) {
	$out = array();
	foreach ( $order->get_items( 'coupon' ) as $c ) {
		if ( ! j5dl_is_code( $c->get_code() ) ) continue;
		$id  = $c->get_meta( '_j5_deal_id' );
		$id  = '' !== (string) $id ? $id : j5dl_code_id( $c->get_code() );
		$amt = (float) $c->get_discount() + (float) $c->get_discount_tax();
		if ( $amt <= 0 ) continue;
		$out[] = array( 'id' => is_numeric( $id ) ? (int) $id : (string) $id, 'amount' => number_format( $amt, 2, '.', '' ) );
	}
	if ( $out ) $order->update_meta_data( (string) ( j5dl_feed()['order_meta'] ?? '_j5_deals' ), wp_json_encode( $out ) );
}, 20 );

/** Named row on orders: "Deal: <name>" (inc/j5-order-discounts.php asks through this filter). */
add_filter( 'j5od_coupon_label', function ( $label, $coupon_item ) {
	if ( ! j5dl_is_code( $coupon_item->get_code() ) ) return $label;
	$name = (string) $coupon_item->get_meta( '_j5_deal_name' );
	return 'Deal: ' . ( '' !== $name ? $name : 'Savings' );
}, 10, 2 );

/* -------------------------------------------------------------------------
 * 7. Product page (contract 6)
 * ---------------------------------------------------------------------- */

/** Product ids (parents) a side points at, published only, keyed id => name. */
function j5dl_side_targets( $side, $skip = 0 ) {
	$targets = array();
	foreach ( (array) ( $side['products'] ?? array() ) as $gp ) {
		$gid = ! empty( $gp['wc_product_id'] ) ? (int) $gp['wc_product_id'] : 0;
		if ( ! $gid ) {
			foreach ( (array) ( $gp['variants'] ?? array() ) as $v ) {
				if ( ! empty( $v['wc_variation_id'] ) ) { $gid = (int) wp_get_post_parent_id( (int) $v['wc_variation_id'] ); break; }
				if ( ! empty( $v['sku'] ) && ( $sid = wc_get_product_id_by_sku( $v['sku'] ) ) ) { $gid = wp_get_post_parent_id( $sid ) ?: $sid; break; }
			}
		}
		if ( $gid && $gid !== (int) $skip && 'publish' === get_post_status( $gid ) ) $targets[ $gid ] = (string) ( $gp['name'] ?? get_the_title( $gid ) );
	}
	return $targets;
}

function j5dl_text( $d ) {
	return ! empty( $d['show_amount'] )
		? (string) ( $d['wording'] ?? $d['name'] )
		: wp_strip_all_tags( (string) ( $d['name'] ?? 'Deal' ) ) . '. Savings show in your cart.';
}

/** Label for the "take the reward" step. */
function j5dl_take_label( $d ) {
	$kit = 'all' === ( $d['get']['mode'] ?? 'one' );
	if ( 'free' === ( $d['reward']['type'] ?? '' ) ) return $kit ? 'Add Your Free Kit' : 'Add Your Free Item';
	return $kit ? 'Add Your Kit' : 'Choose Your Reward';
}

/**
 * Deal on a product page (buy or get product), ADDENDUM_1 section 3: display.popup true shows a
 * popup INSTEAD of the banner (once per visitor per deal per day, closable); false = the banner.
 */
function j5dl_render_product_deals( $product ) {
	if ( ! $product instanceof WC_Product ) return;
	$pid   = $product->get_id();
	$slide = null;
	foreach ( j5dl_live_deals() as $d ) {
		$on_buy = j5dl_side_has_product( $d['buy'], $pid );
		$on_get = j5dl_side_has_product( $d['get'], $pid );
		if ( ! $on_buy && ! $on_get ) continue;
		// J5-DEAL-SLIDEIN (Dec 10 2026): no full-screen popup on product pages (it covers the product and Google
		// counts it against the page). display.popup now means a small corner card that never blocks anything.
		if ( ! empty( $d['display']['popup'] ) ) {
			if ( apply_filters( 'j5dl_product_popup', false, $d ) ) { j5dl_render_popup( $d, $on_buy, $pid ); continue; }
			if ( null === $slide ) $slide = array( $d, $on_buy );
		}
		if ( $on_buy ) continue; // buy side: deal tag under the price + the deal box in the add to cart form
		// Reward product page: the deal and where to find what qualifies.
		$t = j5dl_side_targets( $d['buy'] );
		echo '<div class="j5-deal-callout"><span class="j5-deal-callout__tag">Deal</span><p class="j5-deal-callout__text">' . esc_html( j5dl_text( $d ) ) . '</p>';
		if ( $t ) echo '<a class="j5-deal-callout__btn" href="' . esc_url( j5dl_qualifying_url( $d ) ) . '">' . ( 1 === count( $t ) ? 'Shop ' . esc_html( reset( $t ) ) : 'See Qualifying Products' ) . ' →</a>';
		echo '</div>';
	}
	if ( $slide ) j5dl_render_slidein( $slide[0], $slide[1] );
}

/** Where "what qualifies" lives: the one product, or the deals page for this deal. */
function j5dl_qualifying_url( $d ) {
	$t = j5dl_side_targets( $d['buy'] );
	if ( 1 === count( $t ) ) return get_permalink( key( $t ) );
	return function_exists( 'j5dl_deals_url' ) ? j5dl_deals_url( (string) $d['id'] ) : ( $t ? get_permalink( key( $t ) ) : home_url( '/' ) );
}

/**
 * Corner card (bottom right; bottom on phones). Shows once per visitor per deal per day, 2.5 s after load,
 * never covers the product, closes with X. Qualifying product: "See the Deal" scrolls to the deal box in
 * the add to cart form and highlights it. Reward product: "See Qualifying Products".
 */
function j5dl_render_slidein( $d, $on_buy ) {
	$id   = sanitize_title( (string) $d['id'] );
	$href = $on_buy ? '#j5-deal-optin-' . $id : j5dl_qualifying_url( $d );
	?>
	<aside class="j5-deal-slide" data-j5-deal-slide="<?php echo esc_attr( $id ); ?>" role="complementary" aria-label="Deal" hidden>
		<button type="button" class="j5-deal-slide__x" data-j5-slide-close aria-label="Close">×</button>
		<span class="j5-deal-callout__tag">Deal</span>
		<p class="j5-deal-slide__text"><?php echo esc_html( j5dl_text( $d ) ); ?></p>
		<a class="j5-deal-slide__btn" href="<?php echo esc_url( $href ); ?>"<?php echo $on_buy ? ' data-j5-slide-go' : ''; ?>><?php echo $on_buy ? 'See the Deal' : 'See Qualifying Products'; ?> →</a>
	</aside>
	<script>
	(function(){
		var el=document.querySelector('[data-j5-deal-slide="<?php echo esc_js( $id ); ?>"]');if(!el)return;
		var key='j5slide_<?php echo esc_js( $id ); ?>_'+new Date().toISOString().slice(0,10);
		try{if(localStorage.getItem(key)==='1')return;}catch(e){}
		function mark(){try{localStorage.setItem(key,'1');}catch(e){}}
		// Never on top of the deal or the buy area: shown only while the add to cart form, the deal box and the deal tag are all off screen.
		var ready=false,done=false,seen=new Set();
		// Phones: sit just above whatever is pinned to the bottom (sticky Add to Cart bar, SHOP button), never under or behind it.
		function lift(){
			if(window.innerWidth>640){el.style.bottom='';return;}
			var vh=window.innerHeight,top=vh;
			document.querySelectorAll('#j5StickyCart, .j5-amobile-trigger, a[aria-label="Open sticky searchbox"]').forEach(function(n){
				var r=n.getBoundingClientRect(),cs=getComputedStyle(n);
				if(!r.height||cs.display==='none'||cs.visibility==='hidden'||r.top>=vh||r.top<vh*0.5)return;
				top=Math.min(top,r.top);
			});
			el.style.bottom=Math.round(vh-top+10)+'px';
		}
		function show(){lift();el.hidden=false;requestAnimationFrame(function(){el.classList.add('is-in');});}
		var lt=null;window.addEventListener('scroll',function(){if(el.hidden)return;clearTimeout(lt);lt=setTimeout(lift,80);},{passive:true});
		window.addEventListener('resize',function(){if(!el.hidden)lift();});
		function soft(){el.classList.remove('is-in');setTimeout(function(){if(!el.classList.contains('is-in'))el.hidden=true;},250);}
		function sync(){if(done||!ready)return;if(seen.size){soft();}else{show();}}
		function hide(){done=true;soft();mark();}
		var targets=document.querySelectorAll('form.cart, .j5-kit--optin, .j5-deal-tag, .j5-deal-callout');
		if('IntersectionObserver' in window&&targets.length){
			var io=new IntersectionObserver(function(es){es.forEach(function(x){if(x.isIntersecting)seen.add(x.target);else seen.delete(x.target);});sync();});
			targets.forEach(function(t){io.observe(t);});
		}
		setTimeout(function(){ready=true;sync();},2500);
		el.addEventListener('click',function(e){
			if(e.target.closest('[data-j5-slide-close]')){hide();return;}
			var go=e.target.closest('[data-j5-slide-go]');
			if(go){var box=document.querySelector(go.getAttribute('href'));
				if(box&&!box.hidden){e.preventDefault();box.scrollIntoView({behavior:'smooth',block:'center'});box.classList.add('is-flash');setTimeout(function(){box.classList.remove('is-flash');},1800);}
				else{e.preventDefault();var f=document.querySelector('form.cart');if(f)f.scrollIntoView({behavior:'smooth',block:'center'});}
				hide();}
		});
		document.addEventListener('keydown',function(e){if(e.key==='Escape'&&!el.hidden)hide();});
	})();
	</script>
	<?php
}

/** The popup: wording, the reward items, one button for the next step. */
function j5dl_render_popup( $d, $on_buy, $pid ) {
	$id    = sanitize_title( (string) $d['id'] );
	$items = '';
	foreach ( (array) $d['get']['products'] as $gp ) {
		$t   = j5dl_side_targets( array( 'products' => array( $gp ) ) );
		$gid = $t ? key( $t ) : 0;
		$img = $gid ? get_the_post_thumbnail( $gid, 'thumbnail', array( 'alt' => '' ) ) : '';
		$q   = 'all' === $d['get']['mode'] && (int) $gp['qty'] > 1 ? (int) $gp['qty'] . ' x ' : '';
		$items .= '<li>' . ( $img ? '<span class="j5-deal-pop__img">' . $img . '</span>' : '' ) . '<span>' . esc_html( $q . ( $gp['name'] ?? '' ) ) . '</span></li>';
	}
	// Next step: cart already qualifies -> take the reward; on a qualifying product -> buy it; on a reward product -> go to the qualifying product.
	$offer = function_exists( 'WC' ) && WC()->cart ? j5dl_offer( $d, j5dl_cart_lines( WC()->cart ) ) : array();
	if ( $offer ) {
		$btn = '<a class="j5rw-btn" href="' . esc_url( wc_get_cart_url() . '#j5-kit-' . $id ) . '">' . esc_html( j5dl_take_label( $d ) ) . '</a>';
	} else {
		// J5-DEALS-PAGE: "Shop This Deal" opens the list of every product the deal applies to (options are picked on each
		// product page, nothing is added here). Only product in the deal and already on it: go to its options instead.
		$t = j5dl_side_targets( $d['buy'] );
		if ( $on_buy && 1 === count( $t ) && (int) key( $t ) === (int) $pid ) {
			$btn = '<button type="button" class="j5rw-btn" data-j5-deal-go>Choose Your Options</button>';
		} elseif ( 1 === count( $t ) ) {
			$btn = '<a class="j5rw-btn" href="' . esc_url( get_permalink( key( $t ) ) ) . '">Shop This Deal</a>';
		} elseif ( function_exists( 'j5dl_deals_url' ) ) {
			$btn = '<a class="j5rw-btn" href="' . esc_url( j5dl_deals_url( (string) $d['id'] ) ) . '">Shop This Deal</a>';
		} else {
			$btn = '';
		}
	}
	?>
	<div class="j5-deal-pop" id="j5-deal-pop-<?php echo esc_attr( $id ); ?>" data-j5-deal-pop="<?php echo esc_attr( $id ); ?>" hidden>
		<div class="j5-deal-pop__backdrop" data-j5-deal-close></div>
		<div class="j5-deal-pop__box" role="dialog" aria-modal="true" aria-labelledby="j5-deal-pop-t-<?php echo esc_attr( $id ); ?>" tabindex="-1">
			<button type="button" class="j5-deal-pop__x" data-j5-deal-close aria-label="Close">×</button>
			<span class="j5-deal-callout__tag">Deal</span>
			<h2 class="j5-deal-pop__title" id="j5-deal-pop-t-<?php echo esc_attr( $id ); ?>"><?php echo esc_html( (string) $d['name'] ); ?></h2>
			<p class="j5-deal-pop__text"><?php echo esc_html( j5dl_text( $d ) ); ?></p>
			<?php if ( '' !== $items ) : ?><ul class="j5-deal-pop__items"><?php echo $items; // escaped parts ?></ul><?php endif; ?>
			<div class="j5-deal-pop__actions"><?php echo $btn; // escaped parts ?><button type="button" class="j5rw-link" data-j5-deal-close>Not Now</button></div>
		</div>
	</div>
	<?php
	static $js = false;
	if ( $js ) return;
	$js = true;
	?>
	<script>
	(function(){
		var day=new Date().toISOString().slice(0,10),opened=false,last=null;
		function seen(id){try{return localStorage.getItem('j5deal_'+id+'_'+day)==='1';}catch(e){return false;}}
		function mark(id){try{localStorage.setItem('j5deal_'+id+'_'+day,'1');}catch(e){}}
		function close(p){p.hidden=true;document.documentElement.classList.remove('j5-pop-open');if(last&&last.focus)last.focus();}
		function open(p){last=document.activeElement;p.hidden=false;document.documentElement.classList.add('j5-pop-open');var b=p.querySelector('.j5-deal-pop__box');if(b)b.focus();}
		document.addEventListener('click',function(e){
			var p=e.target.closest('[data-j5-deal-pop]');if(!p)return;
			if(e.target.closest('[data-j5-deal-close]')){close(p);}
			if(e.target.closest('[data-j5-deal-go]')){close(p);var f=document.querySelector('form.cart');if(f){f.scrollIntoView({behavior:'smooth',block:'center'});}}
		});
		document.addEventListener('keydown',function(e){if(e.key==='Escape'){var p=document.querySelector('[data-j5-deal-pop]:not([hidden])');if(p)close(p);}});
		setTimeout(function(){
			if(opened)return;
			var pops=document.querySelectorAll('[data-j5-deal-pop]');
			for(var i=0;i<pops.length;i++){var id=pops[i].getAttribute('data-j5-deal-pop');if(!seen(id)){mark(id);opened=true;open(pops[i]);break;}}
		},1500);
	})();
	</script>
	<?php
}

/* -------------------------------------------------------------------------
 * 8. Kit / reward offer (ADDENDUM_1 sections 2 and 3)
 * ---------------------------------------------------------------------- */

/**
 * What this deal still has to offer for the cart: list of array( gi, product entry, qty, choose ).
 * mode all: every kit product short of k x qty. mode one: earned rewards not yet in the cart,
 * one item chosen from get.products.
 */
function j5dl_offer( $d, $lines ) {
	$k = j5dl_earned_count( $d, $lines );
	if ( $k < 1 ) return array();
	$have = array();
	foreach ( $lines as $l ) {
		if ( ! empty( $l['excluded'] ) ) continue;
		$gi = j5dl_get_index( $l['pid'], $l['vid'], $l['sku'], $d );
		if ( $gi >= 0 && ! j5dl_line_matches_side( $l['pid'], $l['vid'], $l['sku'], $d['buy'] ) ) $have[ $gi ] = ( $have[ $gi ] ?? 0 ) + (int) $l['qty'];
	}
	$out = array();
	if ( 'all' === $d['get']['mode'] ) {
		foreach ( (array) $d['get']['products'] as $gi => $p ) {
			$need = $k * (int) $p['qty'] - (int) ( $have[ $gi ] ?? 0 );
			if ( $need > 0 ) $out[] = array( 'gi' => $gi, 'p' => $p, 'qty' => $need, 'choose' => false );
		}
	} else {
		$need = $k - array_sum( $have );
		if ( $need > 0 ) foreach ( (array) $d['get']['products'] as $gi => $p ) $out[] = array( 'gi' => $gi, 'p' => $p, 'qty' => $need, 'choose' => true );
	}
	return $out;
}

function j5dl_declined( $id ) {
	$d = function_exists( 'WC' ) && WC()->session ? (array) WC()->session->get( 'j5dl_declined' ) : array();
	return ! empty( $d[ (string) $id ] );
}

/* J5-DEAL-UI (Dec 10 2026): shared reward rows, nicer offer panel, product page deal tag + opt-in. */

/** "Free" or the reward price for one unit at $price. */
function j5dl_reward_price_html( $d, $price ) {
	$price = (float) $price;
	$off   = j5dl_unit_discount( $d['reward'], $price );
	if ( $off <= 0 ) return wc_price( $price );
	$now = max( 0, $price - $off );
	return '<del>' . wc_price( $price ) . '</del> <ins>' . ( $now <= 0 ? 'Free' : wc_price( $now ) ) . '</ins>';
}

/**
 * One reward row (offer panel and product page opt-in).
 * $names: choose (radio name), pick (select/hidden name for this row), id (unique id prefix).
 */
function j5dl_offer_row_html( $d, $o, $n, $names ) {
	$opts = function_exists( 'j5bd_component_options' ) ? array_values( array_filter( j5bd_component_options( $o['p'] ), function ( $x ) { return 'out' !== $x['state']; } ) ) : array();
	$rid  = $names['id'] . '-' . $n;
	$img  = '';
	if ( $opts ) {
		$first = j5bd_variant_product( $o['p'], $o['p']['variants'][ $opts[0]['i'] ] );
		$iid   = $first ? ( $first->get_image_id() ?: ( $first->get_parent_id() ? get_post_thumbnail_id( $first->get_parent_id() ) : 0 ) ) : 0;
		if ( $iid ) $img = wp_get_attachment_image( $iid, 'thumbnail', false, array( 'alt' => '', 'loading' => 'lazy' ) );
	}
	ob_start();
	?>
	<li class="j5-kit__item<?php echo $opts ? '' : ' is-out'; ?>">
		<?php if ( $o['choose'] ) : ?><input type="radio" class="j5-kit__radio" name="<?php echo esc_attr( $names['choose'] ); ?>" value="<?php echo (int) $o['gi']; ?>" id="<?php echo esc_attr( $rid ); ?>" <?php checked( 0, $n ); ?> <?php disabled( ! $opts ); ?>><?php endif; ?>
		<span class="j5-kit__img"><?php echo $img; // core image markup ?></span>
		<span class="j5-kit__info">
			<label for="<?php echo esc_attr( $rid ); ?>" class="j5-kit__name"><?php echo esc_html( ( $o['qty'] > 1 ? $o['qty'] . ' x ' : '' ) . ( $o['p']['name'] ?? '' ) ); ?></label>
			<?php if ( ! $opts ) : ?>
				<span class="j5-kit__oos">Out of stock<?php echo $o['choose'] ? '' : ', left out'; ?></span>
			<?php elseif ( 1 === count( $opts ) ) : ?>
				<input type="hidden" name="<?php echo esc_attr( $names['pick'] ); ?>" value="<?php echo (int) $opts[0]['i']; ?>">
				<?php if ( $opts[0]['attrs'] ) : ?><span class="j5-kit__opt"><?php echo esc_html( $opts[0]['text'] ); ?></span><?php endif; ?>
			<?php else : ?>
				<select class="j5-kit__select" name="<?php echo esc_attr( $names['pick'] ); ?>" aria-label="<?php echo esc_attr( 'Options for ' . ( $o['p']['name'] ?? '' ) ); ?>">
					<?php foreach ( $opts as $x ) : ?><option value="<?php echo (int) $x['i']; ?>"><?php echo esc_html( $x['text'] . ( 'special' === $x['state'] ? ' · Special order' : '' ) ); ?></option><?php endforeach; ?>
				</select>
			<?php endif; ?>
		</span>
		<?php if ( $opts ) : ?><span class="j5-kit__price"><?php echo wp_kses_post( j5dl_reward_price_html( $d, $opts[0]['price'] ) ); ?></span><?php endif; ?>
	</li>
	<?php
	return ob_get_clean();
}

function j5dl_gift_icon() {
	return '<span class="j5-kit__icon" aria-hidden="true"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="8" width="18" height="4"/><path d="M12 8v13M19 12v9H5v-9"/><path d="M7.5 8a2.5 2.5 0 0 1 0-5C11 3 12 8 12 8s1-5 4.5-5a2.5 2.5 0 0 1 0 5"/></svg></span>';
}

/** Offer panel in the cart (display.cart) or at checkout (display.checkout). */
function j5dl_render_offers( $where ) {
	if ( ! function_exists( 'WC' ) || ! WC()->cart || WC()->cart->is_empty() ) return;
	$lines = j5dl_cart_lines( WC()->cart );
	foreach ( j5dl_live_deals() as $d ) {
		if ( empty( $d['display'][ $where ] ) || j5dl_declined( $d['id'] ) ) continue;
		$offer = j5dl_offer( $d, $lines );
		if ( ! $offer ) continue;
		$id  = sanitize_title( (string) $d['id'] );
		$kit = 'all' === $d['get']['mode'];
		?>
		<form class="j5-kit" id="j5-kit-<?php echo esc_attr( $id ); ?>" method="post" action="">
			<div class="j5-kit__head">
				<?php echo j5dl_gift_icon(); // fixed markup ?>
				<div class="j5-kit__headtext">
					<span class="j5-kit__eyebrow"><?php echo $kit ? 'Your Order Qualifies' : 'Your Order Qualifies: Pick One'; ?></span>
					<strong class="j5-kit__title"><?php echo esc_html( j5dl_text( $d ) ); ?></strong>
				</div>
			</div>
			<ul class="j5-kit__items">
				<?php foreach ( $offer as $n => $o ) echo j5dl_offer_row_html( $d, $o, $n, array( 'choose' => 'j5dl_choose', 'pick' => 'j5dl_pick[' . (int) $o['gi'] . ']', 'id' => 'j5k-' . $id ) ); // escaped inside ?>
			</ul>
			<?php wp_nonce_field( 'j5dl_kit', 'j5dl_nonce' ); ?>
			<input type="hidden" name="j5dl_kit" value="<?php echo esc_attr( (string) $d['id'] ); ?>">
			<div class="j5-kit__actions">
				<button type="submit" class="j5rw-btn" name="j5dl_do" value="add"><?php echo esc_html( j5dl_take_label( $d ) ); ?></button>
				<button type="submit" class="j5rw-link" name="j5dl_do" value="decline">No Thanks</button>
			</div>
		</form>
		<?php
	}
}
// Cart: inside the cart container, under the "Your Cart" heading (was above the page, wider than the cart).
add_action( 'woocommerce_before_cart_table', function () { j5dl_render_offers( 'cart' ); }, 5 );
add_action( 'woocommerce_before_checkout_form', function () { j5dl_render_offers( 'checkout' ); }, 5 );

/** Cart page: drop the "your order qualifies" notice when the offer panel for that deal is on the same page. */
add_action( 'woocommerce_before_cart', function () {
	if ( ! function_exists( 'wc_get_notices' ) ) return;
	$all = wc_get_notices();
	if ( empty( $all['notice'] ) ) return;
	$lines = WC()->cart ? j5dl_cart_lines( WC()->cart ) : array();
	$panel = array();
	foreach ( j5dl_live_deals() as $d ) {
		if ( ! empty( $d['display']['cart'] ) && ! j5dl_declined( $d['id'] ) && j5dl_offer( $d, $lines ) ) $panel[ (string) $d['id'] ] = 1;
	}
	$keep = array();
	foreach ( $all['notice'] as $nt ) {
		$did = is_array( $nt ) && isset( $nt['data']['j5dl_deal'] ) ? (string) $nt['data']['j5dl_deal'] : null;
		if ( null !== $did && isset( $panel[ $did ] ) ) continue;
		$keep[] = $nt;
	}
	$all['notice'] = $keep;
	wc_set_notices( $all );
}, 1 );

/* ---------- Product page: deal tag under the price + opt-in inside the add to cart form ---------- */

/** Deals where this product is on the buy side, with the variation ids that qualify (empty = the whole product). */
function j5dl_buy_deals_for( $product ) {
	$out = array();
	if ( ! $product instanceof WC_Product ) return $out;
	$pid = $product->get_id();
	foreach ( j5dl_live_deals() as $d ) {
		if ( ! j5dl_side_has_product( $d['buy'], $pid ) ) continue;
		$vids = array();
		if ( $product->is_type( 'variable' ) ) {
			$all = true;
			foreach ( $product->get_children() as $vid ) {
				$v = wc_get_product( $vid );
				if ( $v && j5dl_line_matches_side( $pid, $vid, $v->get_sku(), $d['buy'] ) ) $vids[] = (int) $vid; else $all = false;
			}
			if ( ! $vids ) continue;
			if ( $all ) $vids = array();
		}
		$out[] = array( 'd' => $d, 'vids' => $vids );
	}
	return $out;
}

/** Gold deal tag under the price (buy side: what comes with it; get side: the deal wording). */
function j5dl_render_deal_tag( $product ) {
	if ( ! $product instanceof WC_Product ) return;
	$pid  = $product->get_id();
	$done = array();
	foreach ( j5dl_buy_deals_for( $product ) as $x ) {
		$d = $x['d'];
		$done[ (string) $d['id'] ] = 1;
		echo '<a class="j5-deal-tag" href="#j5-deal-optin-' . esc_attr( sanitize_title( (string) $d['id'] ) ) . '"><span class="j5-deal-callout__tag">Deal</span> ' . esc_html( j5dl_text( $d ) ) . '</a>';
	}
	foreach ( j5dl_live_deals() as $d ) {
		if ( isset( $done[ (string) $d['id'] ] ) || ! j5dl_side_has_product( $d['get'], $pid ) ) continue;
		$t = j5dl_side_targets( $d['buy'], $pid );
		$href = $t ? get_permalink( key( $t ) ) : '';
		echo '<' . ( $href ? 'a href="' . esc_url( $href ) . '"' : 'span' ) . ' class="j5-deal-tag"><span class="j5-deal-callout__tag">Deal</span> ' . esc_html( j5dl_text( $d ) ) . '</' . ( $href ? 'a' : 'span' ) . '>';
	}
}

/** Opt-in box inside the add to cart form: the deal's items, ticked by default, added with the product. */
function j5dl_render_product_optin( $product ) {
	foreach ( j5dl_buy_deals_for( $product ) as $x ) {
		$d   = $x['d'];
		$id  = sanitize_title( (string) $d['id'] );
		$kit = 'all' === $d['get']['mode'];
		// What one qualifying purchase earns: every kit product, or one pick.
		$rows = array();
		foreach ( (array) $d['get']['products'] as $gi => $gp ) $rows[] = array( 'gi' => $gi, 'p' => $gp, 'qty' => $kit ? max( 1, (int) $gp['qty'] ) : 1, 'choose' => ! $kit );
		if ( ! $rows ) continue;
		?>
		<div class="j5-kit j5-kit--optin" id="j5-deal-optin-<?php echo esc_attr( $id ); ?>"<?php echo $x['vids'] ? ' data-j5dl-vids="' . esc_attr( wp_json_encode( $x['vids'] ) ) . '" hidden' : ''; ?>>
			<label class="j5-kit__head j5-kit__toggle">
				<input type="checkbox" class="j5-kit__check" name="j5dl_pd[<?php echo esc_attr( (string) $d['id'] ); ?>]" value="1" checked>
				<span class="j5-kit__headtext">
					<span class="j5-kit__eyebrow">Deal With This Item</span>
					<strong class="j5-kit__title"><?php echo esc_html( j5dl_text( $d ) ); ?></strong>
					<span class="j5-kit__sub"><?php echo $kit ? 'Add these to my cart with it:' : 'Add my pick to my cart with it:'; ?></span>
				</span>
			</label>
			<ul class="j5-kit__items">
				<?php foreach ( $rows as $n => $o ) echo j5dl_offer_row_html( $d, $o, $n, array( 'choose' => 'j5dl_pd_choose[' . $d['id'] . ']', 'pick' => 'j5dl_pd_pick[' . $d['id'] . '][' . (int) $o['gi'] . ']', 'id' => 'j5pd-' . $id ) ); // escaped inside ?>
			</ul>
		</div>
		<?php
	}
	static $js = false;
	if ( $js ) return;
	$js = true;
	// Variable products: show the box (and the tag) only for options that qualify; untick hides the items.
	wc_enqueue_js( "(function($){function sync(vid){\$('[data-j5dl-vids]').each(function(){var ids=JSON.parse(this.getAttribute('data-j5dl-vids')||'[]');var on=!!vid&&ids.indexOf(parseInt(vid,10))>-1;this.hidden=!on;\$(this).find('input,select').prop('disabled',!on);});}\$('.variations_form').on('found_variation',function(e,v){sync(v&&v.variation_id);}).on('reset_data',function(){sync(0);});sync(0);\$(document).on('change','.j5-kit__check',function(){\$(this).closest('.j5-kit').toggleClass('is-off',!this.checked);});})(jQuery);" );
}

/** Add to cart with the opt-in ticked: add the deal items right after the qualifying product. */
add_action( 'woocommerce_add_to_cart', function ( $key, $product_id, $qty, $variation_id, $variation, $data ) {
	static $busy = false;
	if ( $busy || empty( $_POST['j5dl_pd'] ) || ! is_array( $_POST['j5dl_pd'] ) || ! empty( $data['j5_kit'] ) || ! WC()->cart ) return;
	$busy   = true;
	$want   = array_map( 'strval', array_keys( wp_unslash( $_POST['j5dl_pd'] ) ) );
	$picksA = isset( $_POST['j5dl_pd_pick'] ) && is_array( $_POST['j5dl_pd_pick'] ) ? wp_unslash( $_POST['j5dl_pd_pick'] ) : array();
	$chooseA = isset( $_POST['j5dl_pd_choose'] ) && is_array( $_POST['j5dl_pd_choose'] ) ? wp_unslash( $_POST['j5dl_pd_choose'] ) : array();
	$p = wc_get_product( $variation_id ?: $product_id );
	foreach ( j5dl_live_deals() as $d ) {
		$did = (string) $d['id'];
		if ( ! in_array( $did, $want, true ) || ! $p || ! j5dl_line_matches_side( $product_id, $variation_id, $p->get_sku(), $d['buy'] ) ) continue;
		$picks  = array_map( 'intval', (array) ( $picksA[ $did ] ?? array() ) );
		$choose = isset( $chooseA[ $did ] ) ? (int) $chooseA[ $did ] : null;
		$added  = j5dl_add_offer_items( $d, $picks, $choose );
		if ( $added ) wc_add_notice( esc_html( (string) $d['name'] ) . ': added to your cart.', 'success' );
	}
	$busy = false;
}, 25, 6 );

/** Add a deal's missing reward items to the cart. Returns lines added. */
function j5dl_add_offer_items( $d, $picks, $choose ) {
	$added = 0;
	foreach ( j5dl_offer( $d, j5dl_cart_lines( WC()->cart ) ) as $o ) {
		if ( $o['choose'] && null !== $choose && $choose !== (int) $o['gi'] ) continue;
		if ( $o['choose'] && null === $choose && $added ) continue;
		$v = $o['p']['variants'][ $picks[ $o['gi'] ] ?? -1 ] ?? null;
		$p = $v && function_exists( 'j5bd_variant_product' ) ? j5bd_variant_product( $o['p'], $v ) : null;
		if ( ! $p || ! j5bd_buyable( $p ) ) {
			wc_add_notice( esc_html( $o['p']['name'] ?? 'An item' ) . ' is out of stock and was left out.', 'notice' );
			continue;
		}
		$pid = $p->get_parent_id() ?: $p->get_id();
		$vid = $p->get_parent_id() ? $p->get_id() : 0;
		if ( WC()->cart->add_to_cart( $pid, (int) $o['qty'], $vid, $vid ? $p->get_variation_attributes() : array(), array( 'j5_kit' => array( 'deal' => (string) $d['id'], 'u' => wp_generate_uuid4() ) ) ) ) $added++;
	}
	return $added;
}

/** Add the kit / reward (or decline it). Items are ordinary lines tagged j5_kit. */
add_action( 'wp_loaded', function () {
	if ( empty( $_POST['j5dl_kit'] ) || ! function_exists( 'WC' ) || ! WC()->cart ) return;
	if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['j5dl_nonce'] ?? '' ) ), 'j5dl_kit' ) ) return;
	$id   = sanitize_text_field( wp_unslash( $_POST['j5dl_kit'] ) );
	$back = wp_get_referer() ?: wc_get_cart_url();
	$d    = null;
	foreach ( j5dl_live_deals() as $x ) { if ( (string) $x['id'] === $id ) $d = $x; }
	if ( ! $d ) { wc_add_notice( 'That deal is no longer available.', 'error' ); wp_safe_redirect( $back ); exit; }
	if ( 'decline' === ( $_POST['j5dl_do'] ?? '' ) ) {
		$dec = (array) WC()->session->get( 'j5dl_declined' );
		$dec[ $id ] = 1;
		WC()->session->set( 'j5dl_declined', $dec );
		wp_safe_redirect( $back );
		exit;
	}
	$picks  = isset( $_POST['j5dl_pick'] ) && is_array( $_POST['j5dl_pick'] ) ? array_map( 'intval', wp_unslash( $_POST['j5dl_pick'] ) ) : array();
	$choose = isset( $_POST['j5dl_choose'] ) ? (int) $_POST['j5dl_choose'] : null;
	$added  = j5dl_add_offer_items( $d, $picks, $choose );
	if ( $added ) wc_add_notice( esc_html( (string) $d['name'] ) . ': added to your cart.', 'success' );
	wp_safe_redirect( $back );
	exit;
}, 26 );

add_filter( 'woocommerce_get_cart_item_from_session', function ( $item, $values ) {
	if ( isset( $values['j5_kit'] ) ) $item['j5_kit'] = $values['j5_kit'];
	return $item;
}, 20, 2 );

/**
 * A free kit / reward item whose deal no longer applies (the qualifying product left the cart)
 * is removed; a paid one stays at its regular price. Runs before the plan is built (30).
 */
add_action( 'woocommerce_before_calculate_totals', function ( $cart ) {
	static $busy = false;
	if ( $busy || ! $cart instanceof WC_Cart || ( is_admin() && ! wp_doing_ajax() ) ) return;
	$has = false;
	foreach ( $cart->get_cart() as $it ) { if ( ! empty( $it['j5_kit'] ) ) { $has = true; break; } }
	if ( ! $has ) return;
	$busy = true;
	$plan = j5dl_plan( j5dl_live_deals(), j5dl_cart_lines( $cart ) );
	foreach ( $cart->get_cart() as $k => $it ) {
		if ( empty( $it['j5_kit'] ) ) continue;
		$d = j5dl_deal_by_id( $it['j5_kit']['deal'] );
		if ( isset( $plan['deals'][ $it['j5_kit']['deal'] ]['lines'][ $k ] ) ) continue;
		if ( ! $d || 'free' === ( $d['reward']['type'] ?? '' ) ) {
			unset( $cart->cart_contents[ $k ] );
			wc_add_notice( esc_html( $it['data']->get_name() ) . ' was removed: the deal it came with no longer applies.', 'notice' );
		}
	}
	$busy = false;
}, 29 );

/** After the qualifying product goes in the cart: offer the kit in one step (display.cart). */
add_action( 'woocommerce_add_to_cart', function ( $key, $product_id, $qty, $variation_id, $variation, $data ) {
	if ( ! empty( $data['j5_kit'] ) || ! empty( $data['j5_bundle'] ) || ! empty( $data['j5_reward'] ) || ! WC()->cart ) return;
	$p     = wc_get_product( $variation_id ?: $product_id );
	$lines = j5dl_cart_lines( WC()->cart );
	foreach ( j5dl_live_deals() as $d ) {
		if ( empty( $d['display']['cart'] ) || ! $p || ! j5dl_line_matches_side( $product_id, $variation_id, $p->get_sku(), $d['buy'] ) || ! j5dl_offer( $d, $lines ) ) continue;
		wc_add_notice( esc_html( j5dl_text( $d ) ) . ' <a class="button wc-forward" href="' . esc_url( wc_get_cart_url() . '#j5-kit-' . sanitize_title( (string) $d['id'] ) ) . '">' . esc_html( j5dl_take_label( $d ) ) . '</a>', 'notice', array( 'j5dl_deal' => (string) $d['id'] ) );
	}
}, 30, 6 );

/** Styles for deals, bundles and rewards (product, cart, checkout, account, rewards catalog page). */
add_action( 'wp_enqueue_scripts', function () {
	$need = ( function_exists( 'is_product' ) && is_product() ) || ( function_exists( 'is_cart' ) && is_cart() )
		|| ( function_exists( 'is_checkout' ) && is_checkout() ) || ( function_exists( 'is_account_page' ) && is_account_page() );
	if ( ! $need && is_singular() ) {
		$post = get_post();
		$need = $post && has_shortcode( (string) $post->post_content, 'j5_rewards_catalog' );
	}
	if ( ! $need ) return;
	$f = get_stylesheet_directory() . '/assets/css/j5-deals-rewards.css';
	wp_enqueue_style( 'j5-deals-rewards', get_stylesheet_directory_uri() . '/assets/css/j5-deals-rewards.css', array(), (string) filemtime( $f ) );
}, 1000 );
