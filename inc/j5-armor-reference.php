<?php
/**
 * J5 Armor Reference: the Armor Comparison Tool
 * ----------------------------------------------
 * The dealer portal (Commerce > Armor Reference) is the system of record. It
 * PUTs one JSON feed per category to this endpoint on change and nightly:
 *
 *   PUT /wp-json/j5/v1/armor-reference/<category>
 *   X-J5-Hub-Secret: <J5_HUB_DEFS_SECRET>
 *
 * Body (contract WC_ARMOR_REFERENCE_CONTRACT_1): category, label, generated_at,
 * fields[] (the registry, in display order), models[] (only qualifying models:
 * active spec sheet + every required field). Each body is the complete set for
 * that category and replaces what is stored. Nothing here holds its own list.
 *
 * Storage:   option j5_armor_ref_<category> (autoload off; read once per page)
 * Render:    [j5_armor_compare]                  all categories, tabbed
 *            [j5_armor_compare category="plate"] one category, no tabs
 *            The full table is server-rendered from the feed so it is indexable;
 *            assets/js/j5-armor-compare.js adds filtering, sorting and compare.
 * Schema:    ItemList of Product with additionalProperty, built from the feed.
 * Purge:     after a push, the object cache is flushed and every page that
 *            carries the shortcode is purged in Cloudflare when J5_CF_ZONE_ID
 *            and J5_CF_API_TOKEN are defined in wp-config.php. The purge also
 *            fires `j5_armor_reference_purge` with the URLs for any other
 *            cache layer.
 *
 * Computed on this side only: coverage (sq in) and weight per square inch (oz),
 * when a model has a numeric weight and a parsable size. Values from the feed
 * are shown as given; nothing else is converted.
 *
 * @package astra-child
 */

if ( ! defined( 'ABSPATH' ) ) exit;

const J5_ARMOR_REF_CATEGORIES = array( 'shield', 'plate', 'helmet', 'soft_armor' );
const J5_ARMOR_REF_OPTION     = 'j5_armor_ref_';           // + category
const J5_ARMOR_REF_PAGES      = 'j5_armor_ref_page_ids';   // pages carrying the shortcode

/* -------------------------------------------------------------------------
 * Storage
 * ---------------------------------------------------------------------- */

/** Stored feed for a category, or null when nothing has been pushed. */
function j5_armor_ref_feed( $category ) {
	$category = sanitize_key( $category );
	if ( ! in_array( $category, J5_ARMOR_REF_CATEGORIES, true ) ) return null;
	$feed = get_option( J5_ARMOR_REF_OPTION . $category, null );
	return ( is_array( $feed ) && isset( $feed['models'] ) ) ? $feed : null;
}

/** Human label for a category, from the feed when present. */
function j5_armor_ref_label( $category ) {
	$feed = j5_armor_ref_feed( $category );
	if ( $feed && ! empty( $feed['label'] ) ) return (string) $feed['label'];
	$fallback = array( 'shield' => 'Shields', 'plate' => 'Plates', 'helmet' => 'Helmets', 'soft_armor' => 'Soft armor' );
	return isset( $fallback[ $category ] ) ? $fallback[ $category ] : ucfirst( $category );
}

/**
 * Validate and normalize a pushed body. Returns the clean feed or WP_Error.
 * Strict on shape, lenient on content: an unknown spec key is kept (the DP
 * registry is editable and the template renders by `fields`).
 */
function j5_armor_ref_normalize( $category, $body ) {
	if ( ! is_array( $body ) ) return new WP_Error( 'j5_armor_ref_body', 'Body must be a JSON object.', array( 'status' => 400 ) );
	if ( isset( $body['category'] ) && sanitize_key( $body['category'] ) !== $category ) {
		return new WP_Error( 'j5_armor_ref_category', 'Body category does not match the URL.', array( 'status' => 400 ) );
	}
	if ( ! isset( $body['fields'] ) || ! is_array( $body['fields'] ) ) return new WP_Error( 'j5_armor_ref_fields', '`fields` must be an array.', array( 'status' => 400 ) );
	if ( ! isset( $body['models'] ) || ! is_array( $body['models'] ) ) return new WP_Error( 'j5_armor_ref_models', '`models` must be an array.', array( 'status' => 400 ) );

	$fields = array();
	foreach ( $body['fields'] as $f ) {
		if ( ! is_array( $f ) || empty( $f['key'] ) ) continue;
		$key = sanitize_key( $f['key'] );
		$type = isset( $f['type'] ) ? sanitize_key( $f['type'] ) : 'text';
		if ( ! in_array( $type, array( 'number', 'text', 'bool', 'list' ), true ) ) $type = 'text';
		$options = array();
		if ( isset( $f['options'] ) && is_array( $f['options'] ) ) {
			foreach ( $f['options'] as $o ) $options[] = sanitize_text_field( (string) $o );
		}
		$fields[] = array(
			'key'      => $key,
			'label'    => isset( $f['label'] ) ? sanitize_text_field( (string) $f['label'] ) : $key,
			'type'     => $type,
			'unit'     => isset( $f['unit'] ) && null !== $f['unit'] ? sanitize_text_field( (string) $f['unit'] ) : null,
			'required' => ! empty( $f['required'] ),
			'options'  => $options ? $options : null,
		);
	}

	$models = array();
	$seen   = array();
	foreach ( $body['models'] as $m ) {
		if ( ! is_array( $m ) || empty( $m['slug'] ) ) continue;
		$slug = sanitize_title( (string) $m['slug'] );
		if ( '' === $slug || isset( $seen[ $slug ] ) ) continue;
		$seen[ $slug ] = true;

		$specs = array();
		if ( isset( $m['specs'] ) && is_array( $m['specs'] ) ) {
			foreach ( $m['specs'] as $k => $v ) {
				$k = sanitize_key( $k );
				if ( '' === $k || null === $v || '' === $v ) continue;
				if ( is_bool( $v ) )            $specs[ $k ] = $v;
				elseif ( is_int( $v ) || is_float( $v ) ) $specs[ $k ] = $v + 0;
				elseif ( is_array( $v ) )       $specs[ $k ] = j5_armor_ref_clean( $v ); // nested lists/objects (threat matrix) keep their shape
				else                            $specs[ $k ] = sanitize_text_field( (string) $v );
			}
		}

		$sheet = array( 'url' => '', 'pulled_at' => '', 'source_url' => '', 'pages' => '', 'full_url' => '' );
		if ( isset( $m['spec_sheet'] ) && is_array( $m['spec_sheet'] ) ) {
			$sheet['url']        = isset( $m['spec_sheet']['url'] ) ? esc_url_raw( (string) $m['spec_sheet']['url'] ) : '';
			$sheet['pulled_at']  = isset( $m['spec_sheet']['pulled_at'] ) ? sanitize_text_field( (string) $m['spec_sheet']['pulled_at'] ) : '';
			$sheet['source_url'] = isset( $m['spec_sheet']['source_url'] ) ? esc_url_raw( (string) $m['spec_sheet']['source_url'] ) : '';
			$sheet['pages']      = ! empty( $m['spec_sheet']['pages'] ) ? sanitize_text_field( (string) $m['spec_sheet']['pages'] ) : '';
			$sheet['full_url']   = ! empty( $m['spec_sheet']['full_url'] ) ? esc_url_raw( (string) $m['spec_sheet']['full_url'] ) : '';
		}

		// Listing (family): contract 1 section 7 sends {slug, name}; older pushes sent a bare name string.
		$fam_name = ''; $fam_slug = '';
		if ( isset( $m['family'] ) && is_array( $m['family'] ) ) {
			$fam_name = isset( $m['family']['name'] ) ? sanitize_text_field( (string) $m['family']['name'] ) : '';
			$fam_slug = isset( $m['family']['slug'] ) ? sanitize_title( (string) $m['family']['slug'] ) : '';
		} elseif ( isset( $m['family'] ) && is_string( $m['family'] ) ) {
			$fam_name = sanitize_text_field( $m['family'] );
		} elseif ( isset( $specs['family'] ) && is_string( $specs['family'] ) ) {
			$fam_name = $specs['family'];
		}
		if ( '' === $fam_slug ) $fam_slug = $fam_name ? sanitize_title( ( isset( $m['manufacturer'] ) ? $m['manufacturer'] : '' ) . '-' . $fam_name ) : $slug;

		$wc = isset( $m['wc_product_url'] ) && $m['wc_product_url'] ? esc_url_raw( (string) $m['wc_product_url'] ) : '';
		// `carried`: the model is linked to a DP product (we sell it), whether or not it has a store page yet.
		$carried = ! empty( $m['carried'] ) || ! empty( $m['product_id'] ) || '' !== $wc;

		$image = '';
		foreach ( array( 'image_url', 'image', 'photo' ) as $ik ) if ( ! empty( $m[ $ik ] ) && is_string( $m[ $ik ] ) ) { $image = esc_url_raw( $m[ $ik ] ); break; }

		$models[] = array(
			'slug'           => $slug,
			'image'          => $image,
			'manufacturer'   => isset( $m['manufacturer'] ) ? sanitize_text_field( (string) $m['manufacturer'] ) : '',
			'model'          => isset( $m['model'] ) ? sanitize_text_field( (string) $m['model'] ) : $slug,
			'family'         => $fam_name,
			'family_slug'    => $fam_slug,
			'specs'          => $specs,
			'spec_sheet'     => $sheet,
			'wc_product_url' => $wc ? $wc : null,
			'carried'        => $carried,
		);
	}

	return array(
		'category'     => $category,
		'label'        => isset( $body['label'] ) ? sanitize_text_field( (string) $body['label'] ) : j5_armor_ref_label( $category ),
		'generated_at' => isset( $body['generated_at'] ) ? sanitize_text_field( (string) $body['generated_at'] ) : '',
		'received_at'  => gmdate( 'c' ),
		'fields'       => $fields,
		'models'       => $models,
	);
}

/* -------------------------------------------------------------------------
 * REST endpoint
 * ---------------------------------------------------------------------- */

/**
 * Permission: the DP secret (same header and constant as the other DP pushes),
 * a WooCommerce API key with write permission, or a logged-in store manager.
 * This endpoint writes, so a read-only key is refused.
 */
function j5_armor_ref_permission( $request ) {
	if ( defined( 'J5_HUB_DEFS_SECRET' ) && '' !== J5_HUB_DEFS_SECRET ) {
		$sent = isset( $_SERVER['HTTP_X_J5_HUB_SECRET'] ) ? (string) $_SERVER['HTTP_X_J5_HUB_SECRET'] : '';
		if ( '' !== $sent && hash_equals( (string) J5_HUB_DEFS_SECRET, $sent ) ) return true;
	}

	if ( function_exists( 'j5_hub_defs_basic_credentials' ) && function_exists( 'wc_api_hash' ) ) {
		list( $ck, $cs ) = j5_hub_defs_basic_credentials( $request );
		if ( '' !== $ck && '' !== $cs ) {
			global $wpdb;
			$row = $wpdb->get_row( $wpdb->prepare(
				"SELECT consumer_secret, permissions FROM {$wpdb->prefix}woocommerce_api_keys WHERE consumer_key = %s",
				wc_api_hash( sanitize_text_field( $ck ) )
			) );
			if ( $row && hash_equals( (string) $row->consumer_secret, $cs ) ) {
				if ( in_array( (string) $row->permissions, array( 'write', 'read_write' ), true ) ) return true;
				return new WP_Error( 'j5_armor_ref_forbidden', 'API key lacks write permission.', array( 'status' => 403 ) );
			}
		}
	}

	if ( current_user_can( 'manage_woocommerce' ) ) return true;

	return new WP_Error( 'j5_armor_ref_forbidden', 'Authentication required.', array( 'status' => 401 ) );
}

add_action( 'rest_api_init', function () {
	register_rest_route( 'j5/v1', '/armor-reference/(?P<category>[a-z_]+)', array(
		array(
			'methods'             => 'PUT',
			'permission_callback' => 'j5_armor_ref_permission',
			'callback'            => function ( WP_REST_Request $request ) {
				$category = sanitize_key( $request['category'] );
				if ( ! in_array( $category, J5_ARMOR_REF_CATEGORIES, true ) ) {
					return new WP_Error( 'j5_armor_ref_unknown', 'Unknown category.', array( 'status' => 404 ) );
				}
				$feed = j5_armor_ref_normalize( $category, $request->get_json_params() );
				if ( is_wp_error( $feed ) ) return $feed;

				update_option( J5_ARMOR_REF_OPTION . $category, $feed, false );
				j5_armor_ref_after_push( $category );

				$response = rest_ensure_response( array(
					'ok'          => true,
					'category'    => $category,
					'models'      => count( $feed['models'] ),
					'fields'      => count( $feed['fields'] ),
					'received_at' => $feed['received_at'],
					'purged'      => j5_armor_ref_page_urls(),
				) );
				$response->header( 'Cache-Control', 'no-store, private' );
				return $response;
			},
		),
		array(
			// Read-back for the DP's preview and for debugging from a logged-in session.
			'methods'             => WP_REST_Server::READABLE,
			'permission_callback' => 'j5_armor_ref_permission',
			'callback'            => function ( WP_REST_Request $request ) {
				$feed = j5_armor_ref_feed( $request['category'] );
				$response = rest_ensure_response( $feed ? $feed : array( 'category' => sanitize_key( $request['category'] ), 'models' => array(), 'fields' => array() ) );
				$response->header( 'Cache-Control', 'no-store, private' );
				return $response;
			},
		),
	) );
} );

/* -------------------------------------------------------------------------
 * "Report incorrect information": public POST, emailed to the store and kept
 * (last 200) in an option for J5 Apps > Armor Comparison.
 * ---------------------------------------------------------------------- */

const J5_ARMOR_REF_REPORTS = 'j5_armor_ref_reports';

add_action( 'rest_api_init', function () {
	register_rest_route( 'j5/v1', '/armor-reference-report', array(
		'methods'             => 'POST',
		'permission_callback' => '__return_true',
		'callback'            => 'j5_armor_ref_report',
	) );
} );

function j5_armor_ref_report( WP_REST_Request $r ) {
	if ( '' !== trim( (string) $r->get_param( 'website' ) ) ) return rest_ensure_response( array( 'ok' => true ) ); // honeypot
	$ip  = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
	$key = 'j5ar_rep_' . md5( $ip );
	$n   = (int) get_transient( $key );
	if ( $n >= 8 ) return new WP_Error( 'j5_armor_ref_rate', 'Too many reports from this connection. Try again in an hour.', array( 'status' => 429 ) );
	set_transient( $key, $n + 1, HOUR_IN_SECONDS );

	$issue = trim( sanitize_textarea_field( (string) $r->get_param( 'issue' ) ) );
	if ( strlen( $issue ) < 5 ) return new WP_Error( 'j5_armor_ref_empty', 'Tell us what is wrong.', array( 'status' => 400 ) );
	$rep = array(
		'at'           => gmdate( 'c' ),
		'category'     => sanitize_key( (string) $r->get_param( 'category' ) ),
		'slug'         => sanitize_title( (string) $r->get_param( 'slug' ) ),
		'model'        => sanitize_text_field( (string) $r->get_param( 'model' ) ),
		'manufacturer' => sanitize_text_field( (string) $r->get_param( 'manufacturer' ) ),
		'field'        => sanitize_text_field( (string) $r->get_param( 'field' ) ),
		'issue'        => mb_substr( $issue, 0, 2000 ),
		'email'        => sanitize_email( (string) $r->get_param( 'email' ) ),
		'page'         => esc_url_raw( (string) $r->get_param( 'page' ) ),
		'ip'           => $ip,
		'status'       => 'new',
	);

	$list = get_option( J5_ARMOR_REF_REPORTS, array() );
	if ( ! is_array( $list ) ) $list = array();
	array_unshift( $list, $rep );
	update_option( J5_ARMOR_REF_REPORTS, array_slice( $list, 0, 200 ), false );

	$settings = function_exists( 'j5_armor_ref_settings' ) ? j5_armor_ref_settings() : array();
	$to = ! empty( $settings['report_email'] ) && is_email( $settings['report_email'] ) ? $settings['report_email'] : get_option( 'admin_email' );
	$subject = sprintf( '[J5 Armor Compare] Spec report: %s %s', $rep['manufacturer'], $rep['model'] );
	$body = "Someone flagged a spec in the Armor Comparison Tool.\n\n"
		. "Model: {$rep['manufacturer']} {$rep['model']} ({$rep['category']} / {$rep['slug']})\n"
		. ( $rep['field'] ? "Spec: {$rep['field']}\n" : '' )
		. "What they said:\n{$rep['issue']}\n\n"
		. ( $rep['email'] ? "Reply to: {$rep['email']}\n" : "No contact email given.\n" )
		. ( $rep['page'] ? "Page: {$rep['page']}\n" : '' )
		. "\nReview: " . admin_url( 'admin.php?page=j5-armor-compare#reports' ) . "\n";
	$headers = $rep['email'] ? array( 'Reply-To: ' . $rep['email'] ) : array();
	wp_mail( $to, $subject, $body, $headers );
	do_action( 'j5_armor_reference_report', $rep );

	return rest_ensure_response( array( 'ok' => true ) );
}

/* -------------------------------------------------------------------------
 * Cache
 * ---------------------------------------------------------------------- */

/** Permalinks of every published page or post that carries the shortcode. */
function j5_armor_ref_page_urls() {
	$ids = get_option( J5_ARMOR_REF_PAGES, array() );
	if ( ! is_array( $ids ) || ! $ids ) return array();
	$urls = array();
	foreach ( $ids as $id ) {
		$id = (int) $id;
		if ( $id && 'publish' === get_post_status( $id ) ) $urls[] = get_permalink( $id );
	}
	return array_values( array_unique( array_filter( $urls ) ) );
}

/** Remember which pages carry the shortcode, so a push can purge them. */
add_action( 'save_post', function ( $post_id, $post ) {
	if ( wp_is_post_revision( $post_id ) || ! in_array( $post->post_type, array( 'page', 'post' ), true ) ) return;
	$ids = get_option( J5_ARMOR_REF_PAGES, array() );
	if ( ! is_array( $ids ) ) $ids = array();
	$has = has_shortcode( (string) $post->post_content, 'j5_armor_compare' );
	$ids = array_values( array_diff( array_map( 'intval', $ids ), array( (int) $post_id ) ) );
	if ( $has ) $ids[] = (int) $post_id;
	update_option( J5_ARMOR_REF_PAGES, $ids, true );
}, 10, 2 );

function j5_armor_ref_after_push( $category ) {
	wp_cache_flush();
	$urls = j5_armor_ref_page_urls();
	j5_armor_ref_cloudflare_purge( $urls );
	do_action( 'j5_armor_reference_purge', $urls, $category );
}

/** Purge the given URLs at Cloudflare. Silent no-op without the constants. */
function j5_armor_ref_cloudflare_purge( array $urls ) {
	if ( ! $urls || ! defined( 'J5_CF_ZONE_ID' ) || ! defined( 'J5_CF_API_TOKEN' ) ) return false;
	$res = wp_remote_post( 'https://api.cloudflare.com/client/v4/zones/' . rawurlencode( J5_CF_ZONE_ID ) . '/purge_cache', array(
		'timeout' => 8,
		'headers' => array( 'Authorization' => 'Bearer ' . J5_CF_API_TOKEN, 'Content-Type' => 'application/json' ),
		'body'    => wp_json_encode( array( 'files' => array_values( $urls ) ) ),
	) );
	if ( is_wp_error( $res ) ) { error_log( '[j5-armor-reference] Cloudflare purge failed: ' . $res->get_error_message() ); return false; }
	return 200 === (int) wp_remote_retrieve_response_code( $res );
}

/* -------------------------------------------------------------------------
 * Derived values
 * ---------------------------------------------------------------------- */

/** First number in a value, or null. "10 x 12 in" -> 10, "3.2 lb (M)" -> 3.2 */
function j5_armor_ref_num( $v ) {
	if ( is_int( $v ) || is_float( $v ) ) return (float) $v;
	if ( is_string( $v ) && preg_match( '/-?\d+(?:\.\d+)?/', $v, $m ) ) return (float) $m[0];
	return null;
}

/** Width and height in inches from the specs, or null. */
function j5_armor_ref_dims( array $specs ) {
	$w = isset( $specs['width_in'] ) ? j5_armor_ref_num( $specs['width_in'] ) : null;
	$h = isset( $specs['height_in'] ) ? j5_armor_ref_num( $specs['height_in'] ) : null;
	if ( $w && $h ) return array( $w, $h );
	if ( isset( $specs['size'] ) && is_string( $specs['size'] ) && preg_match( '/(\d+(?:\.\d+)?)\s*[x×]\s*(\d+(?:\.\d+)?)/i', $specs['size'], $m ) ) {
		return array( (float) $m[1], (float) $m[2] );
	}
	return null;
}

/** Coverage (sq in) and weight per square inch (oz), when derivable. */
function j5_armor_ref_derived( array $specs ) {
	$out  = array();
	$dims = j5_armor_ref_dims( $specs );
	$lb   = isset( $specs['weight_lb'] ) ? j5_armor_ref_num( $specs['weight_lb'] ) : null;
	if ( $dims ) {
		$out['area_sqin'] = round( $dims[0] * $dims[1], 1 );
		if ( $lb && $out['area_sqin'] > 0 ) $out['oz_per_sqin'] = round( $lb * 16 / $out['area_sqin'], 3 );
	}
	return $out;
}

/**
 * How many sizes a model is offered in, and the list.
 * Source, in order: a `sizes` spec ("S, M, L, XL" or "20x30 / 24x36"); otherwise
 * sibling models in the same feed that share manufacturer + family (one record
 * per size, which keeps per-size weights honest).
 */
function j5_armor_ref_sizes( array $m, array $all ) {
	if ( ! empty( $m['specs']['sizes'] ) && is_string( $m['specs']['sizes'] ) ) {
		$list = array_values( array_filter( array_map( 'trim', preg_split( '/[,\/;|]+/', $m['specs']['sizes'] ) ) ) );
		if ( $list ) return array( 'count' => count( $list ), 'list' => $list );
	}
	if ( ! empty( $m['family'] ) ) {
		$list = array();
		foreach ( $all as $o ) {
			$same = ! empty( $m['family_slug'] ) && ! empty( $o['family_slug'] ) ? $o['family_slug'] === $m['family_slug'] : ( ! empty( $o['family'] ) && strcasecmp( $o['family'], $m['family'] ) === 0 && strcasecmp( $o['manufacturer'], $m['manufacturer'] ) === 0 );
			if ( $same ) {
				$dims = j5_armor_ref_dims( $o['specs'] );
				$list[] = $dims ? j5_armor_ref_fmt( $dims[0] ) . 'x' . j5_armor_ref_fmt( $dims[1] ) : ( isset( $o['specs']['size'] ) ? (string) $o['specs']['size'] : $o['model'] );
			}
		}
		$list = array_values( array_unique( $list ) );
		if ( count( $list ) > 1 ) return array( 'count' => count( $list ), 'list' => $list );
	}
	return null;
}

/** Normalized size display: "8.0 x 10.0 in" -> "8 x 10 in"; standard SAPI cuts get their name. */
function j5_armor_ref_size_display( array $specs ) {
	$dims = j5_armor_ref_dims( $specs );
	if ( ! $dims ) return isset( $specs['size'] ) ? (string) $specs['size'] : '';
	$sapi = array( 'SAPI XS' => array( 7.25, 11.5 ), 'SAPI Small' => array( 8.75, 11.75 ), 'SAPI Medium' => array( 9.5, 12.5 ), 'SAPI Large' => array( 10.25, 13.25 ), 'SAPI XL' => array( 11, 14 ) );
	$name = '';
	foreach ( $sapi as $n => $wh ) if ( abs( $wh[0] - $dims[0] ) <= 0.1 && abs( $wh[1] - $dims[1] ) <= 0.1 ) { $name = $n; $dims = $wh; break; }
	$out = j5_armor_ref_fmt( $dims[0] ) . ' x ' . j5_armor_ref_fmt( $dims[1] ) . ' in';
	return $name ? $out . ' <small class="j5ac-sapi">' . esc_html( $name ) . '</small>' : $out;
}

/**
 * Sanitize a nested spec value (list of strings, or rows like the threat matrix) without
 * flattening it. Before 2026-11-04 nested values were cast to the string "Array".
 */
function j5_armor_ref_clean( $v, $depth = 0 ) {
	if ( $depth > 5 ) return null;
	if ( is_bool( $v ) || is_int( $v ) || is_float( $v ) ) return $v;
	if ( is_array( $v ) ) {
		// Lists stay lists; objects keep their keys (part numbers like "4800" in a threat matrix's shots).
		$list = function_exists( 'array_is_list' ) ? array_is_list( $v ) : array_keys( $v ) === range( 0, count( $v ) - 1 );
		$out  = array();
		foreach ( $v as $k => $x ) {
			$x = j5_armor_ref_clean( $x, $depth + 1 );
			if ( null === $x || '' === $x ) continue;
			if ( $list ) $out[] = $x; else $out[ sanitize_text_field( (string) $k ) ] = $x;
		}
		return $out;
	}
	return null === $v ? null : sanitize_text_field( (string) $v );
}

/** True when a spec value is a flat list of plain values. */
function j5_armor_ref_flat( $v ) {
	if ( ! is_array( $v ) ) return false;
	foreach ( $v as $x ) if ( ! is_scalar( $x ) ) return false;
	// A list of nothing but "Array" is a table an older version flattened; treat it as unusable.
	if ( $v && count( array_filter( $v, function ( $x ) { return 'Array' !== $x; } ) ) === 0 ) return false;
	return true;
}

/** Listing key: the DP family slug, else manufacturer + family name, else the model itself. */
function j5_armor_ref_fam_key( array $m ) {
	if ( ! empty( $m['family_slug'] ) ) return $m['family_slug'];
	if ( ! empty( $m['family'] ) ) return sanitize_title( $m['manufacturer'] . '-' . $m['family'] );
	return 'm-' . $m['slug'];
}

/** Members of a listing, smallest first (height, then width, then weight). */
function j5_armor_ref_fam_sorted( array $fam ) {
	usort( $fam, function ( $a, $b ) {
		$da = j5_armor_ref_dims( $a['specs'] ) ?: array( 0, 0 ); $db = j5_armor_ref_dims( $b['specs'] ) ?: array( 0, 0 );
		if ( $da[1] != $db[1] ) return $da[1] <=> $db[1];
		if ( $da[0] != $db[0] ) return $da[0] <=> $db[0];
		$wa = isset( $a['specs']['weight_lb'] ) ? (float) j5_armor_ref_num( $a['specs']['weight_lb'] ) : 0; $wb = isset( $b['specs']['weight_lb'] ) ? (float) j5_armor_ref_num( $b['specs']['weight_lb'] ) : 0;
		return $wa <=> $wb;
	} );
	return $fam;
}

/** Table cell for a listing with several sizes, or null to show the row's own value. Returns HTML. */
function j5_armor_ref_fam_cell( array $fam, array $f ) {
	$fam = j5_armor_ref_fam_sorted( $fam );
	if ( 'size' === $f['key'] || '_size' === $f['key'] ) {
		$list = array();
		foreach ( $fam as $o ) { $dims = j5_armor_ref_dims( $o['specs'] ); $list[] = $dims ? j5_armor_ref_fmt( $dims[0] ) . ' x ' . j5_armor_ref_fmt( $dims[1] ) : ( isset( $o['specs']['size'] ) ? (string) $o['specs']['size'] : '' ); }
		$list = array_values( array_unique( array_filter( $list ) ) );
		if ( count( $list ) < 2 ) return null;
		return '<span class="j5ac-sizes"><span class="j5ac-sizes-n">' . count( $list ) . ' sizes</span> ' . esc_html( implode( ', ', $list ) ) . ' in</span>';
	}
	if ( 'number' === $f['type'] ) {
		$nums = array();
		foreach ( $fam as $o ) if ( isset( $o['specs'][ $f['key'] ] ) && null !== j5_armor_ref_num( $o['specs'][ $f['key'] ] ) ) $nums[] = (float) j5_armor_ref_num( $o['specs'][ $f['key'] ] );
		if ( ! $nums || min( $nums ) === max( $nums ) ) return null;
		$unit = 'weight_lb' === $f['key'] ? ' lb' : ( ! empty( $f['unit'] ) ? ' ' . $f['unit'] : '' );
		return esc_html( j5_armor_ref_fmt( min( $nums ) ) . "\u{2013}" . j5_armor_ref_fmt( max( $nums ) ) . $unit );
	}
	$vals = array();
	foreach ( $fam as $o ) if ( isset( $o['specs'][ $f['key'] ] ) ) $vals[ j5_armor_ref_fmt( $o['specs'][ $f['key'] ] ) ] = true;
	return count( $vals ) > 1 ? '<span class="j5ac-na">Varies by size</span>' : null;
}

/** Oz per sq in across a listing's sizes ("0.112–0.120"), or null when they all match. */
function j5_armor_ref_fam_eff( array $fam ) {
	$nums = array();
	foreach ( $fam as $o ) { $d = j5_armor_ref_derived( $o['specs'] ); if ( isset( $d['oz_per_sqin'] ) ) $nums[] = $d['oz_per_sqin']; }
	if ( count( $nums ) < 2 || min( $nums ) === max( $nums ) ) return null;
	return number_format( min( $nums ), 3 ) . "\u{2013}" . number_format( max( $nums ), 3 );
}

/** Display string for a spec value. */
function j5_armor_ref_fmt( $v, $field = null ) {
	if ( is_bool( $v ) ) return $v ? 'Yes' : 'No';
	if ( is_array( $v ) ) return j5_armor_ref_flat( $v ) ? implode( ', ', $v ) : '';
	if ( ( is_int( $v ) || is_float( $v ) ) && $field && ! empty( $field['unit'] ) ) return rtrim( rtrim( number_format( (float) $v, 2, '.', ',' ), '0' ), '.' ) . ' ' . $field['unit'];
	if ( is_int( $v ) || is_float( $v ) ) return rtrim( rtrim( number_format( (float) $v, 2, '.', ',' ), '0' ), '.' );
	return (string) $v;
}

/** Threat tier for a protection level, used to color the level pill. */
function j5_armor_ref_tier( $level ) {
	$l = strtoupper( trim( (string) $level ) );
	if ( in_array( $l, array( 'IIA', 'II', 'IIIA', 'HG1', 'HG2' ), true ) ) return 'hg';
	if ( in_array( $l, array( 'III', 'III+' ), true ) ) return 'rifle';
	if ( in_array( $l, array( 'RF1', 'RF2', 'RF3' ), true ) ) return 'rf';
	if ( 'IV' === $l ) return 'ap';
	return 'other';
}

/** Level value wrapped in its pill. */
function j5_armor_ref_pill( $level ) {
	return '<span class="j5ac-lv j5ac-lv--' . esc_attr( j5_armor_ref_tier( $level ) ) . '">' . esc_html( $level ) . '</span>';
}

/* -------------------------------------------------------------------------
 * Shortcode
 * ---------------------------------------------------------------------- */

add_shortcode( 'j5_armor_compare', 'j5_armor_ref_shortcode' );

function j5_armor_ref_shortcode( $atts ) {
	$atts = shortcode_atts( array( 'category' => '', 'quote' => '' ), $atts, 'j5_armor_compare' );
	$only = sanitize_key( $atts['category'] );
	$cats = $only ? array( $only ) : array( 'plate', 'helmet', 'soft_armor', 'shield' ); // tab order

	$quote_base = $atts['quote'] ? esc_url_raw( $atts['quote'] ) : ( function_exists( 'j5_quote_base' ) ? j5_quote_base() : home_url( '/request-a-quote/' ) );

	j5_armor_ref_assets();

	// J5-AC-SOON: categories switched to "Coming soon" in J5 Apps > Armor Comparison render like empty ones.
	$soon = function_exists( 'j5_armor_ref_coming_soon' ) ? j5_armor_ref_coming_soon() : array();
	$live = function ( $c ) use ( $soon ) { return ! in_array( $c, $soon, true ) ? j5_armor_ref_feed( $c ) : null; };

	$first = '';
	foreach ( $cats as $c ) { if ( $live( $c ) ) { $first = $c; break; } }
	if ( ! $first ) $first = $cats[0];

	ob_start();
	?>
	<div class="j5ac" data-j5ac data-quote="<?php echo esc_url( $quote_base ); ?>" data-report-url="<?php echo esc_url( rest_url( 'j5/v1/armor-reference-report' ) ); ?>">
		<div class="j5ac-modal" data-j5ac-modal hidden>
			<form class="j5ac-modal-box" data-j5ac-report-form role="dialog" aria-modal="true" aria-labelledby="j5ac-report-title">
				<button type="button" class="j5ac-modal-x" data-j5ac-modal-close aria-label="Close">&times;</button>
				<h3 id="j5ac-report-title">Report incorrect information</h3>
				<p class="j5ac-modal-model" data-j5ac-report-model></p>
				<input type="hidden" name="category"><input type="hidden" name="slug"><input type="hidden" name="model"><input type="hidden" name="manufacturer">
				<input type="text" name="website" tabindex="-1" autocomplete="off" class="j5ac-hp" aria-hidden="true">
				<label>Which spec? <span>(optional)</span><input type="text" name="field" maxlength="80" placeholder="Weight, viewport, level..."></label>
				<label>What is wrong?<textarea name="issue" rows="4" required minlength="5" maxlength="2000" placeholder="What the sheet or manufacturer actually says, and where you saw it."></textarea></label>
				<label>Your email <span>(optional, if you want a reply)</span><input type="email" name="email" maxlength="190"></label>
				<p class="j5ac-modal-msg" data-j5ac-report-msg hidden></p>
				<div class="j5ac-modal-actions">
					<button type="submit" class="j5ac-btn j5ac-btn--buy">Send report</button>
					<button type="button" class="j5ac-modal-cancel" data-j5ac-modal-close>Cancel</button>
				</div>
			</form>
		</div>
		<?php if ( count( $cats ) > 1 ) : ?>
		<nav class="j5ac-cats" aria-label="Armor category">
			<?php foreach ( $cats as $c ) :
				$feed = $live( $c );
				$n    = $feed ? count( $feed['models'] ) : 0;
				if ( ! $feed ) : ?>
					<span class="j5ac-cat is-off"><?php echo esc_html( j5_armor_ref_label( $c ) ); ?><small>Coming soon</small></span>
				<?php else : ?>
					<a class="j5ac-cat<?php echo $c === $first ? ' is-on' : ''; ?>" href="#j5ac-<?php echo esc_attr( $c ); ?>" data-cat="<?php echo esc_attr( $c ); ?>" <?php echo $c === $first ? 'aria-current="true"' : ''; ?>><?php echo esc_html( j5_armor_ref_label( $c ) ); ?></a>
				<?php endif;
			endforeach; ?>
		</nav>
		<?php endif; ?>

		<?php foreach ( $cats as $c ) :
			$feed = $live( $c );
			if ( ! $feed ) {
				if ( count( $cats ) === 1 ) echo '<p class="j5ac-empty">Nothing published for ' . esc_html( strtolower( j5_armor_ref_label( $c ) ) ) . ' yet.</p>';
				continue;
			}
			j5_armor_ref_render_category( $feed, $c === $first, $quote_base );
		endforeach; ?>
	</div>
	<?php
	return ob_get_clean();
}

/**
 * One category: filter bar + model list (server-rendered) + compare slot.
 * List columns: model, every required field, derived columns, spec sheet.
 * Optional fields appear on the compare cards.
 */
function j5_armor_ref_render_category( array $feed, $open, $quote_base ) {
	$cat    = $feed['category'];
	$fields = $feed['fields'];
	// Hidden types (J5 Apps > Armor Comparison; Panel always) never appear in the tool or the schema.
	$tset   = function_exists( 'j5_armor_ref_type_settings' ) ? j5_armor_ref_type_settings( $cat ) : array( 'order' => array(), 'hidden' => array( 'Panel' ) );
	$hidden = array_map( 'strtolower', $tset['hidden'] );
	$models = array_values( array_filter( $feed['models'], function ( $m ) use ( $hidden ) { return empty( $m['specs']['type'] ) || ! in_array( strtolower( (string) $m['specs']['type'] ), $hidden, true ); } ) );
	$feed['models'] = $models;

	$cols = array();
	foreach ( $fields as $f ) if ( $f['required'] ) $cols[] = $f;
	// J5-AC-SIDEBAR: width + height read as one Size column; standalone/ICW moves to a tag under the model (it is a sidebar filter).
	$ckeys = wp_list_pluck( $cols, 'key' );
	if ( in_array( 'width_in', $ckeys, true ) && in_array( 'height_in', $ckeys, true ) ) {
		$merged = array();
		foreach ( $cols as $f ) {
			if ( 'height_in' === $f['key'] ) continue;
			if ( 'width_in' === $f['key'] ) { if ( ! in_array( 'size', $ckeys, true ) ) $merged[] = array( 'key' => '_size', 'label' => 'Size', 'type' => 'text', 'required' => true ); continue; }
			$merged[] = $f;
		}
		$cols = $merged;
	}
	$tag_standalone = in_array( 'standalone', $ckeys, true );
	if ( $tag_standalone ) $cols = array_values( array_filter( $cols, function ( $f ) { return 'standalone' !== $f['key']; } ) );

	$any_eff = false; $any_sizes = false;
	foreach ( $models as $m ) { $d = j5_armor_ref_derived( $m['specs'] ); if ( isset( $d['oz_per_sqin'] ) ) $any_eff = true; if ( j5_armor_ref_sizes( $m, $models ) ) $any_sizes = true; }
	if ( 'helmet' === $cat ) $any_eff = false;

	$dates = array_filter( array_map( function ( $m ) { return $m['spec_sheet']['pulled_at']; }, $models ) );
	sort( $dates );
	$pulled = '';
	if ( $dates ) {
		$p_from = j5_armor_ref_date( reset( $dates ) );
		$p_to   = j5_armor_ref_date( end( $dates ) );
		$pulled = ( $p_from === $p_to ) ? $p_from : $p_from . ' to ' . $p_to; // one month reads "Oct 2026", not "Oct 2026 to Oct 2026"
	}

	$featured = function_exists( 'j5_armor_ref_featured_makers' ) ? j5_armor_ref_featured_makers( $cat ) : array();
	$sgroups  = ( 'plate' === $cat && function_exists( 'j5_armor_ref_size_group_settings' ) ) ? j5_armor_ref_size_group_settings() : array( 'order' => array(), 'hidden' => array() );
	$config = array( 'category' => $cat, 'label' => $feed['label'], 'fields' => $fields, 'eff' => $any_eff, 'sizes' => $any_sizes, 'cards' => 'shield' === $cat, 'type_order' => $tset['order'], 'featured' => $featured, 'size_groups' => $sgroups, 'size_group_labels' => function_exists( 'j5_armor_ref_size_groups' ) ? j5_armor_ref_size_groups() : (object) array(),
		// J5-AC-EQUAL: how far apart coverage and weight can be before a model is marked "not an equal comparison" (0.2 = 20%).
		'unequal' => apply_filters( 'j5_armor_ref_unequal_thresholds', array( 'size' => 0.2, 'weight' => 0.3 ), $cat ) );

	// Sort options: the efficiency metric first where it exists, then every numeric field, then name.
	$sorts = array();
	$sorts['featured'] = 'Featured brands first';
	if ( $any_eff ) $sorts['oz_per_sqin'] = 'Lightest per sq in';
	foreach ( $fields as $f ) if ( 'number' === $f['type'] ) $sorts[ $f['key'] ] = $f['label'];
	if ( $any_eff ) $sorts['area_sqin'] = 'Coverage';
	if ( $any_sizes ) $sorts['size_count'] = 'Sizes';
	$sorts['maker'] = 'Manufacturer';
	$sorts['model'] = 'Model name';
	?>
	<section class="j5ac-panel" id="j5ac-<?php echo esc_attr( $cat ); ?>" data-cat="<?php echo esc_attr( $cat ); ?>" <?php echo $open ? '' : 'hidden'; ?>>
		<script type="application/json" class="j5ac-config"><?php echo wp_json_encode( $config, JSON_UNESCAPED_SLASHES ); ?></script>

		<?php
		$fid    = 'j5ac-f-' . $cat;
		$any_carried = false;
		foreach ( $models as $m ) if ( ! empty( $m['carried'] ) ) { $any_carried = true; break; }
		$makers = array();
		foreach ( $models as $m ) if ( $m['manufacturer'] ) $makers[ $m['manufacturer'] ] = true;
		$makers = array_keys( $makers ); natcasesort( $makers );
		$fkeys  = wp_list_pluck( $fields, 'key' );
		$nij    = in_array( 'nij_certified', $fkeys, true );
		$nij_placed = false;
		$more   = array();
		?>
		<div class="j5ac-layout">
		<form class="j5ac-filters" id="<?php echo esc_attr( $fid ); ?>" data-j5ac-filters aria-label="Filter <?php echo esc_attr( strtolower( $feed['label'] ) ); ?>">
			<div class="j5ac-fhead">
				<span class="j5ac-fh">Filters</span>
				<button type="reset" class="j5ac-reset">Clear all</button>
			</div>

			<?php foreach ( $fields as $f ) :
				if ( 'list' === $f['type'] && $f['options'] ) :
					$used = array();
					foreach ( $models as $m ) if ( isset( $m['specs'][ $f['key'] ] ) ) $used[ (string) $m['specs'][ $f['key'] ] ] = true;
					$opts = array_values( array_filter( $f['options'], function ( $o ) use ( $used ) { return isset( $used[ $o ] ); } ) );
					if ( count( $opts ) < 2 ) continue;
					?>
					<details class="j5ac-sec"<?php echo $f['required'] ? ' open' : ''; ?>>
						<summary class="j5ac-sec-h"><?php echo esc_html( 'standalone' === $f['key'] ? 'Type' : $f['label'] ); ?></summary>
						<div class="j5ac-sec-b<?php echo 'level' === $f['key'] ? ' j5ac-chips' : ''; ?>">
						<?php foreach ( $opts as $o ) :
							if ( 'level' === $f['key'] ) : ?>
							<label class="j5ac-chip j5ac-chip--<?php echo esc_attr( j5_armor_ref_tier( $o ) ); ?>"><input type="checkbox" name="level" value="<?php echo esc_attr( $o ); ?>"><span><?php echo esc_html( preg_match( '/^(II|III)A?\+?$/', $o ) ? 'NIJ ' . $o : $o ); ?></span></label>
							<?php else : ?>
							<label class="j5ac-check"><input type="checkbox" name="<?php echo esc_attr( $f['key'] ); ?>" value="<?php echo esc_attr( $o ); ?>"> <span><?php echo esc_html( $o ); ?></span></label>
							<?php endif;
						endforeach;
						if ( 'standard' === $f['key'] && $nij ) : $nij_placed = true; ?>
							<label class="j5ac-check j5ac-check--sep"><input type="checkbox" name="only:nij_certified" value="1"> <span>NIJ certified only</span></label>
						<?php endif; ?>
						</div>
					</details>
				<?php endif;
			endforeach; ?>

			<?php foreach ( $fields as $f ) :
				if ( 'number' === $f['type'] ) :
					$max = 0; $min = null;
					foreach ( $models as $m ) { $n = isset( $m['specs'][ $f['key'] ] ) ? j5_armor_ref_num( $m['specs'][ $f['key'] ] ) : null; if ( null !== $n ) { $max = max( $max, $n ); $min = null === $min ? $n : min( $min, $n ); } }
					if ( $max <= 0 || $min === $max || 'weight_lb' !== $f['key'] ) continue;
					$step = $max > 20 ? 1 : 0.1;
					$max  = ceil( $max / $step ) * $step;
					?>
					<details class="j5ac-sec" open>
						<summary class="j5ac-sec-h">Max <?php echo esc_html( strtolower( $f['label'] ) ); ?></summary>
						<div class="j5ac-sec-b">
							<label class="j5ac-range">
								<span class="screen-reader-text">Max <?php echo esc_html( strtolower( $f['label'] ) ); ?></span>
								<input type="range" name="max:<?php echo esc_attr( $f['key'] ); ?>" min="<?php echo esc_attr( floor( $min / $step ) * $step ); ?>" max="<?php echo esc_attr( $max ); ?>" step="<?php echo esc_attr( $step ); ?>" value="<?php echo esc_attr( $max ); ?>">
								<output><?php echo esc_html( j5_armor_ref_fmt( $max, $f ) ); ?></output>
							</label>
						</div>
					</details>
				<?php elseif ( 'bool' === $f['type'] && ! ( 'nij_certified' === $f['key'] && $nij_placed ) ) :
					$more[] = array( 'only:' . $f['key'], $f['label'] . ' only' );
				endif;
			endforeach; ?>

			<?php
			// J5-AC-HELP: full-size vs side plates (same test as the JS: "-SP" / "side plate" in the name, or 8 in or smaller both ways).
			if ( 'plate' === $cat ) :
				$grps = array();
				foreach ( $models as $m ) {
					$sw = isset( $m['specs']['width_in'] ) ? j5_armor_ref_num( $m['specs']['width_in'] ) : null;
					$sh = isset( $m['specs']['height_in'] ) ? j5_armor_ref_num( $m['specs']['height_in'] ) : null;
					$side = preg_match( '/-SP\b|\bside\s*plates?\b/i', $m['model'] . ' ' . ( isset( $m['family'] ) ? $m['family'] : '' ) ) || ( $sw && $sh && max( $sw, $sh ) <= 8 );
					$grps[ $side ? 'side' : 'full' ] = true;
				}
				if ( count( $grps ) > 1 ) : ?>
			<details class="j5ac-sec">
				<summary class="j5ac-sec-h">Size</summary>
				<div class="j5ac-sec-b">
					<label class="j5ac-check"><input type="checkbox" name="sizegrp" value="full"> <span>Full-size plates</span></label>
					<label class="j5ac-check"><input type="checkbox" name="sizegrp" value="side"> <span>Side plates</span></label>
				</div>
			</details>
				<?php endif;
			endif; ?>

			<?php if ( count( $makers ) > 1 ) : ?>
			<details class="j5ac-sec">
				<summary class="j5ac-sec-h">Manufacturer</summary>
				<div class="j5ac-sec-b">
				<?php foreach ( $makers as $mk ) : ?>
					<label class="j5ac-check"><input type="checkbox" name="maker" value="<?php echo esc_attr( $mk ); ?>"> <span><?php echo esc_html( $mk ); ?></span></label>
				<?php endforeach; ?>
				</div>
			</details>
			<?php endif; ?>

			<?php
			$more[] = array( 'carried', 'J5 carries only' );
			if ( 'shield' === $cat ) $more[] = array( 'has:viewport', 'Viewport only' );
			if ( 'plate' === $cat ) $more[] = array( 'steel', 'Include steel plates' );
			?>
			<details class="j5ac-sec">
				<summary class="j5ac-sec-h">More</summary>
				<div class="j5ac-sec-b">
				<?php foreach ( $more as $mo ) : ?>
					<label class="j5ac-check"><input type="checkbox" name="<?php echo esc_attr( $mo[0] ); ?>" value="1"> <span><?php echo esc_html( $mo[1] ); ?></span></label>
				<?php endforeach; ?>
				</div>
			</details>
		</form>

		<div class="j5ac-main">
		<div class="j5ac-toolbar" data-j5ac-toolbar>
			<div class="j5ac-tb-row">
				<button type="button" class="j5ac-helpbtn" data-j5ac-help aria-controls="j5ac-g-<?php echo esc_attr( $cat ); ?>" aria-expanded="false"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M9.5 9.5a2.5 2.5 0 1 1 3.5 2.3c-.6.3-1 .9-1 1.6v.6M12 17h.01"/></svg>Help me choose</button>
				<button type="button" class="j5ac-ftoggle" data-j5ac-ftoggle aria-controls="<?php echo esc_attr( $fid ); ?>" aria-expanded="false">Filters <span data-j5ac-fcount></span></button>
				<label class="j5ac-search"><span class="screen-reader-text">Search <?php echo esc_html( strtolower( $feed['label'] ) ); ?></span><input type="search" name="q" form="<?php echo esc_attr( $fid ); ?>" placeholder="Search model or manufacturer" autocomplete="off"></label>
				<label class="j5ac-sortwrap"><span class="j5ac-lbl">Sort</span>
					<select name="sort" form="<?php echo esc_attr( $fid ); ?>" class="j5ac-sort"><?php foreach ( $sorts as $k => $l ) : ?><option value="<?php echo esc_attr( $k ); ?>"><?php echo esc_html( $l ); ?></option><?php endforeach; ?></select>
				</label>
				<button type="button" class="j5ac-dir" data-j5ac-dir aria-label="Reverse sort order" title="Reverse sort order">&#9650;</button>
			</div>
			<?php if ( 'shield' !== $cat ) : // J5-AC-VIEWS: Rows / Cards / Chart over the same filtered listings ?>
			<div class="j5ac-tb-row j5ac-tb-row--view">
				<div class="j5ac-views" role="group" aria-label="View">
					<button type="button" class="j5ac-vbtn" data-j5ac-vbtn="rows" aria-pressed="true">Rows</button>
					<button type="button" class="j5ac-vbtn" data-j5ac-vbtn="cards" aria-pressed="false">Cards</button>
					<button type="button" class="j5ac-vbtn" data-j5ac-vbtn="chart" aria-pressed="false">Chart</button>
				</div>
				<label class="j5ac-sortwrap"><span class="j5ac-lbl">Group by</span>
					<select class="j5ac-sort" data-j5ac-group>
						<option value="level">Protection level</option>
						<?php if ( in_array( 'cut', $fkeys, true ) ) : ?><option value="cut">Cut</option><?php endif; ?>
						<option value="maker">Manufacturer</option>
						<option value="none">No grouping</option>
					</select>
				</label>
				<label class="j5ac-sortwrap" data-j5ac-measurewrap hidden><span class="j5ac-lbl">Chart</span>
					<select class="j5ac-sort" data-j5ac-measure>
						<option value="weight_lb">Weight (lb)</option>
						<?php if ( $any_eff ) : ?><option value="oz_per_sqin">Oz per sq in</option><option value="area_sqin">Coverage (sq in)</option><?php endif; ?>
					</select>
				</label>
			</div>
			<?php endif; ?>
			<div class="j5ac-tb-row j5ac-tb-row--active">
				<span class="j5ac-count" data-j5ac-count><?php echo count( $models ); ?> of <?php echo count( $models ); ?></span>
				<div class="j5ac-active" data-j5ac-active aria-label="Active filters"></div>
				<button type="reset" form="<?php echo esc_attr( $fid ); ?>" class="j5ac-reset" data-j5ac-clearall hidden>Clear all</button>
				<?php if ( $any_carried ) : ?><span class="j5ac-legend"><span class="j5ac-j5" aria-hidden="true">J5</span> Available from J5</span><?php endif; ?>
			</div>
		</div>

		<div class="j5ac-guide" id="j5ac-g-<?php echo esc_attr( $cat ); ?>" data-j5ac-guide hidden></div>

		<?php if ( 'shield' === $cat ) : ?><div class="j5ac-cards-list" data-j5ac-cardlist hidden></div><?php endif; ?>
		<div class="j5ac-table-wrap<?php echo 'shield' === $cat ? ' j5ac-table-wrap--cards' : ''; ?>">
			<?php if ( 'shield' !== $cat ) : ?><div class="j5ac-view" data-j5ac-view></div><?php endif; ?>
			<table class="j5ac-table" data-j5ac-table>
				<thead>
					<tr>
						<th scope="col" class="j5ac-th--pick"><span class="screen-reader-text">Compare</span></th>
						<th scope="col">Model</th>
						<?php foreach ( $cols as $f ) : ?><th scope="col"<?php echo 'number' === $f['type'] ? ' class="is-num"' : ''; ?>><?php echo esc_html( $f['label'] ); ?></th><?php endforeach; ?>
						<?php if ( $any_eff ) : ?><th scope="col" class="is-num">Oz / sq in</th><?php endif; ?>
						<th scope="col" class="j5ac-th--sheet">Sheet</th>
					</tr>
				</thead>
				<tbody>
					<?php
					$rank = function ( $m ) use ( $featured ) { foreach ( $featured as $i => $f ) if ( '' !== $f && false !== stripos( $m['manufacturer'], $f ) ) return $i; return 999; };
					usort( $models, function ( $a, $b ) use ( $any_eff, $rank ) {
						$ra = $rank( $a ); $rb = $rank( $b );
						if ( $ra !== $rb ) return $ra - $rb;
						if ( $any_eff ) {
							$ea = j5_armor_ref_derived( $a['specs'] ); $eb = j5_armor_ref_derived( $b['specs'] );
							$x = isset( $ea['oz_per_sqin'] ) ? $ea['oz_per_sqin'] : INF; $y = isset( $eb['oz_per_sqin'] ) ? $eb['oz_per_sqin'] : INF;
							if ( $x !== $y ) return $x <=> $y;
						}
						return strcasecmp( $a['manufacturer'] . ' ' . $a['model'], $b['manufacturer'] . ' ' . $b['model'] );
					} );
					// J5-AC-FAMILY: one visible row per listing (family); the JS shows the best-matching size and hides the rest.
					$fams = array();
					foreach ( $models as $m ) $fams[ j5_armor_ref_fam_key( $m ) ][] = $m;
					foreach ( $models as $m ) :
						$fk   = j5_armor_ref_fam_key( $m );
						$fam  = $fams[ $fk ];
						$many = count( $fam ) > 1;
						$d  = j5_armor_ref_derived( $m['specs'] );
						$sz = j5_armor_ref_sizes( $m, $models );
						if ( $sz ) { $d['size_count'] = $sz['count']; $d['size_list'] = implode( ', ', $sz['list'] ); }
						$row = array( 'slug' => $m['slug'], 'model' => $m['model'], 'manufacturer' => $m['manufacturer'], 'specs' => (object) $m['specs'], 'derived' => (object) $d, 'sheet' => $m['spec_sheet'], 'wc' => $m['wc_product_url'], 'carried' => $m['carried'], 'family' => $m['family'], 'fslug' => isset( $m['family_slug'] ) ? $m['family_slug'] : $m['slug'], 'image' => isset( $m['image'] ) ? $m['image'] : '' );
						?>
						<tr data-slug="<?php echo esc_attr( $m['slug'] ); ?>" data-fam="<?php echo esc_attr( $fk ); ?>" data-row="<?php echo esc_attr( wp_json_encode( $row, JSON_UNESCAPED_SLASHES ) ); ?>"<?php echo $m['carried'] ? ' class="is-carried"' : ''; ?>>
							<td class="j5ac-td--pick"><input type="checkbox" class="j5ac-pick" value="<?php echo esc_attr( $m['slug'] ); ?>" aria-label="Compare <?php echo esc_attr( $m['manufacturer'] . ' ' . $m['model'] ); ?>"></td>
							<th scope="row" class="j5ac-td--model">
								<button type="button" class="j5ac-model j5ac-open" data-j5ac-open aria-haspopup="dialog"><?php echo esc_html( $many && $m['family'] ? $m['family'] : $m['model'] ); ?></button>
								<span class="j5ac-maker"><?php echo esc_html( $m['manufacturer'] ); ?><?php if ( $tag_standalone && ! empty( $m['specs']['standalone'] ) ) : ?> <span class="j5ac-tag"><?php echo esc_html( $m['specs']['standalone'] ); ?></span><?php endif; ?><?php if ( $m['carried'] ) : ?> <span class="j5ac-stock"><?php echo $m['wc_product_url'] ? 'Sold by J5' : 'Quote from J5'; ?></span><?php endif; ?></span>
							</th>
							<?php foreach ( $cols as $f ) :
								$v = '_size' === $f['key'] ? ( j5_armor_ref_dims( $m['specs'] ) ? true : null ) : ( isset( $m['specs'][ $f['key'] ] ) ? $m['specs'][ $f['key'] ] : null ); ?>
								<td<?php echo 'number' === $f['type'] ? ' class="is-num"' : ''; ?> data-label="<?php echo esc_attr( $f['label'] ); ?>"><?php
									$fcell = $many ? j5_armor_ref_fam_cell( $fam, $f ) : null;
									echo null !== $fcell ? $fcell : ( null === $v ? '<span class="j5ac-na">not listed</span>' : ( 'level' === $f['key'] ? j5_armor_ref_pill( $v ) : ( 'size' === $f['key'] || '_size' === $f['key'] ? j5_armor_ref_size_display( $m['specs'] ) : esc_html( j5_armor_ref_fmt( $v, $f ) ) ) ) );
								?></td>
							<?php endforeach; ?>
							<?php if ( $any_eff ) : ?><td class="is-num j5ac-td--eff" data-label="Oz / sq in"><?php $feff = $many ? j5_armor_ref_fam_eff( $fam ) : null; echo null !== $feff ? esc_html( $feff ) : ( isset( $d['oz_per_sqin'] ) ? esc_html( number_format( $d['oz_per_sqin'], 3 ) ) : '<span class="j5ac-na">not listed</span>' ); ?></td><?php endif; ?>
							<td class="j5ac-td--sheet"><?php if ( $m['spec_sheet']['url'] ) : ?><a href="<?php echo esc_url( $m['spec_sheet']['url'] ); ?>" target="_blank" rel="noopener">PDF</a><?php endif; ?> <button type="button" class="j5ac-report" data-j5ac-report="<?php echo esc_attr( $m['slug'] ); ?>" title="Report incorrect information">Report</button></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
			<p class="j5ac-none" data-j5ac-none hidden>No <?php echo esc_html( strtolower( $feed['label'] ) ); ?> match. Widen the filters.</p>
		</div>

		<p class="j5ac-hint"><span data-j5ac-hint>Check up to 6 to compare side by side.</span> <button type="button" class="j5ac-clear" data-j5ac-clear hidden>Clear selection</button></p>
		<div class="j5ac-compare" data-j5ac-compare-out hidden tabindex="-1"></div>
		<p class="j5ac-foot">Specs as published by each manufacturer<?php echo $pulled ? ', sheets pulled ' . esc_html( $pulled ) : ''; ?>. Ounces per square inch is calculated from the listed size and weight. NIJ certification claims are taken from manufacturer spec sheets and cross-checked against the <a href="https://cpl.nij.ojp.gov/" target="_blank" rel="noopener">NIJ Compliant Products List</a>; "Not certified" means the model is not on the CPL, whatever the sheet says it was tested to. Confirm current specs with the manufacturer or with us before you buy.</p>
		</div><!-- .j5ac-main -->
		</div><!-- .j5ac-layout -->

	</section>
	<?php
	j5_armor_ref_jsonld( $feed );
}

function j5_armor_ref_date( $iso ) {
	$t = strtotime( $iso );
	return $t ? date_i18n( 'M Y', $t ) : $iso;
}

/* -------------------------------------------------------------------------
 * Schema
 * ---------------------------------------------------------------------- */

/**
 * ItemList of Product. OFF by default (Dec 2026): Google Search Console counts
 * every Product here as an INVALID product snippet because it has no offers,
 * review or aggregateRating ("Either offers, review, or aggregateRating should
 * be specified"), which put ~300 errors on /armor-comparison/. Most models are
 * not sold here, so there is nothing true to add. Turn back on only with a
 * markup type that is not Product:
 *   add_filter( 'j5_armor_ref_jsonld_enabled', '__return_true' );
 */
function j5_armor_ref_jsonld( array $feed ) {
	if ( ! apply_filters( 'j5_armor_ref_jsonld_enabled', false ) ) return;
	$by_key = array();
	foreach ( $feed['fields'] as $f ) $by_key[ $f['key'] ] = $f;

	$items = array();
	$pos   = 1;
	foreach ( $feed['models'] as $m ) {
		$props = array();
		foreach ( $m['specs'] as $k => $v ) {
			if ( is_array( $v ) && ! j5_armor_ref_flat( $v ) ) continue; // tables (threat matrix) are not a single property value
			$f = isset( $by_key[ $k ] ) ? $by_key[ $k ] : null;
			$p = array( '@type' => 'PropertyValue', 'name' => $f ? $f['label'] : $k, 'value' => is_array( $v ) ? implode( ', ', $v ) : ( is_bool( $v ) ? ( $v ? 'Yes' : 'No' ) : $v ) );
			if ( $f && ! empty( $f['unit'] ) && ( is_int( $v ) || is_float( $v ) ) ) $p['unitText'] = $f['unit'];
			$props[] = $p;
		}
		$product = array(
			'@type'              => 'Product',
			'name'               => trim( $m['manufacturer'] . ' ' . $m['model'] ),
			'brand'              => array( '@type' => 'Brand', 'name' => $m['manufacturer'] ),
			'model'              => $m['model'],
			'category'           => $feed['label'],
			'additionalProperty' => $props,
		);
		if ( $m['wc_product_url'] ) $product['url'] = $m['wc_product_url'];
		if ( ! empty( $m['image'] ) ) $product['image'] = $m['image'];
		if ( $m['spec_sheet']['url'] ) $product['subjectOf'] = array( '@type' => 'DigitalDocument', 'name' => $m['manufacturer'] . ' ' . $m['model'] . ' spec sheet', 'url' => $m['spec_sheet']['url'], 'encodingFormat' => 'application/pdf' );
		$items[] = array( '@type' => 'ListItem', 'position' => $pos++, 'item' => $product );
	}
	if ( ! $items ) return;

	$graph = array(
		'@context'        => 'https://schema.org',
		'@type'           => 'ItemList',
		'name'            => $feed['label'] . ' compared',
		'numberOfItems'   => count( $items ),
		'itemListOrder'   => 'https://schema.org/ItemListUnordered',
		'itemListElement' => $items,
	);
	echo "\n<script type=\"application/ld+json\">" . wp_json_encode( $graph, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . "</script>\n";
}

/* -------------------------------------------------------------------------
 * Assets: only on pages that render the shortcode.
 * ---------------------------------------------------------------------- */

function j5_armor_ref_assets() {
	static $done = false;
	if ( $done ) return;
	$done = true;
	$dir = get_stylesheet_directory();
	$uri = get_stylesheet_directory_uri();
	$css = $dir . '/assets/css/j5-armor-compare.css';
	$js  = $dir . '/assets/js/j5-armor-compare.js';
	wp_enqueue_style( 'j5-armor-compare', $uri . '/assets/css/j5-armor-compare.css', array(), file_exists( $css ) ? (string) filemtime( $css ) : null );
	wp_enqueue_script( 'j5-armor-compare', $uri . '/assets/js/j5-armor-compare.js', array(), file_exists( $js ) ? (string) filemtime( $js ) : null, true );
	if ( function_exists( 'wp_script_add_data' ) ) wp_script_add_data( 'j5-armor-compare', 'strategy', 'defer' );
}

// Shortcodes render inside the_content, after wp_enqueue_scripts: enqueue early when the page carries it.
add_action( 'wp', function () {
	if ( ! is_singular() ) return;
	$post = get_post();
	if ( $post && has_shortcode( (string) $post->post_content, 'j5_armor_compare' ) ) add_action( 'wp_enqueue_scripts', 'j5_armor_ref_assets' );
} );
