<?php
/**
 * J5 Holiday Overlay (J5-HOLIDAY, 2026-12)
 * ----------------------------------------
 * Seasonal dressing for the storefront. Nothing shows until it is switched on
 * in wp-admin: J5 Apps > Holiday Overlay.
 *
 * Two stages, by site date, then it shuts itself off:
 *   christmas  J5_HOLIDAY_START .. J5_HOLIDAY_XMAS_END
 *              Santa-hat hero photo, gift ideas strip, "Shop gift ideas" link,
 *              garland + lights, snow, chimney logo, holiday bar.
 *   winter     day after J5_HOLIDAY_XMAS_END .. J5_HOLIDAY_END
 *              garland + lights, snow, chimney logo, greeting bar. The regular
 *              hero photo comes back and the gift strip is gone.
 *
 * Where it shows:
 *   - Chimney logo + "Rescue Supply" wordmark: site header, every page.
 *   - Everything else: home page only (template-j5-home.php).
 *
 * Admin preview without switching it on (logged-in admins only):
 *   /?j5_holiday=christmas   /?j5_holiday=winter   /?j5_holiday=off
 *
 * Next season: change the three dates below.
 *
 * Files: assets/css/j5-holiday.css, assets/js/j5-holiday.js,
 *        assets/img/holiday/*, inc/j5-holiday-admin.php.
 * Template hook: j5_holiday_gift_strip() in template-j5-home.php.
 *
 * @package astra-child
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const J5_HOLIDAY_OPTION   = 'j5_holiday';
const J5_HOLIDAY_START    = '2026-12-01';
const J5_HOLIDAY_XMAS_END = '2026-12-25';
const J5_HOLIDAY_END      = '2027-01-01';

/**
 * Saved settings with defaults. mode: off|on. gifts: up to 4 picks, each
 * array( 'type' => 'product'|'cat', 'id' => product ID | product_cat term ID ).
 *
 * @return array
 */
function j5_holiday_settings() {
	$saved = get_option( J5_HOLIDAY_OPTION, array() );
	return wp_parse_args(
		is_array( $saved ) ? $saved : array(),
		array(
			'mode'    => 'off',
			'message' => 'Gear they will actually carry.',
			'gifts'   => array(),
		)
	);
}

/**
 * Stage by date alone (ignores the on/off switch).
 *
 * @return string '' | 'christmas' | 'winter'
 */
function j5_holiday_stage_by_date() {
	$today = current_time( 'Y-m-d' );
	if ( $today < J5_HOLIDAY_START || $today > J5_HOLIDAY_END ) {
		return '';
	}
	return $today <= J5_HOLIDAY_XMAS_END ? 'christmas' : 'winter';
}

/**
 * True when a logged-in admin is using the ?j5_holiday= preview switch.
 *
 * @return bool
 */
function j5_holiday_is_preview() {
	return isset( $_GET['j5_holiday'] ) && current_user_can( 'manage_options' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
}

/**
 * The stage showing on this request. Call on or after `wp`.
 *
 * @return string '' | 'christmas' | 'winter'
 */
function j5_holiday_stage() {
	static $stage = null;
	if ( null !== $stage ) {
		return $stage;
	}
	$stage = '';
	if ( is_admin() ) {
		return $stage;
	}
	if ( j5_holiday_is_preview() ) {
		$want = sanitize_key( wp_unslash( $_GET['j5_holiday'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( in_array( $want, array( 'christmas', 'winter' ), true ) ) {
			$stage = $want;
		}
		return $stage;
	}
	$settings = j5_holiday_settings();
	if ( 'on' === $settings['mode'] ) {
		$stage = j5_holiday_stage_by_date();
	}
	return $stage;
}

/**
 * Home page check, same test the home template uses for its own body class.
 *
 * @return bool
 */
function j5_holiday_is_home() {
	return is_page_template( 'template-j5-home.php' );
}

/**
 * Saved gift picks, cleaned up. A bare number (first version of this module)
 * is read as a product ID.
 *
 * @return array[] each array( 'type' => 'product'|'cat', 'id' => int )
 */
function j5_holiday_gift_picks() {
	$settings = j5_holiday_settings();
	$picks    = array();
	foreach ( (array) $settings['gifts'] as $pick ) {
		if ( is_array( $pick ) ) {
			$type = ( isset( $pick['type'] ) && 'cat' === $pick['type'] ) ? 'cat' : 'product';
			$id   = isset( $pick['id'] ) ? absint( $pick['id'] ) : 0;
		} else {
			$type = 'product';
			$id   = absint( $pick );
		}
		if ( $id ) {
			$picks[] = array( 'type' => $type, 'id' => $id );
		}
	}
	return array_slice( $picks, 0, 4 );
}

/**
 * Gift picks that can actually be shown: products that are published and
 * visible in the catalog, categories that exist and hold products.
 *
 * @return array[] each array( 'type' => 'product', 'product' => WC_Product )
 *                 or array( 'type' => 'cat', 'term' => WP_Term )
 */
function j5_holiday_gift_items() {
	static $items = null;
	if ( null !== $items ) {
		return $items;
	}
	$items = array();
	if ( ! function_exists( 'wc_get_product' ) ) {
		return $items;
	}
	foreach ( j5_holiday_gift_picks() as $pick ) {
		if ( 'cat' === $pick['type'] ) {
			$term = get_term( $pick['id'], 'product_cat' );
			if ( $term && ! is_wp_error( $term ) && $term->count > 0 ) {
				$items[] = array( 'type' => 'cat', 'term' => $term );
			}
			continue;
		}
		$product = wc_get_product( $pick['id'] );
		if ( $product && 'publish' === $product->get_status() && $product->is_visible() ) {
			$items[] = array( 'type' => 'product', 'product' => $product );
		}
	}
	return $items;
}

/**
 * Category gift pick, drawn as a product-style card so the row lines up.
 * Photo: the category thumbnail, else the WooCommerce placeholder.
 *
 * @param WP_Term $term
 */
function j5_holiday_render_cat_card( $term ) {
	$link = get_term_link( $term );
	if ( is_wp_error( $link ) ) {
		return;
	}
	$thumb_id = (int) get_term_meta( $term->term_id, 'thumbnail_id', true );
	$image    = $thumb_id ? wp_get_attachment_image_url( $thumb_id, 'medium_large' ) : '';
	if ( ! $image && function_exists( 'wc_placeholder_img_src' ) ) {
		$image = wc_placeholder_img_src();
	}
	?>
	<article class="j5-prod-card j5-holiday-cat-card">
		<a href="<?php echo esc_url( $link ); ?>" class="j5-prod-img-wrap">
			<?php if ( $image ) : ?>
				<img src="<?php echo esc_url( $image ); ?>" alt="<?php echo esc_attr( $term->name ); ?>" loading="lazy" />
			<?php endif; ?>
		</a>
		<div class="j5-prod-body">
			<div class="j5-prod-brand">Category</div>
			<a href="<?php echo esc_url( $link ); ?>" class="j5-prod-name"><?php echo esc_html( $term->name ); ?></a>
			<div class="j5-prod-price-row">
				<div class="j5-prod-price"></div>
				<a href="<?php echo esc_url( $link ); ?>" class="j5-prod-add">Shop category</a>
			</div>
		</div>
	</article>
	<?php
}

/* Admin previews are never cached. */
add_action( 'template_redirect', function () {
	if ( j5_holiday_is_preview() ) {
		nocache_headers();
	}
}, 1 );

/* Body classes: j5-holiday, j5-holiday-<stage>, and j5-holiday-home on the home page. */
add_filter( 'body_class', function ( $classes ) {
	$stage = j5_holiday_stage();
	if ( '' !== $stage ) {
		$classes[] = 'j5-holiday';
		$classes[] = 'j5-holiday-' . $stage;
		if ( j5_holiday_is_home() ) {
			$classes[] = 'j5-holiday-home';
		}
	}
	return $classes;
}, 20 );

/* Assets. CSS on every page (logo), JS on the home page only. Loads after j5-home.css. */
add_action( 'wp_enqueue_scripts', function () {
	if ( '' === j5_holiday_stage() ) {
		return;
	}
	$dir = get_stylesheet_directory();
	$uri = get_stylesheet_directory_uri();
	wp_enqueue_style( 'j5-holiday', $uri . '/assets/css/j5-holiday.css', array(), (string) filemtime( $dir . '/assets/css/j5-holiday.css' ) );
	if ( j5_holiday_is_home() ) {
		wp_enqueue_script( 'j5-holiday', $uri . '/assets/js/j5-holiday.js', array(), (string) filemtime( $dir . '/assets/js/j5-holiday.js' ), array( 'in_footer' => true, 'strategy' => 'defer' ) );
	}
}, 30 );

/* Preload the Christmas hero photo on the home page (it is the largest paint). */
add_action( 'wp_head', function () {
	if ( 'christmas' !== j5_holiday_stage() || ! j5_holiday_is_home() ) {
		return;
	}
	$base = get_stylesheet_directory_uri() . '/assets/img/holiday/';
	echo '<link rel="preload" as="image" type="image/webp" href="' . esc_url( $base . 'hero.webp' ) . '" media="(min-width: 761px)">' . "\n";
	echo '<link rel="preload" as="image" type="image/webp" href="' . esc_url( $base . 'hero-1000.webp' ) . '" media="(max-width: 760px)">' . "\n";
}, 3 );

/* Holiday bar: top of the home page, above the utility bar. */
add_action( 'wp_body_open', function () {
	$stage = j5_holiday_stage();
	if ( '' === $stage || ! j5_holiday_is_home() ) {
		return;
	}
	$settings  = j5_holiday_settings();
	$christmas = 'christmas' === $stage;
	$has_gifts = $christmas && ! empty( j5_holiday_gift_items() );
	?>
	<div class="j5-holiday-bar" data-j5-holiday-bar role="region" aria-label="Holiday message">
		<svg class="j5-holiday-bar__icon" aria-hidden="true" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"><path d="M12 2v20M3.3 7l17.4 10M20.7 7L3.3 17M12 6l-2.5-2M12 6l2.5-2M12 18l-2.5 2M12 18l2.5 2"/></svg>
		<strong class="j5-holiday-bar__title"><?php echo $christmas ? 'Holiday season at J5' : 'Happy holidays from J5'; ?></strong>
		<?php if ( $christmas && '' !== trim( (string) $settings['message'] ) ) : ?>
			<span class="j5-holiday-bar__msg"><?php echo esc_html( $settings['message'] ); ?></span>
		<?php endif; ?>
		<?php if ( $has_gifts ) : ?>
			<a class="j5-holiday-bar__link" href="#j5-holiday-gifts">Shop gift ideas</a>
		<?php endif; ?>
		<button type="button" class="j5-holiday-bar__snow" data-j5-toggle-snow aria-pressed="true">Snow: on</button>
		<button type="button" class="j5-holiday-bar__x" data-j5-hide-bar aria-label="Dismiss holiday message"><svg aria-hidden="true" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M5 5l14 14M19 5L5 19"/></svg></button>
	</div>
	<script>try{if(sessionStorage.getItem('j5-holiday-bar')==='off'){document.currentScript.previousElementSibling.hidden=true;}}catch(e){}</script>
	<?php
}, 4 );

/**
 * Gift ideas strip. Called from template-j5-home.php, under the trust strip.
 * Prints nothing outside the christmas stage or until gift picks are saved.
 */
function j5_holiday_gift_strip() {
	if ( 'christmas' !== j5_holiday_stage() || ! function_exists( 'j5_render_product_card' ) ) {
		return;
	}
	$items = j5_holiday_gift_items();
	if ( empty( $items ) ) {
		return;
	}
	?>
	<!-- === J5-HOLIDAY-GIFTS-START === -->
	<section class="j5-block j5-holiday-gifts" id="j5-holiday-gifts">
		<div class="j5-container">
			<div class="j5-block-head">
				<div>
					<h2 class="j5-block-title">Holiday gift <span class="accent">ideas.</span></h2>
				</div>
			</div>
			<div class="j5-prod-grid">
				<?php
				foreach ( $items as $item ) {
					if ( 'cat' === $item['type'] ) {
						j5_holiday_render_cat_card( $item['term'] );
					} else {
						j5_render_product_card( $item['product'], 'gift' );
					}
				}
				?>
			</div>
		</div>
	</section>
	<!-- === J5-HOLIDAY-GIFTS-END === -->
	<?php
}
