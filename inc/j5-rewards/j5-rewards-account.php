<?php
/**
 * J5 Rewards: what the customer sees outside the cart (WC_REWARDS_CONTRACT_1 section 6).
 *   - My Account > Reward Center (endpoint "rewards"): points and what they are worth,
 *     store credit, tier and what the next tier needs, points about to expire, convert
 *     to store credit, the referral link, reward items, the ledger.
 *   - Product page "Earn N points" under the price (bonus rules + the customer's tier).
 *   - [j5_rewards_catalog] shortcode for a public rewards page.
 *   - Order emails: points earned and used.
 * Hidden entirely while the program is switched off (balances are kept).
 *
 * @package j5-theme
 */

if ( ! defined( 'ABSPATH' ) ) exit;

/* -------------------------------------------------------------------------
 * 1. Account endpoint
 * ---------------------------------------------------------------------- */

add_action( 'init', function () {
	add_rewrite_endpoint( 'rewards', EP_ROOT | EP_PAGES );
	if ( get_option( 'j5rw_rewrite' ) !== '1' ) { flush_rewrite_rules( false ); update_option( 'j5rw_rewrite', '1', true ); }
} );

add_filter( 'woocommerce_get_query_vars', function ( $vars ) { $vars['rewards'] = 'rewards'; return $vars; } );

add_filter( 'woocommerce_account_menu_items', function ( $items ) {
	if ( ! j5rw_enabled() ) return $items;
	$out = array();
	foreach ( $items as $k => $v ) {
		$out[ $k ] = $v;
		if ( 'dashboard' === $k ) $out['rewards'] = 'Reward Center';
	}
	if ( ! isset( $out['rewards'] ) ) $out = array( 'rewards' => 'Reward Center' ) + $out;
	return $out;
}, 30 );

add_filter( 'woocommerce_endpoint_rewards_title', function () { return 'Reward Center'; } );

add_action( 'woocommerce_account_rewards_endpoint', 'j5rw_render_account' );

/** Convert points to store credit (account page form). */
add_action( 'template_redirect', function () {
	if ( empty( $_POST['j5rw_convert'] ) || ! is_user_logged_in() ) return;
	if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_j5rw'] ?? '' ) ), 'j5rw_convert' ) ) return;
	$red = j5rw_rules()['redeem'];
	$uid = get_current_user_id();
	$pts = absint( $_POST['j5rw_convert_points'] ?? 0 );
	$pts = $pts - ( $pts % 100 ); // whole hundreds
	if ( ! j5rw_enabled() || empty( $red['credit_on'] ) || $pts <= 0 ) {
		wc_add_notice( 'Enter the points to convert, in hundreds.', 'error' );
	} elseif ( j5rw_points( $uid ) < $pts ) {
		wc_add_notice( 'You don\'t have that many points.', 'error' );
	} else {
		$amt = round( $pts / 100 * (float) $red['credit_per_100'], 2 );
		if ( j5rw_spend_points( $uid, $pts, 'convert', array( 'note' => 'To store credit' ) ) ) {
			j5rw_add_credit( $uid, $amt, 'credit_add', array( 'note' => number_format_i18n( $pts ) . ' points' ) );
			wc_add_notice( number_format_i18n( $pts ) . ' points converted to ' . wp_strip_all_tags( wc_price( $amt ) ) . ' store credit.', 'success' );
		}
	}
	wp_safe_redirect( wc_get_account_endpoint_url( 'rewards' ) );
	exit;
} );

/** Reward item card + its add link. */
function j5rw_reward_item_html( $r, $can ) {
	$p = wc_get_product( (int) $r['wc_product_id'] );
	if ( ! $p || 'publish' !== get_post_status( $p->get_id() ) ) return '';
	$what = 'free' === $r['mode'] ? 'Free' : wc_format_localized_decimal( (float) $r['percent_off'] ) . '% off';
	$img  = $p->get_image( 'woocommerce_thumbnail', array( 'alt' => $p->get_name() ) );
	if ( $p->is_type( 'variable' ) ) {
		$href = add_query_arg( 'j5_reward', rawurlencode( $r['key'] ), get_permalink( $p->get_id() ) );
		$btn  = 'Choose Options';
	} else {
		$href = add_query_arg( array( 'add-to-cart' => $p->get_id(), 'j5_reward' => rawurlencode( $r['key'] ) ), wc_get_cart_url() );
		$btn  = 'Redeem';
	}
	ob_start();
	?>
	<li class="j5rw-item">
		<span class="j5rw-item__img"><?php echo $img; // WC image markup ?></span>
		<span class="j5rw-item__name"><?php echo esc_html( $r['name'] ?: $p->get_name() ); ?></span>
		<span class="j5rw-item__cost"><?php echo esc_html( number_format_i18n( (int) $r['points'] ) ); ?> points · <?php echo esc_html( $what ); ?></span>
		<?php if ( $can ) : ?>
			<a class="j5rw-btn" href="<?php echo esc_url( $href ); ?>"><?php echo esc_html( $btn ); ?></a>
		<?php else : ?>
			<span class="j5rw-btn is-disabled" aria-disabled="true">Need <?php echo esc_html( number_format_i18n( (int) $r['points'] ) ); ?></span>
		<?php endif; ?>
	</li>
	<?php
	return ob_get_clean();
}

function j5rw_render_account() {
	if ( ! j5rw_enabled() ) { echo '<p>The rewards program is not running right now. Your balance is kept.</p>'; return; }
	$uid   = get_current_user_id();
	$rules = j5rw_rules();
	$red   = $rules['redeem'];
	$pts   = j5rw_points( $uid );
	$cred  = j5rw_credit( $uid );
	$worth = j5rw_points_value( $pts );
	$tier  = j5rw_user_tier( $uid );
	$next  = j5rw_next_tier( $uid );
	$exp   = j5rw_expiring( $uid, 60 );
	$life  = j5rw_lifetime( $uid );
	?>
	<div class="j5rw-account">
		<?php
		// J5-RW-STATUS: the tier status panel leads the page (Eric, Dec 10 2026).
		$levels  = array_values( j5rw_levels() );
		$cur_val = (float) get_user_meta( $uid, '_j5rw_tier_value', true );
		$basis   = $rules['tiers']['basis'];
		$months  = (int) $rules['tiers']['period_months'];
		$fmt_val = function ( $v ) use ( $basis ) {
			return 'orders' === $basis ? number_format_i18n( (int) $v ) . ' ' . ( 1 === (int) $v ? 'order' : 'orders' ) : wp_strip_all_tags( wc_price( (float) $v, array( 'decimals' => 0 ) ) );
		};
		// Fill across the whole ladder: each step between two levels gets an equal share of the bar.
		$fill = 100;
		$n    = count( $levels );
		if ( $n > 1 ) {
			$fill = 0;
			for ( $i = 0; $i < $n - 1; $i++ ) {
				$a = (float) $levels[ $i ]['threshold'];
				$b = (float) $levels[ $i + 1 ]['threshold'];
				if ( $cur_val >= $b ) { $fill = ( $i + 1 ) / ( $n - 1 ) * 100; continue; }
				if ( $cur_val > $a && $b > $a ) $fill = ( $i + ( $cur_val - $a ) / ( $b - $a ) ) / ( $n - 1 ) * 100;
				break;
			}
		}
		$mine_rank = $tier ? j5rw_level_rank( $tier['key'] ) : -1;
		?>
		<section class="j5rw-status" aria-label="Your rewards status">
			<div class="j5rw-status__top">
				<div class="j5rw-status__tier">
					<span class="j5rw-stat__label">Your Status</span>
					<span class="j5rw-status__name"><?php echo esc_html( $tier ? $tier['name'] : 'Member' ); ?></span>
					<span class="j5rw-status__perks"><?php echo esc_html( $tier ? j5rw_tier_perks_text( $tier ) : 'Earn points on every order' ); ?></span>
				</div>
				<?php if ( $n > 1 ) : ?>
				<div class="j5rw-status__val">
					<span class="j5rw-stat__label"><?php echo 'orders' === $basis ? 'Orders' : 'Purchases'; ?><?php echo $months > 0 ? ', Last ' . esc_html( $months ) . ' Months' : ''; ?></span>
					<span class="j5rw-status__num"><?php echo esc_html( $fmt_val( $cur_val ) ); ?></span>
				</div>
				<?php endif; ?>
			</div>

			<?php if ( $n > 1 ) : ?>
			<div class="j5rw-ladder">
				<div class="j5rw-ladder__track" role="progressbar" aria-label="Progress to the next tier" aria-valuenow="<?php echo esc_attr( (int) $fill ); ?>" aria-valuemin="0" aria-valuemax="100"><span style="width:<?php echo esc_attr( round( $fill, 1 ) ); ?>%"></span></div>
				<ol class="j5rw-ladder__steps" style="--j5rw-steps:<?php echo (int) $n; ?>">
					<?php foreach ( $levels as $i => $l ) : $cls = $i < $mine_rank ? 'is-past' : ( $i === $mine_rank ? 'is-now' : '' ); ?>
						<li class="j5rw-ladder__step <?php echo esc_attr( $cls ); ?>" style="left:<?php echo esc_attr( round( $i / ( $n - 1 ) * 100, 3 ) ); ?>%">
							<span class="j5rw-ladder__dot" aria-hidden="true"></span>
							<span class="j5rw-ladder__name"><?php echo esc_html( $l['name'] ); ?></span>
							<span class="j5rw-ladder__at"><?php echo (float) $l['threshold'] > 0 ? esc_html( $fmt_val( $l['threshold'] ) ) : 'Start'; ?></span>
						</li>
					<?php endforeach; ?>
				</ol>
			</div>
			<?php endif; ?>

			<?php if ( $next ) :
				$need = 'orders' === $next['basis'] ? number_format_i18n( (int) ceil( $next['needs'] ) ) . ' more ' . ( 1 === (int) ceil( $next['needs'] ) ? 'order' : 'orders' ) : wp_strip_all_tags( wc_price( $next['needs'] ) ) . ' more in purchases';
				?>
				<p class="j5rw-status__next"><strong><?php echo esc_html( $need ); ?></strong> to reach <strong class="j5rw-tier"><?php echo esc_html( $next['level']['name'] ); ?></strong><?php echo $months > 0 ? ' within ' . esc_html( $months ) . ' months' : ''; ?>. <?php echo esc_html( $next['level']['name'] ); ?> gets you: <?php echo esc_html( j5rw_tier_perks_text( $next['level'] ) ); ?>.</p>
			<?php elseif ( $tier && $n > 1 ) : ?>
				<p class="j5rw-status__next">You are at the top tier. Thank you for your business.</p>
			<?php endif; ?>

			<div class="j5rw-status__stats">
				<div class="j5rw-status__stat">
					<span class="j5rw-stat__label">Points</span>
					<span class="j5rw-stat__value"><?php echo esc_html( number_format_i18n( $pts ) ); ?></span>
					<?php if ( ! empty( $red['dollars_on'] ) ) : ?><span class="j5rw-stat__sub">Worth <?php echo wp_kses_post( wc_price( $worth ) ); ?> at checkout</span><?php endif; ?>
				</div>
				<?php if ( ! empty( $red['credit_on'] ) || $cred > 0 ) : ?>
				<div class="j5rw-status__stat">
					<span class="j5rw-stat__label">Store Credit</span>
					<span class="j5rw-stat__value"><?php echo wp_kses_post( wc_price( $cred ) ); ?></span>
					<span class="j5rw-stat__sub">Pays items, shipping and tax</span>
				</div>
				<?php endif; ?>
				<div class="j5rw-status__stat">
					<span class="j5rw-stat__label">Lifetime</span>
					<span class="j5rw-stat__value"><?php echo esc_html( number_format_i18n( $life['earned'] ) ); ?></span>
					<span class="j5rw-stat__sub"><?php echo esc_html( number_format_i18n( $life['redeemed'] ) ); ?> used<?php echo (int) $rules['earn']['expire_months'] > 0 ? ', points last ' . (int) $rules['earn']['expire_months'] . ' months' : ''; ?></span>
				</div>
			</div>
		</section>

		<?php if ( $exp ) : ?>
			<div class="j5rw-expiring">
				<h3>Points Expiring Soon</h3>
				<ul>
				<?php foreach ( $exp as $e ) : ?>
					<li><strong><?php echo esc_html( number_format_i18n( (int) $e->points ) ); ?></strong> points on <?php echo esc_html( wp_date( 'M j, Y', strtotime( $e->expires_gmt . ' UTC' ) ) ); ?></li>
				<?php endforeach; ?>
				</ul>
			</div>
		<?php endif; ?>

		<?php $mc = function_exists( 'j5rw_member_coupon' ) ? j5rw_member_coupon( $uid ) : null; if ( $mc ) : ?>
			<div class="j5rw-next j5rw-mc">
				<div class="j5rw-next__text"><strong><?php echo esc_html( wc_format_localized_decimal( $mc['pct'] ) ); ?>% Member Coupon</strong> for <?php echo esc_html( j5rw_period_name( $mc['period'] ) ); ?>:
				<?php if ( $mc['available'] ) : ?><span class="j5rw-ok">Available.</span> Turn it on in your cart or at checkout.
				<?php else : $mo = (int) get_user_meta( $uid, '_j5rw_mc_order', true ); $oo = $mo ? wc_get_order( $mo ) : null; ?>Used<?php echo $oo ? ' on <a href="' . esc_url( $oo->get_view_order_url() ) . '">order #' . esc_html( $oo->get_order_number() ) . '</a>' : ''; ?>. A new one starts next period.<?php endif; ?></div>
			</div>
		<?php endif; ?>

		<div class="j5rw-grid j5rw-grid--actions">
			<?php if ( function_exists( 'j5rw_action' ) && ( $ba = j5rw_action( 'birthday' ) ) ) :
				$bd     = j5rw_bday( $uid );
				$locked = j5rw_bday_locked( $uid );
				$bm     = $bd ? (int) substr( $bd, 0, 2 ) : 0;
				$bdd    = $bd ? (int) substr( $bd, 3, 2 ) : 0;
				$minl   = ! empty( $ba['min_tier_key'] ) ? j5rw_level( $ba['min_tier_key'] ) : null;
				?>
			<form class="j5rw-card" method="post">
				<h3>Birthday Bonus</h3>
				<p><?php echo esc_html( number_format_i18n( (int) $ba['points'] ) ); ?> points on the first day of your birthday month<?php echo $minl ? ' for ' . esc_html( $minl['name'] ) . ' members and up' : ''; ?>.<?php if ( ! $locked ) : ?> <span class="j5rw-hint"><?php echo $bd ? 'You can change it one time, then it locks.' : 'Month and day only. You can change it once after saving.'; ?></span><?php endif; ?></p>
				<?php if ( $locked ) : ?>
					<p class="j5rw-card__foot"><strong><?php echo esc_html( $GLOBALS['wp_locale']->get_month( $bm ) . ' ' . $bdd ); ?></strong> <span class="j5rw-hint">(locked; contact us to fix it)</span></p>
				<?php else : ?>
					<div class="j5rw-row__ctl j5rw-row__ctl--bday">
						<select name="j5rw_bday_m" aria-label="Birth month"><option value="">Month</option><?php for ( $i = 1; $i <= 12; $i++ ) printf( '<option value="%d"%s>%s</option>', $i, selected( $bm, $i, false ), esc_html( $GLOBALS['wp_locale']->get_month( $i ) ) ); ?></select>
						<select name="j5rw_bday_d" aria-label="Birth day"><option value="">Day</option><?php for ( $i = 1; $i <= 31; $i++ ) printf( '<option value="%d"%s>%d</option>', $i, selected( $bdd, $i, false ), $i ); ?></select>
						<button type="submit" class="j5rw-btn" name="j5rw_bday_save" value="1"><?php echo $bd ? 'Change' : 'Save'; ?></button>
					</div>
				<?php endif; ?>
				<?php wp_nonce_field( 'j5rw_bday', '_j5rw_bday' ); ?>
			</form>
			<?php endif; ?>

			<?php if ( ! empty( $red['credit_on'] ) ) : ?>
			<form class="j5rw-card" method="post">
				<h3>Convert to Store Credit</h3>
				<p>100 points = <?php echo wp_kses_post( wc_price( (float) $red['credit_per_100'] ) ); ?> credit<?php echo (int) $red['credit_expire_months'] > 0 ? ', good for ' . (int) $red['credit_expire_months'] . ' months' : ''; ?>.</p>
				<div class="j5rw-row__ctl">
					<input type="number" name="j5rw_convert_points" min="100" step="100" max="<?php echo esc_attr( $pts - $pts % 100 ); ?>" placeholder="500" aria-label="Points to convert">
					<button type="submit" class="j5rw-btn" name="j5rw_convert" value="1" <?php disabled( $pts < 100 ); ?>>Convert</button>
				</div>
				<?php wp_nonce_field( 'j5rw_convert', '_j5rw' ); ?>
			</form>
			<?php endif; ?>

			<?php if ( j5rw_action( 'referral' ) ) : $link = j5rw_ref_link( $uid ); ?>
			<div class="j5rw-card">
				<h3>Refer a Friend</h3>
				<p>Earn <?php echo esc_html( number_format_i18n( (int) j5rw_action( 'referral' )['points'] ) ); ?> points when someone you refer makes their first order.</p>
				<div class="j5rw-row__ctl">
					<input type="text" readonly value="<?php echo esc_attr( $link ); ?>" aria-label="Your referral link" onclick="this.select()">
					<button type="button" class="j5rw-btn" data-j5rw-copy="<?php echo esc_attr( $link ); ?>">Copy</button>
				</div>
			</div>
			<?php endif; ?>

		</div>

		<div class="j5rw-card j5rw-card--ways">
			<h3>Ways to Earn</h3>
			<?php $bonus = function_exists( 'j5rw_bonus_ways' ) ? j5rw_bonus_ways() : array(); if ( $bonus ) : ?>
				<div class="j5rw-bonus">
					<span class="j5rw-stat__label">Bonus Points Right Now</span>
					<ul class="j5rw-ways j5rw-ways--bonus">
						<?php foreach ( $bonus as $bw ) : ?>
							<li><span class="j5rw-ways__what"><?php echo wp_kses( $bw['what'], array( 'a' => array( 'href' => array() ) ) ); ?><?php if ( '' !== $bw['until'] ) : ?> <em class="j5rw-tag"><?php echo esc_html( $bw['until'] ); ?></em><?php endif; ?></span> <strong><?php echo esc_html( $bw['value'] ); ?></strong></li>
						<?php endforeach; ?>
					</ul>
				</div>
			<?php endif; ?>
			<ul class="j5rw-ways">
				<?php foreach ( j5rw_ways_to_earn( $uid ) as $w ) : $st = $w[3] ?? ''; ?>
					<li class="<?php echo $st ? 'is-' . esc_attr( $st ) : ''; ?>"><span class="j5rw-ways__what"><span class="j5rw-ways__txt"><?php echo esc_html( $w[0] ); ?></span><?php if ( '' !== $w[2] ) : ?> <em class="j5rw-tag<?php echo $st ? ' j5rw-tag--' . esc_attr( $st ) : ''; ?>"><?php echo wp_kses( $w[2], array( 'a' => array( 'href' => array() ) ) ); ?></em><?php endif; ?></span> <strong><?php echo esc_html( $w[1] ); ?></strong></li>
				<?php endforeach; ?>
			</ul>
		</div>

		<?php
		$items = '';
		foreach ( $rules['products'] as $r ) $items .= j5rw_reward_item_html( $r, $pts >= (int) $r['points'] );
		if ( '' !== $items ) : ?>
			<h3 class="j5rw-h">Redeem Points for Gear</h3>
			<ul class="j5rw-items"><?php echo $items; // built from escaped parts ?></ul>
		<?php endif; ?>

		<h3 class="j5rw-h">Points History</h3>
		<?php $rows = j5rw_ledger( $uid, 50 ); if ( ! $rows ) : ?>
			<p class="j5rw-hint">No activity yet. Points show up here when an order ships.</p>
		<?php else : ?>
			<div class="j5rw-ledger" role="table" aria-label="Points history">
				<?php foreach ( $rows as $r ) :
					$o = (int) $r->order_id ? wc_get_order( (int) $r->order_id ) : null; ?>
					<div class="j5rw-ledger__row" role="row">
						<span class="j5rw-ledger__date" role="cell"><?php echo esc_html( wp_date( 'M j, Y', strtotime( $r->created_gmt . ' UTC' ) ) ); ?></span>
						<span class="j5rw-ledger__what" role="cell"><?php echo esc_html( j5rw_kind_label( $r->kind ) ); ?><?php if ( '' !== $r->note ) : ?><small><?php echo $o ? '<a href="' . esc_url( $o->get_view_order_url() ) . '">' . esc_html( $r->note ) . '</a>' : esc_html( $r->note ); ?></small><?php endif; ?></span>
						<span class="j5rw-ledger__amt <?php echo ( (int) $r->points < 0 || (float) $r->credit < 0 ) ? 'is-neg' : 'is-pos'; ?>" role="cell">
							<?php
							$bits = array();
							if ( 0 !== (int) $r->points ) $bits[] = ( (int) $r->points > 0 ? '+' : '−' ) . number_format_i18n( abs( (int) $r->points ) ) . ' pts';
							if ( 0.0 !== (float) $r->credit ) $bits[] = ( (float) $r->credit > 0 ? '+' : '−' ) . wp_strip_all_tags( wc_price( abs( (float) $r->credit ) ) );
							echo esc_html( implode( ' · ', $bits ) );
							?>
						</span>
					</div>
				<?php endforeach; ?>
			</div>
		<?php endif; ?>
	</div>
	<script>document.addEventListener('click',function(e){var b=e.target.closest('[data-j5rw-copy]');if(!b)return;navigator.clipboard&&navigator.clipboard.writeText(b.getAttribute('data-j5rw-copy')).then(function(){b.textContent='Copied';setTimeout(function(){b.textContent='Copy';},1800);});});</script>
	<?php
}

function j5rw_tier_perks_text( $t ) {
	$p = array();
	if ( (float) ( $t['earn_mult'] ?? 1 ) > 1 ) $p[] = wc_format_localized_decimal( (float) $t['earn_mult'] ) . 'x points';
	if ( (float) ( $t['percent_off'] ?? 0 ) > 0 ) $p[] = wc_format_localized_decimal( (float) $t['percent_off'] ) . '% off every order';
	if ( 'always' === ( $t['free_ship'] ?? '' ) ) $p[] = 'free standard shipping';
	if ( 'over' === ( $t['free_ship'] ?? '' ) ) $p[] = 'free standard shipping over ' . wp_strip_all_tags( wc_price( (float) $t['free_ship_over'] ) );
	if ( ! empty( $t['ship_upgrade'] ) ) $p[] = 'faster shipping at the ground rate';
	if ( (float) ( $t['coupon_pct'] ?? 0 ) > 0 ) $p[] = wc_format_localized_decimal( (float) $t['coupon_pct'] ) . '% coupon ' . ( array( 'month' => 'every month', 'quarter' => 'every quarter', 'year' => 'every year' )[ $t['coupon_period'] ?? 'quarter' ] ?? 'every quarter' );
	if ( ! empty( $t['early_access'] ) ) $p[] = 'early access to deals';
	return $p ? ucfirst( implode( ', ', $p ) ) : 'Earn points on every order';
}

/** Dashboard tile (woocommerce/myaccount/dashboard.php calls this). */
function j5rw_dashboard_tile() {
	if ( ! j5rw_enabled() || ! is_user_logged_in() ) return;
	$pts = j5rw_points( get_current_user_id() );
	echo '<a href="' . esc_url( wc_get_account_endpoint_url( 'rewards' ) ) . '" class="j5-dashboard-tile"><div class="tile-eyebrow">' . esc_html( number_format_i18n( $pts ) ) . ' Points</div><h3 class="tile-title">Reward Center</h3><p class="tile-desc">Points, store credit, your tier and reward gear.</p></a>';
}

/* -------------------------------------------------------------------------
 * 2. Product page: "Earn N points"
 * ---------------------------------------------------------------------- */

function j5rw_product_points( $product, $price = null ) {
	$uid  = get_current_user_id();
	$pid  = $product->get_parent_id() ?: $product->get_id();
	$vid  = $product->get_parent_id() ? $product->get_id() : 0;
	$p    = null === $price ? (float) $product->get_price() : (float) $price;
	$calc = j5rw_points_for_lines( j5rw_rules(), array( 'x' => array( 'pid' => $pid, 'vid' => $vid, 'qty' => 1, 'subtotal' => $p, 'total' => $p, 'discounted' => false, 'gift' => j5rw_is_gift_card( $product ) ) ), wp_date( 'Y-m-d' ), $uid ? j5rw_tier_mult( $uid ) : 1.0 );
	return $calc['points'];
}

add_filter( 'woocommerce_available_variation', function ( $data, $product, $variation ) {
	if ( j5rw_enabled() ) $data['j5rw_points'] = j5rw_product_points( $variation, $data['display_price'] ?? null );
	return $data;
}, 40, 3 );

/* J5-RW-CARD-TAGS (Dec 10 2026): points tag on product cards + bonus badge. */

/** Bonus running today on a product (parent, the variation itself, or any of its variations): array( mult, add ). */
function j5rw_product_bonus( $product ) {
	static $memo = array();
	if ( ! $product instanceof WC_Product || ! j5rw_enabled() ) return array( 1.0, 0.0 );
	$id = $product->get_id();
	if ( isset( $memo[ $id ] ) ) return $memo[ $id ];
	$rules = j5rw_rules();
	if ( empty( $rules['bonus'] ) ) return $memo[ $id ] = array( 1.0, 0.0 );
	$date = wp_date( 'Y-m-d' );
	$pid  = $product->get_parent_id() ?: $id;
	$vids = $product->get_parent_id() ? array( $id ) : ( $product->is_type( 'variable' ) ? $product->get_children() : array( 0 ) );
	$best = array( 1.0, 0.0 );
	foreach ( $vids ?: array( 0 ) as $vid ) {
		list( $m, $a ) = j5rw_bonus_for( $rules, $pid, (int) $vid, $date );
		$best = array( max( $best[0], $m ), max( $best[1], $a ) );
	}
	return $memo[ $id ] = $best;
}

/** Short bonus label ("2x Points", "+100 Points") or ''. */
function j5rw_bonus_label( $product ) {
	list( $m, $a ) = j5rw_product_bonus( $product );
	if ( $m > 1 ) return wc_format_localized_decimal( $m ) . 'x Points';
	if ( $a > 0 ) return '+' . number_format_i18n( $a ) . ' Points';
	return '';
}

/** Can this product earn points at all? */
function j5rw_product_earns( $product ) {
	if ( ! j5rw_enabled() || ! $product instanceof WC_Product ) return false;
	if ( function_exists( 'j5bd_is_bundle' ) && j5bd_is_bundle( $product ) ) return false;
	if ( j5rw_is_gift_card( $product ) ) return false;
	return ! in_array( (int) $product->get_id(), array_map( 'intval', (array) ( j5rw_rules()['rules']['no_earn_wc_product_ids'] ?? array() ) ), true );
}

/** Points line for a product card ("★ Earn 345 Points", bonus in a gold pill). */
function j5rw_card_points_html( $product ) {
	if ( ! j5rw_product_earns( $product ) ) return '';
	$var = $product->is_type( 'variable' );
	$n   = j5rw_product_points( $product, $var ? $product->get_variation_price( 'min', true ) : null );
	if ( $n <= 0 ) return '';
	$bonus = j5rw_bonus_label( $product );
	return '<div class="j5rw-card-pts' . ( $bonus ? ' is-bonus' : '' ) . '"><span class="j5rw-card-pts__ico" aria-hidden="true">★</span> Earn ' . esc_html( number_format_i18n( $n ) . ( $var ? '+' : '' ) ) . ' Points'
		. ( $bonus ? ' <span class="j5rw-card-pts__bonus">' . esc_html( $bonus ) . '</span>' : '' ) . '</div>';
}

/** Bonus badge on product images (shop cards, product page gallery). Off: images already carry up to 3 badges (Eric, Dec 10 2026). The bonus shows in the points line instead. */
function j5rw_bonus_image_badge_on() {
	return (bool) apply_filters( 'j5rw_bonus_image_badge', false );
}

/** Shop grid image badge for bonus products (off by default, see above). */
add_filter( 'j5_product_card_badges', function ( $badges, $product ) {
	if ( ! j5rw_bonus_image_badge_on() || ! j5rw_product_earns( $product ) ) return $badges;
	$l = j5rw_bonus_label( $product );
	if ( '' !== $l ) array_unshift( $badges, array( 'class' => 'j5rw-bonus', 'label' => $l ) );
	return $badges;
}, 20, 2 );

/** Under the price (woocommerce/single-product.php). */
function j5rw_render_earn_line( $product ) {
	if ( ! j5rw_enabled() || ! $product instanceof WC_Product || ( function_exists( 'j5bd_is_bundle' ) && j5bd_is_bundle( $product ) ) ) return;
	if ( in_array( (int) $product->get_id(), j5rw_rules()['rules']['no_earn_wc_product_ids'], true ) ) return;
	if ( $product->is_type( 'variable' ) ) {
		$n    = j5rw_product_points( $product, $product->get_variation_price( 'min', true ) );
		$text = 'Earn ' . number_format_i18n( $n ) . '+ Points';
	} else {
		$n    = j5rw_product_points( $product );
		$text = 'Earn ' . number_format_i18n( $n ) . ' Points';
	}
	if ( $n <= 0 ) return;
	$who = is_user_logged_in() ? '' : ' <a href="' . esc_url( wc_get_page_permalink( 'myaccount' ) ) . '">with an account</a>';
	$bonus = j5rw_bonus_label( $product );
	echo '<p class="j5rw-earn" data-j5rw-earn><span class="j5rw-earn__ico" aria-hidden="true">★</span> <span class="j5rw-earn__text">' . esc_html( $text ) . '</span>' . ( $bonus ? ' <span class="j5rw-card-pts__bonus">' . esc_html( $bonus ) . '</span>' : '' ) . $who . '</p>';
	// Variation picked: exact points.
	wc_enqueue_js( "jQuery('.variations_form').on('found_variation',function(e,v){if(v&&typeof v.j5rw_points!=='undefined'){jQuery('[data-j5rw-earn] .j5rw-earn__text').text('Earn '+Number(v.j5rw_points).toLocaleString()+' Points');}}).on('reset_data',function(){jQuery('[data-j5rw-earn] .j5rw-earn__text').text(" . wp_json_encode( $text ) . ");});" );
	// Arrived from "Choose Options" on a reward: carry j5_reward into the cart form.
	if ( ! empty( $_GET['j5_reward'] ) && is_user_logged_in() ) {
		$r = j5rw_reward_rule( sanitize_text_field( wp_unslash( $_GET['j5_reward'] ) ) );
		if ( $r && (int) $r['wc_product_id'] === (int) $product->get_id() ) {
			echo '<p class="j5rw-earn j5rw-earn--redeem">Redeeming for ' . esc_html( number_format_i18n( (int) $r['points'] ) ) . ' points: pick your options and add it to your cart.</p>';
			wc_enqueue_js( "jQuery('form.cart').append(jQuery('<input type=\"hidden\" name=\"j5_reward\">').val(" . wp_json_encode( (string) $r['key'] ) . "));" );
		}
	}
}

/* -------------------------------------------------------------------------
 * 3. Public catalog [j5_rewards_catalog]
 * ---------------------------------------------------------------------- */

add_shortcode( 'j5_rewards_catalog', function () {
	if ( ! j5rw_enabled() ) return '';
	$pts   = is_user_logged_in() ? j5rw_points( get_current_user_id() ) : 0;
	$items = '';
	foreach ( j5rw_rules()['products'] as $r ) $items .= j5rw_reward_item_html( $r, is_user_logged_in() && $pts >= (int) $r['points'] );
	if ( '' === $items ) return '';
	$head = is_user_logged_in()
		? '<p class="j5rw-hint">You have ' . esc_html( number_format_i18n( $pts ) ) . ' points.</p>'
		: '<p class="j5rw-hint"><a href="' . esc_url( wc_get_page_permalink( 'myaccount' ) ) . '">Sign in</a> to redeem points.</p>';
	return '<div class="j5rw-account">' . $head . '<ul class="j5rw-items">' . $items . '</ul></div>';
} );

/* -------------------------------------------------------------------------
 * 4. Order emails
 * ---------------------------------------------------------------------- */

add_action( 'woocommerce_email_after_order_table', function ( $order, $sent_to_admin, $plain_text ) {
	if ( ! $order instanceof WC_Order || ! (int) $order->get_customer_id() ) return;
	$awarded = $order->get_meta( '_j5rw_awarded' );
	$pending = json_decode( (string) $order->get_meta( '_j5rw_pending' ), true );
	$used    = (array) json_decode( (string) $order->get_meta( '_j5rw_used' ), true );
	$earn    = '' !== (string) $awarded ? (int) $awarded : (int) ( $pending['points'] ?? 0 );
	$spent   = (int) ( $used['points'] ?? 0 ) + (int) ( $used['ship_points'] ?? 0 ) + (int) ( $used['product_points'] ?? 0 );
	$credit  = (float) ( $used['credit'] ?? 0 );
	if ( $earn <= 0 && $spent <= 0 && $credit <= 0 ) return;
	$lines = array();
	if ( $earn > 0 ) $lines[] = ( '' !== (string) $awarded ? 'Points earned: ' : 'Points this order earns (added when it ships): ' ) . number_format_i18n( $earn );
	if ( $spent > 0 ) $lines[] = 'Points used: ' . number_format_i18n( $spent );
	if ( $credit > 0 ) $lines[] = 'Store credit used: ' . wp_strip_all_tags( wc_price( $credit ) );
	if ( $plain_text ) { echo "\n" . esc_html( strtoupper( 'Rewards' ) ) . "\n" . esc_html( implode( "\n", $lines ) ) . "\n"; return; }
	echo '<h2>Rewards</h2><p>' . implode( '<br>', array_map( 'esc_html', $lines ) ) . '</p>';
}, 20, 3 );
