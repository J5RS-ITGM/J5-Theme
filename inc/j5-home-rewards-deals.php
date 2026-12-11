<?php
/**
 * Home page: J5 Rewards + Deals & Bundles sections (J5-HOME-REWARDS-DEALS, 2026-12-10).
 *
 * Rendered by template-j5-home.php right after Shop by Category. Everything comes from the DP feeds:
 *   Rewards  (inc/j5-rewards/)  earn rate, actions, tier names / multipliers / perks. Hidden while
 *                               the program is switched off.
 *   Deals    (inc/j5-deals.php) live deals the visitor can get (dates and rewards tier already
 *                               applied), one card per deal on its qualifying product.
 *   Bundles  (inc/j5-bundles.php) published bundle pages, "From" price.
 * Up to 4 cards (deals first). The section hides when there is nothing live.
 * Cards use the theme's own .j5-prod-card markup (j5_render_product_card) with a Deal / Bundle badge.
 *
 * @package j5-theme
 */

if ( ! defined( 'ABSPATH' ) ) exit;

/** Gold check, same as the Compare Armor list. */
function j5hr_check() {
	return '<span class="j5-hc-chk" aria-hidden="true"><svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><path d="M5 12l5 5 9-10"/></svg></span>';
}

/* -------------------------------------------------------------------------
 * Rewards
 * ---------------------------------------------------------------------- */

function j5_home_rewards_section() {
	if ( ! function_exists( 'j5rw_enabled' ) || ! j5rw_enabled() ) return;
	$r      = j5rw_rules();
	$red    = $r['redeem'];
	$ppd    = (float) $r['earn']['points_per_dollar'];
	$levels = j5rw_levels();
	$uid    = get_current_user_id();

	// What points do, from the redeem settings.
	$uses = array();
	if ( ! empty( $red['dollars_on'] ) ) $uses[] = 'use them at checkout';
	if ( ! empty( $red['credit_on'] ) ) $uses[] = 'turn them into store credit';
	if ( ! empty( $r['products'] ) ) $uses[] = 'redeem them for gear';
	$last = array_pop( $uses );
	$use_text = $uses ? implode( ', ', $uses ) . ', or ' . $last : (string) $last;
	$desc = 'J5 Rewards is free with your account. Earn ' . wc_format_localized_decimal( $ppd ) . ' point' . ( 1.0 === $ppd ? '' : 's' ) . ' per $1'
		. ( '' !== $use_text ? ', then ' . $use_text : '' ) . '.'
		. ( count( $levels ) > 1 ? ' The more you buy, the higher your tier and the bigger the perks.' : '' );

	// Highlights, from the actions that are on.
	$list = array();
	if ( $a = j5rw_action( 'account' ) ) $list[] = number_format_i18n( $a['points'] ) . ' points just for creating an account';
	if ( $a = j5rw_action( 'first_order' ) ) $list[] = number_format_i18n( $a['points'] ) . ' bonus points on your first order';
	$bonus = array();
	if ( j5rw_action( 'review' ) ) $bonus[] = 'reviews';
	if ( j5rw_action( 'referral' ) ) $bonus[] = 'referrals';
	if ( j5rw_action( 'newsletter' ) ) $bonus[] = 'joining the email list';
	if ( j5rw_action( 'birthday' ) ) $bonus[] = 'your birthday';
	if ( $bonus ) {
		$lb     = array_pop( $bonus );
		$list[] = 'Bonus points for ' . ( $bonus ? implode( ', ', $bonus ) . ' and ' . $lb : $lb );
	}
	foreach ( $levels as $l ) { if ( ! empty( $l['early_access'] ) ) { $list[] = 'Members see some deals before anyone else'; break; } }

	$mine = $uid ? j5rw_user_tier( $uid ) : null;
	$top  = $levels ? end( $levels ) : null;
	?>
	<!-- === J5-HOME-REWARDS-START === -->
	<section class="j5-block j5-block-alt j5-home-rewards" aria-labelledby="j5-home-rewards-t">
		<div class="j5-container">
			<div class="j5-home-rewards__grid">
				<div class="j5-home-rewards__copy">
					<h2 id="j5-home-rewards-t" class="j5-block-title">Earn Points on <span class="accent">Every Order.</span></h2>
					<p class="j5-home-compare__desc"><?php echo esc_html( $desc ); ?></p>
					<?php if ( $list ) : ?>
						<ul class="j5-home-compare__list">
							<?php foreach ( $list as $li ) : ?><li><?php echo j5hr_check(); // fixed markup ?><?php echo esc_html( $li ); ?></li><?php endforeach; ?>
						</ul>
					<?php endif; ?>
					<div class="j5-home-compare__ctas">
						<?php if ( $uid ) : ?>
							<a href="<?php echo esc_url( wc_get_account_endpoint_url( 'rewards' ) ); ?>" class="j5-btn j5-btn-primary">View Your Rewards <span class="arrow">&rarr;</span></a>
						<?php else : ?>
							<a href="<?php echo esc_url( wc_get_page_permalink( 'myaccount' ) . ( 'yes' === get_option( 'woocommerce_enable_myaccount_registration' ) ? '#j5-register' : '' ) ); ?>" class="j5-btn j5-btn-primary">Join J5 Rewards <span class="arrow">&rarr;</span></a>
							<a href="<?php echo esc_url( wc_get_page_permalink( 'myaccount' ) ); ?>" class="j5-btn j5-btn-ghost">Sign In</a>
						<?php endif; ?>
					</div>
					<?php if ( $uid ) : ?>
						<p class="j5-home-compare__note">You have <?php echo esc_html( number_format_i18n( j5rw_points( $uid ) ) ); ?> points<?php echo $mine ? ' · ' . esc_html( $mine['name'] ) . ' tier' : ''; ?>.</p>
					<?php endif; ?>
				</div>
				<?php if ( $levels ) : ?>
					<div class="j5-home-rewards__tiers">
						<?php foreach ( $levels as $l ) :
							$is = $mine ? (string) $mine['key'] === (string) $l['key'] : ( $top && (string) $top['key'] === (string) $l['key'] );
							?>
							<div class="j5-home-rewards__tier<?php echo $is ? ' is-on' : ''; ?>">
								<div class="j5-home-rewards__name"><?php echo esc_html( $l['name'] ); ?><?php echo $mine && $is ? ' · You' : ''; ?></div>
								<div class="j5-home-rewards__mult"><?php echo esc_html( wc_format_localized_decimal( (float) ( $l['earn_mult'] ?? 1 ) ) ); ?>x Points</div>
								<div class="j5-home-rewards__perks"><?php echo esc_html( j5rw_tier_perks_text( $l ) ); ?></div>
							</div>
						<?php endforeach; ?>
					</div>
				<?php endif; ?>
			</div>
		</div>
	</section>
	<!-- === J5-HOME-REWARDS-END === -->
	<?php
}

/* -------------------------------------------------------------------------
 * Deals & Bundles
 * ---------------------------------------------------------------------- */

/** Cards: array( product, badge, line, button ). Deals first, then bundles, max 4. */
function j5_home_deal_cards( $max = 4 ) {
	$cards = array();
	$seen  = array();
	if ( function_exists( 'j5dl_live_deals' ) ) {
		foreach ( j5dl_live_deals() as $d ) {
			$t = j5dl_side_targets( $d['buy'] );
			if ( ! $t ) continue;
			$pid = (int) key( $t );
			$p   = wc_get_product( $pid );
			if ( ! $p || isset( $seen[ $pid ] ) || 'publish' !== get_post_status( $pid ) ) continue;
			$seen[ $pid ] = 1;
			$cards[]      = array( 'p' => $p, 'badge' => 'DEAL', 'line' => j5dl_text( $d ), 'btn' => 'Shop the Deal' );
			if ( count( $cards ) >= $max ) return $cards;
		}
	}
	if ( function_exists( 'j5dl_feed' ) ) {
		foreach ( (array) ( j5dl_feed()['bundles'] ?? array() ) as $b ) {
			$pid = wc_get_product_id_by_sku( (string) ( $b['sku'] ?? '' ) );
			$p   = $pid ? wc_get_product( $pid ) : null;
			if ( ! $p || 'publish' !== get_post_status( $pid ) ) continue;
			$names   = array_map( function ( $c ) { return (string) $c['name']; }, (array) $b['components'] );
			$cards[] = array( 'p' => $p, 'badge' => 'BUNDLE', 'line' => implode( ' + ', array_slice( $names, 0, 3 ) ), 'btn' => 'Build Your Bundle' );
			if ( count( $cards ) >= $max ) return $cards;
		}
	}
	return $cards;
}

/** Theme product card with the Deal / Bundle badge, the deal line and the deal button (output-buffered edit of j5_render_product_card). */
function j5_home_deal_card( $c ) {
	ob_start();
	j5_render_product_card( $c['p'] );
	$html = ob_get_clean();
	$badge = '<span class="j5-prod-badge j5-prod-badge--deal">' . esc_html( $c['badge'] ) . '</span>';
	$html  = preg_replace( '#<span class="j5-prod-badge[^"]*">[^<]*</span>#', '', $html, 1 );
	$html  = preg_replace( '#(<a [^>]*class="j5-prod-img-wrap"[^>]*>)#', '$1' . $badge, $html, 1 );
	$html  = preg_replace( '#<div class="j5-prod-meta">.*?</div>#s', '<div class="j5-prod-meta"><div class="j5-prod-dealline">' . esc_html( $c['line'] ) . '</div></div>', $html, 1 );
	$link  = esc_url( $c['p']->get_permalink() );
	$html  = preg_replace( '#<a href="[^"]*" class="j5-prod-add"[^>]*>.*?</a>#s', '<a href="' . $link . '" class="j5-prod-add">' . esc_html( $c['btn'] ) . '</a>', $html, 1 );
	echo $html; // built by j5_render_product_card + escaped parts above
}

function j5_home_deals_section() {
	$cards = j5_home_deal_cards( 4 );
	if ( ! $cards ) return;
	?>
	<!-- === J5-HOME-DEALS-START === -->
	<section class="j5-block j5-home-deals" aria-labelledby="j5-home-deals-t">
		<div class="j5-container">
			<div class="j5-block-head">
				<div>
					<h2 id="j5-home-deals-t" class="j5-block-title">Deals &amp; <span class="accent">Bundles.</span></h2>
				</div>
			</div>
			<div class="j5-prod-grid">
				<?php foreach ( $cards as $c ) j5_home_deal_card( $c ); ?>
			</div>
		</div>
	</section>
	<!-- === J5-HOME-DEALS-END === -->
	<?php
}
