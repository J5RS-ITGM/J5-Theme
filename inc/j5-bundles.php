<?php
/**
 * J5 Bundles from the dealer portal (WC_DEALS_BUNDLES_CONTRACT_1 sections 4 and 5, 2026-12-10).
 *
 * The bundles arrive in the same feed as deals (PUT /wp-json/j5/v1/deals, inc/j5-deals.php),
 * which calls j5bd_validate() and then j5bd_sync().
 *
 * STORE PAGE
 *   One WC product per bundle, keyed on the bundle SKU (never a real inventory SKU).
 *   Created as a simple product: name, SKU, category (created when missing), price =
 *   from_price (listing + schema), meta _j5_bundle_id. Updates keep anything edited
 *   by hand on the page (description, images). A bundle that leaves the feed goes to
 *   draft; nothing is deleted and order history is untouched.
 *   The bundle product itself is never purchasable. Its page shows a picker
 *   (j5bd_render_form) with one row per component, that component's own attribute
 *   selectors limited to the DP variants list, a live price, and Add Bundle to Cart.
 *
 * CART
 *   Add to cart puts each component in as its own line (product_id, variation_id, sku,
 *   quantity = component qty x bundle qty) tagged j5_bundle {id, sku, group}. The lines
 *   of one bundle move together: no quantity box, removing one removes the group, and a
 *   group that is no longer whole loses the bundle tag (and its price).
 *   The bundle price is an auto-applied virtual coupon "j5-bundle-<id>" on the component
 *   lines (subtotal = regular price, total = charged, contract 5.2), shown as
 *   "Bundle: <name>". Prices come from the live feed at every cart calculation.
 *   stacks.verification false -> typed coupons give nothing on the bundle's lines.
 *   stacks.deals false -> the lines neither qualify for nor receive a deal (inc/j5-deals.php).
 *   Factory order savings, in production savings and refunds behave on a component
 *   line exactly as for that product bought alone (contract 5). Plates bought in a
 *   bundle go in as standard lines; the ArmorSync shelf-unit picker is not offered
 *   inside a bundle.
 *
 * ORDER: line meta _j5_bundle_id and _j5_bundle_sku on every component line; no line
 * with the bundle SKU ever reaches the order.
 *
 * @package j5-theme
 */

if ( ! defined( 'ABSPATH' ) ) exit;

const J5BD_PREFIX = 'j5-bundle-';

/* -------------------------------------------------------------------------
 * 1. Feed: validate + sync store pages
 * ---------------------------------------------------------------------- */

function j5bd_validate( $bundles ) {
	$skus = array();
	foreach ( (array) $bundles as $i => $b ) {
		$label = isset( $b['sku'] ) ? $b['sku'] : "#{$i}";
		if ( ! is_array( $b ) || empty( $b['id'] ) || empty( $b['sku'] ) || empty( $b['name'] ) ) return "Bundle {$label}: id, sku and name are required.";
		if ( isset( $skus[ strtolower( $b['sku'] ) ] ) ) return "Bundle {$label}: sku is used twice.";
		$skus[ strtolower( $b['sku'] ) ] = 1;
		if ( empty( $b['components'] ) || ! is_array( $b['components'] ) ) return "Bundle {$label}: components are required.";
		$keys = array();
		foreach ( $b['components'] as $c ) {
			if ( empty( $c['key'] ) || empty( $c['variants'] ) ) return "Bundle {$label}: every component needs a key and variants.";
			$keys[] = (string) $c['key'];
		}
		$mode = $b['price']['mode'] ?? '';
		if ( ! in_array( $mode, array( 'fixed', 'percent', 'amount' ), true ) ) return "Bundle {$label}: price.mode must be fixed, percent or amount.";
		if ( ! isset( $b['price']['value'] ) || ! is_numeric( $b['price']['value'] ) ) return "Bundle {$label}: price.value must be a number.";
		if ( 'fixed' !== $mode ) {
			$on = (string) ( $b['price']['discount_on'] ?? 'all' );
			if ( 'all' !== $on && ! in_array( $on, $keys, true ) ) return "Bundle {$label}: discount_on must be \"all\" or a component key.";
		}
		$other = wc_get_product_id_by_sku( (string) $b['sku'] );
		if ( $other && ! get_post_meta( $other, '_j5_bundle_id', true ) ) return "Bundle {$label}: that SKU belongs to a real product on the store.";
	}
	return '';
}

/** Create / update one store product per bundle; draft the ones that left. */
function j5bd_sync( $bundles ) {
	$res  = array( 'created' => 0, 'updated' => 0, 'drafted' => 0, 'products' => array() );
	$seen = array();
	foreach ( (array) $bundles as $b ) {
		$pid = wc_get_product_id_by_sku( (string) $b['sku'] );
		if ( ! $pid ) {
			$q   = get_posts( array( 'post_type' => 'product', 'post_status' => 'any', 'numberposts' => 1, 'fields' => 'ids', 'meta_key' => '_j5_bundle_id', 'meta_value' => (string) $b['id'] ) );
			$pid = $q ? (int) $q[0] : 0;
		}
		$p   = $pid ? wc_get_product( $pid ) : null;
		$new = ! $p;
		if ( $new ) {
			$p = new WC_Product_Simple();
			$p->set_short_description( j5bd_components_text( $b ) );
		}
		$p->set_name( (string) $b['name'] );
		$p->set_sku( (string) $b['sku'] );
		$p->set_regular_price( isset( $b['from_price'] ) ? wc_format_decimal( $b['from_price'] ) : '' );
		$p->set_sale_price( '' );
		$p->set_manage_stock( false );
		$p->set_stock_status( 'instock' );
		$p->set_status( 'publish' );
		if ( $new ) $p->set_catalog_visibility( 'visible' );
		$cat = j5bd_category_id( (string) ( $b['category'] ?? '' ) );
		if ( $cat ) $p->set_category_ids( array_values( array_unique( array_merge( $new ? array() : $p->get_category_ids(), array( $cat ) ) ) ) );
		$p->update_meta_data( '_j5_bundle_id', (string) $b['id'] );
		$p->update_meta_data( '_j5_bundle', wp_json_encode( $b ) );
		$id = $p->save();
		$seen[] = $id;
		$res[ $new ? 'created' : 'updated' ]++;
		$res['products'][] = array( 'id' => (string) $b['id'], 'sku' => (string) $b['sku'], 'wc_product_id' => $id, 'url' => get_permalink( $id ) );
	}
	$old = get_posts( array( 'post_type' => 'product', 'post_status' => array( 'publish', 'private' ), 'numberposts' => -1, 'fields' => 'ids', 'meta_key' => '_j5_bundle_id', 'meta_compare' => 'EXISTS' ) );
	foreach ( $old as $id ) {
		if ( in_array( (int) $id, $seen, true ) ) continue;
		wp_update_post( array( 'ID' => $id, 'post_status' => 'draft' ) );
		$res['drafted']++;
	}
	return $res;
}

function j5bd_category_id( $name ) {
	$name = trim( $name );
	if ( '' === $name ) return 0;
	$t = get_term_by( 'name', $name, 'product_cat' );
	if ( $t ) return (int) $t->term_id;
	$r = wp_insert_term( $name, 'product_cat' );
	return is_wp_error( $r ) ? 0 : (int) $r['term_id'];
}

function j5bd_components_text( $b ) {
	$li = array();
	foreach ( $b['components'] as $c ) $li[] = '<li>' . esc_html( ( (int) $c['qty'] > 1 ? (int) $c['qty'] . ' x ' : '' ) . $c['name'] ) . '</li>';
	return '<p>This bundle includes:</p><ul>' . implode( '', $li ) . '</ul>';
}

/* -------------------------------------------------------------------------
 * 2. Lookups
 * ---------------------------------------------------------------------- */

function j5bd_is_bundle( $product ) {
	return $product instanceof WC_Product && '' !== (string) $product->get_meta( '_j5_bundle_id' );
}

/** Live bundle definition by id (from the deals feed; product meta as a fallback). */
function j5bd_bundle( $id, $product = null ) {
	if ( function_exists( 'j5dl_feed' ) ) {
		foreach ( (array) ( j5dl_feed()['bundles'] ?? array() ) as $b ) {
			if ( (string) $b['id'] === (string) $id ) return $b;
		}
	}
	return null; // left the feed: not sellable
}

/** WC product for a DP variant entry: variation id, else product id, else SKU. */
function j5bd_variant_product( $comp, $v ) {
	if ( ! empty( $v['wc_variation_id'] ) ) return wc_get_product( (int) $v['wc_variation_id'] );
	if ( ! empty( $comp['wc_product_id'] ) && empty( $v['sku'] ) ) return wc_get_product( (int) $comp['wc_product_id'] );
	$id = ! empty( $v['sku'] ) ? wc_get_product_id_by_sku( (string) $v['sku'] ) : 0;
	if ( ! $id && ! empty( $comp['wc_product_id'] ) ) $id = (int) $comp['wc_product_id'];
	return $id ? wc_get_product( $id ) : null;
}

function j5bd_buyable( $p ) {
	return $p instanceof WC_Product && $p->is_purchasable() && ( $p->is_in_stock() || $p->backorders_allowed() )
		&& ( ! function_exists( 'j5_get_fulfillment' ) || ! function_exists( 'j5_fulfillment_blocks_cart' ) || ! j5_fulfillment_blocks_cart( j5_get_fulfillment( $p->get_parent_id() ? wc_get_product( $p->get_parent_id() ) : $p ) ) );
}

/**
 * Discount per component for one bundle pick (pure).
 * @param array $b      bundle
 * @param array $prices component key => unit price of the chosen variant
 * @param int   $bqty   bundles
 * @return array key => discount for that component (all units)
 */
function j5bd_discounts( $b, $prices, $bqty = 1 ) {
	$bqty  = max( 1, (int) $bqty );
	$lines = array();
	$total = 0;
	foreach ( $b['components'] as $c ) {
		$k = (string) $c['key'];
		$lines[ $k ] = round( (float) ( $prices[ $k ] ?? 0 ) * max( 1, (int) $c['qty'] ) * $bqty, 2 );
		$total += $lines[ $k ];
	}
	$mode = $b['price']['mode'];
	$val  = max( 0, (float) $b['price']['value'] );
	$on   = (string) ( $b['price']['discount_on'] ?? 'all' );
	$out  = array_fill_keys( array_keys( $lines ), 0.0 );
	if ( 'fixed' === $mode ) {
		$off     = max( 0, $total - $val * $bqty );
		$targets = $lines;
	} else {
		$targets = 'all' === $on ? $lines : array_intersect_key( $lines, array( $on => 1 ) );
		$tsum    = array_sum( $targets );
		$off     = 'percent' === $mode ? $tsum * min( 100, $val ) / 100 : min( $tsum, $val * $bqty );
	}
	$tsum = array_sum( $targets );
	if ( $off <= 0 || $tsum <= 0 ) return $out;
	$off  = round( $off, 2 );
	$left = $off;
	$keys = array_keys( $targets );
	foreach ( $keys as $i => $k ) {
		$share     = ( $i === count( $keys ) - 1 ) ? $left : round( $off * $targets[ $k ] / $tsum, 2 );
		$out[ $k ] = min( $targets[ $k ], $share );
		$left     -= $out[ $k ];
	}
	return $out;
}

/* -------------------------------------------------------------------------
 * 3. Store page
 * ---------------------------------------------------------------------- */

add_filter( 'woocommerce_is_purchasable', function ( $ok, $product ) {
	return j5bd_is_bundle( $product ) ? false : $ok;
}, 20, 2 );

add_filter( 'woocommerce_get_price_html', function ( $html, $product ) {
	if ( ! j5bd_is_bundle( $product ) || '' === (string) $product->get_regular_price() ) return $html;
	return '<span class="j5-bundle-from">From</span> ' . wc_price( (float) $product->get_regular_price() );
}, 20, 2 );

/** One row per component: variant data for the picker. */
function j5bd_component_options( $comp ) {
	$opts = array();
	foreach ( (array) $comp['variants'] as $i => $v ) {
		$p = j5bd_variant_product( $comp, $v );
		if ( ! $p ) continue;
		$attrs = array();
		if ( $p->is_type( 'variation' ) ) {
			foreach ( $p->get_variation_attributes( false ) as $tax => $val ) {
				$label = wc_attribute_label( $tax, $p );
				$name  = $val;
				if ( taxonomy_exists( $tax ) ) { $t = get_term_by( 'slug', $val, $tax ); if ( $t ) $name = $t->name; }
				$attrs[ wp_specialchars_decode( $label ) ] = wp_specialchars_decode( (string) $name );
			}
		}
		$state = ! j5bd_buyable( $p ) ? 'out' : ( $p->is_on_backorder() ? 'special' : 'in' );
		$opts[] = array(
			'i'     => $i,
			'sku'   => (string) ( $v['sku'] ?? $p->get_sku() ),
			'price' => (float) ( isset( $v['price'] ) && '' !== $v['price'] ? $v['price'] : $p->get_price() ),
			'attrs' => $attrs,
			'state' => $state,
			'text'  => $attrs ? implode( ', ', $attrs ) : (string) ( $v['sku'] ?? '' ),
		);
	}
	return $opts;
}

/** The picker. Called from woocommerce/single-product.php in place of the normal cart form. */
function j5bd_render_form( $product ) {
	$b = j5bd_bundle( $product->get_meta( '_j5_bundle_id' ) );
	if ( ! $b ) {
		echo '<div class="j5-add-to-cart-row j5-cart-blocked"><button type="button" class="j5-add-to-cart-btn is-disabled" disabled aria-disabled="true">Currently Unavailable</button></div>';
		return;
	}
	$data = array( 'price' => $b['price'], 'components' => array() );
	foreach ( $b['components'] as $c ) {
		$data['components'][] = array( 'key' => (string) $c['key'], 'qty' => max( 1, (int) $c['qty'] ), 'options' => j5bd_component_options( $c ) );
	}
	wp_enqueue_script( 'j5-bundles', get_stylesheet_directory_uri() . '/assets/js/j5-bundles.js', array(), filemtime( get_stylesheet_directory() . '/assets/js/j5-bundles.js' ), true );
	?>
	<form class="cart j5-bundle-form" method="post" action="<?php echo esc_url( get_permalink( $product->get_id() ) ); ?>"
	      data-j5-bundle="<?php echo esc_attr( wp_json_encode( $data ) ); ?>"
	      data-j5-currency="<?php echo esc_attr( html_entity_decode( get_woocommerce_currency_symbol() ) ); ?>">
		<?php wp_nonce_field( 'j5bd_add', 'j5bd_nonce' ); ?>
		<input type="hidden" name="j5bd_add" value="<?php echo esc_attr( (string) $b['id'] ); ?>">
		<?php foreach ( $b['components'] as $c ) : ?>
			<fieldset class="j5-bundle-comp" data-key="<?php echo esc_attr( $c['key'] ); ?>">
				<legend class="j5-variant-label"><?php echo esc_html( ( (int) $c['qty'] > 1 ? (int) $c['qty'] . ' x ' : '' ) . $c['name'] ); ?></legend>
				<div class="j5-bundle-comp__selects"></div>
				<div class="j5-bundle-comp__state" aria-live="polite"></div>
				<input type="hidden" name="j5bd_pick[<?php echo esc_attr( $c['key'] ); ?>]" value="">
			</fieldset>
		<?php endforeach; ?>
		<div class="j5-bundle-total" aria-live="polite">
			<span class="j5-bundle-total__label">Bundle Price</span>
			<span class="j5-bundle-total__was"></span>
			<span class="j5-bundle-total__now"></span>
		</div>
		<div class="j5-add-to-cart-row">
			<div class="j5-qty-wrap">
				<button type="button" class="j5-qty-btn minus" aria-label="Decrease">−</button>
				<input type="number" class="j5-qty-input" name="quantity" value="1" min="1" step="1" />
				<button type="button" class="j5-qty-btn plus" aria-label="Increase">+</button>
			</div>
			<button type="submit" class="j5-add-to-cart-btn" disabled>Add Bundle to Cart →</button>
		</div>
	</form>
	<?php
}

/** Add: every component as its own cart line, tagged with the bundle group. */
add_action( 'wp_loaded', function () {
	if ( empty( $_POST['j5bd_add'] ) || ! function_exists( 'WC' ) || ! WC()->cart ) return;
	if ( ! isset( $_POST['j5bd_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['j5bd_nonce'] ) ), 'j5bd_add' ) ) return;
	$b = j5bd_bundle( sanitize_text_field( wp_unslash( $_POST['j5bd_add'] ) ) );
	if ( ! $b ) { wc_add_notice( 'This bundle is no longer available.', 'error' ); return; }
	$picks = isset( $_POST['j5bd_pick'] ) && is_array( $_POST['j5bd_pick'] ) ? wp_unslash( $_POST['j5bd_pick'] ) : array();
	$bqty  = max( 1, min( 99, absint( $_POST['quantity'] ?? 1 ) ) );
	$group = wp_generate_uuid4();
	$plan  = array();
	foreach ( $b['components'] as $c ) {
		$i = isset( $picks[ $c['key'] ] ) && '' !== $picks[ $c['key'] ] ? (int) $picks[ $c['key'] ] : -1;
		$v = $c['variants'][ $i ] ?? null;
		$p = $v ? j5bd_variant_product( $c, $v ) : null;
		if ( ! $p ) { wc_add_notice( 'Choose an option for ' . esc_html( $c['name'] ) . '.', 'error' ); return; }
		if ( ! j5bd_buyable( $p ) ) { wc_add_notice( esc_html( $c['name'] ) . ' (' . esc_html( $p->get_sku() ) . ') is not available right now.', 'error' ); return; }
		$plan[] = array( 'c' => $c, 'p' => $p );
	}
	$added = array();
	foreach ( $plan as $x ) {
		$p    = $x['p'];
		$pid  = $p->get_parent_id() ?: $p->get_id();
		$vid  = $p->get_parent_id() ? $p->get_id() : 0;
		$atts = $vid ? $p->get_variation_attributes() : array();
		$data = array( 'j5_bundle' => array(
			'id' => (string) $b['id'], 'sku' => (string) $b['sku'], 'name' => (string) $b['name'], 'group' => $group,
			'ckey' => (string) $x['c']['key'], 'per' => max( 1, (int) $x['c']['qty'] ), 'bqty' => $bqty, 'stacks' => (array) ( $b['stacks'] ?? array() ),
		) );
		$key = WC()->cart->add_to_cart( $pid, max( 1, (int) $x['c']['qty'] ) * $bqty, $vid, $atts, $data );
		if ( ! $key ) {
			foreach ( $added as $k ) WC()->cart->remove_cart_item( $k );
			wc_add_notice( 'The bundle could not be added. Please try again.', 'error' );
			return;
		}
		$added[] = $key;
	}
	wc_add_notice( esc_html( $b['name'] ) . ' added to your cart. <a href="' . esc_url( wc_get_cart_url() ) . '" class="button wc-forward">View cart</a>', 'success' );
	wp_safe_redirect( wp_get_referer() ?: wc_get_cart_url() );
	exit;
}, 25 );

/* -------------------------------------------------------------------------
 * 4. Cart: keep each group whole, price it
 * ---------------------------------------------------------------------- */

add_filter( 'woocommerce_get_cart_item_from_session', function ( $item, $values ) {
	if ( isset( $values['j5_bundle'] ) ) $item['j5_bundle'] = $values['j5_bundle'];
	return $item;
}, 20, 2 );

/** A group missing a component, or with changed quantities, is no longer a bundle. */
function j5bd_check_groups( $cart ) {
	$groups = array();
	foreach ( $cart->get_cart() as $k => $it ) {
		if ( ! empty( $it['j5_bundle']['group'] ) ) $groups[ $it['j5_bundle']['group'] ][ $k ] = $it;
	}
	foreach ( $groups as $g => $items ) {
		$first = reset( $items )['j5_bundle'];
		$b     = j5bd_bundle( $first['id'] );
		$ok    = $b && count( $items ) === count( $b['components'] );
		if ( $ok ) {
			foreach ( $items as $it ) {
				if ( (int) $it['quantity'] !== (int) $it['j5_bundle']['per'] * (int) $it['j5_bundle']['bqty'] ) { $ok = false; break; }
			}
		}
		if ( $ok ) continue;
		foreach ( $items as $k => $it ) { unset( $cart->cart_contents[ $k ]['j5_bundle'] ); }
	}
}
add_action( 'woocommerce_cart_loaded_from_session', 'j5bd_check_groups', 20 );

add_filter( 'woocommerce_cart_item_quantity', function ( $html, $key, $item ) {
	return empty( $item['j5_bundle'] ) ? $html : '<span class="j5-bundle-qty">' . (int) $item['quantity'] . '</span>';
}, 20, 3 );

add_filter( 'woocommerce_update_cart_validation', function ( $ok, $key, $values, $qty ) {
	if ( ! empty( $values['j5_bundle'] ) && (int) $qty !== (int) $values['quantity'] && $qty > 0 ) {
		wc_add_notice( 'Bundle items change together: remove the bundle and add it again with a new quantity.', 'notice' );
		return false;
	}
	return $ok;
}, 20, 4 );

/** Removing one component removes its group. */
add_action( 'woocommerce_remove_cart_item', function ( $key, $cart ) {
	static $busy = false;
	if ( $busy ) return;
	$g = $cart->cart_contents[ $key ]['j5_bundle']['group'] ?? '';
	if ( ! $g ) return;
	$busy = true;
	foreach ( $cart->get_cart() as $k => $it ) {
		if ( $k !== $key && ( $it['j5_bundle']['group'] ?? '' ) === $g ) $cart->remove_cart_item( $k );
	}
	$busy = false;
}, 10, 2 );

add_filter( 'woocommerce_get_item_data', function ( $data, $item ) {
	if ( ! empty( $item['j5_bundle'] ) ) $data[] = array( 'key' => 'Bundle', 'value' => esc_html( $item['j5_bundle']['name'] ) );
	return $data;
}, 34, 2 );

/** Per line bundle discount for this request. */
function j5bd_current_plan( $set = null ) {
	static $plan = array();
	if ( null !== $set ) $plan = $set;
	return $plan;
}

add_action( 'woocommerce_before_calculate_totals', function ( $cart ) {
	static $busy = false;
	if ( $busy || ! $cart instanceof WC_Cart || ( is_admin() && ! wp_doing_ajax() ) ) return;
	$busy   = true;
	$groups = array();
	foreach ( $cart->get_cart() as $k => $it ) {
		if ( ! empty( $it['j5_bundle']['group'] ) ) $groups[ $it['j5_bundle']['group'] ][ $k ] = $it;
	}
	$plan = array(); // bundle id => array( name, lines => key => amount )
	foreach ( $groups as $items ) {
		$first = reset( $items )['j5_bundle'];
		$b     = j5bd_bundle( $first['id'] );
		if ( ! $b ) continue;
		$prices = array();
		$keys   = array();
		foreach ( $items as $k => $it ) {
			$prices[ $it['j5_bundle']['ckey'] ] = (float) $it['data']->get_price();
			$keys[ $it['j5_bundle']['ckey'] ]   = $k;
		}
		foreach ( j5bd_discounts( $b, $prices, (int) $first['bqty'] ) as $ck => $amt ) {
			if ( $amt <= 0 || ! isset( $keys[ $ck ] ) ) continue;
			$id = (string) $b['id'];
			if ( ! isset( $plan[ $id ] ) ) $plan[ $id ] = array( 'name' => (string) $b['name'], 'sku' => (string) $b['sku'], 'lines' => array() );
			$plan[ $id ]['lines'][ $keys[ $ck ] ] = $amt;
		}
	}
	j5bd_current_plan( $plan );
	$applied = array_values( array_filter( $cart->get_applied_coupons(), function ( $c ) { return 0 !== strpos( wc_format_coupon_code( $c ), J5BD_PREFIX ); } ) );
	foreach ( $plan as $id => $_ ) $applied[] = J5BD_PREFIX . sanitize_title( $id );
	$cart->set_applied_coupons( $applied );
	$busy = false;
}, 25 );

function j5bd_is_code( $c ) {
	$code = $c instanceof WC_Coupon ? $c->get_code() : (string) $c;
	return 0 === strpos( wc_format_coupon_code( $code ), J5BD_PREFIX );
}

add_filter( 'woocommerce_get_shop_coupon_data', function ( $data, $code ) {
	if ( ! j5bd_is_code( $code ) ) return $data;
	return array( 'discount_type' => 'percent', 'amount' => 1, 'individual_use' => false, 'usage_limit' => 0, 'description' => 'Bundle' );
}, 10, 2 );

function j5bd_line_amount( $coupon, $key ) {
	$id = substr( wc_format_coupon_code( $coupon->get_code() ), strlen( J5BD_PREFIX ) );
	foreach ( j5bd_current_plan() as $bid => $p ) {
		if ( sanitize_title( $bid ) === $id && isset( $p['lines'][ $key ] ) ) return (float) $p['lines'][ $key ];
	}
	return 0.0;
}

add_filter( 'woocommerce_coupon_is_valid_for_product', function ( $valid, $product, $coupon, $values ) {
	if ( ! j5bd_is_code( $coupon ) ) return $valid;
	return j5bd_line_amount( $coupon, is_array( $values ) ? ( $values['key'] ?? '' ) : '' ) > 0;
}, 20, 4 );

add_filter( 'woocommerce_coupon_get_discount_amount', function ( $discount, $discounting_amount, $cart_item, $single, $coupon ) {
	if ( j5bd_is_code( $coupon ) ) {
		return min( (float) $discounting_amount, j5bd_line_amount( $coupon, is_array( $cart_item ) ? ( $cart_item['key'] ?? '' ) : '' ) );
	}
	// stacks.verification false: a typed coupon gives nothing on the bundle's lines.
	if ( is_array( $cart_item ) && ! empty( $cart_item['j5_bundle'] ) && empty( $cart_item['j5_bundle']['stacks']['verification'] )
		&& function_exists( 'j5_is_auto_coupon' ) && ! j5_is_auto_coupon( $coupon->get_code() ) ) {
		return 0;
	}
	return $discount;
}, 98, 5 );

add_filter( 'woocommerce_cart_totals_coupon_label', function ( $label, $coupon ) {
	if ( ! j5bd_is_code( $coupon ) ) return $label;
	$id = substr( wc_format_coupon_code( $coupon->get_code() ), strlen( J5BD_PREFIX ) );
	foreach ( j5bd_current_plan() as $bid => $p ) { if ( sanitize_title( $bid ) === $id ) return 'Bundle: ' . $p['name']; }
	return 'Bundle savings';
}, 20, 2 );

add_filter( 'woocommerce_cart_totals_coupon_html', function ( $html, $coupon, $amount_html ) {
	return j5bd_is_code( $coupon ) ? $amount_html : $html;
}, 20, 3 );

/* -------------------------------------------------------------------------
 * 5. Order
 * ---------------------------------------------------------------------- */

add_action( 'woocommerce_checkout_create_order_line_item', function ( $line_item, $key, $values ) {
	if ( empty( $values['j5_bundle'] ) ) return;
	$line_item->add_meta_data( '_j5_bundle_id', is_numeric( $values['j5_bundle']['id'] ) ? (int) $values['j5_bundle']['id'] : (string) $values['j5_bundle']['id'], true );
	$line_item->add_meta_data( '_j5_bundle_sku', (string) $values['j5_bundle']['sku'], true );
	$line_item->add_meta_data( 'Bundle', (string) $values['j5_bundle']['name'], true );
}, 40, 3 );

add_action( 'woocommerce_checkout_create_order_coupon_item', function ( $item, $code ) {
	if ( ! j5bd_is_code( $code ) ) return;
	$id = substr( wc_format_coupon_code( $code ), strlen( J5BD_PREFIX ) );
	foreach ( j5bd_current_plan() as $bid => $p ) {
		if ( sanitize_title( $bid ) === $id ) { $item->add_meta_data( '_j5_bundle_name', $p['name'], true ); $item->add_meta_data( '_j5_bundle_id', (string) $bid, true ); }
	}
}, 10, 2 );

add_filter( 'j5od_coupon_label', function ( $label, $coupon_item ) {
	if ( ! j5bd_is_code( $coupon_item->get_code() ) ) return $label;
	$name = (string) $coupon_item->get_meta( '_j5_bundle_name' );
	return 'Bundle: ' . ( '' !== $name ? $name : 'Savings' );
}, 10, 2 );
