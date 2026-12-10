<?php
/**
 * J5 Description Shortcodes
 * Structured product description shortcodes rendered on single product pages.
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

function j5_shortcode_overview( $atts, $content = '' ) {
$content = trim( (string) $content );
if ( $content === '' ) { return ''; }
$atts = shortcode_atts( array( 'label' => 'Overview' ), $atts, 'j5_overview' );
$body = wpautop( do_shortcode( $content ) );
return '<div class="j5-desc-block j5-desc-block-overview">'
. '<h2 class="j5-desc-lbl">' . esc_html( $atts['label'] ) . '</h2>'
. '<div class="j5-desc-p">' . wp_kses_post( $body ) . '</div>'
. '</div>';
}
add_shortcode( 'j5_overview', 'j5_shortcode_overview' );

function j5_shortcode_features( $atts, $content = '' ) {
$content = trim( (string) $content );
if ( $content === '' ) { return ''; }
$atts = shortcode_atts( array( 'label' => 'Key Features' ), $atts, 'j5_features' );
$raw   = wp_strip_all_tags( $content );
$lines = preg_split( '/\r\n|\r|\n/', $raw );
$items = array();
foreach ( (array) $lines as $line ) {
$line = trim( $line );
if ( $line === '' ) { continue; }
$line = preg_replace( '/^[\-\*\x{2022}]\s*/u', '', $line );
if ( $line !== '' ) { $items[] = $line; }
}
if ( empty( $items ) ) { return ''; }
$li = '';
foreach ( $items as $item ) { $li .= '<li>' . esc_html( $item ) . '</li>'; }
return '<div class="j5-desc-block j5-desc-block-features">'
. '<h2 class="j5-desc-lbl">' . esc_html( $atts['label'] ) . '</h2>'
. '<ul class="j5-desc-feat">' . $li . '</ul>'
. '</div>';
}
add_shortcode( 'j5_features', 'j5_shortcode_features' );

function j5_shortcode_context( $atts, $content = '' ) {
$content = trim( (string) $content );
if ( $content === '' ) { return ''; }
$atts = shortcode_atts( array( 'label' => 'Operational Context' ), $atts, 'j5_context' );
$body = wpautop( do_shortcode( $content ) );
return '<div class="j5-desc-block j5-desc-block-context">'
. '<h2 class="j5-desc-lbl">' . esc_html( $atts['label'] ) . '</h2>'
. '<div class="j5-desc-case">' . wp_kses_post( $body ) . '</div>'
. '</div>';
}
add_shortcode( 'j5_context', 'j5_shortcode_context' );

function j5_shortcode_compliance( $atts, $content = '' ) {
$content = trim( wp_strip_all_tags( (string) $content ) );
if ( $content === '' ) { return ''; }
$atts = shortcode_atts( array( 'label' => 'Compliance &amp; Approvals' ), $atts, 'j5_compliance' );
$items = array_filter( array_map( 'trim', explode( ',', $content ) ) );
if ( empty( $items ) ) { return ''; }
$badges = '';
foreach ( $items as $item ) { $badges .= '<span class="j5-desc-badge">' . esc_html( $item ) . '</span>'; }
return '<div class="j5-desc-block j5-desc-block-compliance">'
. '<h2 class="j5-desc-lbl">' . wp_kses( $atts['label'], array() ) . '</h2>'
. '<div class="j5-desc-comp">' . $badges . '</div>'
. '</div>';
}
add_shortcode( 'j5_compliance', 'j5_shortcode_compliance' );

/**
 * J5-DESC-SEO (2026-12-10): clean up description HTML the theme does not control.
 * Old (legacy) descriptions carry their own <h1>, which doubles the page H1, and
 * <img> tags with no alt. Every <h1> becomes <h2>. An <img> with a missing or
 * empty alt gets the attachment's alt text (from its wp-image-ID class), else
 * the product name.
 */
function j5_desc_seo_fix( $html, $product_name = '' ) {
	if ( ! is_string( $html ) || '' === $html ) return $html;
	$html = preg_replace( '#<(/?)h1(\s[^>]*)?>#i', '<$1h2$2>', $html );
	return preg_replace_callback( '#<img\b[^>]*>#i', function ( $m ) use ( $product_name ) {
		$tag = $m[0];
		if ( preg_match( '#\salt\s*=\s*(["\'])\s*\S.*?\1#is', $tag ) ) return $tag; // has a real alt
		$alt = '';
		if ( preg_match( '#wp-image-(\d+)#', $tag, $id ) ) {
			$alt = trim( (string) get_post_meta( (int) $id[1], '_wp_attachment_image_alt', true ) );
		}
		if ( '' === $alt ) $alt = trim( wp_strip_all_tags( (string) $product_name ) );
		if ( '' === $alt ) return $tag;
		$tag = preg_replace( '#\salt\s*=\s*(["\'])\s*\1#i', '', $tag ); // drop alt=""
		return preg_replace( '#^<img\b#i', '<img alt="' . esc_attr( $alt ) . '"', $tag );
	}, $html );
}

/**
 * J5-IMG-ALT (2026-12-10): alt for a product image. The attachment's own alt
 * text first, else the product name. $n > 1 adds ", image N" so gallery
 * thumbs are not all the same string.
 */
function j5_product_image_alt( $attachment_id, $product_name, $n = 0 ) {
	$alt = $attachment_id ? trim( (string) get_post_meta( (int) $attachment_id, '_wp_attachment_image_alt', true ) ) : '';
	if ( '' !== $alt ) return $alt;
	$name = trim( wp_strip_all_tags( (string) $product_name ) );
	return $n > 1 ? $name . ', image ' . (int) $n : $name;
}

function j5_render_product_description( $description, $product = null ) {
if ( ! $description ) {
return '<p class="j5-tab-empty">No extended description available for this product. Contact us with any questions about fit, spec, or use-case.</p>';
}
if ( ! $product instanceof WC_Product && isset( $GLOBALS['product'] ) && $GLOBALS['product'] instanceof WC_Product ) { $product = $GLOBALS['product']; }
$pname = $product instanceof WC_Product ? $product->get_name() : '';
$has_structured = (bool) preg_match( '/\[j5_(overview|features|context|compliance)\b/', $description );
if ( $has_structured ) {
$rendered = do_shortcode( $description );
return '<div class="j5-product-description j5-desc-structured">' . j5_desc_seo_fix( wp_kses_post( $rendered ), $pname ) . '</div>';
}
$legacy = wpautop( $description );
if ( function_exists( 'j5_spec_tables_expand_in' ) ) { $legacy = j5_spec_tables_expand_in( $legacy ); } // J5-SPEC-TABLES
if ( function_exists( 'j5cmp_expand_in' ) ) { $legacy = j5cmp_expand_in( $legacy ); } // J5-COMPARE-SECTION
return '<div class="j5-product-description j5-desc-legacy">' . j5_desc_seo_fix( wp_kses_post( $legacy ), $pname ) . '</div>';
}
