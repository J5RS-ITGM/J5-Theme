<?php
/**
 * J5 Holiday Overlay: admin page (J5 Apps > Holiday Overlay). J5-HOLIDAY
 *
 * On/off switch, the holiday bar message, and up to four gift picks by
 * product ID. Menu registration lives in j5-apps-menu.php.
 *
 * @package astra-child
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'admin_init', function () {
	if ( ! isset( $_POST['j5_holiday_save'] ) ) {
		return;
	}
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	check_admin_referer( 'j5_holiday_save', 'j5_holiday_nonce' );

	$gifts = array();
	$raw   = isset( $_POST['gifts'] ) && is_array( $_POST['gifts'] ) ? wp_unslash( $_POST['gifts'] ) : array();
	foreach ( array_slice( $raw, 0, 4 ) as $id ) {
		$id = absint( $id );
		if ( $id ) {
			$gifts[] = $id;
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
	?>
	<div class="wrap">
		<h1>Holiday Overlay</h1>
		<?php if ( $notice ) : ?>
			<div class="notice notice-success is-dismissible"><p><?php echo esc_html( $notice ); ?></p></div>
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
					<th scope="row">Gift ideas (product IDs)</th>
					<td>
						<?php for ( $i = 0; $i < 4; $i++ ) : ?>
							<?php
							$id   = isset( $settings['gifts'][ $i ] ) ? absint( $settings['gifts'][ $i ] ) : 0;
							$note = '';
							if ( $id && function_exists( 'wc_get_product' ) ) {
								$product = wc_get_product( $id );
								if ( ! $product ) {
									$note = 'No product with this ID.';
								} elseif ( 'publish' !== $product->get_status() || ! $product->is_visible() ) {
									$note = $product->get_name() . ' (not published or hidden from the catalog, so it will not show)';
								} else {
									$note = $product->get_name();
								}
							}
							?>
							<p>
								<input type="number" min="0" step="1" name="gifts[]" value="<?php echo $id ? esc_attr( $id ) : ''; ?>" class="small-text" style="width:110px;" aria-label="Gift pick <?php echo esc_attr( $i + 1 ); ?> product ID">
								<span class="description"><?php echo esc_html( $note ); ?></span>
							</p>
						<?php endfor; ?>
						<p class="description">Up to four. The gift strip and the &ldquo;Shop gift ideas&rdquo; link stay hidden until at least one is saved. Christmas stage only.</p>
					</td>
				</tr>
			</table>
			<p class="submit"><button type="submit" name="j5_holiday_save" value="1" class="button button-primary">Save</button></p>
		</form>
	</div>
	<?php
}
