<?php
/**
 * J5 Rewards perks (WC_REWARDS_CONTRACT_ADDENDUM_1, 2026-12-10).
 *
 * 1. Birthday bonus (actions.birthday)
 *    Month and day on the customer (user meta _j5rw_bday "MM-DD"), set on the Reward Center.
 *    Changeable once after the first save (_j5rw_bday_changes), then locked; staff edit it on
 *    the wp-admin user profile. The daily job adds the points in the birthday month, once per
 *    calendar year (_j5rw_bday_year), note "Birthday bonus": on the 1st normally; a birthday saved
 *    during its own month earns the next day, unless the account is under 30 days old (then that
 *    year is skipped). min_tier_key: tier on that day must be that tier or higher. Not multiplied
 *    by earn_mult; expires by earn.expire_months. limit > 0 caps how many birthday bonuses one
 *    customer can ever get.
 *
 * 2. Faster shipping upgrade (tier ship_upgrade)
 *    Adds one more rate: the next faster method this cart offers (speed order: ground/standard,
 *    3 day, 2nd day, next day), labeled "<faster label> (Rewards upgrade)", priced at the standard
 *    rate ($0.00 when the tier's free shipping applies to this order). It carries the faster rate's
 *    own meta (so the order shows the real method and the DP buys the right label) plus
 *    _j5_rewards_ship_upgrade = 1. Not offered when there is no faster method, no standard rate,
 *    or a rate marks the method as forced or drop ship (_j5_forced, or _j5_rate_type forced /
 *    drop_ship / dropship); filter j5rw_ship_upgrade_allowed.
 *
 * 3. Member coupon each period (tier coupon_pct, coupon_period month | quarter | year)
 *    Opt-in at cart / checkout. Virtual coupon "j5-member", coupon_pct off redeemable items,
 *    its own line. Counts as a coupon for stacking (points obey redeem_with_coupon; deals treat
 *    it like a typed coupon). Never with a store coupon code; with the tier's standing
 *    percent_off the larger one is used. Used up when the order is placed (user meta
 *    _j5rw_mc_period = "2026-Q4"); a cancel or full refund inside the same period gives it back.
 *    Tier is checked at the moment of use.
 *
 * Order report (_j5_rewards): coupon_pct_used and ship_upgrade_used when they apply.
 *
 * @package j5-theme
 */

if ( ! defined( 'ABSPATH' ) ) exit;

const J5RW_MEMBER_CODE = 'j5-member';

/* -------------------------------------------------------------------------
 * 1. Birthday
 * ---------------------------------------------------------------------- */

function j5rw_bday( $user_id ) {
	$b = (string) get_user_meta( $user_id, '_j5rw_bday', true );
	return preg_match( '/^(0[1-9]|1[0-2])-(0[1-9]|[12]\d|3[01])$/', $b ) ? $b : '';
}

function j5rw_bday_valid( $m, $d ) {
	$m = (int) $m; $d = (int) $d;
	return $m >= 1 && $m <= 12 && checkdate( $m, $d, 2024 ); // 2024: allows Feb 29
}

/** Can the customer still change it? (first save free, one change after that) */
function j5rw_bday_locked( $user_id ) {
	return '' !== j5rw_bday( $user_id ) && (int) get_user_meta( $user_id, '_j5rw_bday_changes', true ) >= 1;
}

/** Save from the Reward Center form. */
add_action( 'template_redirect', function () {
	if ( empty( $_POST['j5rw_bday_save'] ) || ! is_user_logged_in() ) return;
	if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_j5rw_bday'] ?? '' ) ), 'j5rw_bday' ) ) return;
	$uid = get_current_user_id();
	$m   = absint( $_POST['j5rw_bday_m'] ?? 0 );
	$d   = absint( $_POST['j5rw_bday_d'] ?? 0 );
	$old = j5rw_bday( $uid );
	$new = sprintf( '%02d-%02d', $m, $d );
	if ( ! j5rw_bday_valid( $m, $d ) ) {
		wc_add_notice( 'Pick a real month and day.', 'error' );
	} elseif ( $old === $new ) {
		wc_add_notice( 'That birthday is already saved.', 'notice' );
	} elseif ( j5rw_bday_locked( $uid ) ) {
		wc_add_notice( 'Your birthday has already been changed once. Contact us if it needs fixing.', 'error' );
	} else {
		if ( '' !== $old ) update_user_meta( $uid, '_j5rw_bday_changes', (int) get_user_meta( $uid, '_j5rw_bday_changes', true ) + 1 );
		update_user_meta( $uid, '_j5rw_bday', $new );
		update_user_meta( $uid, '_j5rw_bday_set_on', wp_date( 'Y-m-d' ) );
		j5rw_touch( $uid );
		wc_add_notice( '' !== $old ? 'Birthday changed. It is now locked.' : 'Birthday saved. You can change it one more time.', 'success' );
	}
	wp_safe_redirect( wc_get_account_endpoint_url( 'rewards' ) );
	exit;
} );

/** Staff edit on the wp-admin user profile (no lock for staff). */
function j5rw_bday_profile_field( $user ) {
	if ( ! current_user_can( 'manage_woocommerce' ) ) return;
	$b = j5rw_bday( $user->ID );
	echo '<h2>J5 Rewards</h2><table class="form-table"><tr><th><label for="j5rw_bday_admin">Birthday (MM-DD)</label></th><td>';
	echo '<input type="text" id="j5rw_bday_admin" name="j5rw_bday_admin" value="' . esc_attr( $b ) . '" placeholder="07-04" pattern="\d{2}-\d{2}" class="regular-text" style="max-width:8em">';
	echo '<p class="description">Customer changes used: ' . (int) get_user_meta( $user->ID, '_j5rw_bday_changes', true ) . ' of 1. Last birthday bonus year: ' . esc_html( (string) get_user_meta( $user->ID, '_j5rw_bday_year', true ) ?: 'none' ) . '.</p>';
	wp_nonce_field( 'j5rw_bday_admin', '_j5rw_bday_admin' );
	echo '</td></tr></table>';
}
add_action( 'show_user_profile', 'j5rw_bday_profile_field' );
add_action( 'edit_user_profile', 'j5rw_bday_profile_field' );

function j5rw_bday_profile_save( $user_id ) {
	if ( ! current_user_can( 'manage_woocommerce' ) || ! isset( $_POST['j5rw_bday_admin'] ) ) return;
	if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_j5rw_bday_admin'] ?? '' ) ), 'j5rw_bday_admin' ) ) return;
	$v = trim( sanitize_text_field( wp_unslash( $_POST['j5rw_bday_admin'] ) ) );
	if ( '' === $v ) { delete_user_meta( $user_id, '_j5rw_bday' ); return; }
	if ( preg_match( '/^(\d{2})-(\d{2})$/', $v, $m ) && j5rw_bday_valid( $m[1], $m[2] ) && $v !== j5rw_bday( $user_id ) ) {
		update_user_meta( $user_id, '_j5rw_bday', $v );
		update_user_meta( $user_id, '_j5rw_bday_set_on', wp_date( 'Y-m-d' ) );
		j5rw_touch( $user_id );
	}
}
add_action( 'personal_options_update', 'j5rw_bday_profile_save' );
add_action( 'edit_user_profile_update', 'j5rw_bday_profile_save' );

/**
 * Should this customer get the birthday bonus today? Pure decision, so it can be tested.
 * @return string 'award' | 'skip_year' (mark the year done, no points) | 'wait' (try again later)
 */
function j5rw_bday_decision( $bday, $today, $set_on, $registered, $done_year, $tier_ok ) {
	if ( '' === $bday ) return 'wait';
	$year = substr( $today, 0, 4 );
	if ( (string) $done_year === $year ) return 'wait';
	if ( substr( $bday, 0, 2 ) !== substr( $today, 5, 2 ) ) return 'wait'; // not the birthday month
	if ( $set_on && $set_on >= $today ) return 'wait';                      // saved today: earns tomorrow
	if ( $registered && ( strtotime( $today ) - strtotime( substr( $registered, 0, 10 ) ) ) < 30 * DAY_IN_SECONDS ) return 'skip_year'; // new account: next year
	if ( ! $tier_ok ) return 'skip_year';                                     // below the minimum tier on that day
	return 'award';
}

function j5rw_birthday_run() {
	$a = function_exists( 'j5rw_action' ) ? j5rw_action( 'birthday' ) : null;
	if ( ! j5rw_enabled() || ! $a ) return 0;
	$today = wp_date( 'Y-m-d' );
	$n     = 0;
	foreach ( get_users( array( 'meta_key' => '_j5rw_bday', 'fields' => array( 'ID', 'user_registered' ), 'number' => -1 ) ) as $u ) {
		$uid     = (int) $u->ID;
		$min     = $a['min_tier_key'] ?? null;
		$tier_ok = empty( $min ) || j5rw_user_reaches_tier( $uid, (string) $min );
		$limit   = (int) ( $a['limit'] ?? 0 );
		if ( $limit > 0 && (int) get_user_meta( $uid, '_j5rw_bday_count', true ) >= $limit ) continue;
		$dec = j5rw_bday_decision( j5rw_bday( $uid ), $today, (string) get_user_meta( $uid, '_j5rw_bday_set_on', true ), (string) $u->user_registered, get_user_meta( $uid, '_j5rw_bday_year', true ), $tier_ok );
		if ( 'wait' === $dec ) continue;
		update_user_meta( $uid, '_j5rw_bday_year', substr( $today, 0, 4 ) );
		if ( 'award' !== $dec ) continue;
		update_user_meta( $uid, '_j5rw_bday_count', (int) get_user_meta( $uid, '_j5rw_bday_count', true ) + 1 );
		j5rw_add_points( $uid, (int) $a['points'], 'action', array( 'ref' => 'action:birthday:' . substr( $today, 0, 4 ), 'note' => 'Birthday bonus' ) );
		$n++;
	}
	return $n;
}
add_action( 'j5rw_daily', 'j5rw_birthday_run', 5 );

/* -------------------------------------------------------------------------
 * 2. Faster shipping upgrade
 * ---------------------------------------------------------------------- */

/** Speed rank of a rate: 0 ground/standard, 1 three day, 2 second day, 3 next day. Filterable. */
function j5rw_rate_speed( $rate ) {
	$meta = (array) $rate->get_meta_data();
	$txt  = strtolower( $rate->get_label() . ' ' . $rate->get_id() );
	if ( preg_match( '/next[\s_-]?day|overnight|1[\s_-]?day/', $txt ) ) $s = 3;
	elseif ( preg_match( '/2nd|second[\s_-]?day|2[\s_-]?day|two[\s_-]?day/', $txt ) ) $s = 2;
	elseif ( preg_match( '/3[\s_-]?day|three[\s_-]?day/', $txt ) ) $s = 1;
	elseif ( 'expedited' === ( $meta['_j5_rate_type'] ?? '' ) || preg_match( '/expedited|express|priority/', $txt ) ) $s = 2;
	else $s = 0;
	return (int) apply_filters( 'j5rw_rate_speed', $s, $rate );
}

function j5rw_rate_forced( $rate ) {
	$m = (array) $rate->get_meta_data();
	return ! empty( $m['_j5_forced'] ) || in_array( strtolower( (string) ( $m['_j5_rate_type'] ?? '' ) ), array( 'forced', 'drop_ship', 'dropship', 'drop-ship' ), true );
}

/** Runs after the free-shipping filter (50) so the standard rate's price is final. */
add_filter( 'woocommerce_package_rates', function ( $rates, $package ) {
	$uid = get_current_user_id();
	if ( ! $uid || ! j5rw_enabled() || ! $rates ) return $rates;
	$tier = j5rw_user_tier( $uid );
	if ( ! $tier || empty( $tier['ship_upgrade'] ) ) return $rates;
	$std = null;
	foreach ( $rates as $r ) {
		if ( j5rw_rate_forced( $r ) ) return $rates; // a shipping rule decides the method
		if ( 'local_pickup' === $r->get_method_id() || 0 !== j5rw_rate_speed( $r ) ) continue;
		$m = (array) $r->get_meta_data();
		$orig = isset( $m['_j5rw_orig_cost'] ) ? (float) $m['_j5rw_orig_cost'] : (float) $r->get_cost();
		if ( ! $std || $orig < $std['orig'] ) $std = array( 'rate' => $r, 'orig' => $orig );
	}
	if ( ! $std ) return $rates;
	$base  = j5rw_rate_speed( $std['rate'] );
	$fast  = null;
	foreach ( $rates as $r ) {
		$s = j5rw_rate_speed( $r );
		if ( 'local_pickup' === $r->get_method_id() || $s <= $base ) continue;
		if ( ! $fast || $s < $fast['s'] || ( $s === $fast['s'] && (float) $r->get_cost() < (float) $fast['rate']->get_cost() ) ) $fast = array( 'rate' => $r, 's' => $s );
	}
	if ( ! $fast || ! apply_filters( 'j5rw_ship_upgrade_allowed', true, $rates, $package ) ) return $rates;
	$f        = $fast['rate'];
	$tier_free = 'tier' === ( $package['j5rw_ship'] ?? '' );
	$cost     = $tier_free ? 0.0 : $std['orig'];
	$taxes    = $tier_free ? array_map( function () { return 0; }, (array) $std['rate']->get_taxes() ) : (array) $std['rate']->get_taxes();
	if ( ! $tier_free && (float) $std['rate']->get_cost() <= 0 && $std['orig'] > 0 && class_exists( 'WC_Tax' ) ) {
		$taxes = WC_Tax::calc_shipping_tax( $cost, WC_Tax::get_shipping_tax_rates() ); // standard was zeroed by points: price the upgrade at its real rate
	}
	$id   = $f->get_id() . ':j5rw_upgrade';
	$up   = new WC_Shipping_Rate( $id, $f->get_label() . ' (Rewards upgrade)', $cost, $taxes, $f->get_method_id(), $f->get_instance_id() );
	foreach ( (array) $f->get_meta_data() as $k => $v ) {
		if ( '_j5rw_free' === $k || '_j5rw_orig_cost' === $k ) continue;
		$up->add_meta_data( $k, $v );
	}
	$up->add_meta_data( '_j5_rewards_ship_upgrade', '1' );
	// Right after the faster rate it upgrades to.
	$out = array();
	foreach ( $rates as $rid => $r ) {
		$out[ $rid ] = $r;
		if ( $rid === $f->get_id() ) $out[ $id ] = $up;
	}
	return $out;
}, 60, 2 );

/* -------------------------------------------------------------------------
 * 3. Member coupon each period
 * ---------------------------------------------------------------------- */

/** "2026-12", "2026-Q4" or "2026" for a period, in the store's time zone. */
function j5rw_period_key( $period, $ts = null ) {
	$ts = $ts ?: time();
	$y  = wp_date( 'Y', $ts );
	if ( 'month' === $period ) return wp_date( 'Y-m', $ts );
	if ( 'year' === $period ) return $y;
	return $y . '-Q' . (int) ceil( (int) wp_date( 'n', $ts ) / 3 );
}

function j5rw_period_name( $period ) {
	return array( 'month' => 'this month', 'quarter' => 'this quarter', 'year' => 'this year' )[ $period ] ?? 'this quarter';
}

/** Member coupon for the customer right now: array( pct, period, key, available ) or null. */
function j5rw_member_coupon( $user_id ) {
	if ( ! $user_id || ! j5rw_enabled() ) return null;
	$t = j5rw_user_tier( $user_id );
	if ( ! $t || (float) ( $t['coupon_pct'] ?? 0 ) <= 0 ) return null;
	$period = in_array( $t['coupon_period'] ?? '', array( 'month', 'quarter', 'year' ), true ) ? $t['coupon_period'] : 'quarter';
	$key    = j5rw_period_key( $period );
	return array( 'pct' => (float) $t['coupon_pct'], 'period' => $period, 'key' => $key, 'available' => (string) get_user_meta( $user_id, '_j5rw_mc_period', true ) !== $key );
}

add_filter( 'woocommerce_get_shop_coupon_data', function ( $data, $code ) {
	if ( J5RW_MEMBER_CODE !== wc_format_coupon_code( (string) $code ) ) return $data;
	$st = j5rw_state();
	return array( 'discount_type' => 'percent', 'amount' => (float) ( $st['mc_pct'] ?? 0 ), 'individual_use' => false, 'usage_limit' => 0, 'description' => 'Member coupon' );
}, 10, 2 );

add_filter( 'woocommerce_coupon_is_valid_for_product', function ( $valid, $product, $coupon, $values ) {
	if ( J5RW_MEMBER_CODE !== wc_format_coupon_code( $coupon->get_code() ) ) return $valid;
	if ( is_array( $values ) && ! empty( $values['j5_reward'] ) ) return false;
	return j5rw_is_redeemable_product( $product->get_parent_id() ?: $product->get_id(), $product->get_parent_id() ? $product->get_id() : 0 );
}, 20, 4 );

add_filter( 'woocommerce_cart_totals_coupon_label', function ( $label, $coupon ) {
	if ( J5RW_MEMBER_CODE !== wc_format_coupon_code( $coupon->get_code() ) ) return $label;
	return 'Member coupon (' . wc_format_localized_decimal( (float) ( j5rw_state()['mc_pct'] ?? 0 ) ) . '%)';
}, 20, 2 );

add_filter( 'woocommerce_cart_totals_coupon_html', function ( $html, $coupon, $amount_html ) {
	return J5RW_MEMBER_CODE === wc_format_coupon_code( $coupon->get_code() ) ? $amount_html : $html;
}, 20, 3 );

add_action( 'woocommerce_checkout_create_order_coupon_item', function ( $item, $code ) {
	if ( J5RW_MEMBER_CODE === wc_format_coupon_code( $code ) ) $item->add_meta_data( '_j5rw_label', 'Member coupon (' . wc_format_localized_decimal( (float) ( j5rw_state()['mc_pct'] ?? 0 ) ) . '%)', true );
}, 10, 2 );

/** Used up when the order is placed. */
add_action( 'woocommerce_checkout_order_processed', function ( $order_id, $posted, $order ) {
	if ( ! $order instanceof WC_Order ) $order = wc_get_order( $order_id );
	$st  = j5rw_state();
	$uid = (int) $order->get_customer_id();
	if ( ! $uid || empty( $st['mc_pct'] ) || ! in_array( J5RW_MEMBER_CODE, $order->get_coupon_codes(), true ) ) return;
	update_user_meta( $uid, '_j5rw_mc_period', (string) $st['mc_key'] );
	update_user_meta( $uid, '_j5rw_mc_order', (int) $order_id );
	$order->update_meta_data( '_j5rw_mc_pct', wc_format_decimal( $st['mc_pct'] ) );
	$order->update_meta_data( '_j5rw_mc_key', (string) $st['mc_key'] );
	j5rw_write_report( $order, null );
	$order->save();
	if ( WC()->session ) { $s = j5rw_session(); $s['mc'] = false; j5rw_session_set( $s ); }
}, 25, 3 );

/** Cancel or full refund inside the same period gives it back. */
add_action( 'woocommerce_order_status_changed', function ( $order_id, $from, $to, $order ) {
	if ( ! in_array( $to, array( 'cancelled', 'refunded', 'failed' ), true ) ) return;
	if ( ! $order instanceof WC_Order ) $order = wc_get_order( $order_id );
	$uid = (int) $order->get_customer_id();
	$key = (string) $order->get_meta( '_j5rw_mc_key' );
	if ( ! $uid || '' === $key ) return;
	$t      = j5rw_user_tier( $uid );
	$period = $t['coupon_period'] ?? ( preg_match( '/-Q\d$/', $key ) ? 'quarter' : ( 7 === strlen( $key ) ? 'month' : 'year' ) );
	if ( $key === j5rw_period_key( $period ) && (int) get_user_meta( $uid, '_j5rw_mc_order', true ) === (int) $order_id ) {
		delete_user_meta( $uid, '_j5rw_mc_period' );
		delete_user_meta( $uid, '_j5rw_mc_order' );
	}
}, 25, 4 );
