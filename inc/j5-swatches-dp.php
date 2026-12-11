<?php
/**
 * J5 swatches from the dealer portal (WC_SWATCHES_CONTRACT_1, 2026-12-10).
 *
 *   PUT /wp-json/j5/v1/swatches   full replace of how each attribute shows on the
 *                                 product page selectors (DP is the source of truth)
 *   GET /wp-json/j5/v1/swatches   what the store holds + when it arrived
 *   Auth: X-J5-Hub-Secret = J5_HUB_DEFS_SECRET (j5_hub_defs_permission(), same as
 *   shipping-rules, brands and deals).
 *
 * Stored as received in option j5_swatches_dp. Read at render time:
 *
 *   - Attribute match: a WC attribute matches a feed attribute when its label
 *     (wc_attribute_label) equals the feed "name", or its slug (pa_ dropped)
 *     equals the feed "code" or the slug of the name. Case never matters.
 *     An attribute with no match keeps the theme's own display (pills /
 *     dropdown / theme-folder image swatches), exactly as before.
 *   - Value match: a store term matches a feed value by store_label first, then
 *     label, compared without case. code is DP's own key and is not compared
 *     with store slugs.
 *   - display: buttons -> text buttons; color -> round swatches; image -> square
 *     swatches (56 px, larger on hover/focus). A value whose swatch is null
 *     shows as a text button. image_url wins over colors; two colors split
 *     the chip left / right. image_url is hot linked (DP hosted).
 *   - products[].overrides[attr code][value code] replaces that value's swatch
 *     on that product only (matched by wc_product_id, then slug).
 *
 * Rendering lives in inc/j5-variation-display.php (j5_render_variation_groups),
 * which asks j5_sw_group() for a group's swatch plan. The cascade, stock state,
 * hidden select and Woo events are the existing engine (assets/js/j5-shop.js), so
 * price, stock, pictures and add to cart are untouched. On swatch groups an
 * option that is out of stock or not offered for the current picks shows struck
 * through and cannot be picked; the picked value's name shows next to the
 * attribute name (both in j5-shop.js, J5-SW).
 *
 * Product page selectors only. Shop cards and layered filters do not use this.
 *
 * @package j5-theme
 */

if ( ! defined( 'ABSPATH' ) ) exit;

const J5_SW_OPTION = 'j5_swatches_dp';

/* -------------------------------------------------------------------------
 * 1. Feed
 * ---------------------------------------------------------------------- */

add_action( 'rest_api_init', function () {
	register_rest_route( 'j5/v1', '/swatches', array(
		array(
			'methods'             => 'PUT',
			'permission_callback' => 'j5_hub_defs_permission',
			'callback'            => 'j5_sw_put',
		),
		array(
			'methods'             => 'GET',
			'permission_callback' => 'j5_hub_defs_permission',
			'callback'            => 'j5_sw_get',
		),
	) );
} );

function j5_sw_put( WP_REST_Request $request ) {
	$body = $request->get_json_params();
	if ( ! is_array( $body ) || ! isset( $body['attributes'] ) || ! is_array( $body['attributes'] ) ) {
		return new WP_REST_Response( array( 'ok' => false, 'error' => 'Expected {"attributes": [...], "products": [...]}.' ), 400 );
	}
	$displays = array( 'buttons', 'color', 'image', 'dropdown' );
	foreach ( $body['attributes'] as $i => $a ) {
		if ( ! is_array( $a ) || ( empty( $a['code'] ) && empty( $a['name'] ) ) ) {
			return new WP_REST_Response( array( 'ok' => false, 'error' => "Attribute {$i}: code or name is required." ), 400 );
		}
		if ( isset( $a['display'] ) && ! in_array( $a['display'], $displays, true ) ) {
			return new WP_REST_Response( array( 'ok' => false, 'error' => "Attribute {$i}: display must be one of " . implode( ', ', $displays ) . '.' ), 400 );
		}
		if ( isset( $a['values'] ) && ! is_array( $a['values'] ) ) {
			return new WP_REST_Response( array( 'ok' => false, 'error' => "Attribute {$i}: values must be a list." ), 400 );
		}
	}
	if ( isset( $body['products'] ) && ! is_array( $body['products'] ) ) {
		return new WP_REST_Response( array( 'ok' => false, 'error' => 'products must be a list.' ), 400 );
	}

	update_option( J5_SW_OPTION, array( 'received_at' => gmdate( 'c' ), 'feed' => $body ), true );
	j5_sw_cache( true );

	// Report feed attributes that match nothing on the store, so DP can show it.
	$unmatched = array();
	foreach ( $body['attributes'] as $a ) {
		if ( ! j5_sw_store_attr_exists( $a ) ) {
			$unmatched[] = isset( $a['name'] ) ? (string) $a['name'] : (string) $a['code'];
		}
	}
	$values = 0;
	foreach ( $body['attributes'] as $a ) { $values += isset( $a['values'] ) ? count( (array) $a['values'] ) : 0; }

	return rest_ensure_response( array(
		'ok'                  => true,
		'attributes'          => count( $body['attributes'] ),
		'values'              => $values,
		'products'            => isset( $body['products'] ) ? count( (array) $body['products'] ) : 0,
		'unmatched_attributes'=> $unmatched,
	) );
}

function j5_sw_get() {
	$stored = get_option( J5_SW_OPTION, array() );
	return rest_ensure_response( array(
		'ok'          => true,
		'received_at' => isset( $stored['received_at'] ) ? $stored['received_at'] : null,
		'feed'        => isset( $stored['feed'] ) ? $stored['feed'] : null,
	) );
}

/** The stored feed, indexed for lookups. Request-cached. */
function j5_sw_cache( $reset = false ) {
	static $cache = null;
	if ( $reset ) { $cache = null; return null; }
	if ( null !== $cache ) return $cache;
	$stored = get_option( J5_SW_OPTION, array() );
	$feed   = isset( $stored['feed'] ) && is_array( $stored['feed'] ) ? $stored['feed'] : array();
	$cache  = array(
		'attributes' => isset( $feed['attributes'] ) && is_array( $feed['attributes'] ) ? $feed['attributes'] : array(),
		'products'   => isset( $feed['products'] ) && is_array( $feed['products'] ) ? $feed['products'] : array(),
	);
	return $cache;
}

function j5_sw_norm( $s ) {
	return strtolower( trim( wp_specialchars_decode( wp_strip_all_tags( (string) $s ), ENT_QUOTES ) ) );
}

/* -------------------------------------------------------------------------
 * 2. Matching
 * ---------------------------------------------------------------------- */

/** Does a feed attribute match the WC attribute $attribute_name ("pa_color" or a custom name)? */
function j5_sw_attr_matches( $feed_attr, $attribute_name ) {
	$name  = isset( $feed_attr['name'] ) ? j5_sw_norm( $feed_attr['name'] ) : '';
	$code  = isset( $feed_attr['code'] ) ? sanitize_title( $feed_attr['code'] ) : '';
	$label = j5_sw_norm( wc_attribute_label( $attribute_name ) );
	$slug  = sanitize_title( preg_replace( '/^pa_/', '', (string) $attribute_name ) );
	if ( '' !== $name && $name === $label ) return true;
	if ( '' !== $code && $code === $slug ) return true;
	if ( '' !== $name && sanitize_title( $name ) === $slug ) return true;
	return false;
}

function j5_sw_store_attr_exists( $feed_attr ) {
	foreach ( wc_get_attribute_taxonomies() as $t ) {
		if ( j5_sw_attr_matches( $feed_attr, 'pa_' . $t->attribute_name ) ) return true;
	}
	return false; // custom (non taxonomy) attributes are matched per product at render time
}

/** Feed attribute for a WC attribute, or null. */
function j5_sw_feed_attr( $attribute_name ) {
	foreach ( j5_sw_cache()['attributes'] as $a ) {
		if ( is_array( $a ) && j5_sw_attr_matches( $a, $attribute_name ) ) return $a;
	}
	return null;
}

/** Feed value for a store term label: store_label first, then label. */
function j5_sw_feed_value( $feed_attr, $term_label ) {
	$want   = j5_sw_norm( $term_label );
	$values = isset( $feed_attr['values'] ) && is_array( $feed_attr['values'] ) ? $feed_attr['values'] : array();
	foreach ( $values as $v ) {
		if ( is_array( $v ) && isset( $v['store_label'] ) && '' !== (string) $v['store_label'] && j5_sw_norm( $v['store_label'] ) === $want ) return $v;
	}
	foreach ( $values as $v ) {
		if ( is_array( $v ) && isset( $v['label'] ) && j5_sw_norm( $v['label'] ) === $want ) return $v;
	}
	return null;
}

/** Override swatch for this product / attribute code / value code. false = no override. */
function j5_sw_override( $product, $attr_code, $value_code ) {
	if ( ! $product instanceof WC_Product || '' === (string) $attr_code || '' === (string) $value_code ) return false;
	$pid  = (int) $product->get_id();
	$slug = (string) $product->get_slug();
	$hit  = null;
	foreach ( j5_sw_cache()['products'] as $p ) { // id first
		if ( is_array( $p ) && ! empty( $p['wc_product_id'] ) && (int) $p['wc_product_id'] === $pid ) { $hit = $p; break; }
	}
	if ( ! $hit ) {
		foreach ( j5_sw_cache()['products'] as $p ) {
			if ( is_array( $p ) && ! empty( $p['slug'] ) && (string) $p['slug'] === $slug ) { $hit = $p; break; }
		}
	}
	if ( ! $hit || empty( $hit['overrides'] ) || ! is_array( $hit['overrides'] ) ) return false;
	foreach ( $hit['overrides'] as $ac => $vals ) {
		if ( sanitize_title( $ac ) !== sanitize_title( $attr_code ) || ! is_array( $vals ) ) continue;
		foreach ( $vals as $vc => $sw ) {
			if ( (string) $vc === (string) $value_code ) return is_array( $sw ) ? $sw : null;
		}
	}
	return false;
}

/** A clean swatch: array( 'colors' => [hex...] (max 2), 'image_url' => url|'' ) or null. */
function j5_sw_clean( $sw ) {
	if ( ! is_array( $sw ) ) return null;
	$img    = isset( $sw['image_url'] ) ? esc_url_raw( (string) $sw['image_url'] ) : '';
	$colors = array();
	foreach ( (array) ( isset( $sw['colors'] ) ? $sw['colors'] : array() ) as $c ) {
		$c = sanitize_hex_color( trim( (string) $c ) );
		if ( $c ) $colors[] = $c;
		if ( 2 === count( $colors ) ) break;
	}
	if ( '' === $img && ! $colors ) return null;
	return array( 'colors' => $colors, 'image_url' => $img );
}

/**
 * Swatch plan for one attribute group on one product, or null when the feed has
 * nothing for this attribute (the theme's own display stays).
 *
 * @param WC_Product $product
 * @param string     $attribute_name  "pa_color" or a custom attribute name
 * @param array      $labels          option value => store label (render order)
 * @return array|null array( 'display' => 'buttons'|'color'|'image'|'dropdown', 'options' => value => swatch|null )
 */
function j5_sw_group( $product, $attribute_name, $labels ) {
	$fa = j5_sw_feed_attr( $attribute_name );
	if ( ! $fa ) return null;
	$display = isset( $fa['display'] ) ? (string) $fa['display'] : 'dropdown';
	$code    = isset( $fa['code'] ) ? (string) $fa['code'] : '';
	$out     = array();
	foreach ( $labels as $value => $label ) {
		$sw = null;
		if ( 'color' === $display || 'image' === $display ) {
			$fv = j5_sw_feed_value( $fa, $label );
			if ( $fv ) {
				$ov = j5_sw_override( $product, $code, isset( $fv['code'] ) ? $fv['code'] : '' );
				$sw = j5_sw_clean( false !== $ov ? $ov : ( isset( $fv['swatch'] ) ? $fv['swatch'] : null ) );
			}
		}
		$out[ $value ] = $sw;
	}
	return array( 'display' => $display, 'options' => $out );
}

/** Inline style for a color chip. */
function j5_sw_chip_style( $colors ) {
	if ( 1 === count( $colors ) ) return 'background:' . $colors[0];
	return 'background:linear-gradient(90deg,' . $colors[0] . ' 0 50%,' . $colors[1] . ' 50% 100%)';
}

/**
 * Print the option buttons for a swatch group (inside the group, after the hidden select).
 * Options are .j5-variant-pill so the existing cascade in j5-shop.js drives them.
 */
function j5_sw_render_options( $plan, $labels, $current_value, $field_name ) {
	$kind = $plan['display'];
	printf( '<div class="j5-variant-pills j5-sw j5-sw--%1$s" data-attribute="%2$s">', esc_attr( $kind ), esc_attr( $field_name ) );
	foreach ( $labels as $value => $label ) {
		$sw     = isset( $plan['options'][ $value ] ) ? $plan['options'][ $value ] : null;
		$active = sanitize_title( $current_value ) === sanitize_title( $value ) ? ' active' : '';
		if ( ! $sw ) { // buttons display, or a swatch value with no swatch: text button
			printf( '<button type="button" class="j5-variant-pill j5-sw-text%1$s" data-value="%2$s" data-j5-label="%3$s">%4$s</button>',
				esc_attr( $active ), esc_attr( $value ), esc_attr( $label ), esc_html( $label ) );
			continue;
		}
		if ( '' !== $sw['image_url'] ) {
			$inner = '<span class="j5-sw-img"><img src="' . esc_url( $sw['image_url'] ) . '" alt="" width="56" height="56" loading="lazy" decoding="async"></span>';
			$cls   = 'j5-sw-opt j5-sw-opt--image';
		} else {
			$inner = '<span class="j5-sw-chip" style="' . esc_attr( j5_sw_chip_style( $sw['colors'] ) ) . '"></span>';
			$cls   = 'j5-sw-opt j5-sw-opt--color';
		}
		printf( '<button type="button" class="j5-variant-pill %1$s%2$s" data-value="%3$s" data-j5-label="%4$s" aria-label="%4$s" title="%4$s">%5$s</button>',
			esc_attr( $cls ), esc_attr( $active ), esc_attr( $value ), esc_attr( $label ), $inner ); // $inner built from escaped parts
	}
	echo '</div>';
}
