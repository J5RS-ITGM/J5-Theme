<?php
/**
 * J5 Post Images
 * --------------
 * Two optional, per-post image settings for blog posts (post type 'post'),
 * edited in the "J5 Post Images" box in the post editor sidebar.
 *
 *   _j5_hero_full      "1" = show the featured image at its natural shape at
 *                      the top of the post page (no 2.2:1 crop).
 *   _j5_card_image_id  Attachment ID of an image to use on cards in place of
 *                      the featured image: blog top story, blog cards, the
 *                      home page articles section, "More from the news desk"
 *                      under each post, and category page article cards.
 *
 * A post with neither setting behaves exactly as before.
 *
 * Helpers used by the templates:
 *   j5_post_hero_is_full( $post )
 *   j5_post_card_image_id( $post )
 *   j5_post_card_image_url( $post, $size )
 *
 * @package astra-child
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

/* ============================================================
 * Helpers
 * ============================================================ */

if ( ! function_exists( 'j5_post_images_resolve_id' ) ) {
	/** Accepts a post ID or WP_Post; returns the post ID (0 if none). */
	function j5_post_images_resolve_id( $post ) {
		if ( $post instanceof WP_Post ) {
			return (int) $post->ID;
		}
		return $post ? (int) $post : (int) get_the_ID();
	}
}

if ( ! function_exists( 'j5_post_hero_is_full' ) ) {
	/** True when the post page should show the featured image uncropped. */
	function j5_post_hero_is_full( $post = 0 ) {
		$post_id = j5_post_images_resolve_id( $post );
		return $post_id && '1' === (string) get_post_meta( $post_id, '_j5_hero_full', true );
	}
}

if ( ! function_exists( 'j5_post_card_image_id' ) ) {
	/** Attachment ID for cards: the card image if set, else the featured image. 0 if neither. */
	function j5_post_card_image_id( $post = 0 ) {
		$post_id = j5_post_images_resolve_id( $post );
		if ( ! $post_id ) {
			return 0;
		}
		$card_id = (int) get_post_meta( $post_id, '_j5_card_image_id', true );
		if ( $card_id && wp_attachment_is_image( $card_id ) ) {
			return $card_id;
		}
		return (int) get_post_thumbnail_id( $post_id );
	}
}

if ( ! function_exists( 'j5_post_card_image_url' ) ) {
	/** Image URL for cards at the given size. Empty string if the post has no image. */
	function j5_post_card_image_url( $post = 0, $size = 'medium_large' ) {
		$image_id = j5_post_card_image_id( $post );
		if ( ! $image_id ) {
			return '';
		}
		$url = wp_get_attachment_image_url( $image_id, $size );
		return $url ? $url : '';
	}
}

/* ============================================================
 * Admin: "J5 Post Images" box on the post editor
 * ============================================================ */

add_action( 'add_meta_boxes_post', 'j5_post_images_register_metabox' );
function j5_post_images_register_metabox() {
	add_meta_box(
		'j5_post_images',
		'J5 Post Images',
		'j5_post_images_render_metabox',
		'post',
		'side',
		'default'
	);
}

add_action( 'admin_enqueue_scripts', 'j5_post_images_admin_assets' );
function j5_post_images_admin_assets( $hook ) {
	if ( 'post.php' !== $hook && 'post-new.php' !== $hook ) {
		return;
	}
	$screen = get_current_screen();
	if ( ! $screen || 'post' !== $screen->post_type ) {
		return;
	}
	wp_enqueue_media(); // the image picker used by the Card image button
}

function j5_post_images_render_metabox( $post ) {
	wp_nonce_field( 'j5_post_images_save', 'j5_post_images_nonce' );

	$hero_full = j5_post_hero_is_full( $post );
	$card_id   = (int) get_post_meta( $post->ID, '_j5_card_image_id', true );
	if ( $card_id && ! wp_attachment_is_image( $card_id ) ) {
		$card_id = 0;
	}
	$card_url = $card_id ? wp_get_attachment_image_url( $card_id, 'medium' ) : '';
	?>
	<p style="margin-top:0;">
		<label>
			<input type="checkbox" name="j5_hero_full" value="1" <?php checked( $hero_full ); ?> />
			Show the full featured image on the post page (no crop)
		</label>
	</p>

	<p style="margin-bottom:6px;"><strong>Card image</strong></p>
	<p style="margin-top:0;font-size:12px;color:#555;">
		Optional. Used on the blog page, home page, and related article cards in place of the featured image. Those spots crop from the center, so keep the subject centered.
	</p>
	<input type="hidden" id="j5_card_image_id" name="j5_card_image_id" value="<?php echo $card_id ? esc_attr( $card_id ) : ''; ?>" />
	<img id="j5-card-image-preview" src="<?php echo esc_url( $card_url ); ?>" alt="" style="max-width:100%;height:auto;margin:0 0 8px;<?php echo $card_url ? 'display:block;' : 'display:none;'; ?>" />
	<p style="margin:0;">
		<button type="button" class="button" id="j5-card-image-pick">Choose image</button>
		<button type="button" class="button-link" id="j5-card-image-remove" style="margin-left:8px;color:#b32d2e;<?php echo $card_id ? '' : 'display:none;'; ?>">Remove</button>
	</p>
	<script>
	( function () {
		var pick    = document.getElementById( 'j5-card-image-pick' );
		var remove  = document.getElementById( 'j5-card-image-remove' );
		var field   = document.getElementById( 'j5_card_image_id' );
		var preview = document.getElementById( 'j5-card-image-preview' );
		var frame   = null;
		if ( ! pick || ! remove || ! field || ! preview ) { return; }

		pick.addEventListener( 'click', function ( e ) {
			e.preventDefault();
			if ( ! window.wp || ! window.wp.media ) { return; }
			if ( ! frame ) {
				frame = window.wp.media( {
					title: 'Card image',
					button: { text: 'Use this image' },
					library: { type: 'image' },
					multiple: false
				} );
				frame.on( 'select', function () {
					var a = frame.state().get( 'selection' ).first().toJSON();
					field.value = a.id;
					preview.src = ( a.sizes && a.sizes.medium ) ? a.sizes.medium.url : a.url;
					preview.style.display = 'block';
					remove.style.display = '';
				} );
			}
			frame.open();
		} );

		remove.addEventListener( 'click', function ( e ) {
			e.preventDefault();
			field.value = '';
			preview.src = '';
			preview.style.display = 'none';
			remove.style.display = 'none';
		} );
	} )();
	</script>
	<?php
}

add_action( 'save_post_post', 'j5_post_images_save', 10, 2 );
function j5_post_images_save( $post_id, $post ) {
	if ( ! isset( $_POST['j5_post_images_nonce'] ) ) {
		return; // not a save from the editor form (REST, quick edit, WP-CLI): leave the settings alone
	}
	if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['j5_post_images_nonce'] ) ), 'j5_post_images_save' ) ) {
		return;
	}
	if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
		return;
	}
	if ( wp_is_post_revision( $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
		return;
	}

	if ( ! empty( $_POST['j5_hero_full'] ) ) {
		update_post_meta( $post_id, '_j5_hero_full', '1' );
	} else {
		delete_post_meta( $post_id, '_j5_hero_full' );
	}

	$card_id = isset( $_POST['j5_card_image_id'] ) ? absint( wp_unslash( $_POST['j5_card_image_id'] ) ) : 0;
	if ( $card_id && wp_attachment_is_image( $card_id ) ) {
		update_post_meta( $post_id, '_j5_card_image_id', $card_id );
	} else {
		delete_post_meta( $post_id, '_j5_card_image_id' );
	}
}
