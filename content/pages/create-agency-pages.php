<?php
/**
 * Creates (or updates) the two new agency pages:
 *   /for-agencies/  -> template-j5-agencies.php   (hub)
 *   /armorsync/     -> template-j5-armorsync.php  (stand alone armor tracking)
 * The Client Portal & QuarterMaster page (/client-portal/) already exists and
 * is not touched here. The header menu is not touched either.
 *
 * Re-runnable. If a page already sits at one of these slugs on a DIFFERENT
 * template, that slug is skipped so nothing existing is overwritten.
 *
 * Run: wp eval-file wp-content/themes/j5-theme/content/pages/create-agency-pages.php
 */
$j5_pages = array(
	array(
		'slug'     => 'for-agencies',
		'title'    => 'For Agencies',
		'template' => 'template-j5-agencies.php',
		'excerpt'  => 'Armor tracking on its own with ArmorSync, or ordering, sizing and issuance through the Client Portal and QuarterMaster.',
		'seo_t'    => 'For Agencies: ArmorSync & Client Portal | J5 Rescue Supply',
		'seo_d'    => 'Two ways for agencies to work with J5: ArmorSync for ballistic armor tracking, or the Client Portal and QuarterMaster for ordering, sizing and issuance.',
	),
	array(
		'slug'     => 'armorsync',
		'title'    => 'ArmorSync',
		'template' => 'template-j5-armorsync.php',
		'excerpt'  => 'Serial level tracking for ballistic plates, soft armor, shields and helmets, checked against the NIJ list every day.',
		'seo_t'    => 'ArmorSync Body Armor Tracking For Agencies | J5 Rescue Supply',
		'seo_d'    => 'Track every plate, vest, shield and helmet by serial number. Daily NIJ Compliant Products List checks, advisory and recall notices, Excel import and export.',
	),
);

foreach ( $j5_pages as $p ) {
	$page = get_page_by_path( $p['slug'] );
	if ( $page && get_post_meta( $page->ID, '_wp_page_template', true ) !== $p['template'] ) {
		WP_CLI::warning( "/{$p['slug']}/ already exists (page {$page->ID}) on another template. Skipped." );
		continue;
	}
	$args = array(
		'post_type'    => 'page',
		'post_status'  => 'publish',
		'post_title'   => $p['title'],
		'post_name'    => $p['slug'],
		'post_content' => '',
		'post_excerpt' => $p['excerpt'],
	);
	if ( $page ) $args['ID'] = $page->ID;
	$id = wp_insert_post( $args, true );
	if ( is_wp_error( $id ) ) { WP_CLI::warning( "/{$p['slug']}/: " . $id->get_error_message() ); continue; }
	update_post_meta( $id, '_wp_page_template', $p['template'] );
	if ( function_exists( 'RankMath' ) || defined( 'RANK_MATH_VERSION' ) ) {
		update_post_meta( $id, 'rank_math_title', $p['seo_t'] );
		update_post_meta( $id, 'rank_math_description', $p['seo_d'] );
	}
	WP_CLI::success( "Page $id: " . get_permalink( $id ) );
}
