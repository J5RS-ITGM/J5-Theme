<?php
/**
 * Home page settings (J5 Apps > Home Page). J5-HOME-SETTINGS, 2026-12-10.
 *
 * Shop by Category section: show / hide, the heading, and the cards (name, subtitle, category,
 * optional custom link, photo, icon fallback, order). Stored in option j5_home_settings.
 * Until the page is saved, the cards are the nine the template used to hard-code, and the
 * section is hidden (Eric, Dec 10 2026).
 *
 * Read on the storefront by template-j5-home.php: j5_home_cats_show(), j5_home_cats_heading(),
 * j5_home_categories(). Menu entry lives in inc/j5-apps-menu.php.
 *
 * @package j5-theme
 */

if ( ! defined( 'ABSPATH' ) ) exit;

const J5_HOME_SETTINGS = 'j5_home_settings';

/** Icon keys j5_category_icon() knows (inc/j5-home-setup.php). */
function j5_home_icon_keys() {
	return array( 'shield' => 'Shield', 'pouch' => 'Pouch', 'tool' => 'Tool', 'cross' => 'Medical cross', 'bag' => 'Bag', 'comms' => 'Optics / signal', 'bolt' => 'Bolt', 'light' => 'Light' );
}

/** The nine cards the template used to hard-code. ref = category id or slug. img_key = theme photo assets/img/home/cat-<key>.jpg */
function j5_home_default_cats() {
	return array(
		array( 'name' => 'Ballistic Armor',     'sub' => 'Hard plates, soft armor, shields, helmets', 'ref' => 256,            'icon' => 'shield', 'img_key' => 'armor' ),
		array( 'name' => 'Nylon Gear',          'sub' => 'Carriers, pouches, packs & placards',       'ref' => 950,            'icon' => 'pouch',  'img_key' => 'nylon' ),
		array( 'name' => 'Accessories & Tools', 'sub' => 'Knives, multi-tools, breaching kits',       'ref' => 'tools-knives', 'icon' => 'tool',   'img_key' => 'tools' ),
		array( 'name' => 'Med Kit Supplies',    'sub' => 'IFAK & aid bag components',                 'ref' => 'medical',      'icon' => 'cross',  'img_key' => 'med' ),
		array( 'name' => 'Medical Bags',        'sub' => 'Jump bags, aid bags, MCI packs',            'ref' => 343,            'icon' => 'bag',    'img_key' => 'bags' ),
		array( 'name' => 'Optics',              'sub' => 'Sights, scopes, mounts & rails',            'ref' => 321,            'icon' => 'comms',  'img_key' => 'optics' ),
		array( 'name' => 'Less-Lethal',         'sub' => 'Launchers, projectiles, TASER',             'ref' => 'less-lethal',  'icon' => 'bolt',   'img_key' => 'lesslethal' ),
		array( 'name' => 'Lights',              'sub' => 'Handheld, WML, helmet, scene',              'ref' => 'lights',       'icon' => 'light',  'img_key' => 'lights' ),
		array( 'name' => 'Firearms Parts',      'sub' => 'Components, parts & accessories',           'ref' => 1060,           'icon' => 'tool',   'img_key' => 'parts' ),
	);
}

function j5_home_term( $ref ) {
	if ( '' === (string) $ref ) return null;
	$t = is_numeric( $ref ) ? get_term( (int) $ref, 'product_cat' ) : get_term_by( 'slug', (string) $ref, 'product_cat' );
	return ( $t && ! is_wp_error( $t ) ) ? $t : null;
}

function j5_home_settings() {
	$s = get_option( J5_HOME_SETTINGS, null );
	if ( ! is_array( $s ) ) {
		$cats = array();
		foreach ( j5_home_default_cats() as $c ) {
			$t      = j5_home_term( $c['ref'] );
			$cats[] = array( 'name' => $c['name'], 'sub' => $c['sub'], 'cat' => $t ? (int) $t->term_id : 0, 'url' => '', 'img_id' => 0, 'img_key' => $c['img_key'], 'icon' => $c['icon'] );
		}
		$s = array( 'cats_show' => false, 'cats_title' => 'Shop by', 'cats_accent' => 'Category', 'cats' => $cats );
	}
	return array_merge( array( 'cats_show' => false, 'cats_title' => 'Shop by', 'cats_accent' => 'Category', 'cats' => array() ), $s );
}

function j5_home_cats_show() {
	return (bool) j5_home_settings()['cats_show'];
}

function j5_home_cats_heading() {
	$s = j5_home_settings();
	return array( (string) $s['cats_title'], (string) $s['cats_accent'] );
}

/** Cards for the storefront: name, sub, url, img (url or ''), icon. Cards with no link are skipped. */
function j5_home_categories() {
	$out = array();
	foreach ( (array) j5_home_settings()['cats'] as $c ) {
		$url = trim( (string) ( $c['url'] ?? '' ) );
		if ( '' === $url && ! empty( $c['cat'] ) ) {
			$t = j5_home_term( (int) $c['cat'] );
			if ( $t ) { $l = get_term_link( $t ); $url = is_wp_error( $l ) ? '' : $l; }
		}
		if ( '' === $url || '' === trim( (string) ( $c['name'] ?? '' ) ) ) continue;
		$img = '';
		if ( ! empty( $c['img_id'] ) ) {
			$img = (string) wp_get_attachment_image_url( (int) $c['img_id'], 'large' );
		} elseif ( ! empty( $c['img_key'] ) ) {
			$rel = '/assets/img/home/cat-' . sanitize_file_name( $c['img_key'] ) . '.jpg';
			if ( file_exists( get_stylesheet_directory() . $rel ) ) $img = get_stylesheet_directory_uri() . $rel . '?v=' . filemtime( get_stylesheet_directory() . $rel );
		}
		$out[] = array( 'name' => (string) $c['name'], 'sub' => (string) ( $c['sub'] ?? '' ), 'url' => $url, 'img' => $img, 'icon' => (string) ( $c['icon'] ?? 'shield' ) );
	}
	return $out;
}

/* -------------------------------------------------------------------------
 * Admin
 * ---------------------------------------------------------------------- */

add_action( 'admin_enqueue_scripts', function () {
	if ( ! isset( $_GET['page'] ) || 'j5-home' !== $_GET['page'] ) return; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	wp_enqueue_media();
	if ( wp_script_is( 'wc-enhanced-select', 'registered' ) ) wp_enqueue_script( 'wc-enhanced-select' );
	if ( wp_style_is( 'woocommerce_admin_styles', 'registered' ) ) wp_enqueue_style( 'woocommerce_admin_styles' );
}, 20 );

add_action( 'admin_init', function () {
	if ( ! isset( $_POST['j5_home_save'] ) || ! current_user_can( 'manage_options' ) ) return;
	check_admin_referer( 'j5_home_save', 'j5_home_nonce' );
	$in   = isset( $_POST['cats'] ) && is_array( $_POST['cats'] ) ? wp_unslash( $_POST['cats'] ) : array();
	$rows = array();
	foreach ( $in as $r ) {
		if ( ! empty( $r['remove'] ) ) continue;
		$name = sanitize_text_field( $r['name'] ?? '' );
		$cat  = isset( $r['cat'] ) ? sanitize_text_field( $r['cat'] ) : '';
		$t    = '' !== $cat ? j5_home_term( ctype_digit( $cat ) ? (int) $cat : $cat ) : null;
		$url  = esc_url_raw( trim( (string) ( $r['url'] ?? '' ) ) );
		if ( '' === $name && ! $t && '' === $url ) continue; // empty row
		$icon = sanitize_key( $r['icon'] ?? 'shield' );
		$rows[] = array(
			'order'   => (int) ( $r['order'] ?? 0 ),
			'name'    => $name,
			'sub'     => sanitize_text_field( $r['sub'] ?? '' ),
			'cat'     => $t ? (int) $t->term_id : 0,
			'url'     => $url,
			'img_id'  => absint( $r['img_id'] ?? 0 ),
			'img_key' => sanitize_file_name( $r['img_key'] ?? '' ),
			'icon'    => isset( j5_home_icon_keys()[ $icon ] ) ? $icon : 'shield',
		);
	}
	usort( $rows, function ( $a, $b ) { return $a['order'] <=> $b['order']; } );
	foreach ( $rows as $i => $r ) unset( $rows[ $i ]['order'] );
	update_option( J5_HOME_SETTINGS, array(
		'cats_show'   => ! empty( $_POST['cats_show'] ),
		'cats_title'  => sanitize_text_field( wp_unslash( $_POST['cats_title'] ?? 'Shop by' ) ),
		'cats_accent' => sanitize_text_field( wp_unslash( $_POST['cats_accent'] ?? 'Category' ) ),
		'cats'        => array_values( $rows ),
	), true );
	set_transient( 'j5_home_notice', 'Home page settings saved. Purge Cloudflare to see it on the live home page.', 30 );
	wp_safe_redirect( admin_url( 'admin.php?page=j5-home' ) );
	exit;
} );

function j5_home_settings_page() {
	if ( ! current_user_can( 'manage_options' ) ) return;
	$s      = j5_home_settings();
	$notice = get_transient( 'j5_home_notice' );
	if ( $notice ) delete_transient( 'j5_home_notice' );
	$rows   = array_values( (array) $s['cats'] );
	for ( $k = 0; $k < 3; $k++ ) $rows[] = array( 'name' => '', 'sub' => '', 'cat' => 0, 'url' => '', 'img_id' => 0, 'img_key' => '', 'icon' => 'shield', '_new' => 1 );
	?>
	<div class="wrap j5-home-admin">
		<h1>Home Page</h1>
		<?php if ( $notice ) : ?><div class="notice notice-success is-dismissible"><p><?php echo esc_html( $notice ); ?></p></div><?php endif; ?>
		<form method="post">
			<?php wp_nonce_field( 'j5_home_save', 'j5_home_nonce' ); ?>
			<h2>Shop by Category</h2>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row">Section</th>
					<td><label><input type="checkbox" name="cats_show" value="1" <?php checked( $s['cats_show'] ); ?>> Show Shop by Category on the home page</label></td>
				</tr>
				<tr>
					<th scope="row">Heading</th>
					<td>
						<input type="text" name="cats_title" value="<?php echo esc_attr( $s['cats_title'] ); ?>" class="regular-text" style="max-width:200px" aria-label="Heading, white part">
						<input type="text" name="cats_accent" value="<?php echo esc_attr( $s['cats_accent'] ); ?>" class="regular-text" style="max-width:200px" aria-label="Heading, red part">
						<p class="description">White part, then the red part. Shows as &ldquo;<?php echo esc_html( $s['cats_title'] ); ?> <span style="color:#c8102e"><?php echo esc_html( $s['cats_accent'] ); ?></span>.&rdquo;</p>
					</td>
				</tr>
			</table>

			<h2>Cards</h2>
			<p class="description">Cards show in the Order you give them (lowest first). A card needs a name and a category or a custom link. Photo: pick one from the Media Library; without one the card uses its built-in photo, then the icon. The 3 empty rows at the bottom add new cards.</p>
			<table class="widefat striped j5-home-cats" style="max-width:1200px">
				<thead><tr><th style="width:60px">Order</th><th>Name and subtitle</th><th>Category or custom link</th><th style="width:220px">Photo</th><th style="width:130px">Icon</th><th style="width:60px">Remove</th></tr></thead>
				<tbody>
				<?php foreach ( $rows as $i => $c ) :
					$t   = ! empty( $c['cat'] ) ? j5_home_term( (int) $c['cat'] ) : null;
					$img = ! empty( $c['img_id'] ) ? wp_get_attachment_image_url( (int) $c['img_id'], 'thumbnail' ) : '';
					if ( ! $img && ! empty( $c['img_key'] ) && file_exists( get_stylesheet_directory() . '/assets/img/home/cat-' . $c['img_key'] . '.jpg' ) ) $img = get_stylesheet_directory_uri() . '/assets/img/home/cat-' . $c['img_key'] . '.jpg';
					$n = 'cats[' . $i . ']';
					?>
					<tr>
						<td><input type="number" name="<?php echo esc_attr( $n ); ?>[order]" value="<?php echo esc_attr( empty( $c['_new'] ) ? ( $i + 1 ) * 10 : 900 + $i ); ?>" style="width:60px" aria-label="Order"></td>
						<td>
							<input type="text" name="<?php echo esc_attr( $n ); ?>[name]" value="<?php echo esc_attr( $c['name'] ); ?>" placeholder="Name" style="width:100%;margin-bottom:4px">
							<input type="text" name="<?php echo esc_attr( $n ); ?>[sub]" value="<?php echo esc_attr( $c['sub'] ); ?>" placeholder="Subtitle" style="width:100%">
						</td>
						<td>
							<select class="wc-category-search" name="<?php echo esc_attr( $n ); ?>[cat]" style="width:100%" data-placeholder="Search for a category&hellip;" data-allow_clear="true" data-return_id="id" aria-label="Category">
								<option value=""></option>
								<?php if ( $t ) : ?><option value="<?php echo esc_attr( $t->term_id ); ?>" selected="selected"><?php echo esc_html( wp_specialchars_decode( $t->name ) ); ?></option><?php endif; ?>
							</select>
							<input type="url" name="<?php echo esc_attr( $n ); ?>[url]" value="<?php echo esc_attr( $c['url'] ); ?>" placeholder="Custom link (optional, wins over the category)" style="width:100%;margin-top:4px">
						</td>
						<td>
							<div style="display:flex;align-items:center;gap:8px">
								<img class="j5-home-thumb" src="<?php echo esc_url( $img ); ?>" alt="" style="width:64px;height:40px;object-fit:cover;background:#eee;<?php echo $img ? '' : 'visibility:hidden'; ?>">
								<button type="button" class="button j5-home-pick">Choose</button>
								<button type="button" class="button-link j5-home-clear">Clear</button>
							</div>
							<input type="hidden" class="j5-home-img-id" name="<?php echo esc_attr( $n ); ?>[img_id]" value="<?php echo esc_attr( (int) $c['img_id'] ); ?>">
							<input type="hidden" class="j5-home-img-key" name="<?php echo esc_attr( $n ); ?>[img_key]" value="<?php echo esc_attr( $c['img_key'] ); ?>">
						</td>
						<td>
							<select name="<?php echo esc_attr( $n ); ?>[icon]" aria-label="Icon">
								<?php foreach ( j5_home_icon_keys() as $k => $label ) : ?><option value="<?php echo esc_attr( $k ); ?>" <?php selected( $c['icon'], $k ); ?>><?php echo esc_html( $label ); ?></option><?php endforeach; ?>
							</select>
						</td>
						<td><?php if ( empty( $c['_new'] ) ) : ?><input type="checkbox" name="<?php echo esc_attr( $n ); ?>[remove]" value="1" aria-label="Remove this card"><?php endif; ?></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			<p class="submit"><button type="submit" name="j5_home_save" value="1" class="button button-primary">Save</button></p>
		</form>
	</div>
	<script>
	jQuery(function($){
		var frame=null,row=null;
		$('.j5-home-cats').on('click','.j5-home-pick',function(e){
			e.preventDefault();row=$(this).closest('tr');
			if(!frame){frame=wp.media({title:'Choose a card photo',button:{text:'Use this photo'},library:{type:'image'},multiple:false});
				frame.on('select',function(){var a=frame.state().get('selection').first().toJSON();var u=(a.sizes&&(a.sizes.medium||a.sizes.thumbnail)||a).url;
					row.find('.j5-home-img-id').val(a.id);row.find('.j5-home-img-key').val('');row.find('.j5-home-thumb').attr('src',u).css('visibility','visible');});}
			frame.open();
		}).on('click','.j5-home-clear',function(e){
			e.preventDefault();var r=$(this).closest('tr');r.find('.j5-home-img-id').val('0');r.find('.j5-home-img-key').val('');r.find('.j5-home-thumb').attr('src','').css('visibility','hidden');
		});
	});
	</script>
	<?php
}
