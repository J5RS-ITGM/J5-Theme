<?php
/**
 * J5 Tekto FAQ links (WC_TEKTO_FAQ_PAGE_HANDOFF_1, 12/22/2026)
 * -----------------------------------------------------------
 * Internal links into the Tekto Knives FAQ page (template-j5-tekto-faq.php):
 *   1. /brand/tekto/        a "Tekto Knives FAQ" link under the brand title.
 *   2. Tekto product pages  a short line under the description, linking to the
 *                           matching FAQ answers (OTF care on the OTF knives,
 *                           steel, warranty and shipping on all of them).
 * Nothing prints until the FAQ page exists and is published.
 *
 * @package j5-theme
 */

if ( ! defined( 'ABSPATH' ) ) exit;

/** URL of the published Tekto FAQ page, or '' when there isn't one. */
function j5_tekto_faq_url() {
	static $url = null;
	if ( null === $url ) {
		$page = get_page_by_path( 'tekto-knives-faq' );
		$url  = ( $page && 'publish' === $page->post_status ) ? (string) get_permalink( $page ) : '';
	}
	return $url;
}

/** Brand page: link under the H1 and brand description. */
add_action( 'j5_archive_hero_after_title', function () {
	if ( ! function_exists( 'j5_is_brand_archive' ) || ! j5_is_brand_archive() ) {
		return;
	}
	$term = get_queried_object();
	$url  = j5_tekto_faq_url();
	if ( ! $term || empty( $term->slug ) || 'tekto' !== $term->slug || '' === $url ) {
		return;
	}
	echo '<div class="j5rc-lead j5-tekto-faq-link"><p>Questions about OTF knives, steel, warranty or shipping? Read the <a href="' . esc_url( $url ) . '">Tekto Knives FAQ</a>.</p></div>';
}, 20 );

/** Product pages in brand Tekto: links to the matching FAQ answers, under the description. */
add_action( 'j5_product_after_description', function ( $product ) {
	if ( ! $product instanceof WC_Product || ! defined( 'J5_BRAND_TAX' ) ) {
		return;
	}
	$url = j5_tekto_faq_url();
	if ( '' === $url || ! has_term( 'tekto', J5_BRAND_TAX, $product->get_id() ) ) {
		return;
	}
	$otf   = in_array( $product->get_slug(), array( 'tekto-a2-badger', 'tekto-a4-humvee', 'tekto-a5-spry' ), true );
	$links = array();
	if ( $otf ) {
		$links[] = '<a href="' . esc_url( $url . '#otf-care' ) . '">OTF care and troubleshooting</a>';
	}
	$links[] = '<a href="' . esc_url( $url . '#steel' ) . '">blade steel</a>';
	$links[] = '<a href="' . esc_url( $url . '#warranty-cover' ) . '">the Tekto warranty</a>';
	$links[] = '<a href="' . esc_url( $url . '#laws-shipping' ) . '">knife laws and shipping</a>';
	$last    = array_pop( $links );
	echo '<div class="j5-product-description j5-tekto-faq-links"><p>More answers in the <a href="' . esc_url( $url ) . '">Tekto Knives FAQ</a>: ' . implode( ', ', $links ) . ' and ' . $last . '.</p></div>';
} );
