<?php
/**
 * J5 Rewards: orders, actions, reporting (WC_REWARDS_CONTRACT_1 sections 2 and 5).
 * See j5-rewards.php for the overview and store decisions.
 *
 * Order meta written here
 *   _j5rw_pending   {"points":289,"lines":{item_id:pts}}  worked out at checkout
 *   _j5rw_awarded   points added (once, at the award status)
 *   _j5rw_used      {"points":500,"ship_points":0,"product_points":0,"credit":"0.00"}
 *   _j5rw_taken     {item_id:pts} points already taken back by refunds
 *   _j5rw_returned  1 once used points / credit went back (full refund or cancel)
 *   _j5_rewards     report for DP (key from the rules feed's order_meta)
 *
 * @package j5-theme
 */

if ( ! defined( 'ABSPATH' ) ) exit;

/* -------------------------------------------------------------------------
 * 1. Earning
 * ---------------------------------------------------------------------- */

/** Order lines in points-math form. */
function j5rw_order_lines( $order ) {
	$lines = array();
	foreach ( $order->get_items() as $id => $it ) {
		$discounted = (float) $it->get_subtotal() > (float) $it->get_total() + 0.004
			|| '' !== (string) $it->get_meta( '_j5_deal_id' ) || '' !== (string) $it->get_meta( '_j5_bundle_id' ) || '' !== (string) $it->get_meta( '_j5_reward_key' );
		$lines[ $id ] = array(
			'pid'        => (int) $it->get_product_id(),
			'vid'        => (int) $it->get_variation_id(),
			'qty'        => (int) $it->get_quantity(),
			'subtotal'   => (float) $it->get_subtotal(),
			'total'      => (float) $it->get_total(),
			'discounted' => $discounted,
		);
	}
	return $lines;
}

/** Points this order will earn (tier at this moment). */
function j5rw_compute_order_points( $order ) {
	$uid = (int) $order->get_customer_id();
	if ( ! $uid || ! j5rw_enabled() ) return array( 'points' => 0, 'lines' => array() );
	$date = $order->get_date_created() ? $order->get_date_created()->date_i18n( 'Y-m-d' ) : wp_date( 'Y-m-d' );
	return j5rw_points_for_lines( j5rw_rules(), j5rw_order_lines( $order ), $date, j5rw_tier_mult( $uid ) );
}

/** At checkout: work out the points and spend what the customer used. */
add_action( 'woocommerce_checkout_order_processed', function ( $order_id, $posted, $order ) {
	if ( ! $order instanceof WC_Order ) $order = wc_get_order( $order_id );
	$uid = (int) $order->get_customer_id();
	if ( ! $uid || ! j5rw_enabled() ) return;
	$calc = j5rw_compute_order_points( $order );
	$order->update_meta_data( '_j5rw_pending', wp_json_encode( $calc ) );

	$used = function_exists( 'j5rw_cart_usage' ) ? j5rw_cart_usage() : array();
	$out  = array( 'points' => 0, 'ship_points' => 0, 'product_points' => 0, 'credit' => '0.00' );
	if ( ! empty( $used['points'] ) && j5rw_spend_points( $uid, $used['points'], 'redeem', array( 'order_id' => $order_id, 'note' => 'Order #' . $order->get_order_number() ), true ) ) $out['points'] = (int) $used['points'];
	if ( ! empty( $used['ship_points'] ) && j5rw_spend_points( $uid, $used['ship_points'], 'ship', array( 'order_id' => $order_id, 'note' => 'Order #' . $order->get_order_number() ), true ) ) $out['ship_points'] = (int) $used['ship_points'];
	foreach ( $order->get_items() as $it ) {
		$p = (int) $it->get_meta( '_j5_reward_points' );
		if ( $p > 0 && j5rw_spend_points( $uid, $p, 'product', array( 'order_id' => $order_id, 'ref' => (string) $it->get_meta( '_j5_reward_key' ), 'note' => $it->get_name() ), true ) ) $out['product_points'] += $p;
	}
	if ( ! empty( $used['credit'] ) ) {
		$c = j5rw_use_credit( $uid, $used['credit'], 'credit_use', array( 'order_id' => $order_id, 'note' => 'Order #' . $order->get_order_number() ), true );
		$out['credit'] = number_format( (float) $c, 2, '.', '' );
	}
	$order->update_meta_data( '_j5rw_used', wp_json_encode( $out ) );
	j5rw_write_report( $order, 0 );
	$order->save();
	if ( function_exists( 'WC' ) && WC()->session ) WC()->session->set( 'j5rw', null );
}, 20, 3 );

/** Award at the award status (once). Also covers orders made outside checkout. */
add_action( 'woocommerce_order_status_changed', function ( $order_id, $from, $to, $order ) {
	if ( ! $order instanceof WC_Order ) $order = wc_get_order( $order_id );
	if ( ! $order || ! j5rw_enabled() ) return;
	$uid = (int) $order->get_customer_id();
	if ( ! $uid ) return;

	if ( in_array( $to, array( 'cancelled', 'refunded', 'failed' ), true ) ) {
		j5rw_return_used( $order );
		if ( 'refunded' === $to ) j5rw_take_back( $order, null );
		return;
	}
	if ( ! in_array( $to, j5rw_award_statuses(), true ) || '' !== (string) $order->get_meta( '_j5rw_awarded' ) ) return;

	$pending = json_decode( (string) $order->get_meta( '_j5rw_pending' ), true );
	if ( ! is_array( $pending ) ) $pending = j5rw_compute_order_points( $order );
	$pts = max( 0, (int) $pending['points'] );
	$order->update_meta_data( '_j5rw_awarded', $pts );
	$order->update_meta_data( '_j5rw_line_pts', wp_json_encode( $pending['lines'] ?? array() ) );
	if ( $pts > 0 ) j5rw_add_points( $uid, $pts, 'earn', array( 'order_id' => $order_id, 'note' => 'Order #' . $order->get_order_number() ) );
	j5rw_recalc_tier( $uid );
	j5rw_maybe_pay_referral( $uid, $order );
	j5rw_write_report( $order, $pts );
	$order->save();
}, 20, 4 );

/** Partial refund: take back what the refunded lines earned. */
add_action( 'woocommerce_order_refunded', function ( $order_id, $refund_id ) {
	$order  = wc_get_order( $order_id );
	$refund = wc_get_order( $refund_id );
	if ( ! $order || ! $refund || ! (int) $order->get_customer_id() ) return;
	j5rw_take_back( $order, $refund );
}, 20, 2 );

/**
 * Take back points for refunded lines. $refund null = everything still held.
 * Before the award the pending points shrink instead.
 */
function j5rw_take_back( $order, $refund ) {
	$uid     = (int) $order->get_customer_id();
	$awarded = '' !== (string) $order->get_meta( '_j5rw_awarded' );
	$src     = json_decode( (string) $order->get_meta( $awarded ? '_j5rw_line_pts' : '_j5rw_pending' ), true );
	$lines   = $awarded ? (array) $src : (array) ( $src['lines'] ?? array() );
	$taken   = (array) json_decode( (string) $order->get_meta( '_j5rw_taken' ), true );
	$back    = 0.0;
	foreach ( $order->get_items() as $id => $it ) {
		$earned = (float) ( $lines[ $id ] ?? 0 );
		if ( $earned <= 0 ) continue;
		$left = $earned - (float) ( $taken[ $id ] ?? 0 );
		if ( $left <= 0 ) continue;
		if ( null === $refund ) {
			$share = $left;
		} else {
			$share = 0.0;
			foreach ( $refund->get_items() as $ri ) {
				if ( (int) $ri->get_meta( '_refunded_item_id' ) !== (int) $id ) continue;
				$q = abs( (int) $ri->get_quantity() );
				$share = $q > 0 && $it->get_quantity() > 0
					? $earned * $q / (int) $it->get_quantity()
					: ( (float) $it->get_total() > 0 ? $earned * abs( (float) $ri->get_total() ) / (float) $it->get_total() : 0 );
			}
			$share = min( $left, $share );
		}
		if ( $share <= 0 ) continue;
		$taken[ $id ] = (float) ( $taken[ $id ] ?? 0 ) + $share;
		$back        += $share;
	}
	$order->update_meta_data( '_j5rw_taken', wp_json_encode( $taken ) );
	$n = (int) floor( $back + 1e-9 );
	if ( $n > 0 ) {
		if ( $awarded ) {
			j5rw_spend_points( $uid, $n, 'refund', array( 'order_id' => $order->get_id(), 'note' => 'Refund on order #' . $order->get_order_number() ), true );
		} else {
			$p = json_decode( (string) $order->get_meta( '_j5rw_pending' ), true );
			if ( is_array( $p ) ) { $p['points'] = max( 0, (int) $p['points'] - $n ); $order->update_meta_data( '_j5rw_pending', wp_json_encode( $p ) ); }
		}
	}
	j5rw_write_report( $order, null );
	$order->save();
}

/** Full refund or cancel: points and credit the order used go back (once). */
function j5rw_return_used( $order ) {
	if ( '' !== (string) $order->get_meta( '_j5rw_returned' ) ) return;
	$uid  = (int) $order->get_customer_id();
	$used = json_decode( (string) $order->get_meta( '_j5rw_used' ), true );
	if ( ! $uid || ! is_array( $used ) ) return;
	$pts = (int) ( $used['points'] ?? 0 ) + (int) ( $used['ship_points'] ?? 0 ) + (int) ( $used['product_points'] ?? 0 );
	$note = 'Order #' . $order->get_order_number() . ' ' . $order->get_status();
	if ( $pts > 0 ) j5rw_add_points( $uid, $pts, 'return', array( 'order_id' => $order->get_id(), 'note' => $note, 'expire_months' => j5rw_rules()['earn']['expire_months'] ) );
	if ( (float) ( $used['credit'] ?? 0 ) > 0 ) j5rw_add_credit( $uid, (float) $used['credit'], 'return', array( 'order_id' => $order->get_id(), 'note' => $note ) );
	$order->update_meta_data( '_j5rw_returned', 1 );
	$order->save();
}

/** _j5_rewards on the order: balances after it (contract 5). $earned null = keep the stored value. */
function j5rw_write_report( $order, $earned ) {
	$uid = (int) $order->get_customer_id();
	if ( ! $uid ) return;
	$key  = j5rw_rules()['order_meta'];
	$prev = json_decode( (string) $order->get_meta( $key ), true );
	$used = (array) json_decode( (string) $order->get_meta( '_j5rw_used' ), true );
	$row  = j5rw_member_row( $uid );
	$out  = array(
		'customer_id' => $uid, 'email' => $row['email'], 'name' => $row['name'],
		'earned'      => null === $earned ? (int) ( $prev['earned'] ?? 0 ) : (int) $earned,
		'redeemed'    => (int) ( $used['points'] ?? 0 ) + (int) ( $used['ship_points'] ?? 0 ) + (int) ( $used['product_points'] ?? 0 ),
		'credit_used' => number_format( (float) ( $used['credit'] ?? 0 ), 2, '.', '' ),
	) + array_diff_key( $row, array( 'customer_id' => 1, 'email' => 1, 'name' => 1 ) );
	// ADDENDUM_1 section 5: only when they apply to this order.
	if ( '' !== (string) $order->get_meta( '_j5rw_mc_pct' ) ) $out['coupon_pct_used'] = (string) $order->get_meta( '_j5rw_mc_pct' );
	foreach ( $order->get_items( 'shipping' ) as $sh ) {
		if ( '1' === (string) $sh->get_meta( '_j5_rewards_ship_upgrade' ) ) { $out['ship_upgrade_used'] = true; break; }
	}
	$order->update_meta_data( $key, wp_json_encode( $out ) );
}

/* -------------------------------------------------------------------------
 * 2. Actions: account, review, referral
 * ---------------------------------------------------------------------- */

function j5rw_action( $name ) {
	$a = j5rw_rules()['actions'][ $name ] ?? null;
	return is_array( $a ) && ! empty( $a['on'] ) && (int) ( $a['points'] ?? 0 ) > 0 ? $a : null;
}

add_action( 'user_register', function ( $user_id ) {
	// Referral cookie -> who referred this customer.
	if ( ! empty( $_COOKIE['j5rw_ref'] ) ) {
		$code = sanitize_key( wp_unslash( $_COOKIE['j5rw_ref'] ) );
		$ref  = get_users( array( 'meta_key' => '_j5rw_ref', 'meta_value' => $code, 'number' => 1, 'fields' => 'ID' ) );
		if ( $ref && (int) $ref[0] !== (int) $user_id ) update_user_meta( $user_id, '_j5rw_referred_by', (int) $ref[0] );
	}
	if ( ! j5rw_enabled() || ! ( $a = j5rw_action( 'account' ) ) || get_user_meta( $user_id, '_j5rw_account_done', true ) ) return;
	update_user_meta( $user_id, '_j5rw_account_done', 1 );
	j5rw_add_points( $user_id, (int) $a['points'], 'action', array( 'ref' => 'account', 'note' => 'Account created' ) );
}, 20 );

/** Approved review of a product the customer bought: once per product. */
function j5rw_maybe_review_points( $comment ) {
	$comment = get_comment( $comment );
	if ( ! $comment || '1' !== (string) $comment->comment_approved || ! (int) $comment->user_id || ! j5rw_enabled() ) return;
	if ( 'product' !== get_post_type( $comment->comment_post_ID ) || ( $comment->comment_type && 'review' !== $comment->comment_type ) ) return;
	$a = j5rw_action( 'review' );
	if ( ! $a ) return;
	$uid  = (int) $comment->user_id;
	$pid  = (int) $comment->comment_post_ID;
	$done = (array) get_user_meta( $uid, '_j5rw_reviewed', true );
	if ( in_array( $pid, $done, true ) ) return;
	if ( (int) ( $a['limit'] ?? 0 ) > 0 && count( $done ) >= (int) $a['limit'] ) return;
	$u = get_userdata( $uid );
	if ( ! function_exists( 'wc_customer_bought_product' ) || ! wc_customer_bought_product( $u ? $u->user_email : '', $uid, $pid ) ) return;
	$done[] = $pid;
	update_user_meta( $uid, '_j5rw_reviewed', array_values( array_unique( array_map( 'intval', $done ) ) ) );
	j5rw_add_points( $uid, (int) $a['points'], 'action', array( 'ref' => 'review:' . $pid, 'note' => 'Review: ' . get_the_title( $pid ) ) );
}
add_action( 'comment_post', function ( $id, $approved ) { if ( 1 === $approved || '1' === $approved ) j5rw_maybe_review_points( $id ); }, 20, 2 );
add_action( 'transition_comment_status', function ( $new, $old, $comment ) { if ( 'approved' === $new ) j5rw_maybe_review_points( $comment ); }, 20, 3 );

/** Share link code (created on first use). */
function j5rw_ref_code( $user_id ) {
	$c = (string) get_user_meta( $user_id, '_j5rw_ref', true );
	if ( '' === $c ) {
		$c = strtolower( wp_generate_password( 8, false, false ) );
		update_user_meta( $user_id, '_j5rw_ref', $c );
	}
	return $c;
}
function j5rw_ref_link( $user_id ) {
	return add_query_arg( 'j5ref', j5rw_ref_code( $user_id ), home_url( '/' ) );
}

add_action( 'init', function () {
	if ( empty( $_GET['j5ref'] ) || is_user_logged_in() ) return;
	$code = sanitize_key( wp_unslash( $_GET['j5ref'] ) );
	if ( strlen( $code ) < 6 || headers_sent() ) return;
	setcookie( 'j5rw_ref', $code, array( 'expires' => time() + 30 * DAY_IN_SECONDS, 'path' => COOKIEPATH ?: '/', 'secure' => is_ssl(), 'httponly' => true, 'samesite' => 'Lax' ) );
} );

/** A referred customer's first order reaching the award point pays the referrer. */
function j5rw_maybe_pay_referral( $uid, $order ) {
	$a   = j5rw_action( 'referral' );
	$ref = (int) get_user_meta( $uid, '_j5rw_referred_by', true );
	if ( ! $a || ! $ref || get_user_meta( $uid, '_j5rw_referral_paid', true ) ) return;
	$count = (int) get_user_meta( $ref, '_j5rw_referrals_paid', true );
	update_user_meta( $uid, '_j5rw_referral_paid', 1 );
	if ( (int) ( $a['limit'] ?? 0 ) > 0 && $count >= (int) $a['limit'] ) return;
	update_user_meta( $ref, '_j5rw_referrals_paid', $count + 1 );
	j5rw_add_points( $ref, (int) $a['points'], 'referral', array( 'order_id' => $order->get_id(), 'ref' => 'user:' . $uid, 'note' => 'Referral' ) );
}

/* -------------------------------------------------------------------------
 * 3. Routes back to DP
 * ---------------------------------------------------------------------- */

add_action( 'rest_api_init', function () {
	register_rest_route( 'j5/v1', '/rewards/members', array(
		'methods' => 'GET', 'permission_callback' => 'j5_hub_defs_permission',
		'callback' => function () {
			$ids = get_users( array( 'meta_key' => '_j5rw_member', 'fields' => 'ID', 'number' => -1 ) );
			$out = array();
			foreach ( $ids as $id ) $out[] = j5rw_member_row( (int) $id );
			return rest_ensure_response( array( 'members' => $out ) );
		},
	) );
	register_rest_route( 'j5/v1', '/rewards/adjust', array(
		'methods' => 'POST', 'permission_callback' => 'j5_hub_defs_permission',
		'callback' => 'j5rw_adjust',
	) );
} );

function j5rw_adjust( WP_REST_Request $r ) {
	$b   = (array) $r->get_json_params();
	$uid = (int) ( $b['customer_id'] ?? 0 );
	if ( ! $uid || ! get_userdata( $uid ) ) return new WP_REST_Response( array( 'ok' => false, 'error' => 'Unknown customer_id.' ), 404 );
	$pts  = (int) ( $b['points'] ?? 0 );
	$cred = round( (float) ( $b['credit'] ?? 0 ), 2 );
	$note = sanitize_text_field( (string) ( $b['note'] ?? '' ) );
	$args = array( 'note' => '' !== $note ? $note : 'Adjustment', 'ref' => 'dp' );
	if ( $pts > 0 ) j5rw_add_points( $uid, $pts, 'adjust', $args );
	if ( $pts < 0 ) j5rw_spend_points( $uid, -$pts, 'adjust', $args, true ); // never below zero
	if ( $cred > 0 ) j5rw_add_credit( $uid, $cred, 'adjust', $args );
	if ( $cred < 0 ) j5rw_use_credit( $uid, -$cred, 'adjust', $args, true );
	j5rw_touch( $uid );
	return rest_ensure_response( j5rw_member_row( $uid ) );
}

/* -------------------------------------------------------------------------
 * 4. Daily: expire, re-tier
 * ---------------------------------------------------------------------- */

add_action( 'init', function () {
	if ( ! wp_next_scheduled( 'j5rw_daily' ) ) wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'j5rw_daily' );
} );

add_action( 'j5rw_daily', function () {
	j5rw_expire_run();
	if ( ! j5rw_levels() ) return;
	foreach ( get_users( array( 'meta_key' => '_j5rw_member', 'fields' => 'ID', 'number' => -1 ) ) as $id ) {
		j5rw_recalc_tier( (int) $id );
	}
} );
