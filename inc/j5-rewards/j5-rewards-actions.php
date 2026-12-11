<?php
/**
 * J5 Rewards: points for actions (WC_REWARDS_CONTRACT_ADDENDUM_2, 2026-12-10).
 *
 * actions is a LIST of the rows switched on in DP: {key, type, points, ...}. A type not in the
 * list earns nothing. Every award is written to the ledger with ref "action:<type>[:<detail>]"
 * (never the DP key), and an award only pays when that ref isn't already in the customer's
 * ledger, so removing a row in DP and adding it back never pays twice.
 *
 *   account          once, when the account is created
 *   first_order      once, when the customer's first order reaches the award status; not paid
 *                    when they already had an order at that point; taken back on a full refund
 *   review           once per product, approved review of a product they bought
 *   review_photo     once per product, approved review with at least one photo (on top of review)
 *   referral         referrer, when the referred customer's first order reaches the award status,
 *                    up to limit per referrer (0 = no limit); share link ?j5ref=CODE
 *   birthday         j5-rewards-perks.php (ADDENDUM_1 section 2)
 *   newsletter       once, when a signed in customer opts in (checkbox at registration, checkout,
 *                    or My Account > Account Details); unsubscribing doesn't take it back
 *   order_milestone  once per order_number, when the count of orders at the award status (not
 *                    cancelled or refunded) reaches it; a customer already past it never gets it
 *   anniversary      daily job, on the month and day the account was created, from year one
 *
 * Action points are never multiplied (tier or bonus rules) and expire by earn.expire_months.
 * Program off: nothing pays.
 *
 * Review photos: signed in reviewers can attach up to 3 photos (JPG, PNG or WebP, 8 MB each).
 * They go to the media library (attached to the product) and show under the review once it is
 * approved. Comment meta j5_review_photos = attachment ids.
 *
 * Newsletter: the store records the opt-in (user meta _j5_newsletter = 1, _j5_newsletter_on)
 * and fires do_action( 'j5_newsletter_opt_in', $user_id ) / 'j5_newsletter_opt_out'. A mailing
 * tool integration can hook those, or call do_action( 'j5_newsletter_opt_in', $user_id ) itself
 * when someone signs up through it.
 *
 * @package j5-theme
 */

if ( ! defined( 'ABSPATH' ) ) exit;

/* -------------------------------------------------------------------------
 * 1. Reading the list
 * ---------------------------------------------------------------------- */

function j5rw_action_types() {
	return array( 'account', 'first_order', 'review', 'review_photo', 'referral', 'birthday', 'newsletter', 'order_milestone', 'anniversary' );
}

/** The rows that are on, normalized. Accepts the pre-addendum object shape too. */
function j5rw_actions() {
	$raw = j5rw_rules()['actions'];
	$out = array();
	if ( $raw && array_keys( $raw ) !== range( 0, count( $raw ) - 1 ) ) { // old shape {type: {on, points}}
		foreach ( $raw as $type => $a ) {
			if ( is_array( $a ) && ! empty( $a['on'] ) ) $out[] = array_merge( $a, array( 'type' => $type, 'key' => $type ) );
		}
	} else {
		foreach ( (array) $raw as $a ) { if ( is_array( $a ) && ! empty( $a['type'] ) ) $out[] = $a; }
	}
	$clean = array();
	foreach ( $out as $a ) {
		if ( ! in_array( $a['type'], j5rw_action_types(), true ) || (int) ( $a['points'] ?? 0 ) <= 0 ) continue;
		$a['points'] = (int) $a['points'];
		$clean[]     = $a;
	}
	return $clean;
}

/** First row of a type, or null. */
function j5rw_action( $type ) {
	foreach ( j5rw_actions() as $a ) { if ( $a['type'] === $type ) return $a; }
	return null;
}

function j5rw_actions_of_type( $type ) {
	return array_values( array_filter( j5rw_actions(), function ( $a ) use ( $type ) { return $a['type'] === $type; } ) );
}

/** Has this customer already been paid for this ref? */
function j5rw_has_ref( $user_id, $ref ) {
	global $wpdb;
	return (bool) $wpdb->get_var( $wpdb->prepare( 'SELECT 1 FROM ' . j5rw_table() . ' WHERE user_id=%d AND ref=%s LIMIT 1', $user_id, $ref ) );
}

/** Pay an action once (ref decides "once"). Returns points paid. */
function j5rw_pay_action( $user_id, $type, $detail, $points, $note, $args = array() ) {
	if ( ! $user_id || ! j5rw_enabled() || (int) $points <= 0 ) return 0;
	$ref = 'action:' . $type . ( '' !== (string) $detail ? ':' . $detail : '' );
	if ( j5rw_has_ref( $user_id, $ref ) ) return 0;
	j5rw_add_points( $user_id, (int) $points, 'referral' === $type ? 'referral' : 'action', array_merge( $args, array( 'ref' => $ref, 'note' => $note ) ) );
	return (int) $points;
}

/** Orders of a customer at the award status (or later refunded), newest first. */
function j5rw_customer_award_orders( $user_id, $include_refunded = false ) {
	$st = j5rw_award_statuses();
	if ( $include_refunded ) $st[] = 'refunded';
	return wc_get_orders( array( 'customer_id' => $user_id, 'status' => $st, 'limit' => -1, 'type' => 'shop_order', 'return' => 'ids' ) );
}

/* -------------------------------------------------------------------------
 * 2. Account
 * ---------------------------------------------------------------------- */

add_action( 'user_register', function ( $user_id ) {
	// Referral cookie -> who referred this customer.
	if ( ! empty( $_COOKIE['j5rw_ref'] ) ) {
		$code = sanitize_key( wp_unslash( $_COOKIE['j5rw_ref'] ) );
		$ref  = get_users( array( 'meta_key' => '_j5rw_ref', 'meta_value' => $code, 'number' => 1, 'fields' => 'ID' ) );
		if ( $ref && (int) $ref[0] !== (int) $user_id ) update_user_meta( $user_id, '_j5rw_referred_by', (int) $ref[0] );
	}
	if ( $a = j5rw_action( 'account' ) ) j5rw_pay_action( $user_id, 'account', '', $a['points'], 'Account created' );
}, 20 );

/* -------------------------------------------------------------------------
 * 2b. Referral share link (?j5ref=CODE sets a 30 day cookie; read at user_register above)
 * ---------------------------------------------------------------------- */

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

/* -------------------------------------------------------------------------
 * 3. Orders: first order, milestones, referral
 * ---------------------------------------------------------------------- */

add_action( 'j5rw_order_awarded', function ( $uid, $order ) {
	$others = array_diff( array_map( 'intval', j5rw_customer_award_orders( $uid, true ) ), array( (int) $order->get_id() ) );
	$first  = ! $others;

	if ( $first && ( $a = j5rw_action( 'first_order' ) ) ) {
		$paid = j5rw_pay_action( $uid, 'first_order', '', $a['points'], 'First order bonus', array( 'order_id' => $order->get_id() ) );
		if ( $paid ) { $order->update_meta_data( '_j5rw_first_order_pts', $paid ); $order->save(); }
	}

	$count = count( array_diff( array_map( 'intval', j5rw_customer_award_orders( $uid, false ) ), array() ) );
	foreach ( j5rw_actions_of_type( 'order_milestone' ) as $m ) {
		$n = (int) ( $m['order_number'] ?? 0 );
		if ( $n > 0 && $count === $n ) {
			j5rw_pay_action( $uid, 'order_milestone', (string) $n, $m['points'], j5rw_ordinal( $n ) . ' order bonus', array( 'order_id' => $order->get_id() ) );
		}
	}

	// Referral: the referred customer's first order pays the referrer.
	$ref = (int) get_user_meta( $uid, '_j5rw_referred_by', true );
	$a   = j5rw_action( 'referral' );
	if ( $first && $ref && $a && ! j5rw_has_ref( $ref, 'action:referral:' . $uid ) ) {
		global $wpdb;
		$done  = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . j5rw_table() . " WHERE user_id=%d AND ref LIKE 'action:referral:%%'", $ref ) );
		$limit = (int) ( $a['limit'] ?? 0 );
		if ( 0 === $limit || $done < $limit ) {
			j5rw_pay_action( $ref, 'referral', (string) $uid, $a['points'], 'Referral', array( 'order_id' => $order->get_id() ) );
		}
	}
}, 10, 2 );

/** Full refund of the first order takes its bonus back (the ref stays, so it never pays again). */
add_action( 'j5rw_order_reversed', function ( $uid, $order, $to ) {
	if ( 'refunded' !== $to ) return;
	$pts = (int) $order->get_meta( '_j5rw_first_order_pts' );
	if ( $pts <= 0 || '' !== (string) $order->get_meta( '_j5rw_first_order_back' ) ) return;
	j5rw_spend_points( $uid, $pts, 'refund', array( 'order_id' => $order->get_id(), 'note' => 'First order bonus (order refunded)' ), true );
	$order->update_meta_data( '_j5rw_first_order_back', 1 );
	$order->save();
}, 10, 3 );

function j5rw_ordinal( $n ) {
	$n = (int) $n;
	$s = array( 'th', 'st', 'nd', 'rd' );
	$v = $n % 100;
	return $n . ( $s[ ( $v - 20 ) % 10 ] ?? $s[ $v ] ?? $s[0] );
}

/* -------------------------------------------------------------------------
 * 4. Reviews (+ photo upload)
 * ---------------------------------------------------------------------- */

function j5rw_maybe_review_points( $comment ) {
	$comment = get_comment( $comment );
	if ( ! $comment || '1' !== (string) $comment->comment_approved || ! (int) $comment->user_id ) return;
	if ( 'product' !== get_post_type( $comment->comment_post_ID ) || ( $comment->comment_type && 'review' !== $comment->comment_type ) ) return;
	$uid = (int) $comment->user_id;
	$pid = (int) $comment->comment_post_ID;
	$u   = get_userdata( $uid );
	if ( ! function_exists( 'wc_customer_bought_product' ) || ! wc_customer_bought_product( $u ? $u->user_email : '', $uid, $pid ) ) return;
	$title = get_the_title( $pid );
	if ( $a = j5rw_action( 'review' ) ) j5rw_pay_action( $uid, 'review', (string) $pid, $a['points'], 'Review: ' . $title );
	if ( ( $a = j5rw_action( 'review_photo' ) ) && get_comment_meta( $comment->comment_ID, 'j5_review_photos', true ) ) {
		j5rw_pay_action( $uid, 'review_photo', (string) $pid, $a['points'], 'Review photo: ' . $title );
	}
}
add_action( 'comment_post', function ( $id, $approved ) { if ( 1 === $approved || '1' === $approved ) j5rw_maybe_review_points( $id ); }, 20, 2 );
add_action( 'transition_comment_status', function ( $new, $old, $comment ) { if ( 'approved' === $new ) j5rw_maybe_review_points( $comment ); }, 20, 3 );

/** Photo field on the product review form (signed in reviewers). */
add_action( 'comment_form_logged_in_after', function () {
	if ( ! function_exists( 'is_product' ) || ! is_product() ) return;
	$a = j5rw_action( 'review_photo' );
	echo '<p class="comment-form-j5-photos"><label for="j5_review_photos">Add Photos <span class="j5rw-hint">(up to 3, JPG, PNG or WebP' . ( $a && j5rw_enabled() ? ', earns ' . esc_html( number_format_i18n( $a['points'] ) ) . ' points' : '' ) . ')</span></label>'
		. '<input type="file" id="j5_review_photos" name="j5_review_photos[]" accept="image/jpeg,image/png,image/webp" multiple></p>';
	echo '<script>(function(){var f=document.getElementById("commentform");if(f){f.setAttribute("enctype","multipart/form-data");}})();</script>';
} );

/** Save photos with the review (before the points hook reads them). */
add_action( 'comment_post', function ( $comment_id ) {
	if ( ! is_user_logged_in() || empty( $_FILES['j5_review_photos']['name'] ) || ! is_array( $_FILES['j5_review_photos']['name'] ) ) return;
	$c = get_comment( $comment_id );
	if ( ! $c || 'product' !== get_post_type( $c->comment_post_ID ) || (int) $c->user_id !== get_current_user_id() ) return;
	require_once ABSPATH . 'wp-admin/includes/file.php';
	require_once ABSPATH . 'wp-admin/includes/media.php';
	require_once ABSPATH . 'wp-admin/includes/image.php';
	$files = $_FILES['j5_review_photos']; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
	$ids   = array();
	$ok    = array( 'image/jpeg', 'image/png', 'image/webp' );
	for ( $i = 0; $i < min( 3, count( $files['name'] ) ); $i++ ) {
		if ( UPLOAD_ERR_OK !== (int) $files['error'][ $i ] || (int) $files['size'][ $i ] > 8 * MB_IN_BYTES ) continue;
		$check = wp_check_filetype_and_ext( $files['tmp_name'][ $i ], $files['name'][ $i ] );
		if ( empty( $check['type'] ) || ! in_array( $check['type'], $ok, true ) || ! @getimagesize( $files['tmp_name'][ $i ] ) ) continue;
		$_FILES['j5_rp_one'] = array( 'name' => $files['name'][ $i ], 'type' => $check['type'], 'tmp_name' => $files['tmp_name'][ $i ], 'error' => 0, 'size' => $files['size'][ $i ] );
		$att = media_handle_upload( 'j5_rp_one', (int) $c->comment_post_ID, array( 'post_title' => 'Review photo: ' . get_the_title( $c->comment_post_ID ) ), array( 'test_form' => false ) );
		if ( ! is_wp_error( $att ) ) {
			update_post_meta( $att, '_j5_review_photo', (int) $comment_id );
			update_post_meta( $att, '_wp_attachment_image_alt', 'Customer photo of ' . get_the_title( $c->comment_post_ID ) );
			$ids[] = (int) $att;
		}
	}
	unset( $_FILES['j5_rp_one'] );
	if ( $ids ) update_comment_meta( $comment_id, 'j5_review_photos', $ids );
}, 5 );

/** Photos under an approved review. */
add_action( 'woocommerce_review_after_comment_text', function ( $comment ) {
	if ( '1' !== (string) $comment->comment_approved ) return;
	$ids = (array) get_comment_meta( $comment->comment_ID, 'j5_review_photos', true );
	if ( ! array_filter( $ids ) ) return;
	echo '<div class="j5-review-photos">';
	foreach ( array_filter( $ids ) as $id ) {
		$full = wp_get_attachment_image_url( (int) $id, 'large' );
		if ( $full ) echo '<a href="' . esc_url( $full ) . '" target="_blank" rel="noopener">' . wp_get_attachment_image( (int) $id, 'thumbnail', false, array( 'loading' => 'lazy' ) ) . '</a>';
	}
	echo '</div>';
} );

/* -------------------------------------------------------------------------
 * 5. Newsletter opt-in
 * ---------------------------------------------------------------------- */

function j5rw_newsletter_on( $user_id ) {
	return '1' === (string) get_user_meta( $user_id, '_j5_newsletter', true );
}

/** Record an opt-in (from our checkboxes or a mailing tool) and pay the action once. */
function j5rw_newsletter_set( $user_id, $on ) {
	if ( ! $user_id ) return;
	$was = j5rw_newsletter_on( $user_id );
	if ( $on && ! $was ) {
		update_user_meta( $user_id, '_j5_newsletter', '1' );
		update_user_meta( $user_id, '_j5_newsletter_on', gmdate( 'c' ) );
		do_action( 'j5_newsletter_opt_in_recorded', $user_id );
	} elseif ( ! $on && $was ) {
		update_user_meta( $user_id, '_j5_newsletter', '0' );
		do_action( 'j5_newsletter_opt_out', $user_id );
	}
	if ( $on && ( $a = j5rw_action( 'newsletter' ) ) ) j5rw_pay_action( $user_id, 'newsletter', '', $a['points'], 'Joined the email list' );
}
add_action( 'j5_newsletter_opt_in', function ( $user_id ) { j5rw_newsletter_set( (int) $user_id, true ); } );

function j5rw_newsletter_label() {
	$a = j5rw_enabled() ? j5rw_action( 'newsletter' ) : null;
	return 'Email me J5 deals and news' . ( $a ? ' (earn ' . number_format_i18n( $a['points'] ) . ' points)' : '' );
}

// Registration form.
add_action( 'woocommerce_register_form', function () {
	echo '<p class="form-row j5-newsletter-row"><label class="woocommerce-form__label-for-checkbox"><input type="checkbox" name="j5_newsletter" value="1"> <span>' . esc_html( j5rw_newsletter_label() ) . '</span></label></p>';
} );
add_action( 'woocommerce_created_customer', function ( $user_id ) {
	if ( ! empty( $_POST['j5_newsletter'] ) ) j5rw_newsletter_set( (int) $user_id, true ); // phpcs:ignore WordPress.Security.NonceVerification
}, 20 );

// Checkout (counts for signed in customers and accounts made at checkout).
add_action( 'woocommerce_review_order_before_submit', function () {
	if ( is_user_logged_in() && j5rw_newsletter_on( get_current_user_id() ) ) return;
	echo '<p class="form-row j5-newsletter-row"><label class="woocommerce-form__label-for-checkbox"><input type="checkbox" name="j5_newsletter" value="1"> <span>' . esc_html( j5rw_newsletter_label() ) . '</span></label></p>';
}, 8 );
add_action( 'woocommerce_checkout_update_user_meta', function ( $customer_id ) {
	if ( $customer_id && ! empty( $_POST['j5_newsletter'] ) ) j5rw_newsletter_set( (int) $customer_id, true ); // phpcs:ignore WordPress.Security.NonceVerification
} );

// My Account > Account Details.
add_action( 'woocommerce_edit_account_form', function () {
	$on = j5rw_newsletter_on( get_current_user_id() );
	echo '<fieldset class="j5-newsletter-row"><legend>Email List</legend><p class="form-row"><label class="woocommerce-form__label-for-checkbox"><input type="checkbox" name="j5_newsletter" value="1" ' . checked( $on, true, false ) . '> <span>' . esc_html( j5rw_newsletter_label() ) . '</span></label><input type="hidden" name="j5_newsletter_seen" value="1"></p></fieldset>';
} );
add_action( 'woocommerce_save_account_details', function ( $user_id ) {
	if ( empty( $_POST['j5_newsletter_seen'] ) ) return; // phpcs:ignore WordPress.Security.NonceVerification
	j5rw_newsletter_set( (int) $user_id, ! empty( $_POST['j5_newsletter'] ) ); // phpcs:ignore WordPress.Security.NonceVerification
} );

/* -------------------------------------------------------------------------
 * 6. Anniversary (daily job)
 * ---------------------------------------------------------------------- */

/** Should a customer registered on $registered (Y-m-d) get the anniversary on $today? */
function j5rw_is_anniversary( $registered, $today ) {
	$ry = (int) substr( $registered, 0, 4 );
	$ty = (int) substr( $today, 0, 4 );
	if ( $ty <= $ry ) return false;
	$md = substr( $registered, 5, 5 );
	if ( '02-29' === $md && ! checkdate( 2, 29, $ty ) ) $md = '02-28';
	return substr( $today, 5, 5 ) === $md;
}

function j5rw_anniversary_run() {
	$a = j5rw_action( 'anniversary' );
	if ( ! j5rw_enabled() || ! $a ) return 0;
	global $wpdb;
	$today = wp_date( 'Y-m-d' );
	$mds   = array( substr( $today, 5, 5 ) );
	if ( '02-28' === $mds[0] && ! checkdate( 2, 29, (int) substr( $today, 0, 4 ) ) ) $mds[] = '02-29';
	$in   = implode( ',', array_map( function ( $m ) use ( $wpdb ) { return $wpdb->prepare( '%s', $m ); }, $mds ) );
	$rows = $wpdb->get_results( "SELECT ID, user_registered FROM {$wpdb->users} WHERE DATE_FORMAT(user_registered, '%m-%d') IN ({$in})" );
	$n    = 0;
	foreach ( $rows as $r ) {
		if ( ! j5rw_is_anniversary( substr( $r->user_registered, 0, 10 ), $today ) || user_can( (int) $r->ID, 'manage_woocommerce' ) ) continue;
		$years = (int) substr( $today, 0, 4 ) - (int) substr( $r->user_registered, 0, 4 );
		$n    += j5rw_pay_action( (int) $r->ID, 'anniversary', substr( $today, 0, 4 ), $a['points'], $years . ( 1 === $years ? ' year' : ' years' ) . ' with J5' ) ? 1 : 0;
	}
	return $n;
}
add_action( 'j5rw_daily', 'j5rw_anniversary_run', 6 );

/* -------------------------------------------------------------------------
 * 7. Ways to earn (Reward Center, contract section 3)
 * ---------------------------------------------------------------------- */

/** Rows for the account page: array( label, points text, status ) per action that is on. */
/**
 * Reward Center "Ways to Earn" rows: array( label, value, note_html, state ).
 * state: '' open, 'done' already earned, 'na' this customer can't earn it (shown crossed out).
 * J5-RW-WAYS v2 (Dec 10 2026): anyone with an account has "Create an account" crossed out (Eric gives
 * existing members their account points himself); first order / milestones they are past and birthday
 * below the tier are crossed out; referral crossed out when its limit is used up.
 */
function j5rw_ways_to_earn( $user_id ) {
	$out   = array();
	$tier  = j5rw_user_tier( $user_id );
	$rules = j5rw_rules();
	$out[] = array( 'Every order', wc_format_localized_decimal( (float) $rules['earn']['points_per_dollar'] ) . ' per $1' . ( $tier && (float) ( $tier['earn_mult'] ?? 1 ) > 1 ? ' (x' . wc_format_localized_decimal( (float) $tier['earn_mult'] ) . ' as ' . $tier['name'] . ')' : '' ), '', '' );
	$has   = function ( $ref ) use ( $user_id ) { return $user_id && j5rw_has_ref( $user_id, $ref ); };
	$counts = array(); // orders at the award status (true = refunded ones too, as the first order rule counts them)
	$cnt    = function ( $with_refunded ) use ( $user_id, &$counts ) {
		$k = (int) $with_refunded;
		if ( ! isset( $counts[ $k ] ) ) $counts[ $k ] = $user_id ? count( j5rw_customer_award_orders( $user_id, $with_refunded ) ) : 0;
		return $counts[ $k ];
	};
	foreach ( j5rw_actions() as $a ) {
		$p = number_format_i18n( $a['points'] ) . ' points';
		switch ( $a['type'] ) {
			case 'account':
				$out[] = array( 'Create an account', $p, $user_id ? 'Done' : '', $user_id ? 'done' : '' );
				break;
			case 'first_order':
				if ( $has( 'action:first_order' ) ) $out[] = array( 'Your first order', $p, 'Earned', 'done' );
				elseif ( $cnt( true ) > 0 )             $out[] = array( 'Your first order', $p, 'Already ordered', 'na' );
				else                                $out[] = array( 'Your first order', $p, '', '' );
				break;
			case 'review':       $out[] = array( 'Review something you bought', $p . ' each', '', '' ); break;
			case 'review_photo': $out[] = array( 'Add a photo to your review', '+' . $p, '', '' ); break;
			case 'referral':
				$limit = (int) ( $a['limit'] ?? 0 );
				$used  = 0;
				if ( $limit > 0 && $user_id ) {
					global $wpdb;
					$used = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . j5rw_table() . " WHERE user_id=%d AND ref LIKE 'action:referral:%%'", $user_id ) );
				}
				$full  = $limit > 0 && $used >= $limit;
				$out[] = array( 'Refer a friend', $p . ' each', $full ? 'Limit reached' : ( $limit > 0 ? 'Up to ' . $limit : '' ), $full ? 'na' : '' );
				break;
			case 'newsletter':
				$out[] = $has( 'action:newsletter' )
					? array( 'Join the email list', $p, 'Earned', 'done' )
					: array( 'Join the email list', $p, '<a href="' . esc_url( wc_get_account_endpoint_url( 'edit-account' ) ) . '">Join</a>', '' );
				break;
			case 'order_milestone':
				$n     = (int) $a['order_number'];
				$label = 'Your ' . j5rw_ordinal( $n ) . ' order';
				if ( $has( 'action:order_milestone:' . $n ) ) $out[] = array( $label, $p, 'Earned', 'done' );
				elseif ( $cnt( false ) >= $n )                    $out[] = array( $label, $p, 'Already past it', 'na' );
				else                                          $out[] = array( $label, $p, '', '' );
				break;
			case 'anniversary':  $out[] = array( 'Account anniversary', $p . ' a year', '', '' ); break;
			case 'birthday':
				$min = ! empty( $a['min_tier_key'] ) ? j5rw_level( $a['min_tier_key'] ) : null;
				$lbl = 'Your birthday' . ( $min ? ' (' . $min['name'] . ' and up)' : '' );
				if ( (string) get_user_meta( $user_id, '_j5rw_bday_year', true ) === wp_date( 'Y' ) ) $out[] = array( $lbl, $p, 'Earned this year', 'done' );
				elseif ( $min && ! j5rw_user_reaches_tier( $user_id, $min['key'] ) )                 $out[] = array( $lbl, $p, 'Needs ' . $min['name'], 'na' );
				else                                                                                    $out[] = array( $lbl, $p, '', '' );
				break;
		}
	}
	return $out;
}

/**
 * Bonus point rules running today (rules.bonus), described by the categories of their products.
 * Returns array( array( 'what' => html, 'value' => text, 'until' => text ) ).
 */
function j5rw_bonus_ways() {
	$rules = j5rw_rules();
	$today = wp_date( 'Y-m-d' );
	$out   = array();
	foreach ( (array) ( $rules['bonus'] ?? array() ) as $b ) {
		if ( ! empty( $b['starts_on'] ) && $today < $b['starts_on'] ) continue;
		if ( ! empty( $b['ends_on'] ) && $today > $b['ends_on'] ) continue;
		$ids = array_values( array_filter( array_map( 'intval', (array) ( $b['wc_product_ids'] ?? array() ) ) ) );
		if ( ! $ids || (float) ( $b['value'] ?? 0 ) <= 0 ) continue;
		if ( 'multiplier' === $b['mode'] ) {
			if ( (float) $b['value'] <= 1 ) continue;
			$value = wc_format_localized_decimal( (float) $b['value'] ) . 'x points';
		} else {
			$value = '+' . number_format_i18n( (float) $b['value'] ) . ' points each';
		}
		$name = trim( (string) ( $b['name'] ?? ( $b['label'] ?? '' ) ) );
		$what = j5rw_bonus_cats_html( $ids );
		if ( '' === $what ) $what = '' !== $name ? esc_html( $name ) : 'Selected products';
		$out[] = array(
			'what'  => $what,
			'value' => $value,
			'until' => ! empty( $b['ends_on'] ) ? 'Through ' . wp_date( 'M j', strtotime( $b['ends_on'] . ' 12:00:00' ) ) : '',
		);
	}
	return $out;
}

/** Category links for a set of product ids (variations count as their parent). Most products first, 3 shown. */
function j5rw_bonus_cats_html( $ids ) {
	sort( $ids );
	$key  = 'j5rw_bcats_' . md5( implode( ',', $ids ) );
	$tids = get_transient( $key );
	if ( ! is_array( $tids ) ) {
		$count = array();
		foreach ( $ids as $id ) {
			$pid = (int) wp_get_post_parent_id( $id ) ?: $id;
			if ( 'product' !== get_post_type( $pid ) ) continue;
			$tid = (int) get_post_meta( $pid, 'rank_math_primary_product_cat', true );
			if ( ! $tid ) {
				$terms = get_the_terms( $pid, 'product_cat' );
				if ( ! $terms || is_wp_error( $terms ) ) continue;
				usort( $terms, function ( $x, $y ) { return count( get_ancestors( $y->term_id, 'product_cat' ) ) <=> count( get_ancestors( $x->term_id, 'product_cat' ) ); } ); // deepest first
				$tid = (int) $terms[0]->term_id;
			}
			$count[ $tid ] = ( $count[ $tid ] ?? 0 ) + 1;
		}
		arsort( $count );
		$tids = array_keys( $count );
		set_transient( $key, $tids, 6 * HOUR_IN_SECONDS );
	}
	$links = array();
	foreach ( array_slice( $tids, 0, 3 ) as $tid ) {
		$t = get_term( (int) $tid, 'product_cat' );
		if ( ! $t || is_wp_error( $t ) ) continue;
		$u = get_term_link( $t );
		$links[] = is_wp_error( $u ) ? esc_html( $t->name ) : '<a href="' . esc_url( $u ) . '">' . esc_html( wp_specialchars_decode( $t->name ) ) . '</a>';
	}
	if ( ! $links ) return '';
	$more = count( $tids ) - count( $links );
	return implode( ', ', $links ) . ( $more > 0 ? ' and ' . $more . ' more' : '' );
}
