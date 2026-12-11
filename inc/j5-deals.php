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
		if ( (string) $d['id'] === (string) $id ) return $d;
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

function j5dl_live_deals() {
	$out = array();
	foreach ( (array) ( j5dl_feed()['deals'] ?? array() ) as $d ) {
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
		if ( sanitize_title( (string) $d['id'] ) === (string) $slug ) return $d;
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

/** Deal callout under Add to cart on every buy and get product. */
function j5dl_render_product_deals( $product ) {
	if ( ! $product instanceof WC_Product ) return;
	$pid = $product->get_id();
	foreach ( j5dl_live_deals() as $d ) {
		$on_buy = j5dl_side_has_product( $d['buy'], $pid );
		$on_get = j5dl_side_has_product( $d['get'], $pid );
		if ( ! $on_buy && ! $on_get ) continue;
		$text = ! empty( $d['show_amount'] )
			? (string) ( $d['wording'] ?? $d['name'] )
			: wp_strip_all_tags( (string) ( $d['name'] ?? 'Deal' ) ) . '. Savings show in your cart.';
		echo '<div class="j5-deal-callout"><span class="j5-deal-callout__tag">Deal</span><p class="j5-deal-callout__text">' . esc_html( $text ) . '</p>';
		if ( $on_buy ) {
			$targets = array();
			foreach ( (array) $d['get']['products'] as $gp ) {
				$gid = ! empty( $gp['wc_product_id'] ) ? (int) $gp['wc_product_id'] : 0;
				if ( ! $gid ) {
					foreach ( (array) ( $gp['variants'] ?? array() ) as $v ) {
						if ( ! empty( $v['wc_variation_id'] ) ) { $gid = (int) wp_get_post_parent_id( (int) $v['wc_variation_id'] ); break; }
						if ( ! empty( $v['sku'] ) && ( $sid = wc_get_product_id_by_sku( $v['sku'] ) ) ) { $gid = wp_get_post_parent_id( $sid ) ?: $sid; break; }
					}
				}
				if ( $gid && $gid !== $pid && 'publish' === get_post_status( $gid ) ) $targets[ $gid ] = (string) ( $gp['name'] ?? get_the_title( $gid ) );
			}
			if ( 1 === count( $targets ) ) {
				$gid = key( $targets );
				echo '<a class="j5-deal-callout__btn" href="' . esc_url( get_permalink( $gid ) ) . '">Shop ' . esc_html( reset( $targets ) ) . ' →</a>';
			} elseif ( $targets ) {
				echo '<details class="j5-deal-callout__list"><summary class="j5-deal-callout__btn">See the deal items</summary><ul>';
				foreach ( $targets as $gid => $name ) {
					echo '<li><a href="' . esc_url( get_permalink( $gid ) ) . '">' . esc_html( $name ) . '</a></li>';
				}
				echo '</ul></details>';
			}
		}
		echo '</div>';
	}
}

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
