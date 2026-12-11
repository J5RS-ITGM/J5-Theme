<?php
/**
 * Deals page (J5-DEALS-PAGE, Dec 10 2026). Served at /deals/ by inc/j5-home-rewards-deals.php, no WP page needed.
 *
 *   /deals/            every live deal: its wording, then every product that qualifies; then bundles.
 *   /deals/?deal=<id>  one deal (the deal popup's "Shop This Deal" button).
 *
 * Cards are the home page product cards with the Deal / Bundle badge and the deal line; the button
 * opens the product page so options (cut, size, set) are picked there. Nothing is added from here.
 *
 * @package j5-theme
 */

if ( ! defined( 'ABSPATH' ) ) exit;

$j5dp_one   = isset( $_GET['deal'] ) ? sanitize_text_field( wp_unslash( $_GET['deal'] ) ) : null; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
$j5dp_deals = function_exists( 'j5dl_live_deals' ) ? j5dl_live_deals() : array();
if ( null !== $j5dp_one ) {
	$j5dp_deals = array_values( array_filter( $j5dp_deals, function ( $d ) use ( $j5dp_one ) { return (string) $d['id'] === $j5dp_one; } ) );
}

get_header();
?>

<div class="j5-home j5-deals">

	<section class="j5-block j5-deals-hero">
		<div class="j5-container">
			<div class="j5-block-head">
				<div>
					<h1 class="j5-block-title"><?php echo null !== $j5dp_one && $j5dp_deals ? esc_html( wp_strip_all_tags( (string) $j5dp_deals[0]['name'] ) ) : 'Deals &amp; <span class="accent">Bundles.</span>'; ?></h1>
				</div>
				<?php if ( null !== $j5dp_one ) : ?><a href="<?php echo esc_url( j5dl_deals_url() ); ?>" class="j5-btn j5-btn-ghost">All Deals <span class="arrow">&rarr;</span></a><?php endif; ?>
			</div>
		</div>
	</section>

	<?php
	$j5dp_any = false;
	foreach ( $j5dp_deals as $d ) :
		$cards = j5_home_deal_cards( 0, (string) $d['id'], false );
		if ( ! $cards ) continue;
		$j5dp_any = true;
		?>
		<section class="j5-block j5-deals-group" id="deal-<?php echo esc_attr( sanitize_title( (string) $d['id'] ) ); ?>">
			<div class="j5-container">
				<div class="j5-deals-msg">
					<span class="j5-deal-callout__tag">Deal</span>
					<p class="j5-deals-msg__text"><?php echo esc_html( j5dl_text( $d ) ); ?></p>
					<p class="j5-deals-msg__how">Pick any product below and choose your options on its page. The deal items go in your cart with it.</p>
				</div>
				<div class="j5-prod-grid">
					<?php foreach ( $cards as $c ) j5_home_deal_card( $c ); ?>
				</div>
			</div>
		</section>
	<?php endforeach; ?>

	<?php
	if ( null === $j5dp_one ) :
		$bundle_cards = array_values( array_filter( j5_home_deal_cards(), function ( $c ) { return 'BUNDLE' === $c['badge']; } ) );
		if ( $bundle_cards ) :
			$j5dp_any = true;
			?>
			<section class="j5-block j5-deals-group" id="bundles">
				<div class="j5-container">
					<div class="j5-deals-msg">
						<span class="j5-deal-callout__tag">Bundles</span>
						<p class="j5-deals-msg__text">Build a bundle and save on the set.</p>
					</div>
					<div class="j5-prod-grid">
						<?php foreach ( $bundle_cards as $c ) j5_home_deal_card( $c ); ?>
					</div>
				</div>
			</section>
		<?php endif; ?>
	<?php endif; ?>

	<?php if ( ! $j5dp_any ) : ?>
		<section class="j5-block">
			<div class="j5-container">
				<p class="j5-deals-msg__text"><?php echo null !== $j5dp_one ? 'That deal has ended.' : 'No deals running right now.'; ?> <a href="<?php echo esc_url( function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'shop' ) : home_url( '/shop/' ) ); ?>">Shop all products</a></p>
			</div>
		</section>
	<?php endif; ?>

</div><!-- .j5-deals -->

<?php
get_footer();
