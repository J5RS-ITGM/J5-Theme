<?php
/**
 * Points the header menu's "For Agencies" item at the hub page and lists both
 * paths in its dropdown:
 *   For Agencies                    -> /for-agencies/
 *     - ArmorSync                   -> /armorsync/        (added if missing)
 *     - Client Portal & QuarterMaster -> /client-portal/  (added if missing)
 * Changes menu items only; header.php is not involved.
 * Re-runnable: skips anything already in place.
 * Run: wp eval-file wp-content/themes/j5-theme/content/pages/menu-agencies.php
 */
$hub    = get_page_by_path( 'for-agencies' );
$armor  = get_page_by_path( 'armorsync' );
$portal = get_page_by_path( 'client-portal' );
if ( ! $hub || ! $armor || ! $portal ) { echo "Missing page(s). Run create-agency-pages.php first.\n"; return; }
$locs = get_nav_menu_locations();
$menu = $locs['primary'] ?? 0;
if ( ! $menu ) { echo "No menu assigned to the primary location. Locations: " . implode( ', ', array_keys( $locs ) ) . "\n"; return; }

$tree = function () use ( $menu ) {
	foreach ( (array) wp_get_nav_menu_items( $menu ) as $i ) {
		echo ( $i->menu_item_parent ? '    - ' : '  ' ) . $i->title . '  ->  ' . ( $i->url ?: '(no link)' ) . "\n";
	}
};
echo "Header menu BEFORE:\n"; $tree();

$items  = (array) wp_get_nav_menu_items( $menu );
$agency = null;
foreach ( $items as $i ) {
	if ( ! $i->menu_item_parent && preg_match( '/^for\s+agencies$/i', trim( $i->title ) ) ) $agency = $i;
}
if ( ! $agency ) { echo "\nNo top-level \"For Agencies\" item found. Nothing changed.\n"; return; }

// Parent: link "For Agencies" to the hub (keeps title and position).
if ( ! ( 'post_type' === $agency->type && (int) $agency->object_id === $hub->ID ) ) {
	wp_update_nav_menu_item( $menu, $agency->ID, array(
		'menu-item-title'     => $agency->title,
		'menu-item-object-id' => $hub->ID,
		'menu-item-object'    => 'page',
		'menu-item-type'      => 'post_type',
		'menu-item-status'    => 'publish',
		'menu-item-parent-id' => 0,
		'menu-item-position'  => $agency->menu_order,
	) );
	echo "\n\"{$agency->title}\" now links to /for-agencies/\n";
}

// Children: make sure both paths are in the dropdown.
$kids = array_filter( $items, function ( $i ) use ( $agency ) { return (int) $i->menu_item_parent === (int) $agency->ID; } );
$has  = function ( $page ) use ( $kids ) {
	foreach ( $kids as $k ) if ( 'post_type' === $k->type && (int) $k->object_id === $page->ID ) return true;
	return false;
};
$first = $kids ? min( wp_list_pluck( $kids, 'menu_order' ) ) : $agency->menu_order + 1;
if ( ! $has( $armor ) ) {
	wp_update_nav_menu_item( $menu, 0, array(
		'menu-item-title'     => 'ArmorSync',
		'menu-item-object-id' => $armor->ID,
		'menu-item-object'    => 'page',
		'menu-item-type'      => 'post_type',
		'menu-item-status'    => 'publish',
		'menu-item-parent-id' => $agency->ID,
		'menu-item-position'  => $first,
	) );
	echo "Added \"ArmorSync\" under \"{$agency->title}\"\n";
}
if ( ! $has( $portal ) ) {
	wp_update_nav_menu_item( $menu, 0, array(
		'menu-item-title'     => 'Client Portal & QuarterMaster',
		'menu-item-object-id' => $portal->ID,
		'menu-item-object'    => 'page',
		'menu-item-type'      => 'post_type',
		'menu-item-status'    => 'publish',
		'menu-item-parent-id' => $agency->ID,
		'menu-item-position'  => $first + 1,
	) );
	echo "Added \"Client Portal & QuarterMaster\" under \"{$agency->title}\"\n";
}
wp_cache_delete( $menu, 'nav_menu' );
echo "\nHeader menu AFTER:\n"; $tree();
