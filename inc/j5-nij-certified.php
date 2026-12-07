<?php
/**
 * J5 NIJ Certified indicator
 * --------------------------
 * Renders the "NIJ Certified" badge from one portal-published product meta key:
 *
 *   _j5_nij_certified   "yes" | "no" | ""   (parent product; variations inherit)
 *
 * The dealer portal is the source of truth and overwrites the key on every push.
 * The theme never writes it and never infers certification from the level
 * text, title or description. Only "yes" shows anything; "no" and "" show
 * nothing (never a negative badge).
 *
 * One guard (DP 2026-11-12): if the product's _j5_armor_spec carries
 * certification.claim and it is not "certified" (compliant / tested / ""),
 * the badge is withheld even when this key says "yes". The ?nij=yes shop
 * filter is a plain meta query on this key and does not apply that guard, so
 * the DP should keep the two in step.
 *
 *   j5_is_nij_certified( $product )      bool
 *   j5_render_nij_certified_tag()        product page tag, next to the LE Only line
 *   card badge                           via the j5_product_card_badges filter
 *   shop filter                          ?nij=yes (meta query), rendered in the sidebar
 *   j5_nij_cpl_html( $product )          NIJ CPL listing line + verify link (_j5_nij_cpl)
 *
 * @package astra-child
 */

if ( ! defined( 'ABSPATH' ) ) exit;

const J5_NIJ_META = '_j5_nij_certified';

/**
 * @param WC_Product|int $product
 * @return bool
 */
function j5_is_nij_certified( $product ) {
	$product = $product instanceof WC_Product ? $product : wc_get_product( $product );
	if ( ! $product ) return false;
	$id  = $product->get_parent_id() ? $product->get_parent_id() : $product->get_id();
	$raw = strtolower( trim( (string) get_post_meta( $id, J5_NIJ_META, true ) ) );
	if ( 'yes' !== $raw ) return false;
	// DP 2026-11-12: when the armor spec carries a certification claim, the word
	// "certified" may only print for claim == "certified". Specs without the
	// claim key (older pushes) leave the badge as it was.
	if ( function_exists( 'j5tm_spec' ) && function_exists( 'j5tm_claim' ) ) {
		$spec  = j5tm_spec( $id );
		$claim = $spec ? j5tm_claim( $spec['certification'] ?? null ) : null;
		if ( null !== $claim && 'certified' !== $claim ) return false;
	}
	return true;
}

/** Product page tag. Called from woocommerce/single-product.php right after the LE Only line. */
function j5_render_nij_certified_tag( $product ) {
	if ( ! j5_is_nij_certified( $product ) ) return;
	?>
	<div class="j5-nij" role="note">
		<span class="j5-nij__tag" title="On the NIJ Compliant Products List for its stated standard">
			<svg viewBox="0 0 24 24" width="13" height="13" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M12 2.5 4 5.5v6c0 5 3.4 8.6 8 10 4.6-1.4 8-5 8-10v-6l-8-3Z"/><path d="m8.5 12 2.3 2.3L15.5 9.6"/></svg>
			NIJ Certified
		</span>
		<span class="j5-nij__body">On the NIJ Compliant Products List for its stated standard.</span>
	</div>
	<?php
}

/* -------------------------------------------------------------------------
 * NIJ Compliant Products List entry (DP 2026-12-07)
 *
 *   _j5_nij_cpl   JSON {"url","direct","listee","model","level","standard","status"}
 *                 or "" when there is nothing to show (parent product)
 *
 *   url       link target, used exactly as sent. 0101.06 models: the model's own
 *             NIJ listing page; 0101.07 models (or no listing number yet): the
 *             NIJ Compliant Products List page.
 *   direct    true when url is the model's own listing. Picks the link text:
 *             true  "View this listing on the NIJ Compliant Products List"
 *             false "Verify on the NIJ Compliant Products List" (also when missing)
 *   standard  printed as sent, e.g. "NIJ 0101.06"
 *
 * The DP only sends this for plates whose claim is Certified and that are on
 * the NIJ list as Active or Inactive, and clears it on the next push when that
 * stops being true (DP sends it only for products marked NIJ certified whose
 * model is on the list as Active or Inactive). The theme renders it as sent: the link is {url} exactly,
 * never built from the other fields. Missing / empty / bad JSON / no http(s)
 * url / any display field empty renders nothing. status is not printed.
 * Shown in the Ballistics tab next to the NIJ protection level, and under the
 * rating line in the [j5_threat_matrix] shortcode (inc/j5-threat-matrix.php).
 * ----------------------------------------------------------------------- */

const J5_NIJ_CPL_META = '_j5_nij_cpl';

/** Decoded CPL entry, or null. */
function j5_nij_cpl( $product ) {
	$product = $product instanceof WC_Product ? $product : wc_get_product( $product );
	if ( ! $product ) return null;
	$id  = $product->get_parent_id() ? $product->get_parent_id() : $product->get_id();
	$raw = get_post_meta( $id, J5_NIJ_CPL_META, true );
	if ( ! is_string( $raw ) || '' === trim( $raw ) ) return null;
	$cpl = json_decode( $raw, true );
	if ( JSON_ERROR_NONE !== json_last_error() || ! is_array( $cpl ) ) return null;
	$out = array();
	foreach ( array( 'url', 'listee', 'model', 'level', 'standard' ) as $k ) {
		$v = $cpl[ $k ] ?? null;
		if ( ! is_scalar( $v ) || '' === trim( (string) $v ) ) return null;
		$out[ $k ] = trim( (string) $v );
	}
	if ( ! preg_match( '#^https?://#i', $out['url'] ) ) return null;
	$out['direct'] = true === filter_var( $cpl['direct'] ?? false, FILTER_VALIDATE_BOOLEAN );
	return $out;
}

/** "NIJ Certified. Listed as {model} by {listee}, Level {level}, {standard}." + link. Empty string when there is no entry. */
function j5_nij_cpl_html( $product ) {
	$cpl = j5_nij_cpl( $product );
	if ( ! $cpl ) return '';
	$text = sprintf( 'NIJ Certified. Listed as %s by %s, Level %s, %s.', $cpl['model'], $cpl['listee'], $cpl['level'], $cpl['standard'] );
	$link = $cpl['direct'] ? 'View this listing on the NIJ Compliant Products List' : 'Verify on the NIJ Compliant Products List';
	$shield = '<svg class="j5-nij-cpl__ico" viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M12 2.5 4 5.5v6c0 5 3.4 8.6 8 10 4.6-1.4 8-5 8-10v-6l-8-3Z"/><path d="m8.5 12 2.3 2.3L15.5 9.6"/></svg>';
	$ext    = '<svg class="j5-nij-cpl__ext" viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M14 4h6v6"/><path d="M20 4 10 14"/><path d="M18 14v5a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V7a1 1 0 0 1 1-1h5"/></svg>';
	return '<div class="j5-nij-cpl"><p class="j5-nij-cpl__txt">' . esc_html( $text ) . '</p>'
		. '<a class="j5-nij-cpl__btn" href="' . esc_url( $cpl['url'], array( 'http', 'https' ) ) . '" target="_blank" rel="noopener">'
		. $shield . '<span>' . esc_html( $link ) . '</span>' . $ext
		. '<span class="screen-reader-text"> (opens in a new tab)</span></a></div>';
}

/** Card badge (shop grid, category, brand, related). Sits after LE ONLY when both apply. */
add_filter( 'j5_product_card_badges', function ( $badges, $product ) {
	if ( j5_is_nij_certified( $product ) ) {
		$badges[] = array( 'class' => 'nij', 'label' => 'NIJ CERTIFIED' );
	}
	return $badges;
}, 20, 2 );

/** Shop filter: ?nij=yes limits the grid to certified products. */
function j5_nij_filter_active() {
	return isset( $_GET['nij'] ) && 'yes' === sanitize_key( $_GET['nij'] );
}

function j5_nij_filter_meta_query() {
	return array( 'key' => J5_NIJ_META, 'value' => 'yes', 'compare' => '=' );
}

/** Sidebar group: one pill. Uses the same toggle URL helper as the other pills. */
function j5_render_filter_nij() {
	if ( ! function_exists( 'j5_filter_toggle_url' ) ) return;
	$active = j5_nij_filter_active();
	?>
	<div class="j5-filter-group">
		<div class="j5-filter-head"><h4>Certification</h4><span class="toggle">−</span></div>
		<div class="j5-pill-row">
			<a href="<?php echo esc_url( j5_filter_toggle_url( 'nij', 'yes', false ) ); ?>" class="j5-pill <?php echo $active ? 'active' : ''; ?>">NIJ Certified</a>
		</div>
	</div>
	<?php
}
