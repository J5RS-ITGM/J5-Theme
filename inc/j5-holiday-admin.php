<?php
/**
 * J5 Holiday Overlay: admin page (J5 Apps > Holiday Overlay). J5-HOLIDAY
 *
 * On/off switch, the holiday bar message, and up to four gift picks. Each pick
 * is a product or a product category, chosen with WooCommerce's own search
 * boxes (the same ones used on coupons and linked products).
 * Menu registration lives in j5-apps-menu.php.
 *
 * @package astra-child
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* WooCommerce's search-select script and its styles, on this page only. */
add_action( 'admin_enqueue_scripts', function () {
	if ( ! isset( $_GET['page'] ) || 'j5-holiday' !== $_GET['page'] ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return;
	}
	if ( wp_script_is( 'wc-enhanced-select', 'registered' ) ) {
		wp_enqueue_script( 'wc-enhanced-select' );
	}
	if ( wp_style_is( 'woocommerce_admin_styles', 'registered' ) ) {
		wp_enqueue_style( 'woocommerce_admin_styles' );
	}
}, 20 );

add_action( 'admin_init', function () {
	if ( ! isset( $_POST['j5_holiday_save'] ) ) {
		return;
	}
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	check_admin_referer( 'j5_holiday_save', 'j5_holiday_nonce' );

	$products = isset( $_POST['gift_product'] ) && is_array( $_POST['gift_product'] ) ? wp_unslash( $_POST['gift_product'] ) : array();
	$cats     = isset( $_POST['gift_cat'] ) && is_array( $_POST['gift_cat'] ) ? wp_unslash( $_POST['gift_cat'] ) : array();
	$gifts    = array();
	for ( $i = 0; $i < 4; $i++ ) {
		// A product in the slot wins over a category in the same slot.
		$product_id = isset( $products[ $i ] ) ? absint( $products[ $i ] ) : 0;
		if ( $product_id ) {
			$gifts[] = array( 'type' => 'product', 'id' => $product_id );
			continue;
		}
		// The category box sends a term ID, or a slug on older WooCommerce.
		$cat = isset( $cats[ $i ] ) ? sanitize_text_field( $cats[ $i ] ) : '';
		if ( '' === $cat ) {
			continue;
		}
		$term = ctype_digit( $cat ) ? get_term( (int) $cat, 'product_cat' ) : get_term_by( 'slug', $cat, 'product_cat' );
		if ( $term && ! is_wp_error( $term ) ) {
			$gifts[] = array( 'type' => 'cat', 'id' => (int) $term->term_id );
		}
	}

	update_option(
		J5_HOLIDAY_OPTION,
		array(
			'mode'    => ( isset( $_POST['mode'] ) && 'on' === $_POST['mode'] ) ? 'on' : 'off',
			'message' => isset( $_POST['message'] ) ? sanitize_text_field( wp_unslash( $_POST['message'] ) ) : '',
			'gifts'   => $gifts,
		)
	);
	set_transient( 'j5_holiday_notice', 'Holiday overlay saved.', 30 );
	wp_safe_redirect( admin_url( 'admin.php?page=j5-holiday' ) );
	exit;
} );

/**
 * Settings page.
 */
function j5_holiday_settings_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$settings = j5_holiday_settings();
	$picks    = j5_holiday_gift_picks();
	$notice   = get_transient( 'j5_holiday_notice' );
	if ( $notice ) {
		delete_transient( 'j5_holiday_notice' );
	}
	$by_date = j5_holiday_stage_by_date();
	if ( 'on' !== $settings['mode'] ) {
		$status = 'Off. Visitors see the regular site.';
	} elseif ( 'christmas' === $by_date ) {
		$status = 'On: Christmas stage (Santa-hat hero, gift ideas, garland, snow, chimney logo).';
	} elseif ( 'winter' === $by_date ) {
		$status = 'On: winter stage (garland, snow, chimney logo; regular hero photo, no gift ideas).';
	} else {
		$status = 'Switched on, but today is outside the holiday dates, so visitors see the regular site.';
	}
	$fmt = static function ( $ymd ) {
		return date_i18n( 'F j, Y', strtotime( $ymd ) );
	};
	$search_ready = wp_script_is( 'wc-enhanced-select', 'enqueued' );
	?>
	<div class="wrap">
		<h1>Holiday Overlay</h1>
		<?php if ( $notice ) : ?>
			<div class="notice notice-success is-dismissible"><p><?php echo esc_html( $notice ); ?></p></div>
		<?php endif; ?>
		<?php if ( ! $search_ready ) : ?>
			<div class="notice notice-warning"><p>WooCommerce&rsquo;s search box did not load on this page, so the gift picks below cannot be searched. Tell Claude; nothing is broken on the storefront.</p></div>
		<?php endif; ?>
		<p><strong>Right now:</strong> <?php echo esc_html( $status ); ?></p>
		<p class="description">
			Christmas stage: <?php echo esc_html( $fmt( J5_HOLIDAY_START ) ); ?> through <?php echo esc_html( $fmt( J5_HOLIDAY_XMAS_END ) ); ?>.
			Winter stage: through <?php echo esc_html( $fmt( J5_HOLIDAY_END ) ); ?>. After that it shuts itself off.
		</p>
		<p>
			Preview (only you see it, works while switched off):
			<a href="<?php echo esc_url( home_url( '/?j5_holiday=christmas' ) ); ?>" target="_blank" rel="noopener">Christmas stage</a> |
			<a href="<?php echo esc_url( home_url( '/?j5_holiday=winter' ) ); ?>" target="_blank" rel="noopener">Winter stage</a>
		</p>

		<form method="post">
			<?php wp_nonce_field( 'j5_holiday_save', 'j5_holiday_nonce' ); ?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row">Overlay</th>
					<td>
						<label><input type="radio" name="mode" value="off" <?php checked( 'on' !== $settings['mode'] ); ?>> Off</label><br>
						<label><input type="radio" name="mode" value="on" <?php checked( 'on', $settings['mode'] ); ?>> On (follows the dates above)</label>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="j5-holiday-message">Holiday bar message</label></th>
					<td>
						<input type="text" id="j5-holiday-message" name="message" class="regular-text" value="<?php echo esc_attr( $settings['message'] ); ?>">
						<p class="description">Shown next to &ldquo;Holiday season at J5&rdquo; during the Christmas stage. Leave blank for none.</p>
					</td>
				</tr>
				<tr>
					<th scope="row">Gift ideas</th>
					<td>
						<p class="description" style="margin-bottom:10px;">Up to four picks, shown left to right. For each one, search for a product <em>or</em> a category. If a slot has both, the product is used.</p>
						<?php for ( $i = 0; $i < 4; $i++ ) : ?>
							<?php
							$pick    = isset( $picks[ $i ] ) ? $picks[ $i ] : null;
							$product = ( $pick && 'product' === $pick['type'] && function_exists( 'wc_get_product' ) ) ? wc_get_product( $pick['id'] ) : null;
							$term    = ( $pick && 'cat' === $pick['type'] ) ? get_term( $pick['id'], 'product_cat' ) : null;
							if ( is_wp_error( $term ) ) {
								$term = null;
							}
							$warn = '';
							if ( $pick && 'product' === $pick['type'] && ! $product ) {
								$warn = 'The saved product (ID ' . $pick['id'] . ') no longer exists.';
							} elseif ( $product && ( 'publish' !== $product->get_status() || ! $product->is_visible() ) ) {
								$warn = 'This product is not published or is hidden from the catalog, so it will not show.';
							} elseif ( $pick && 'cat' === $pick['type'] && ! $term ) {
								$warn = 'The saved category (ID ' . $pick['id'] . ') no longer exists.';
							} elseif ( $term && $term->count < 1 ) {
								$warn = 'This category has no products, so it will not show.';
							}
							?>
							<div style="display:flex;flex-wrap:wrap;align-items:center;gap:8px 12px;margin:0 0 12px;">
								<strong style="width:52px;">Pick <?php echo esc_html( $i + 1 ); ?></strong>
								<select class="wc-product-search" name="gift_product[<?php echo esc_attr( $i ); ?>]" style="width:340px;" data-placeholder="Search for a product&hellip;" data-action="woocommerce_json_search_products" data-allow_clear="true" aria-label="Pick <?php echo esc_attr( $i + 1 ); ?> product">
									<option value=""></option>
									<?php if ( $product ) : ?>
										<option value="<?php echo esc_attr( $product->get_id() ); ?>" selected="selected"><?php echo esc_html( wp_strip_all_tags( $product->get_formatted_name() ) ); ?></option>
									<?php endif; ?>
								</select>
								<span>or</span>
								<select class="wc-category-search" name="gift_cat[<?php echo esc_attr( $i ); ?>]" style="width:280px;" data-placeholder="Search for a category&hellip;" data-allow_clear="true" data-return_id="id" aria-label="Pick <?php echo esc_attr( $i + 1 ); ?> category">
									<option value=""></option>
									<?php if ( $term ) : ?>
										<option value="<?php echo esc_attr( $term->term_id ); ?>" selected="selected"><?php echo esc_html( $term->name ); ?></option>
									<?php endif; ?>
								</select>
								<?php if ( $warn ) : ?>
									<span style="color:#b32d2e;"><?php echo esc_html( $warn ); ?></span>
								<?php endif; ?>
							</div>
						<?php endfor; ?>
						<p class="description">Type at least three letters to search. Use the small &times; in a box to clear it. The gift strip and the &ldquo;Shop gift ideas&rdquo; link stay hidden until at least one pick is saved. Christmas stage only.</p>
					</td>
				</tr>
			</table>
			<p class="submit"><button type="submit" name="j5_holiday_save" value="1" class="button button-primary">Save</button></p>
		</form>
	</div>
	<?php
}
