<?php
/**
 * J5 Rewards (WC_REWARDS_CONTRACT_1, 2026-12-10). Loader + rules feed + ledger + tiers.
 *
 * The dealer portal holds the rules; the store keeps each customer's points, store
 * credit and ledger, applies the rules, and reports balances back. Account holders
 * only: guests neither earn nor redeem.
 *
 * Files
 *   j5-rewards.php          this file: rules feed, ledger table, balances, tiers, math
 *   j5-rewards-orders.php   earning at checkout, award at the award status, refunds,
 *                           spending at checkout, actions (account, review, referral),
 *                           _j5_rewards order meta, members + adjust routes, daily cron
 *   j5-rewards-cart.php     redeeming (points off, free shipping, store credit, reward
 *                           products), tier perks, cart / checkout panel
 *   j5-rewards-account.php  My Account > Reward Center, product page "Earn N points",
 *                           reward catalog shortcode, order emails
 *   j5-rewards-actions.php  WC_REWARDS_CONTRACT_ADDENDUM_2: points for actions (list from DP)
 *   j5-rewards-perks.php    WC_REWARDS_CONTRACT_ADDENDUM_1: birthday bonus, faster shipping
 *                           upgrade, member coupon each period
 *
 * Routes (X-J5-Hub-Secret, j5_hub_defs_permission)
 *   PUT  /wp-json/j5/v1/rewards           rules, full replace
 *   GET  /wp-json/j5/v1/rewards           rules as stored
 *   GET  /wp-json/j5/v1/rewards/members   every member's balances
 *   POST /wp-json/j5/v1/rewards/adjust    hand adjustment from DP
 *
 * Store decisions where the contract is silent (change them here if wrong):
 *   - award_when "shipped" uses the wc-shipped status when the store has one, else
 *     completed. "paid" = processing, shipped or completed. Points are worked out at
 *     checkout (tier at that time) and added when the order first reaches the status.
 *   - A full refund or a cancel gives back the points and store credit the order used.
 *     A partial refund takes back the refunded lines' earned points only.
 *   - Free shipping from rewards (points or a tier perk) is not offered when the cart
 *     holds body armor, matching the store rule that armor never ships free
 *     (j5_product_excluded_from_free_ship). Filter: j5rw_free_ship_allowed.
 *   - Store credit is a negative, non-taxable "Store credit" fee line, the only way to
 *     pay shipping and tax. Points off and the tier discount are coupons (j5-points,
 *     j5-tier), so they sit on the lines like every other J5 discount.
 *   - Actions follow ADDENDUM_2 (j5-rewards-actions.php): once-only is decided by the ledger ref
 *     "action:<type>[:detail]", never by the DP key.
 *
 * @package j5-theme
 */

if ( ! defined( 'ABSPATH' ) ) exit;

const J5RW_OPTION     = 'j5_rewards_rules';
const J5RW_DB_VERSION = '1';

/* -------------------------------------------------------------------------
 * 1. Rules feed
 * ---------------------------------------------------------------------- */

add_action( 'rest_api_init', function () {
	register_rest_route( 'j5/v1', '/rewards', array(
		array( 'methods' => 'PUT', 'permission_callback' => 'j5_hub_defs_permission', 'callback' => 'j5rw_put_rules' ),
		array( 'methods' => 'GET', 'permission_callback' => 'j5_hub_defs_permission', 'callback' => function () {
			$s = get_option( J5RW_OPTION, array() );
			return rest_ensure_response( array( 'ok' => true, 'received_at' => $s['received_at'] ?? null, 'rules' => $s['rules'] ?? null ) );
		} ),
	) );
} );

function j5rw_put_rules( WP_REST_Request $request ) {
	$b = $request->get_json_params();
	if ( ! is_array( $b ) || ! array_key_exists( 'enabled', $b ) ) {
		return new WP_REST_Response( array( 'ok' => false, 'error' => 'Expected the rewards rules object (enabled, earn, redeem, tiers, ...).' ), 400 );
	}
	if ( isset( $b['earn']['award_when'] ) && ! in_array( $b['earn']['award_when'], array( 'paid', 'shipped', 'completed' ), true ) ) {
		return new WP_REST_Response( array( 'ok' => false, 'error' => 'earn.award_when must be paid, shipped or completed.' ), 400 );
	}
	if ( isset( $b['earn']['count_on'] ) && ! in_array( $b['earn']['count_on'], array( 'after_discounts', 'before_discounts' ), true ) ) {
		return new WP_REST_Response( array( 'ok' => false, 'error' => 'earn.count_on must be after_discounts or before_discounts.' ), 400 );
	}
	if ( isset( $b['tiers']['basis'] ) && ! in_array( $b['tiers']['basis'], array( 'spend', 'orders' ), true ) ) {
		return new WP_REST_Response( array( 'ok' => false, 'error' => 'tiers.basis must be spend or orders.' ), 400 );
	}
	if ( isset( $b['actions'] ) && is_array( $b['actions'] ) && array_keys( $b['actions'] ) === range( 0, count( $b['actions'] ) - 1 ) ) {
		$seen = array();
		foreach ( $b['actions'] as $i => $a ) {
			$type = (string) ( $a['type'] ?? '' );
			if ( ! in_array( $type, j5rw_action_types(), true ) ) {
				return new WP_REST_Response( array( 'ok' => false, 'error' => "actions {$i}: type must be one of " . implode( ', ', j5rw_action_types() ) . '.' ), 400 );
			}
			if ( (int) ( $a['points'] ?? 0 ) <= 0 ) {
				return new WP_REST_Response( array( 'ok' => false, 'error' => "actions {$i}: points must be more than 0." ), 400 );
			}
			$k = $type;
			if ( 'order_milestone' === $type ) {
				if ( (int) ( $a['order_number'] ?? 0 ) < 1 ) return new WP_REST_Response( array( 'ok' => false, 'error' => "actions {$i}: order_milestone needs order_number 1 or more." ), 400 );
				$k .= ':' . (int) $a['order_number'];
			}
			if ( isset( $seen[ $k ] ) ) return new WP_REST_Response( array( 'ok' => false, 'error' => "actions {$i}: {$k} is in the list twice." ), 400 );
			$seen[ $k ] = 1;
		}
	}
	foreach ( (array) ( $b['tiers']['levels'] ?? array() ) as $i => $l ) {
		if ( isset( $l['coupon_period'] ) && null !== $l['coupon_period'] && ! in_array( $l['coupon_period'], array( 'month', 'quarter', 'year' ), true ) ) {
			return new WP_REST_Response( array( 'ok' => false, 'error' => "tiers.levels {$i}: coupon_period must be month, quarter or year." ), 400 );
		}
	}
	foreach ( (array) ( $b['bonus'] ?? array() ) as $i => $r ) {
		if ( ! in_array( $r['mode'] ?? '', array( 'multiplier', 'points' ), true ) ) {
			return new WP_REST_Response( array( 'ok' => false, 'error' => "bonus {$i}: mode must be multiplier or points." ), 400 );
		}
	}
	foreach ( (array) ( $b['products'] ?? array() ) as $i => $r ) {
		if ( empty( $r['key'] ) || empty( $r['wc_product_id'] ) || ! in_array( $r['mode'] ?? '', array( 'free', 'percent_off' ), true ) || (int) ( $r['points'] ?? 0 ) <= 0 ) {
			return new WP_REST_Response( array( 'ok' => false, 'error' => "products {$i}: key, wc_product_id, mode (free or percent_off) and points are required." ), 400 );
		}
	}
	update_option( J5RW_OPTION, array( 'received_at' => gmdate( 'c' ), 'rules' => $b ), true );
	j5rw_rules( true );
	return rest_ensure_response( array( 'ok' => true, 'enabled' => (bool) $b['enabled'], 'award_status' => j5rw_award_statuses() ) );
}

/** Rules with defaults filled in. */
function j5rw_rules( $reset = false ) {
	static $r = null;
	if ( $reset ) { $r = null; return null; }
	if ( null !== $r ) return $r;
	$s = get_option( J5RW_OPTION, array() );
	$in = isset( $s['rules'] ) && is_array( $s['rules'] ) ? $s['rules'] : array();
	$r = array(
		'enabled' => ! empty( $in['enabled'] ),
		'earn'    => array_merge( array( 'points_per_dollar' => '1', 'count_on' => 'after_discounts', 'award_when' => 'completed', 'expire_months' => 0 ), (array) ( $in['earn'] ?? array() ) ),
		'actions' => (array) ( $in['actions'] ?? array() ),
		'bonus'   => (array) ( $in['bonus'] ?? array() ),
		'redeem'  => array_merge( array(
			'dollars_on' => false, 'value_per_100' => '1.00', 'min_points' => 0, 'max_pct' => '100',
			'ship_on' => false, 'ship_points' => 0, 'ship_methods' => 'standard',
			'credit_on' => false, 'credit_per_100' => '1.00', 'credit_expire_months' => 0,
		), (array) ( $in['redeem'] ?? array() ) ),
		'products' => (array) ( $in['products'] ?? array() ),
		'tiers'    => array_merge( array( 'basis' => 'spend', 'period_months' => 12, 'levels' => array() ), (array) ( $in['tiers'] ?? array() ) ),
		'rules'    => array_merge( array(
			'redeem_with_deal' => true, 'redeem_with_bundle' => true, 'redeem_with_coupon' => true, 'earn_on_discounted' => true,
			'no_earn_wc_product_ids' => array(), 'no_redeem_wc_product_ids' => array(),
		), (array) ( $in['rules'] ?? array() ) ),
		'order_meta' => (string) ( $in['order_meta'] ?? '_j5_rewards' ),
	);
	$levels = array_values( array_filter( (array) $r['tiers']['levels'], 'is_array' ) );
	foreach ( $levels as $i => $l ) { // ADDENDUM_1: older feeds have none of these
		$levels[ $i ] = array_merge( array( 'ship_upgrade' => false, 'coupon_pct' => '0', 'coupon_period' => 'quarter' ), $l );
		$levels[ $i ]['ship_upgrade'] = ! empty( $levels[ $i ]['ship_upgrade'] );
		if ( null === $levels[ $i ]['coupon_pct'] || '' === (string) $levels[ $i ]['coupon_pct'] ) $levels[ $i ]['coupon_pct'] = '0';
	}
	usort( $levels, function ( $a, $b ) { return (float) ( $a['threshold'] ?? 0 ) <=> (float) ( $b['threshold'] ?? 0 ); } );
	$r['tiers']['levels'] = $levels;
	$r['rules']['no_earn_wc_product_ids']   = array_map( 'intval', (array) $r['rules']['no_earn_wc_product_ids'] );
	$r['rules']['no_redeem_wc_product_ids'] = array_map( 'intval', (array) $r['rules']['no_redeem_wc_product_ids'] );
	return $r;
}

function j5rw_enabled() {
	return j5rw_rules()['enabled'];
}

/** Statuses (no wc- prefix) at which points are added. */
function j5rw_award_statuses() {
	$shipped = function_exists( 'wc_get_order_statuses' ) && isset( wc_get_order_statuses()['wc-shipped'] ) ? array( 'shipped' ) : array();
	switch ( j5rw_rules()['earn']['award_when'] ) {
		case 'paid':    return array_merge( array( 'processing', 'completed' ), $shipped );
		case 'shipped': return array_merge( $shipped, array( 'completed' ) );
	}
	return array( 'completed' );
}

/* -------------------------------------------------------------------------
 * 2. Ledger
 * ---------------------------------------------------------------------- */

function j5rw_table() {
	global $wpdb;
	return $wpdb->prefix . 'j5_rewards_ledger';
}

add_action( 'init', function () {
	if ( get_option( 'j5rw_db_version' ) === J5RW_DB_VERSION ) return;
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	$t = j5rw_table();
	dbDelta( "CREATE TABLE {$t} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  user_id bigint(20) unsigned NOT NULL,
  created_gmt datetime NOT NULL,
  kind varchar(20) NOT NULL,
  points int(11) NOT NULL DEFAULT 0,
  credit decimal(12,2) NOT NULL DEFAULT 0.00,
  remaining int(11) NOT NULL DEFAULT 0,
  credit_remaining decimal(12,2) NOT NULL DEFAULT 0.00,
  expires_gmt datetime NULL DEFAULT NULL,
  order_id bigint(20) unsigned NOT NULL DEFAULT 0,
  ref varchar(64) NOT NULL DEFAULT '',
  note varchar(255) NOT NULL DEFAULT '',
  PRIMARY KEY  (id),
  KEY user_id (user_id),
  KEY order_id (order_id),
  KEY expires_gmt (expires_gmt)
) " . $wpdb->get_charset_collate() . ';' );
	update_option( 'j5rw_db_version', J5RW_DB_VERSION, true );
} );

/** Ledger kinds shown to the customer. */
function j5rw_kind_label( $kind ) {
	$map = array(
		'earn' => 'Order points', 'action' => 'Bonus', 'referral' => 'Referral', 'adjust' => 'Adjustment',
		'redeem' => 'Points used', 'ship' => 'Free shipping', 'product' => 'Reward item', 'convert' => 'Converted to store credit',
		'credit_add' => 'Store credit added', 'credit_use' => 'Store credit used', 'expire' => 'Expired',
		'refund' => 'Refund', 'return' => 'Returned from order',
	);
	return $map[ $kind ] ?? ucfirst( $kind );
}

function j5rw_months_from_now( $months ) {
	$months = (int) $months;
	return $months > 0 ? gmdate( 'Y-m-d H:i:s', strtotime( '+' . $months . ' months' ) ) : null;
}

/** Points balance (unexpired). */
function j5rw_points( $user_id ) {
	global $wpdb;
	if ( ! $user_id ) return 0;
	return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COALESCE(SUM(remaining),0) FROM ' . j5rw_table() . ' WHERE user_id=%d AND remaining>0 AND (expires_gmt IS NULL OR expires_gmt > UTC_TIMESTAMP())', $user_id ) );
}

/** Store credit balance (unexpired). */
function j5rw_credit( $user_id ) {
	global $wpdb;
	if ( ! $user_id ) return 0.0;
	return round( (float) $wpdb->get_var( $wpdb->prepare( 'SELECT COALESCE(SUM(credit_remaining),0) FROM ' . j5rw_table() . ' WHERE user_id=%d AND credit_remaining>0 AND (expires_gmt IS NULL OR expires_gmt > UTC_TIMESTAMP())', $user_id ) ), 2 );
}

function j5rw_insert( $row ) {
	global $wpdb;
	$row = array_merge( array( 'created_gmt' => gmdate( 'Y-m-d H:i:s' ), 'points' => 0, 'credit' => 0, 'remaining' => 0, 'credit_remaining' => 0, 'expires_gmt' => null, 'order_id' => 0, 'ref' => '', 'note' => '' ), $row );
	$row['note'] = mb_substr( (string) $row['note'], 0, 255 );
	$row['ref']  = mb_substr( (string) $row['ref'], 0, 64 );
	$wpdb->insert( j5rw_table(), $row );
	return (int) $wpdb->insert_id;
}

/** Add points (n > 0). Expires per the earn rule unless $args['expire_months'] is given. */
function j5rw_add_points( $user_id, $n, $kind, $args = array() ) {
	$n = (int) $n;
	if ( ! $user_id || $n <= 0 ) return 0;
	$months = array_key_exists( 'expire_months', $args ) ? $args['expire_months'] : j5rw_rules()['earn']['expire_months'];
	$id = j5rw_insert( array( 'user_id' => $user_id, 'kind' => $kind, 'points' => $n, 'remaining' => $n, 'expires_gmt' => j5rw_months_from_now( $months ), 'order_id' => (int) ( $args['order_id'] ?? 0 ), 'ref' => $args['ref'] ?? '', 'note' => $args['note'] ?? '' ) );
	j5rw_touch( $user_id );
	return $id;
}

/**
 * Spend points, oldest (soonest to expire) first. $partial: spend what there is
 * (never below zero) instead of refusing. Returns points spent, or false.
 */
function j5rw_spend_points( $user_id, $n, $kind, $args = array(), $partial = false ) {
	global $wpdb;
	$n = (int) $n;
	if ( ! $user_id || $n <= 0 ) return 0;
	$t   = j5rw_table();
	$bal = j5rw_points( $user_id );
	if ( $bal < $n ) {
		if ( ! $partial ) return false;
		$n = $bal;
		if ( $n <= 0 ) return 0;
	}
	$rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, remaining FROM {$t} WHERE user_id=%d AND remaining>0 AND (expires_gmt IS NULL OR expires_gmt > UTC_TIMESTAMP()) ORDER BY (expires_gmt IS NULL), expires_gmt ASC, id ASC", $user_id ) );
	$left = $n;
	foreach ( $rows as $r ) {
		if ( $left <= 0 ) break;
		$take = min( $left, (int) $r->remaining );
		$wpdb->query( $wpdb->prepare( "UPDATE {$t} SET remaining = remaining - %d WHERE id=%d", $take, $r->id ) );
		$left -= $take;
	}
	j5rw_insert( array( 'user_id' => $user_id, 'kind' => $kind, 'points' => -$n, 'order_id' => (int) ( $args['order_id'] ?? 0 ), 'ref' => $args['ref'] ?? '', 'note' => $args['note'] ?? '' ) );
	j5rw_touch( $user_id );
	return $n;
}

function j5rw_add_credit( $user_id, $amt, $kind, $args = array() ) {
	$amt = round( (float) $amt, 2 );
	if ( ! $user_id || $amt <= 0 ) return 0;
	$months = array_key_exists( 'expire_months', $args ) ? $args['expire_months'] : j5rw_rules()['redeem']['credit_expire_months'];
	$id = j5rw_insert( array( 'user_id' => $user_id, 'kind' => $kind, 'credit' => $amt, 'credit_remaining' => $amt, 'expires_gmt' => j5rw_months_from_now( $months ), 'order_id' => (int) ( $args['order_id'] ?? 0 ), 'ref' => $args['ref'] ?? '', 'note' => $args['note'] ?? '' ) );
	j5rw_touch( $user_id );
	return $id;
}

function j5rw_use_credit( $user_id, $amt, $kind, $args = array(), $partial = false ) {
	global $wpdb;
	$amt = round( (float) $amt, 2 );
	if ( ! $user_id || $amt <= 0 ) return 0;
	$bal = j5rw_credit( $user_id );
	if ( $bal + 0.001 < $amt ) {
		if ( ! $partial ) return false;
		$amt = $bal;
		if ( $amt <= 0 ) return 0;
	}
	$t    = j5rw_table();
	$rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, credit_remaining FROM {$t} WHERE user_id=%d AND credit_remaining>0 AND (expires_gmt IS NULL OR expires_gmt > UTC_TIMESTAMP()) ORDER BY (expires_gmt IS NULL), expires_gmt ASC, id ASC", $user_id ) );
	$left = $amt;
	foreach ( $rows as $r ) {
		if ( $left <= 0 ) break;
		$take = min( $left, (float) $r->credit_remaining );
		$wpdb->query( $wpdb->prepare( "UPDATE {$t} SET credit_remaining = credit_remaining - %f WHERE id=%d", $take, $r->id ) );
		$left = round( $left - $take, 2 );
	}
	j5rw_insert( array( 'user_id' => $user_id, 'kind' => $kind, 'credit' => -$amt, 'order_id' => (int) ( $args['order_id'] ?? 0 ), 'ref' => $args['ref'] ?? '', 'note' => $args['note'] ?? '' ) );
	j5rw_touch( $user_id );
	return $amt;
}

/** Remember this customer is a member (for the members list). */
function j5rw_touch( $user_id ) {
	update_user_meta( $user_id, '_j5rw_member', 1 );
}

/** Expire points and credit whose date has passed. */
function j5rw_expire_run() {
	global $wpdb;
	$t    = j5rw_table();
	$rows = $wpdb->get_results( "SELECT id, user_id, remaining, credit_remaining FROM {$t} WHERE expires_gmt IS NOT NULL AND expires_gmt <= UTC_TIMESTAMP() AND (remaining>0 OR credit_remaining>0) LIMIT 2000" );
	foreach ( $rows as $r ) {
		$wpdb->query( $wpdb->prepare( "UPDATE {$t} SET remaining=0, credit_remaining=0 WHERE id=%d", $r->id ) );
		j5rw_insert( array( 'user_id' => $r->user_id, 'kind' => 'expire', 'points' => -(int) $r->remaining, 'credit' => -(float) $r->credit_remaining, 'ref' => 'row:' . $r->id ) );
	}
	return count( $rows );
}

/** Ledger rows for one customer, newest first. */
function j5rw_ledger( $user_id, $limit = 50 ) {
	global $wpdb;
	return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . j5rw_table() . ' WHERE user_id=%d ORDER BY id DESC LIMIT %d', $user_id, $limit ) );
}

function j5rw_lifetime( $user_id ) {
	global $wpdb;
	$t = j5rw_table();
	$earned   = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COALESCE(SUM(points),0) FROM {$t} WHERE user_id=%d AND points>0 AND kind IN ('earn','action','referral','adjust')", $user_id ) );
	$redeemed = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COALESCE(-SUM(points),0) FROM {$t} WHERE user_id=%d AND points<0 AND kind IN ('redeem','ship','product','convert')", $user_id ) )
		- (int) $wpdb->get_var( $wpdb->prepare( "SELECT COALESCE(SUM(points),0) FROM {$t} WHERE user_id=%d AND points>0 AND kind='return'", $user_id ) );
	return array( 'earned' => $earned, 'redeemed' => max( 0, $redeemed ) );
}

/** Points expiring within $days (soonest first). */
function j5rw_expiring( $user_id, $days = 60 ) {
	global $wpdb;
	return $wpdb->get_results( $wpdb->prepare( 'SELECT remaining AS points, expires_gmt FROM ' . j5rw_table() . ' WHERE user_id=%d AND remaining>0 AND expires_gmt IS NOT NULL AND expires_gmt > UTC_TIMESTAMP() AND expires_gmt <= DATE_ADD(UTC_TIMESTAMP(), INTERVAL %d DAY) ORDER BY expires_gmt ASC LIMIT 10', $user_id, $days ) );
}

/* -------------------------------------------------------------------------
 * 3. Money and points math (pure)
 * ---------------------------------------------------------------------- */

/** Dollar value of $points at the dollars-off rate. */
function j5rw_points_value( $points ) {
	return round( (int) $points / 100 * (float) j5rw_rules()['redeem']['value_per_100'], 2 );
}

/** Points needed for $dollars at the dollars-off rate (rounded up). */
function j5rw_points_for_value( $dollars ) {
	$v = (float) j5rw_rules()['redeem']['value_per_100'];
	return $v > 0 ? (int) ceil( round( (float) $dollars * 100 / $v, 4 ) ) : 0;
}

/**
 * Gift cards never earn (store rule, Dec 2026). Matches the product types the common gift card
 * plugins use and any product in a "gift card(s)" category. Add more with j5rw_is_gift_card.
 * Shipping, tax and fees (card fee included) never earn because only product lines count.
 */
function j5rw_is_gift_card( $product ) {
	if ( ! $product instanceof WC_Product ) return false;
	$parent = $product->get_parent_id() ? wc_get_product( $product->get_parent_id() ) : $product;
	$types  = array( 'gift-card', 'giftcard', 'gift_card', 'pw-gift-card', 'wgm_gift_card', 'yith_gift_card', 'ywgc-gift-card', 'woo_gift_card' );
	$is     = $parent && in_array( $parent->get_type(), $types, true );
	if ( ! $is && $parent ) {
		foreach ( wp_get_post_terms( $parent->get_id(), 'product_cat', array( 'fields' => 'slugs' ) ) as $slug ) {
			if ( preg_match( '/^(e-?)?gift-?cards?$/', (string) $slug ) ) { $is = true; break; }
		}
	}
	return (bool) apply_filters( 'j5rw_is_gift_card', $is, $product );
}

/** Bonus multiplier and flat points per unit for a product on a date. */
function j5rw_bonus_for( $rules, $pid, $vid, $date ) {
	$mult = 1.0;
	$add  = 0.0;
	foreach ( (array) $rules['bonus'] as $b ) {
		$ids = array_map( 'intval', (array) ( $b['wc_product_ids'] ?? array() ) );
		if ( ! in_array( (int) $pid, $ids, true ) && ! ( $vid && in_array( (int) $vid, $ids, true ) ) ) continue;
		if ( ! empty( $b['starts_on'] ) && $date < $b['starts_on'] ) continue;
		if ( ! empty( $b['ends_on'] ) && $date > $b['ends_on'] ) continue;
		if ( 'multiplier' === $b['mode'] ) $mult = max( $mult, (float) $b['value'] );
		else $add += (float) $b['value'];
	}
	return array( $mult, $add );
}

/**
 * Points for a set of lines.
 * @param array  $rules  j5rw_rules()
 * @param array  $lines  key => array( pid, vid, qty, subtotal, total, discounted )
 * @param string $date   Y-m-d
 * @param float  $tier_mult
 * @return array( 'points' => int, 'lines' => key => float )
 */
function j5rw_points_for_lines( $rules, $lines, $date, $tier_mult = 1.0 ) {
	$ppd   = (float) $rules['earn']['points_per_dollar'];
	$after = 'before_discounts' !== $rules['earn']['count_on'];
	$out   = array();
	$sum   = 0.0;
	foreach ( $lines as $k => $l ) {
		$pts = 0.0;
		$no  = $rules['rules']['no_earn_wc_product_ids'];
		$skip = in_array( (int) $l['pid'], $no, true ) || ( ! empty( $l['vid'] ) && in_array( (int) $l['vid'], $no, true ) )
			|| ( empty( $rules['rules']['earn_on_discounted'] ) && ! empty( $l['discounted'] ) )
			|| ! empty( $l['gift'] ); // gift cards never earn
		if ( ! $skip ) {
			list( $mult, $add ) = j5rw_bonus_for( $rules, $l['pid'], $l['vid'] ?? 0, $date );
			$base = $ppd * max( 0, (float) ( $after ? $l['total'] : $l['subtotal'] ) );
			$pts  = ( $base * $mult + $add * max( 0, (int) $l['qty'] ) ) * max( 0, (float) $tier_mult );
		}
		$out[ $k ] = $pts;
		$sum      += $pts;
	}
	return array( 'points' => (int) floor( $sum + 1e-9 ), 'lines' => $out );
}

/* -------------------------------------------------------------------------
 * 4. Tiers
 * ---------------------------------------------------------------------- */

function j5rw_levels() {
	return j5rw_rules()['tiers']['levels'];
}

function j5rw_level( $key ) {
	foreach ( j5rw_levels() as $l ) { if ( (string) $l['key'] === (string) $key ) return $l; }
	return null;
}

function j5rw_level_rank( $key ) {
	foreach ( j5rw_levels() as $i => $l ) { if ( (string) $l['key'] === (string) $key ) return $i; }
	return -1;
}

/** Highest level whose threshold $value reaches. */
function j5rw_level_for_value( $value ) {
	$hit = null;
	foreach ( j5rw_levels() as $l ) {
		if ( (float) $value + 1e-9 >= (float) ( $l['threshold'] ?? 0 ) ) $hit = $l;
	}
	return $hit;
}

/** Spend (or order count) that counts toward a tier. */
function j5rw_tier_value( $user_id ) {
	if ( ! $user_id || ! function_exists( 'wc_get_orders' ) ) return 0;
	$t      = j5rw_rules()['tiers'];
	$args   = array( 'customer_id' => $user_id, 'status' => j5rw_award_statuses(), 'limit' => -1, 'type' => 'shop_order' );
	$months = (int) $t['period_months'];
	if ( $months > 0 ) $args['date_created'] = '>' . strtotime( '-' . $months . ' months' );
	$orders = wc_get_orders( $args );
	if ( 'orders' === $t['basis'] ) return count( $orders );
	$sum = 0.0;
	foreach ( $orders as $o ) {
		$items = 0.0;
		foreach ( $o->get_items() as $it ) $items += (float) $it->get_total();
		$refunded = 0.0;
		foreach ( $o->get_refunds() as $r ) {
			foreach ( $r->get_items() as $ri ) $refunded += abs( (float) $ri->get_total() );
		}
		$sum += max( 0, $items - $refunded );
	}
	return round( $sum, 2 );
}

/** Work out and store the customer's tier. */
function j5rw_recalc_tier( $user_id ) {
	if ( ! $user_id ) return null;
	$value = j5rw_tier_value( $user_id );
	$lvl   = j5rw_level_for_value( $value );
	update_user_meta( $user_id, '_j5rw_tier', $lvl ? (string) $lvl['key'] : '' );
	update_user_meta( $user_id, '_j5rw_tier_value', $value );
	return $lvl;
}

/** Customer's tier (stored; worked out when missing). */
function j5rw_user_tier( $user_id ) {
	if ( ! $user_id || ! j5rw_levels() ) return null;
	$key = get_user_meta( $user_id, '_j5rw_tier', true );
	if ( '' === $key || false === $key ) return j5rw_recalc_tier( $user_id );
	return j5rw_level( $key ) ?: j5rw_level_for_value( (float) get_user_meta( $user_id, '_j5rw_tier_value', true ) );
}

/** For deals early access: is the customer in tier $key or higher? */
function j5rw_user_reaches_tier( $user_id, $key ) {
	if ( ! $user_id || ! j5rw_enabled() ) return false;
	$need = j5rw_level_rank( $key );
	if ( $need < 0 ) return false;
	$mine = j5rw_user_tier( $user_id );
	return $mine && j5rw_level_rank( $mine['key'] ) >= $need;
}

function j5rw_tier_mult( $user_id ) {
	$t = j5rw_user_tier( $user_id );
	return $t && isset( $t['earn_mult'] ) ? max( 0, (float) $t['earn_mult'] ) : 1.0;
}

/** Next level and what it needs. */
function j5rw_next_tier( $user_id ) {
	$mine = j5rw_user_tier( $user_id );
	$rank = $mine ? j5rw_level_rank( $mine['key'] ) : -1;
	$lv   = j5rw_levels();
	if ( ! isset( $lv[ $rank + 1 ] ) ) return null;
	$next  = $lv[ $rank + 1 ];
	$value = (float) get_user_meta( $user_id, '_j5rw_tier_value', true );
	return array( 'level' => $next, 'needs' => max( 0, (float) $next['threshold'] - $value ), 'basis' => j5rw_rules()['tiers']['basis'] );
}

/* -------------------------------------------------------------------------
 * 5. Members (report shape, contract 5)
 * ---------------------------------------------------------------------- */

function j5rw_member_row( $user_id ) {
	$u    = get_userdata( $user_id );
	$life = j5rw_lifetime( $user_id );
	$tier = j5rw_user_tier( $user_id );
	$last = '';
	if ( function_exists( 'wc_get_orders' ) ) {
		$o = wc_get_orders( array( 'customer_id' => $user_id, 'limit' => 1, 'orderby' => 'date', 'order' => 'DESC', 'type' => 'shop_order' ) );
		if ( $o && $o[0]->get_date_created() ) $last = $o[0]->get_date_created()->date_i18n( 'Y-m-d' );
	}
	return array(
		'customer_id'       => (int) $user_id,
		'email'             => $u ? (string) $u->user_email : '',
		'name'              => $u ? trim( (string) $u->display_name ) : '',
		'points'            => j5rw_points( $user_id ),
		'credit'            => number_format( j5rw_credit( $user_id ), 2, '.', '' ),
		'tier_key'          => $tier ? (string) $tier['key'] : null,
		'lifetime_earned'   => $life['earned'],
		'lifetime_redeemed' => $life['redeemed'],
		'last_order_on'     => $last ?: null,
	);
}

require_once __DIR__ . '/j5-rewards-orders.php';
require_once __DIR__ . '/j5-rewards-actions.php'; // ADDENDUM_2: actions list (account, first order, reviews, referral, newsletter, milestones, anniversary)
require_once __DIR__ . '/j5-rewards-cart.php';
require_once __DIR__ . '/j5-rewards-account.php';
require_once __DIR__ . '/j5-rewards-perks.php'; // ADDENDUM_1: birthday, ship upgrade, member coupon
