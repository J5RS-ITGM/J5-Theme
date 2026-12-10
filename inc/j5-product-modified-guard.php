<?php
/**
 * J5 product "no-op save" guard (2026-12-10, J5-MODIFIED-GUARD)
 * -------------------------------------------------------------
 * WooCommerce bumps post_modified on every product save, even when nothing
 * changed. A nightly push that re-sends identical data (seen ~01:05 CT on the
 * HESCO pages, Dec 2026) therefore moves og:updated_time / sitemap lastmod every
 * night with no content change, which makes Google re-evaluate the pages.
 *
 * This guard watches product saves made by the REST API, cron or WP-CLI. When
 * the save changes no product property and no meta value, the old
 * post_modified is put back right after the save. Any real change (title,
 * description, price, stock, images, terms, any meta value) saves and dates
 * exactly as before. Saves from the WP admin editor are not touched.
 *
 * Off switch: add_filter( 'j5_modified_guard_enabled', '__return_false' );
 *
 * @package j5-theme
 */

if ( ! defined( 'ABSPATH' ) ) exit;

/** Product IDs whose next save is a no-op, mapped to their old dates. */
$GLOBALS['j5_modified_guard'] = array();

function j5_modified_guard_applies() {
	if ( ! apply_filters( 'j5_modified_guard_enabled', true ) ) return false;
	return ( defined( 'REST_REQUEST' ) && REST_REQUEST )
		|| wp_doing_cron()
		|| ( defined( 'WP_CLI' ) && WP_CLI );
}

/** True when the object has a changed prop or any added, changed or deleted meta. */
function j5_modified_guard_has_changes( $product ) {
	if ( $product->get_changes() ) return true;
	foreach ( $product->get_meta_data() as $meta ) {
		if ( empty( $meta->id ) ) return true;                       // new meta
		if ( method_exists( $meta, 'get_changes' ) && $meta->get_changes() ) return true; // changed or deleted (value null)
	}
	return false;
}

function j5_modified_guard_before( $product ) {
	if ( ! $product instanceof WC_Product ) return;
	$id = $product->get_id();
	if ( ! $id || ! j5_modified_guard_applies() ) return;
	if ( j5_modified_guard_has_changes( $product ) ) {
		unset( $GLOBALS['j5_modified_guard'][ $id ] );
		return;
	}
	$post = get_post( $id );
	if ( ! $post ) return;
	$GLOBALS['j5_modified_guard'][ $id ] = array(
		'post_modified'     => $post->post_modified,
		'post_modified_gmt' => $post->post_modified_gmt,
	);
}
add_action( 'woocommerce_before_product_object_save', 'j5_modified_guard_before', 999 );
add_action( 'woocommerce_before_product_variation_object_save', 'j5_modified_guard_before', 999 );

function j5_modified_guard_after( $product ) {
	if ( ! $product instanceof WC_Product ) return;
	$id = $product->get_id();
	if ( empty( $GLOBALS['j5_modified_guard'][ $id ] ) ) return;
	$old = $GLOBALS['j5_modified_guard'][ $id ];
	unset( $GLOBALS['j5_modified_guard'][ $id ] );
	global $wpdb;
	$wpdb->update( $wpdb->posts, $old, array( 'ID' => $id ) );
	clean_post_cache( $id );
}
// Fires after the save has written the post and meta (WC_Data::save()).
add_action( 'woocommerce_after_product_object_save', 'j5_modified_guard_after', 999 );
add_action( 'woocommerce_after_product_variation_object_save', 'j5_modified_guard_after', 999 );
