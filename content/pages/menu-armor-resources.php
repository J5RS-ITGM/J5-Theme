<?php
/**
 * Menus for the NIJ Check Tool and the other armor reference pages (Eric, 12/29/2026).
 *
 * Header menu, new top-level item at the end:
 *   Armor Resources                  -> /nij-check-tool/   (was "Ballistic Armor Resources"; renamed in place)
 *     - NIJ List Lookup              -> /nij-check-tool/list-lookup/
 *     - NIJ Notice Board             -> /nij-check-tool/notices/
 *     - NIJ Armor Guide              -> /nij-certified-body-armor/
 *     - Armor Comparison Tool        -> /armor-comparison/
 * The same item is added to the mobile menu when that is a separate menu.
 *
 * Footer menu, Support column: "NIJ Check Tool" right after "Armor Comparison Tool".
 *
 * Changes menu items only; header.php and footer.php are not involved.
 * Re-runnable: skips anything already in place. Prints each menu before and after.
 * Run: wp eval-file wp-content/themes/j5-theme/content/pages/menu-armor-resources.php
 */
$top_label = 'Armor Resources';
$old_labels = array( 'Ballistic Armor Resources' ); // earlier names for the same item; renamed in place
$foot_label = 'NIJ Check Tool';

$hub = get_page_by_path( 'nij-check-tool' );
if ( ! $hub ) { echo "No /nij-check-tool/ page. Run tools/nij-check-apply.sh first.\n"; return; }
$kids = array(
	array( 'NIJ List Lookup', get_page_by_path( 'nij-check-tool/list-lookup' ) ),
	array( 'NIJ Notice Board', get_page_by_path( 'nij-check-tool/notices' ) ),
	array( 'NIJ Armor Guide', get_page_by_path( 'nij-certified-body-armor' ) ),
	array( 'Armor Comparison Tool', get_page_by_path( 'armor-comparison' ) ),
);
foreach ( $kids as $k ) {
	if ( ! $k[1] || 'publish' !== $k[1]->post_status ) { echo "Skipping \"{$k[0]}\": its page is missing or not published.\n"; }
}
if ( 'publish' !== $hub->post_status ) { echo "The NIJ Check Tool page is not published. Publish it first (tools/nij-check-apply.sh). Nothing changed.\n"; return; }

$tree = function ( $menu ) {
	foreach ( (array) wp_get_nav_menu_items( $menu ) as $i ) {
		echo ( $i->menu_item_parent ? '    - ' : '  ' ) . html_entity_decode( $i->title, ENT_QUOTES, 'UTF-8' ) . '  ->  ' . ( $i->url ?: '(no link)' ) . "\n";
	}
};
$page_item = function ( $menu, $title, $page, $parent, $pos ) {
	return wp_update_nav_menu_item( $menu, 0, array(
		'menu-item-title'     => $title,
		'menu-item-object-id' => $page->ID,
		'menu-item-object'    => 'page',
		'menu-item-type'      => 'post_type',
		'menu-item-status'    => 'publish',
		'menu-item-parent-id' => $parent,
		'menu-item-position'  => $pos,
	) );
};

$locs = get_nav_menu_locations();

/* ---- header (and the mobile menu when it is its own menu) ---- */
$head = array_unique( array_filter( array( (int) ( $locs['primary'] ?? 0 ), (int) ( $locs['mobile_menu'] ?? 0 ) ) ) );
if ( ! $head ) { echo "No menu assigned to the primary location. Locations: " . implode( ', ', array_keys( $locs ) ) . "\n"; }
foreach ( $head as $menu ) {
	$obj = wp_get_nav_menu_object( $menu );
	echo "\nMenu \"{$obj->name}\" BEFORE:\n"; $tree( $menu );
	$items = (array) wp_get_nav_menu_items( $menu );
	$top   = 0;
	$last  = 0;
	foreach ( $items as $i ) {
		$last = max( $last, (int) $i->menu_order );
		$t = trim( html_entity_decode( $i->title, ENT_QUOTES, 'UTF-8' ) );
		if ( $i->menu_item_parent ) { continue; }
		if ( 0 === strcasecmp( $t, $top_label ) ) { $top = (int) $i->ID; }
		foreach ( $old_labels as $old ) {
			if ( ! $top && 0 === strcasecmp( $t, $old ) ) {
				$top = (int) $i->ID;
				wp_update_post( array( 'ID' => $top, 'post_title' => $top_label ) );
				echo "Renamed \"$old\" to \"$top_label\"\n";
			}
		}
	}
	if ( ! $top ) {
		$top = $page_item( $menu, $top_label, $hub, 0, ++$last );
		if ( is_wp_error( $top ) || ! $top ) { echo "Could not add \"$top_label\".\n"; continue; }
		echo "Added \"$top_label\"\n";
	}
	foreach ( $kids as $k ) {
		if ( ! $k[1] || 'publish' !== $k[1]->post_status ) { continue; }
		$have = false;
		foreach ( $items as $i ) {
			if ( (int) $i->menu_item_parent === (int) $top && 'post_type' === $i->type && (int) $i->object_id === (int) $k[1]->ID ) { $have = true; }
		}
		if ( ! $have ) { $page_item( $menu, $k[0], $k[1], $top, ++$last ); echo "Added \"{$k[0]}\" under \"$top_label\"\n"; }
	}
	wp_cache_delete( $menu, 'nav_menu' );
	echo "Menu \"{$obj->name}\" AFTER:\n"; $tree( $menu );
}

/* ---- footer, Support column ---- */
$foot = (int) ( $locs['footer_menu'] ?? 0 );
if ( ! $foot ) { echo "\nNo menu assigned to the footer_menu location. Footer not changed.\n"; return; }
echo "\nFooter menu BEFORE:\n"; $tree( $foot );
$items   = (array) wp_get_nav_menu_items( $foot );
$support = null;
foreach ( $items as $i ) {
	if ( ! $i->menu_item_parent && false !== stripos( html_entity_decode( $i->title, ENT_QUOTES, 'UTF-8' ), 'support' ) ) { $support = $i; }
}
if ( ! $support ) { echo "No \"Support\" group in the footer menu. Footer not changed.\n"; return; }
$after = (int) $support->menu_order;
foreach ( $items as $i ) {
	if ( (int) $i->menu_item_parent !== (int) $support->ID ) { continue; }
	if ( 'post_type' === $i->type && (int) $i->object_id === (int) $hub->ID ) { echo "\"$foot_label\" is already in Support. Footer not changed.\n"; return; }
	if ( false !== stripos( $i->title, 'comparison' ) ) { $after = (int) $i->menu_order; }
}
if ( $after === (int) $support->menu_order ) {
	foreach ( $items as $i ) { if ( (int) $i->menu_item_parent === (int) $support->ID ) { $after = max( $after, (int) $i->menu_order ); } }
}
// open a slot right after it: move every later item down one
foreach ( $items as $i ) {
	if ( (int) $i->menu_order > $after ) { wp_update_post( array( 'ID' => $i->ID, 'menu_order' => (int) $i->menu_order + 1 ) ); }
}
$page_item( $foot, $foot_label, $hub, (int) $support->ID, $after + 1 );
wp_cache_delete( $foot, 'nav_menu' );
echo "Added \"$foot_label\" to Support\n\nFooter menu AFTER:\n"; $tree( $foot );
