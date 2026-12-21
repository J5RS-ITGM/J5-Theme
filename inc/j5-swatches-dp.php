<?php
/**
 * J5 swatches from the dealer portal (WC_SWATCHES_CONTRACT_1, 2026-12-10; ADDENDUM_1 reticle
 * color and ADDENDUM_2 reticle styles + Reticle tab, 2026-12-18: see section 3).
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
		'attributes'     => isset( $feed['attributes'] ) && is_array( $feed['attributes'] ) ? $feed['attributes'] : array(),
		'products'       => isset( $feed['products'] ) && is_array( $feed['products'] ) ? $feed['products'] : array(),
		'reticle_color'  => isset( $feed['reticle_color'] ) && is_array( $feed['reticle_color'] ) ? $feed['reticle_color'] : array(),
		'reticle_styles' => isset( $feed['reticle_styles'] ) && is_array( $feed['reticle_styles'] ) ? $feed['reticle_styles'] : array(),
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

/**
 * A clean swatch, or null when it holds nothing to show:
 *   colors       [hex...] (max 2)
 *   image_url    url|''
 *   color_images key => url          (Addendum 1; only kept when reticle color is on, see j5_sw_group)
 *   instructional_url, instructional_color_images, instructional_note   (Addendum 2)
 */
function j5_sw_clean( $sw ) {
	if ( ! is_array( $sw ) ) return null;
	$img    = isset( $sw['image_url'] ) ? esc_url_raw( (string) $sw['image_url'] ) : '';
	$colors = array();
	foreach ( (array) ( isset( $sw['colors'] ) ? $sw['colors'] : array() ) as $c ) {
		$c = sanitize_hex_color( trim( (string) $c ) );
		if ( $c ) $colors[] = $c;
		if ( 2 === count( $colors ) ) break;
	}
	$out = array(
		'colors'                     => $colors,
		'image_url'                  => $img,
		'color_images'               => j5_sw_clean_map( isset( $sw['color_images'] ) ? $sw['color_images'] : null ),
		'instructional_url'          => isset( $sw['instructional_url'] ) ? esc_url_raw( (string) $sw['instructional_url'] ) : '',
		'instructional_color_images' => j5_sw_clean_map( isset( $sw['instructional_color_images'] ) ? $sw['instructional_color_images'] : null ),
		'instructional_note'         => isset( $sw['instructional_note'] ) ? trim( sanitize_text_field( (string) $sw['instructional_note'] ) ) : '',
	);
	if ( '' === $img && ! $colors && ! $out['color_images'] && '' === $out['instructional_url'] && ! $out['instructional_color_images'] ) return null;
	return $out;
}

/** color key => url map from the feed (keys are color value codes, e.g. "green"). */
function j5_sw_clean_map( $map ) {
	$out = array();
	if ( ! is_array( $map ) ) return $out;
	foreach ( $map as $k => $u ) {
		$k = strtolower( trim( (string) $k ) );
		$u = esc_url_raw( (string) $u );
		if ( '' !== $k && '' !== $u ) $out[ $k ] = $u;
	}
	return $out;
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
	$out     = array();
	foreach ( $labels as $value => $label ) {
		$sw = null;
		if ( 'color' === $display || 'image' === $display ) {
			$sw = j5_sw_value_swatch( $product, $attribute_name, $fa, $label );
			// J5-RT: a value DP has no picture for keeps the theme folder picture, if one exists.
			if ( 'image' === $display && ( ! $sw || ( '' === $sw['image_url'] && ! $sw['color_images'] && ! $sw['colors'] ) ) ) {
				$folder = j5_swatch_image_url( sanitize_title( $attribute_name ), $value );
				if ( '' !== $folder ) {
					$sw = $sw ? $sw : j5_sw_clean( array( 'image_url' => $folder ) );
					$sw['image_url'] = $folder;
				}
			}
		}
		$out[ $value ] = $sw;
	}
	return array(
		'display'   => $display,
		'options'   => $out,
		// J5-RT: reticle attributes with picture swatches show as a vertical list (thumbnail + name).
		'list'      => 'image' === $display && j5_sw_is_reticle_attr( $attribute_name ),
		// J5-RT-COLORLIST: Reticle Color / Illumination rows, each with the optic's reticle drawn in that color.
		'colorlist' => j5_sw_is_color_attr( $attribute_name ) && j5_sw_reticle_items( $product ),
		'product'   => $product,
		'feed_attr' => $fa,
	);
}

/**
 * One value's swatch on one product (Contract 1 + Addenda 1 and 2).
 * - products[].overrides replaces the swatch picture for every color (Add. 1 rule 7)
 *   but never the instructional pictures (Add. 2 rule 7).
 * - color_images / instructional_color_images are dropped unless reticle color is on
 *   and this is one of reticle_color.attributes (Add. 1 checks: "enabled false").
 */
function j5_sw_value_swatch( $product, $attribute_name, $fa, $label ) {
	$fv = j5_sw_feed_value( $fa, $label );
	if ( ! $fv ) return null;
	$code = isset( $fa['code'] ) ? (string) $fa['code'] : '';
	$base = j5_sw_clean( isset( $fv['swatch'] ) ? $fv['swatch'] : null );
	$ov   = j5_sw_override( $product, $code, isset( $fv['code'] ) ? $fv['code'] : '' );
	if ( false !== $ov ) {
		$sw = j5_sw_clean( $ov );
		if ( $sw ) {
			$sw['color_images'] = array();
			$sw['overridden']   = true;
		}
		if ( $base ) {
			$sw = $sw ? $sw : array( 'colors' => array(), 'image_url' => '', 'color_images' => array(), 'overridden' => true );
			foreach ( array( 'instructional_url', 'instructional_color_images', 'instructional_note' ) as $k ) { $sw[ $k ] = $base[ $k ]; }
		}
	} else {
		$sw = $base;
	}
	if ( $sw && ! j5_sw_color_on_for( $attribute_name ) ) {
		$sw['color_images']               = array();
		$sw['instructional_color_images'] = array();
	}
	return $sw;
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
	if ( ! empty( $plan['colorlist'] ) ) {
		j5_sw_render_color_list( $plan, $labels, $current_value, $field_name );
		return;
	}
	if ( ! empty( $plan['list'] ) ) {
		j5_sw_render_list( $plan, $labels, $current_value, $field_name );
		return;
	}
	printf( '<div class="j5-variant-pills j5-sw j5-sw--%1$s" data-attribute="%2$s">', esc_attr( $kind ), esc_attr( $field_name ) );
	foreach ( $labels as $value => $label ) {
		$sw     = isset( $plan['options'][ $value ] ) ? $plan['options'][ $value ] : null;
		$active = sanitize_title( $current_value ) === sanitize_title( $value ) ? ' active' : '';
		if ( $sw && '' === $sw['image_url'] && ! $sw['colors'] ) { $sw = null; } // instructional only: text button here
		if ( ! $sw ) { // buttons display, or a swatch value with no swatch: text button
			printf( '<button type="button" class="j5-variant-pill j5-sw-text%1$s" data-value="%2$s" data-j5-label="%3$s">%4$s</button>',
				esc_attr( $active ), esc_attr( $value ), esc_attr( $label ), esc_html( $label ) );
			continue;
		}
		if ( '' !== $sw['image_url'] ) {
			$inner = '<span class="j5-sw-img"><img src="' . esc_url( $sw['image_url'] ) . '" alt="' . esc_attr( j5_sw_alt( isset( $plan['product'] ) ? $plan['product'] : null, $label ) ) . '" width="56" height="56" loading="lazy" decoding="async"></span>';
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

/* -------------------------------------------------------------------------
 * 3. Reticles (WC_SWATCHES_CONTRACT_ADDENDUM_1 + ADDENDUM_2, 2026-12-18)
 *
 *   reticle_color  {enabled, default, attributes[], color_attributes[]}
 *                  With enabled true, a reticle swatch shows color_images[key] for the
 *                  product's color (picked on the form, or its only color) and image_url
 *                  otherwise. The swap is client side (j5-shop.js, J5-RT-COLOR) and only
 *                  changes pictures: never the picked variation, price, stock or main image.
 *   reticle_styles {swatch_style, attributes[]}
 *                  Products with one of these attributes get a "Reticle(s)" tab listing their
 *                  own reticle terms in selector order. The featured reticle (the one picked
 *                  on the form, else the first) shows instructional_url when it exists, else
 *                  the swatch picture, large and uncropped. Every reticle shows below as a
 *                  small card with the swatch picture, in a fixed order; the featured one is
 *                  outlined (cards never reshuffle). An Illumination toggle shows when the
 *                  product is sold in more than one reticle color and at least one reticle
 *                  has color pictures. Display only (Addendum 2 rule 8).
 *   instructional_note (optional, per value) shows under the featured picture. The store
 *                  never writes its own load note.
 *
 * Attribute codes in these blocks are DP codes. They are resolved through the feed's
 * attribute list (code -> feed attribute -> j5_sw_attr_matches), so a store taxonomy like
 * pa_j5-reticle-option-4 still matches by its label.
 * ---------------------------------------------------------------------- */

/** reticle_color, normalized. */
function j5_sw_rc() {
	$rc = j5_sw_cache()['reticle_color'];
	return array(
		'enabled'          => ! empty( $rc['enabled'] ),
		'default'          => isset( $rc['default'] ) && '' !== (string) $rc['default'] ? strtolower( (string) $rc['default'] ) : 'red',
		'attributes'       => isset( $rc['attributes'] ) && is_array( $rc['attributes'] ) ? array_values( array_map( 'strval', $rc['attributes'] ) ) : array(),
		'color_attributes' => isset( $rc['color_attributes'] ) && is_array( $rc['color_attributes'] ) ? array_values( array_map( 'strval', $rc['color_attributes'] ) ) : array(),
	);
}

/** reticle_styles, normalized. */
function j5_sw_rs() {
	$rs = j5_sw_cache()['reticle_styles'];
	return array(
		'swatch_style' => isset( $rs['swatch_style'] ) ? (string) $rs['swatch_style'] : 'plain',
		'attributes'   => isset( $rs['attributes'] ) && is_array( $rs['attributes'] ) ? array_values( array_map( 'strval', $rs['attributes'] ) ) : array(),
	);
}

/** Does any DP attribute code in $codes name the store attribute $attribute_name? */
function j5_sw_codes_match( $codes, $attribute_name ) {
	foreach ( (array) $codes as $code ) {
		$fa = null;
		foreach ( j5_sw_cache()['attributes'] as $a ) {
			if ( is_array( $a ) && isset( $a['code'] ) && sanitize_title( $a['code'] ) === sanitize_title( $code ) ) { $fa = $a; break; }
		}
		if ( j5_sw_attr_matches( $fa ? $fa : array( 'code' => $code ), $attribute_name ) ) return true;
	}
	return false;
}

/** Feed attribute for a DP code (or a stub with just the code). */
function j5_sw_feed_attr_by_code( $code ) {
	foreach ( j5_sw_cache()['attributes'] as $a ) {
		if ( is_array( $a ) && isset( $a['code'] ) && sanitize_title( $a['code'] ) === sanitize_title( $code ) ) return $a;
	}
	return array( 'code' => $code );
}

function j5_sw_color_on_for( $attribute_name ) {
	$rc = j5_sw_rc();
	return $rc['enabled'] && j5_sw_codes_match( $rc['attributes'], $attribute_name );
}

/** A reticle attribute: in reticle_styles.attributes or reticle_color.attributes. */
function j5_sw_is_reticle_attr( $attribute_name ) {
	$rc = j5_sw_rc();
	return j5_sw_codes_match( array_merge( j5_sw_rs()['attributes'], $rc['attributes'] ), $attribute_name );
}

/** Color key (the feed value code of a color term) for a color term label, or ''. */
function j5_sw_color_key( $color_fa, $term_label ) {
	$fv = j5_sw_feed_value( $color_fa, $term_label );
	return ( $fv && isset( $fv['code'] ) ) ? strtolower( (string) $fv['code'] ) : '';
}

/** Store label of a color key ("green" -> "Green"). */
function j5_sw_color_label( $color_fa, $key ) {
	foreach ( (array) ( isset( $color_fa['values'] ) ? $color_fa['values'] : array() ) as $v ) {
		if ( is_array( $v ) && isset( $v['code'] ) && strtolower( (string) $v['code'] ) === $key ) {
			if ( ! empty( $v['store_label'] ) ) return (string) $v['store_label'];
			if ( ! empty( $v['label'] ) ) return (string) $v['label'];
		}
	}
	return ucwords( str_replace( '-', ' ', $key ) );
}

/**
 * The product's reticle color setup (Addendum 1, section 3, steps 1 to 3). Request-cached.
 *
 * @return array|null null when reticle color is off or the product has no reticle color
 *                    attribute; otherwise array(
 *                      'def'   => 'red',
 *                      'field' => 'attribute_pa_reticle-color' when the color is a selector, else '',
 *                      'fixed' => color key when the product comes in one color, else '',
 *                      'opts'  => [ {slug, key, label} ] selector options in order (field only),
 *                    )
 */
function j5_sw_product_color( $product ) {
	static $memo = array();
	if ( ! $product instanceof WC_Product ) return null;
	$pid = (int) $product->get_id();
	if ( array_key_exists( $pid, $memo ) ) return $memo[ $pid ];
	$memo[ $pid ] = null;

	$rc = j5_sw_rc();
	if ( ! $rc['enabled'] || ! $rc['attributes'] ) return null;

	$attrs = $product->get_attributes();
	foreach ( $rc['color_attributes'] as $code ) {               // step 1: first color attribute the product has
		$color_fa = j5_sw_feed_attr_by_code( $code );
		foreach ( $attrs as $name => $attr ) {
			if ( ! $attr instanceof WC_Product_Attribute ) continue;
			$attr_name = $attr->get_name();
			if ( ! j5_sw_attr_matches( $color_fa, $attr_name ) ) continue;

			$opts = array();                                        // value => label, in term order
			if ( $attr->is_taxonomy() ) {
				foreach ( wc_get_product_terms( $pid, $attr_name, array( 'fields' => 'all' ) ) as $t ) {
					$opts[ $t->slug ] = wp_specialchars_decode( $t->name, ENT_QUOTES );
				}
			} else {
				foreach ( $attr->get_options() as $o ) { $opts[ (string) $o ] = (string) $o; }
			}
			$opts = array_filter( $opts, 'strlen', ARRAY_FILTER_USE_KEY );
			$out  = array( 'def' => $rc['default'], 'field' => '', 'fixed' => '', 'opts' => array(), 'attr' => $color_fa );

			if ( $product->is_type( 'variable' ) && $attr->get_variation() && count( $opts ) > 1 ) {   // step 2: a selector
				$out['field'] = 'attribute_' . sanitize_title( $attr_name );
				foreach ( $opts as $slug => $label ) {
					$out['opts'][] = array( 'slug' => (string) $slug, 'key' => j5_sw_color_key( $color_fa, $label ), 'label' => $label );
				}
			} elseif ( $opts ) {                                    // one color: the product's own value
				$out['fixed'] = j5_sw_color_key( $color_fa, reset( $opts ) );
			}
			return $memo[ $pid ] = $out;
		}
	}
	return $memo[ $pid ] = array( 'def' => $rc['default'], 'field' => '', 'fixed' => '', 'opts' => array(), 'attr' => array() ); // step 2: neither -> default
}

/**
 * Data the variation form needs for the color swap. Printed by j5_render_variation_groups()
 * as a hidden element; read by j5-shop.js (J5-RT-COLOR).
 */
function j5_sw_print_color_config( $product ) {
	$pc = j5_sw_product_color( $product );
	if ( ! $pc ) return;
	$map = array();
	foreach ( $pc['opts'] as $o ) { $map[ $o['slug'] ] = $o['key']; }
	$cfg = array( 'def' => $pc['def'], 'field' => $pc['field'], 'fixed' => $pc['fixed'], 'map' => (object) $map );
	printf( '<div class="j5-rt-colorcfg" hidden data-j5-rt-color="%s"></div>', esc_attr( wp_json_encode( $cfg ) ) );
}

/** Data attributes that let j5-shop.js swap a reticle swatch picture by color. */
function j5_sw_color_attrs( $sw ) {
	if ( ! $sw || empty( $sw['color_images'] ) ) return '';
	return sprintf( ' data-j5-img="%1$s" data-j5-cimg="%2$s"', esc_attr( $sw['image_url'] ), esc_attr( wp_json_encode( $sw['color_images'] ) ) );
}

/**
 * Vertical reticle list: one row per value, thumbnail + name (+ stock on the last group).
 * Same .j5-variant-pill buttons as every other swatch group, so the cascade drives them.
 */
function j5_sw_render_list( $plan, $labels, $current_value, $field_name ) {
	printf( '<div class="j5-variant-pills j5-sw j5-sw--image j5-sw--list" data-attribute="%s">', esc_attr( $field_name ) );
	foreach ( $labels as $value => $label ) {
		$sw     = isset( $plan['options'][ $value ] ) ? $plan['options'][ $value ] : null;
		$active = sanitize_title( $current_value ) === sanitize_title( $value ) ? ' active' : '';
		$img    = $sw ? $sw['image_url'] : '';
		$noimg  = ( '' === $img ) ? ' j5-sw-noimg' : '';
		$thumb  = ( $sw && ( '' !== $img || ! empty( $sw['color_images'] ) ) )
			? '<span class="j5-sw-img"><img src="' . esc_url( $img ) . '" alt="' . esc_attr( j5_sw_alt( isset( $plan['product'] ) ? $plan['product'] : null, $label ) ) . '" width="56" height="56" loading="lazy" decoding="async"></span>'
			: '';
		printf(
			'<button type="button" class="j5-variant-pill j5-sw-row%1$s%2$s" data-value="%3$s" data-j5-label="%4$s"%5$s>%6$s<span class="j5-sw-name">%7$s</span><span class="j5-sw-status"></span></button>',
			esc_attr( $active ),
			esc_attr( $noimg ),
			esc_attr( $value ),
			esc_attr( wp_specialchars_decode( $label, ENT_QUOTES ) ),
			j5_sw_color_attrs( $sw ), // escaped inside
			$thumb,                   // built from escaped parts
			esc_html( wp_specialchars_decode( $label, ENT_QUOTES ) )
		);
	}
	echo '</div>';
}

/* ---- Reticle tab ------------------------------------------------------- */

/**
 * The product's reticles for the tab, in selector order. Request-cached.
 *
 * @return array list of array( field, value, name, img, cimg{}, ins, icimg{}, note )
 */
function j5_sw_reticle_items( $product ) {
	static $memo = array();
	if ( ! $product instanceof WC_Product ) return array();
	$pid = (int) $product->get_id();
	if ( isset( $memo[ $pid ] ) ) return $memo[ $pid ];
	$memo[ $pid ] = array();

	$rs = j5_sw_rs();
	if ( ! $rs['attributes'] ) return array();

	$items = array();
	foreach ( $product->get_attributes() as $attr ) {
		if ( ! $attr instanceof WC_Product_Attribute ) continue;
		$name = $attr->get_name();
		if ( ! j5_sw_codes_match( $rs['attributes'], $name ) ) continue;
		$fa = j5_sw_feed_attr( $name );
		if ( ! $fa ) continue;

		$options = $attr->is_taxonomy()
			? wp_list_pluck( wc_get_product_terms( $pid, $name, array( 'fields' => 'all' ) ), 'slug' )
			: array_map( 'strval', $attr->get_options() );
		$labels  = j5_variation_option_labels( $product, $name, $options );
		$labels  = apply_filters( 'j5_variation_option_labels', $labels, $name, $product ); // same order as the selector
		$field   = ( $product->is_type( 'variable' ) && $attr->get_variation() ) ? 'attribute_' . sanitize_title( $name ) : '';

		foreach ( $labels as $value => $label ) {
			$label = wp_specialchars_decode( $label, ENT_QUOTES );
			$sw    = j5_sw_value_swatch( $product, $name, $fa, $label );
			$img   = $sw ? $sw['image_url'] : '';
			if ( '' === $img && ( ! $sw || ! $sw['color_images'] ) ) {
				$img = j5_swatch_image_url( sanitize_title( $name ), $value ); // theme folder fallback
			}
			$fv = j5_sw_feed_value( $fa, $label );
			$it = array(
				'field' => $field,
				'value' => (string) $value,
				'name'  => ( $fv && ! empty( $fv['store_label'] ) ) ? (string) $fv['store_label'] : $label,
				'img'   => $img,
				'cimg'  => $sw ? (object) $sw['color_images'] : (object) array(),
				'ins'   => $sw ? $sw['instructional_url'] : '',
				'icimg' => $sw ? (object) $sw['instructional_color_images'] : (object) array(),
				'note'  => $sw ? $sw['instructional_note'] : '',
				'ovr'   => $sw && ! empty( $sw['overridden'] ), // per product override: same picture for every color
			);
			if ( '' === $it['img'] && '' === $it['ins'] && ! (array) $it['cimg'] && ! (array) $it['icimg'] ) continue; // rule 3.2
			$items[] = $it;
		}
	}
	return $memo[ $pid ] = $items;
}

/** Tab button (woocommerce/single-product.php). Hidden when no reticle has a picture (rule 3.3). */
function j5_sw_reticle_tab_button( $product ) {
	$items = j5_sw_reticle_items( $product );
	if ( ! $items ) return;
	printf( '<button class="j5-tab-btn" data-tab="reticles">%s</button>', count( $items ) > 1 ? 'Reticles' : 'Reticle' );
}

/** Tab panel. The first reticle is rendered server side; j5-shop.js (J5-RT-TAB) takes over. */
function j5_sw_reticle_tab_panel( $product ) {
	$items = j5_sw_reticle_items( $product );
	if ( ! $items ) return;

	$pc   = j5_sw_product_color( $product );
	$opts = array();
	if ( $pc ) {
		foreach ( $pc['opts'] as $o ) {
			$hex    = j5_sw_color_hex( $o['key'] );
			$opts[] = array( 'slug' => $o['slug'], 'key' => $o['key'], 'label' => $o['label'], 'turn' => j5_sw_hue_turn( $hex ) );
		}
	} elseif ( j5_sw_has_color_rows( $product ) ) {
		// Reticle color is off in DP: still offer the toggle; the tab recolors the main drawing.
		foreach ( $product->get_attributes() as $attr ) {
			if ( ! $attr instanceof WC_Product_Attribute || ! $attr->get_variation() || ! j5_sw_is_color_attr( $attr->get_name() ) ) continue;
			$cfa = j5_sw_feed_attr( $attr->get_name() );
			$terms = $attr->is_taxonomy() ? wc_get_product_terms( $product->get_id(), $attr->get_name(), array( 'fields' => 'all' ) ) : array();
			$pairs = $terms ? array_combine( wp_list_pluck( $terms, 'slug' ), wp_list_pluck( $terms, 'name' ) ) : array_combine( $attr->get_options(), $attr->get_options() );
			foreach ( $pairs as $slug => $label ) {
				$key    = $cfa ? j5_sw_color_key( $cfa, $label ) : '';
				$opts[] = array( 'slug' => (string) $slug, 'key' => $key, 'label' => $label, 'turn' => j5_sw_hue_turn( j5_sw_color_hex( $key ) ) );
			}
			$pc = array( 'def' => j5_sw_rc()['default'], 'field' => 'attribute_' . sanitize_title( $attr->get_name() ), 'fixed' => '' );
			break;
		}
	}
	// Illumination toggle: the product is sold in more than one reticle color.
	$has_color_pics = true;
	$cfg = array(
		'items'  => $items,
		'def'    => $pc ? $pc['def'] : j5_sw_rc()['default'],
		'field'  => $pc ? $pc['field'] : '',
		'fixed'  => $pc ? $pc['fixed'] : '',
		'opts'   => $opts,
		'toggle' => $has_color_pics && count( $opts ) > 1,
		'main'   => j5_sw_reticle_main_mode(),
	);

	$first = $items[0];
	$fimg  = '' !== $first['ins'] ? $first['ins'] : $first['img'];
	?>
	<div class="j5-tab-panel" data-panel="reticles">
		<div class="j5-rt" data-j5-rt="<?php echo esc_attr( wp_json_encode( $cfg ) ); ?>">
			<div class="j5-rt-head">
				<div class="j5-rt-eyebrow">Your Reticle</div>
				<div class="j5-rt-colors" hidden>
					<span class="j5-rt-eyebrow j5-rt-eyebrow--mute">Illumination</span>
					<div class="j5-rt-seg" role="group" aria-label="Illumination color"></div>
				</div>
			</div>
			<div class="j5-rt-feature">
				<div class="j5-rt-fimg"><?php if ( '' !== $fimg ) : ?><img src="<?php echo esc_url( $fimg ); ?>" alt="<?php echo esc_attr( $first['name'] ); ?>" width="600" height="600" loading="lazy" decoding="async"><?php endif; ?></div>
				<div class="j5-rt-finfo">
					<h3 class="j5-rt-fname"><?php echo esc_html( $first['name'] ); ?></h3>
					<div class="j5-rt-fcolor" hidden></div>
					<p class="j5-rt-note"<?php echo '' === $first['note'] ? ' hidden' : ''; ?>><?php echo esc_html( $first['note'] ); ?></p>
					<span class="j5-rt-tag"<?php echo '' !== $first['ins'] ? ' hidden' : ''; ?>>No Range Chart</span>
				</div>
			</div>
			<?php if ( count( $items ) > 1 ) : ?>
			<div class="j5-rt-others">
				<div class="j5-rt-eyebrow">All Reticles for This Optic</div>
				<div class="j5-rt-grid">
					<?php foreach ( $items as $i => $it ) : $cimg = '' !== $it['img'] ? $it['img'] : $it['ins']; ?>
					<button type="button" class="j5-rt-card<?php echo 0 === $i ? ' j5-rt-card--on' : ''; ?>" data-i="<?php echo (int) $i; ?>" aria-pressed="<?php echo 0 === $i ? 'true' : 'false'; ?>">
						<span class="j5-rt-cimg"><?php if ( '' !== $cimg ) : ?><img src="<?php echo esc_url( $cimg ); ?>" alt="<?php echo esc_attr( j5_sw_alt( $product, $it['name'] ) ); ?>" width="600" height="600" loading="lazy" decoding="async"><?php endif; ?></span>
						<span class="j5-rt-cname"><?php echo esc_html( $it['name'] ); ?></span>
						<span class="j5-rt-cfoot" hidden></span>
					</button>
					<?php endforeach; ?>
				</div>
			</div>
			<?php endif; ?>
		</div>
	</div>
	<?php
}

/* ---- Shared reticle (WC_SWATCHES_CONTRACT_ADDENDUM_3, 2026-12-19) -------------------
 * DP sends a reticle that is the same on every variation (2a), or the one reticle of a
 * simple product (2d), as a plain non-variation attribute with one option. There is no
 * selector, so it renders as a display-only row in the form ("Reticle  [thumb] 6 MOA Dot").
 * The Reticles tab already reads non-variation attributes (j5_sw_reticle_items).
 * The attribute stays visible in Additional Information (Addendum 3, 3.4).
 */
function j5_sw_render_shared_reticle( $product ) {
	if ( ! $product instanceof WC_Product ) return;
	if ( j5_sw_has_color_rows( $product ) ) return; // the Reticle Color rows already show it (Dec 20)
	$rs = j5_sw_rs();
	$rc = j5_sw_rc();
	$codes = array_merge( $rs['attributes'], $rc['attributes'] );
	if ( ! $codes ) return;
	$pc  = j5_sw_product_color( $product );
	$key = ( $pc && '' === $pc['field'] && '' !== $pc['fixed'] && $pc['fixed'] !== $pc['def'] ) ? $pc['fixed'] : '';

	foreach ( $product->get_attributes() as $attr ) {
		if ( ! $attr instanceof WC_Product_Attribute ) continue;
		if ( $product->is_type( 'variable' ) && $attr->get_variation() ) continue; // a real choice: the selector shows it
		$name = $attr->get_name();
		if ( ! j5_sw_codes_match( $codes, $name ) ) continue;
		$fa = j5_sw_feed_attr( $name );
		if ( ! $fa ) continue;
		$options = $attr->is_taxonomy()
			? wp_list_pluck( wc_get_product_terms( $product->get_id(), $name, array( 'fields' => 'all' ) ), 'name' )
			: array_map( 'strval', $attr->get_options() );
		$options = array_values( array_filter( $options, 'strlen' ) );
		if ( 1 !== count( $options ) ) continue;                  // 2a / 2d: exactly one option
		$label = wp_specialchars_decode( $options[0], ENT_QUOTES );
		$sw    = j5_sw_value_swatch( $product, $name, $fa, $label );
		$img   = $sw ? $sw['image_url'] : '';
		if ( '' !== $key && $sw && ! empty( $sw['color_images'][ $key ] ) ) {
			$img = $sw['color_images'][ $key ];                    // simple product: its one color
		}
		$cattr = ( $pc && '' !== $pc['field'] ) ? j5_sw_color_attrs( $sw ) : '';
		$noimg = ( '' === $img ) ? ' j5-sw-noimg' : '';
		$thumb = ( '' !== $img || '' !== $cattr )
			? '<span class="j5-sw-img"><img src="' . esc_url( $img ) . '" alt="' . esc_attr( j5_sw_alt( $product, $label ) ) . '" width="56" height="56" loading="lazy" decoding="async"></span>'
			: '';
		$fv    = j5_sw_feed_value( $fa, $label );
		$shown = ( $fv && ! empty( $fv['store_label'] ) ) ? (string) $fv['store_label'] : $label;
		printf(
			'<div class="j5-rt-static"><div class="j5-variant-label">%1$s</div><div class="j5-sw j5-sw--list"><div class="j5-sw-row j5-sw-row--static%2$s"%3$s>%4$s<span class="j5-sw-name">%5$s</span></div></div></div>',
			esc_html( wc_attribute_label( $name, $product ) ),
			esc_attr( $noimg ),
			$cattr, // escaped in j5_sw_color_attrs
			$thumb, // built from escaped parts
			esc_html( $shown )
		);
		return; // one reticle row
	}
}

/**
 * How a reticle picked on the form shows on the main product picture (J5-RT-INSET, 2026-12-19).
 *   inset   (default) a small labeled card over the product photo; tap opens it large
 *   replace           the reticle takes over the main picture (the Dec 18 behavior)
 *   off               the main picture never changes; the Reticles tab still works
 * Switch on the server, no deploy:
 *   wp option update j5_reticle_main_mode replace
 *   wp option delete j5_reticle_main_mode          (back to inset)
 */
function j5_sw_reticle_main_mode() {
	$m = (string) apply_filters( 'j5_reticle_main_mode', get_option( 'j5_reticle_main_mode', 'inset' ) );
	return in_array( $m, array( 'inset', 'replace', 'off' ), true ) ? $m : 'inset';
}

/* ---- Reticle color as rows (J5-RT-COLORLIST, 2026-12-19) ---------------------------
 * A Reticle Color / Illumination selector (reticle_color.color_attributes) on a product
 * that has a reticle shows as the same vertical rows as the reticle list. Each row's
 * thumbnail is the product's reticle drawn in that color (color_images[key], or
 * image_url for the default color). With no picture for a color the row shows a color
 * dot instead. j5-shop.js keeps the thumbnails on the picked reticle (section 11).
 */
function j5_sw_is_color_attr( $attribute_name ) {
	$rc = j5_sw_rc();
	return $rc['color_attributes'] && j5_sw_codes_match( $rc['color_attributes'], $attribute_name );
}

/** Dot color for a color key when there is no picture. */
function j5_sw_color_hex( $key, $sw = null ) {
	if ( $sw && ! empty( $sw['colors'][0] ) ) return $sw['colors'][0];
	$map = array( 'red' => '#d8343a', 'green' => '#2e9e4f', 'gold' => '#d9a441', 'amber' => '#d9a441', 'blue' => '#3b82f6', 'white' => '#eceae2', 'orange' => '#f08a24' );
	return isset( $map[ $key ] ) ? $map[ $key ] : '#8a8f94';
}

/**
 * CSS hue-rotate (degrees) that turns the red main drawing into $hex. Used only when DP
 * has no drawing in that color, so the row and the tab still show the reticle at its
 * true size instead of a plain dot (J5-RT-TINT).
 */
function j5_sw_hue_turn( $hex ) {
	$hex = ltrim( (string) $hex, '#' );
	if ( 3 === strlen( $hex ) ) { $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2]; }
	if ( 6 !== strlen( $hex ) ) return 0;
	$r = hexdec( substr( $hex, 0, 2 ) ) / 255; $g = hexdec( substr( $hex, 2, 2 ) ) / 255; $b = hexdec( substr( $hex, 4, 2 ) ) / 255;
	$max = max( $r, $g, $b ); $min = min( $r, $g, $b ); $d = $max - $min;
	if ( 0.0 == $d ) return 0;
	if ( $max === $r ) { $h = 60 * fmod( ( $g - $b ) / $d, 6 ); }
	elseif ( $max === $g ) { $h = 60 * ( ( $b - $r ) / $d + 2 ); }
	else { $h = 60 * ( ( $r - $g ) / $d + 4 ); }
	$from = 358; // DP's red #F01519
	return (int) round( fmod( $h - $from + 720, 360 ) );
}

/** Does this product show its Reticle Color selector as reticle rows? */
function j5_sw_has_color_rows( $product ) {
	if ( ! $product instanceof WC_Product || ! $product->is_type( 'variable' ) || ! j5_sw_reticle_items( $product ) ) return false;
	foreach ( $product->get_attributes() as $attr ) {
		if ( ! $attr instanceof WC_Product_Attribute || ! $attr->get_variation() ) continue;
		if ( count( array_filter( array_map( 'strval', $attr->get_options() ), 'strlen' ) ) < 2 ) continue;
		if ( j5_sw_is_color_attr( $attr->get_name() ) && j5_sw_feed_attr( $attr->get_name() ) ) return true;
	}
	return false;
}

function j5_sw_render_color_list( $plan, $labels, $current_value, $field_name ) {
	$product = $plan['product'];
	$items   = j5_sw_reticle_items( $product );
	$it      = $items ? $items[0] : null; // the shared reticle, or the first one until a reticle is picked
	$rc      = j5_sw_rc();
	$color_fa = $plan['feed_attr']; // this color attribute's feed entry (keys = its value codes)
	printf( '<div class="j5-variant-pills j5-sw j5-sw--image j5-sw--list j5-sw--colorlist" data-attribute="%s">', esc_attr( $field_name ) );
	foreach ( $labels as $value => $label ) {
		$label  = wp_specialchars_decode( $label, ENT_QUOTES );
		$active = sanitize_title( $current_value ) === sanitize_title( $value ) ? ' active' : '';
		$key    = $color_fa ? j5_sw_color_key( $color_fa, $label ) : '';
		$pic    = '';
		if ( $it ) {
			$cimg = (array) $it['cimg']; // empty when reticle color is off, so only the default color gets a picture
			$pic  = ( '' === $key || $key === $rc['default'] ) ? $it['img'] : ( isset( $cimg[ $key ] ) ? $cimg[ $key ] : '' );
		}
		$sw   = isset( $plan['options'][ $value ] ) ? $plan['options'][ $value ] : null;
		$hex  = j5_sw_color_hex( $key, $sw );
		$turn = j5_sw_hue_turn( $hex );
		$tint = '';
		if ( '' === $pic && $it && '' !== $it['img'] && empty( $it['ovr'] ) ) { // no drawing in this color: recolor the main one
			$pic  = $it['img'];
			$tint = ' style="filter:hue-rotate(' . (int) $turn . 'deg)"';
		}
		printf(
			'<button type="button" class="j5-variant-pill j5-sw-row%1$s%2$s" data-value="%3$s" data-j5-label="%4$s" data-j5-ckey="%5$s" data-j5-turn="%6$d">'
			. '<span class="j5-sw-img"><img src="%7$s" alt="%13$s" width="56" height="56" loading="lazy" decoding="async"%8$s%9$s><span class="j5-sw-cdot" style="background:%10$s"%11$s></span></span>'
			. '<span class="j5-sw-name">%12$s</span><span class="j5-sw-status"></span></button>',
			esc_attr( $active ),
			'' === $pic ? ' j5-sw-dotonly' : '',
			esc_attr( $value ),
			esc_attr( $label ),
			esc_attr( $key ),
			$turn,
			esc_url( $pic ),
			$tint,
			'' === $pic ? ' hidden' : '',
			esc_attr( $hex ),
			'' === $pic ? '' : ' hidden',
			esc_html( $label ),
			esc_attr( j5_sw_alt( $product, $label, 'color' ) )
		);
	}
	echo '</div>';
}

/**
 * Alt text for reticle and illumination pictures: "EOTech EXPS3 68 MOA Ring with 1 MOA Dot reticle".
 * The product name is left out when the label already starts with it. J5-RT-ALT
 */
function j5_sw_alt( $product, $label, $kind = 'reticle' ) {
	$label = trim( wp_strip_all_tags( wp_specialchars_decode( (string) $label, ENT_QUOTES ) ) );
	$name  = ( $product instanceof WC_Product ) ? trim( wp_strip_all_tags( $product->get_name() ) ) : '';
	$tail  = 'color' === $kind ? 'reticle illumination' : 'reticle';
	if ( false !== stripos( $label, 'reticle' ) && 'reticle' === $kind ) $tail = '';
	$parts = array();
	if ( '' !== $name && 0 !== stripos( $label, $name ) ) $parts[] = $name;
	$parts[] = $label;
	if ( '' !== $tail ) $parts[] = $tail;
	return implode( ' ', $parts );
}
