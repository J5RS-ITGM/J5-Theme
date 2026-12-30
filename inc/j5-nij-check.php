<?php
/**
 * J5 NIJ Check Tool (WC_NIJ_CHECKER_CONTRACT_1, 12/29/2026). Eric's name for it is "NIJ Check Tool", not "checker".
 * -------------------------------------------------------------------------
 * The DP pulls the NIJ Compliant Products List and NIJ's notice board every
 * morning. This module is the store side of the public checker:
 *
 *   browser  ->  GET /wp-json/j5/v1/nij-check?q=&kind=      (this file)
 *   store    ->  GET {DP}/api/armorsync/nij-check            (server side only)
 *
 * The DP secret (wp-config J5_ARMORSYNC_SECRET, the same one the ArmorSync
 * units routes use) never leaves the server and is never logged.
 *
 *  - Input is trimmed and capped at 120 characters. Under 2 characters: no DP call.
 *  - Each distinct query is cached for 15 minutes (the data changes once a day).
 *  - DP calls are rate limited per IP (J5NC_RATE_MAX per minute). Cached answers do not count.
 *  - DP timeout is 8 seconds. A timeout, a 5xx, a 404 (route not deployed yet) or a
 *    401 all answer "unavailable". No result is ever shown from a failed call.
 *  - A 401 means the secret in wp-config no longer matches ArmorSync > Settings >
 *    Website Units. It is not retried: the time is stored and wp-admin shows a notice.
 *  - Rows are rebuilt here field by field (display text, dates as 12/29/2026, Threat
 *    Rating as "Level III"), so the page script only prints what it is given.
 *  - Until the DP route is live, an administrator viewing the page gets the
 *    contract's sample rows, marked as sample data. Visitors never do.
 *
 * NOTICE BOARD (WC_NIJ_NOTICES_ROUTE_REQUEST_1, 12/29/2026): the hub's counts and latest
 * notices and the whole notice board come from a second DP route,
 * {DP}/api/armorsync/nij-notices, called server side by j5nc_notices() while the page is
 * built, so every notice is in the page HTML. Same secret, cache, rate limit and failure
 * rules as the lookup. The DP route is requested, not built yet: until it answers 200 the
 * hub hides its counts and the board says it is not available (administrators get sample rows).
 *
 * Pages (tools/nij-check-apply.sh creates them):
 *   /nij-check-tool/               template-j5-nij-hub.php      hub
 *   /nij-check-tool/list-lookup/   template-j5-nij-check.php    tool 1, NIJ List Lookup
 *   /nij-check-tool/notices/       template-j5-nij-notices.php  tool 2, NIJ Notice Board
 * Script assets/js/j5-nij-check.js, styles assets/css/j5-nij-check.css.
 *
 * @package j5-theme
 */

if ( ! defined( 'ABSPATH' ) ) exit;

const J5NC_CACHE_TTL = 900; // 15 minutes
const J5NC_RATE_MAX  = 15;  // DP calls per IP per minute
const J5NC_TIMEOUT   = 8;
const J5NC_LIMIT     = 25;

/** Standing => [ badge text, tone, what it means ]. Tone drives the color: ok | warn | bad. */
function j5nc_standings() {
	return array(
		'listed'         => array( 'On the List', 'ok', 'On the NIJ Compliant Products List today.' ),
		'no_longer_made' => array( 'No Longer Made', 'warn', 'NIJ lists this model as inactive. NIJ still counts armor already in service as compliant.' ),
		'suspended'      => array( 'Suspended', 'bad', 'NIJ has an open Advisory Notice on this model and is reviewing it. Read the notice for what NIJ says.' ),
		'removed'        => array( 'Removed by NIJ', 'bad', 'NIJ removed this model under a Safety Notice, or permanently removed the company from the list. Read the notice for what NIJ says.' ),
		'check_notice'   => array( 'Check the Notice', 'bad', 'An NIJ notice names this model number under this or another company. Read the notice to see whether it covers your armor.' ),
		'not_listed'     => array( 'Not on the List', 'bad', 'This model is on the NIJ list with a status that is not certified.' ),
	);
}

/** Plain one-line text from a DP value. */
function j5nc_text( $v, $max = 200 ) {
	if ( ! is_scalar( $v ) ) {
		return '';
	}
	// The DP's copy of the NIJ list carries HTML entities in a few names ("A&amp;A ..."): show the real character.
	$v = html_entity_decode( (string) $v, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	$s = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( (string) $v ) ) );
	return function_exists( 'mb_substr' ) ? mb_substr( $s, 0, $max ) : substr( $s, 0, $max );
}

/** https link or ''. */
function j5nc_link( $v ) {
	$u = is_string( $v ) ? esc_url_raw( trim( $v ), array( 'https' ) ) : '';
	return 0 === strpos( $u, 'https://' ) ? $u : '';
}

/** ISO date or datetime -> 12/29/2026 in the site's time zone. '' when it cannot be read. */
function j5nc_date( $v ) {
	$v = is_string( $v ) ? trim( $v ) : '';
	if ( '' === $v ) {
		return '';
	}
	if ( preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $v, $m ) ) {
		return $m[2] . '/' . $m[3] . '/' . $m[1]; // a plain date has no time zone to shift
	}
	$ts = strtotime( $v );
	return $ts ? wp_date( 'm/d/Y', $ts ) : '';
}

/** "III" -> "Level III". 0101.07 names (HG2, RF1) and anything else stay as NIJ gives them. */
function j5nc_threat( $v ) {
	$t = j5nc_text( $v, 40 );
	if ( '' === $t ) {
		return '';
	}
	if ( preg_match( '/^(IIA|II|IIIA|III|IV)(\+?)$/i', $t ) ) {
		return 'Level ' . strtoupper( $t );
	}
	return $t;
}

/**
 * One DP row -> the row the page prints. Every row is shown (contract: never pick one).
 * A standing this file does not know yet keeps the DP's own label, in amber, with no
 * meaning line, so a new DP standing is never hidden and never guessed at.
 */
function j5nc_row( $r ) {
	if ( ! is_array( $r ) ) {
		return null;
	}
	$st  = j5nc_standings();
	$key = isset( $r['standing'] ) ? sanitize_key( (string) $r['standing'] ) : '';
	if ( ! isset( $st[ $key ] ) ) {
		$label      = j5nc_text( $r['label'] ?? '', 40 );
		$st[ $key ] = array( '' !== $label ? $label : 'See The NIJ Listing', 'warn', '' );
	}
	$sizes = array();
	foreach ( (array) ( $r['sizes'] ?? array() ) as $s ) {
		$s = j5nc_text( $s, 40 );
		if ( '' !== $s ) {
			$sizes[] = $s;
		}
	}
	$notice = null;
	if ( ! empty( $r['notice'] ) && is_array( $r['notice'] ) ) {
		$n      = $r['notice'];
		$kind   = 'safety' === ( $n['kind'] ?? '' ) ? 'NIJ Safety Notice' : 'NIJ Advisory Notice';
		$notice = array(
			'title'  => trim( $kind . ' ' . j5nc_text( $n['number'] ?? '', 40 ) ),
			'issued' => j5nc_date( $n['issued_on'] ?? '' ),
			'state'  => 'closed' === ( $n['state'] ?? '' ) ? 'Closed' : 'Active',
			'url'    => j5nc_link( $n['url'] ?? '' ),
			'names'  => '', // who the notice names, when the DP sends it (it can be another company with the same model number)
		);
		$who   = j5nc_text( $n['listee'] ?? '' );
		$which = j5nc_text( $n['model'] ?? '' );
		if ( '' !== $who || '' !== $which ) {
			$notice['names'] = 'Notice names: ' . implode( ', ', array_filter( array( $who, '' !== $which ? 'model ' . $which : '' ), 'strlen' ) );
		}
	}
	// BVP only pays for soft armor, so the BVP line goes on inactive soft armor only (Eric, 12/29/2026). Never on plates.
	$meaning = $st[ $key ][2];
	$armor   = strtolower( (string) ( $r['armor'] ?? '' ) );
	$is_soft = 'soft' === $armor || ( 'hard' !== $armor && preg_match( '/flexible|soft/i', (string) ( $r['type'] ?? '' ) ) && ! preg_match( '/hard|plate|rigid/i', (string) ( $r['type'] ?? '' ) ) );
	if ( 'no_longer_made' === $key && $is_soft ) {
		$meaning .= ' ' . J5NC_BVP_LINE;
	}
	return array(
		'standing'     => $key,
		'label'        => $st[ $key ][0],
		'tone'         => $st[ $key ][1],
		'meaning'      => $meaning,
		'manufacturer' => j5nc_text( $r['manufacturer'] ?? '' ), // exactly as NIJ lists it
		'model'        => j5nc_text( $r['model'] ?? '' ),
		'threat'       => j5nc_threat( $r['threat_level'] ?? '' ),
		'type'         => j5nc_text( $r['type'] ?? '', 40 ),
		'standard'     => j5nc_text( $r['standard'] ?? '', 60 ),
		'nij_status'   => j5nc_text( $r['nij_status'] ?? '', 60 ),
		'nij_url'      => j5nc_link( $r['nij_url'] ?? '' ),
		'sizes'        => $sizes,
		'gender'       => j5nc_text( $r['gender'] ?? '', 40 ),
		'warranty'     => j5nc_text( $r['warranty'] ?? '', 60 ),
		'notice'       => $notice,
	);
}

/** DP body -> page payload. */
function j5nc_payload( $body ) {
	$rows = array();
	foreach ( (array) ( $body['rows'] ?? array() ) as $r ) {
		$row = j5nc_row( $r );
		if ( $row ) {
			$rows[] = $row; // every row, in the DP's order: the same model can sit under several companies
		}
	}
	return array(
		'ok'              => true,
		'rows'            => $rows,
		'more'            => ! empty( $body['more'] ),
		'checked'         => j5nc_date( $body['as_of'] ?? '' ),
		'notices_checked' => j5nc_date( $body['notices_as_of'] ?? '' ),
	);
}

function j5nc_ip() {
	foreach ( array( 'HTTP_CF_CONNECTING_IP', 'REMOTE_ADDR' ) as $k ) {
		if ( ! empty( $_SERVER[ $k ] ) ) {
			return sanitize_text_field( wp_unslash( $_SERVER[ $k ] ) );
		}
	}
	return '';
}

/** True when this IP may make another DP call this minute. */
function j5nc_rate_ok() {
	$key = 'j5nc_rl_' . md5( j5nc_ip() );
	$n   = (int) get_transient( $key );
	if ( $n >= J5NC_RATE_MAX ) {
		return false;
	}
	set_transient( $key, $n + 1, MINUTE_IN_SECONDS );
	return true;
}

/** The contract's sample rows, one per standing. Shown to administrators only, while the DP route is not live. */
function j5nc_sample() {
	$base = array( 'manufacturer' => 'Sample Armor Co', 'threat_level' => 'III', 'armor' => 'hard', 'type' => 'Hard', 'standard' => 'NIJ 0101.06', 'nij_status' => 'Active', 'nij_url' => 'https://nij.ojp.gov/cpl/ballistic/details?id=1234', 'sizes' => array( '10x12' ), 'gender' => null, 'warranty' => '5 years', 'notice' => null );
	$rows = array(
		array( 'model' => 'RB-100', 'standing' => 'listed' ),
		array( 'model' => 'RB-200', 'standing' => 'no_longer_made', 'nij_status' => 'Inactive' ),
		array( 'model' => 'RB-250', 'standing' => 'suspended', 'notice' => array( 'kind' => 'advisory', 'state' => 'active', 'number' => '04-2026', 'issued_on' => '2026-06-02', 'url' => 'https://cjttec.org/' ) ),
		array( 'model' => 'RB-300', 'standing' => 'removed', 'nij_status' => 'Inactive', 'notice' => array( 'kind' => 'safety', 'state' => 'active', 'number' => '09-2026', 'issued_on' => '2026-10-14', 'url' => 'https://cjttec.org/' ) ),
		array( 'model' => 'RB-300', 'standing' => 'check_notice', 'manufacturer' => 'Other Sample Armor LLC', 'notice' => array( 'kind' => 'safety', 'state' => 'active', 'number' => '09-2026', 'issued_on' => '2026-10-14', 'url' => 'https://cjttec.org/' ) ),
		array( 'model' => 'SV-2', 'standing' => 'not_listed', 'threat_level' => 'HG2', 'armor' => 'soft', 'type' => 'Soft', 'standard' => 'NIJ 0101.07', 'nij_url' => null, 'sizes' => array(), 'gender' => 'Female', 'warranty' => null ),
	);
	foreach ( $rows as $i => $r ) {
		$rows[ $i ] = array_merge( $base, $r );
	}
	return array( 'as_of' => gmdate( 'c' ), 'notices_as_of' => gmdate( 'c' ), 'more' => false, 'rows' => $rows );
}

add_action( 'rest_api_init', function () {
	register_rest_route( 'j5/v1', '/nij-check', array(
		'methods'             => 'GET',
		'permission_callback' => '__return_true', // public search box; rate limited below
		'callback'            => 'j5nc_rest',
	) );
} );

function j5nc_rest( WP_REST_Request $req ) {
	$cut  = function ( $v ) {
		$v = trim( preg_replace( '/\s+/', ' ', sanitize_text_field( (string) $v ) ) );
		return function_exists( 'mb_substr' ) ? mb_substr( $v, 0, 120 ) : substr( $v, 0, 120 );
	};
	$q    = $cut( $req->get_param( 'q' ) );
	$man  = $cut( $req->get_param( 'manufacturer' ) );
	$kind = (string) $req->get_param( 'kind' );
	$kind = in_array( $kind, array( 'hard', 'soft' ), true ) ? $kind : '';

	$out = function ( $data, $status = 200 ) {
		$res = new WP_REST_Response( $data, $status );
		$res->header( 'Cache-Control', 'no-store' );
		return $res;
	};
	$len = function_exists( 'mb_strlen' ) ? mb_strlen( $q . $man ) : strlen( $q . $man );
	if ( $len < 2 ) {
		return $out( array( 'ok' => true, 'rows' => array(), 'more' => false, 'checked' => '', 'short' => true ) );
	}

	$ckey   = 'j5nc_' . md5( strtolower( $q ) . '|' . strtolower( $man ) . '|' . $kind );
	$cached = get_transient( $ckey );
	if ( is_array( $cached ) ) {
		return $out( $cached );
	}
	if ( ! function_exists( 'j5as_on' ) || ! j5as_on() ) {
		return $out( array( 'ok' => false, 'error' => 'unavailable' ), 503 );
	}
	if ( ! j5nc_rate_ok() ) {
		return $out( array( 'ok' => false, 'error' => 'slow_down' ), 429 );
	}

	// Manufacturer box alone: the DP's q matches the manufacturer or the model, so send the name as q too.
	$args = array_filter( array( 'q' => '' !== $q ? $q : $man, 'manufacturer' => $man, 'kind' => $kind ), 'strlen' );
	// The DP stores "&" in names as "&amp;" today, so send it that way or those companies never match. Drop this when the DP decodes at import (WC_NIJ_NAMES_ENTITIES_NOTE_1).
	foreach ( array( 'q', 'manufacturer' ) as $k ) {
		if ( isset( $args[ $k ] ) ) {
			$args[ $k ] = str_replace( '&', '&amp;', str_replace( '&amp;', '&', $args[ $k ] ) );
		}
	}
	$args['limit'] = J5NC_LIMIT;
	$res  = wp_remote_get( add_query_arg( array_map( 'rawurlencode', $args ), j5as_base() . '/nij-check' ), array(
		'timeout' => J5NC_TIMEOUT,
		'headers' => array( 'X-J5-ArmorSync-Secret' => (string) J5_ARMORSYNC_SECRET, 'Accept' => 'application/json' ),
	) );
	$code = is_wp_error( $res ) ? 0 : (int) wp_remote_retrieve_response_code( $res );
	$body = 200 === $code ? json_decode( (string) wp_remote_retrieve_body( $res ), true ) : null;

	if ( 200 === $code && is_array( $body ) && isset( $body['rows'] ) && is_array( $body['rows'] ) ) {
		$data = j5nc_payload( $body );
		set_transient( $ckey, $data, J5NC_CACHE_TTL );
		delete_option( 'j5nc_dp_401' );
		return $out( $data );
	}
	if ( 401 === $code ) {
		update_option( 'j5nc_dp_401', time(), false ); // wp-admin notice below; not retried
	}
	if ( 404 === $code && current_user_can( 'manage_options' ) ) {
		$data           = j5nc_payload( j5nc_sample() ); // DP route not deployed yet: admins see the sample rows
		$data['sample'] = true;
		return $out( $data );
	}
	return $out( array( 'ok' => false, 'error' => 'unavailable' ), 503 );
}

/** Tell Eric when the DP refused the secret. Clears itself on the next good answer. */
add_action( 'admin_notices', function () {
	$at = (int) get_option( 'j5nc_dp_401' );
	if ( ! $at || ! current_user_can( 'manage_options' ) ) {
		return;
	}
	echo '<div class="notice notice-error"><p><strong>NIJ Check Tool:</strong> the Dealer Portal refused the ArmorSync secret on ' . esc_html( wp_date( 'm/d/Y g:i a', $at ) ) . '. J5_ARMORSYNC_SECRET in wp-config no longer matches ArmorSync, Settings, Website Units. The NIJ Check Tool pages show "not available" until they match.</p></div>';
} );


/* =========================================================================
 * PAGES
 * ====================================================================== */

/** URL of one of the three checker pages ('hub' | 'lookup' | 'notices'), or '' when it is not published. */
function j5nc_url( $which ) {
	static $cache = array();
	if ( ! isset( $cache[ $which ] ) ) {
		$paths = array( 'hub' => '', 'lookup' => '/list-lookup', 'notices' => '/notices' );
		$page  = null;
		if ( isset( $paths[ $which ] ) ) {
			// "nij-checker" was the first address (12/29/2026); the pages still answer there until tools/nij-check-apply.sh renames them.
			foreach ( array( J5NC_SLUG, 'nij-checker' ) as $root ) {
				$page = get_page_by_path( $root . $paths[ $which ] );
				if ( $page ) {
					break;
				}
			}
		}
		$cache[ $which ] = $page && in_array( $page->post_status, array( 'publish', 'draft', 'private' ), true ) ? (string) get_permalink( $page ) : '';
	}
	return $cache[ $which ];
}

/* =========================================================================
 * NOTICE BOARD (server side)
 * ====================================================================== */

/** One DP notice -> the row the board prints. */
function j5nc_notice_row( $n ) {
	if ( ! is_array( $n ) ) {
		return null;
	}
	$kind   = (string) ( $n['kind'] ?? '' );
	$number = j5nc_text( $n['number'] ?? '', 40 );
	$title  = j5nc_text( $n['title'] ?? '', 240 );
	if ( 'advisory' === $kind ) {
		$label = trim( 'Advisory Notice ' . $number );
	} elseif ( 'safety' === $kind ) {
		$label = trim( 'Safety Notice ' . $number );
	} else {
		$label = '' !== $title ? $title : 'NIJ Bulletin';
	}
	if ( in_array( $kind, array( 'advisory', 'safety' ), true ) ) {
		// the label already carries the notice number; keep only what the title adds (the company and model)
		$title = trim( (string) preg_replace( '/^NIJ\s+(Advisory|Safety)\s+Notice\s+#?\s*[\d\-]+\s*[:\-]?\s*/i', '', $title ) );
	}
	return array(
		'label'        => $label,
		'kind'         => in_array( $kind, array( 'advisory', 'safety' ), true ) ? $kind : 'other',
		'open'         => 'closed' !== ( $n['state'] ?? '' ),
		'manufacturer' => j5nc_text( $n['listee'] ?? '' ), // as NIJ names it
		'model'        => j5nc_text( $n['model'] ?? '' ),
		'title'        => $title,
		'issued'       => j5nc_date( $n['issued_on'] ?? '' ),
		'url'          => j5nc_link( $n['url'] ?? '' ),
	);
}

/** Sample board for administrators while the DP route is not live. Never shown to visitors. */
function j5nc_notices_sample() {
	$rows = array();
	foreach ( array( array( 'advisory', 'active', '04-2026', '2026-09-21', 'RB-250' ), array( 'safety', 'active', '01-2026', '2026-09-08', 'RB-300' ), array( 'advisory', 'closed', '03-2026', '2026-09-04', 'RB-120' ), array( 'advisory', 'closed', '02-2026', '2026-04-29', 'SV-2' ) ) as $r ) {
		$rows[] = array( 'kind' => $r[0], 'state' => $r[1], 'number' => $r[2], 'issued_on' => $r[3], 'listee' => 'Sample Armor Co', 'model' => $r[4], 'url' => 'https://cjttec.org/', 'title' => '' );
	}
	return array( 'as_of' => gmdate( 'c' ), 'list_as_of' => gmdate( 'c' ), 'list_models' => 4609, 'totals' => array( 'advisory' => 87, 'safety' => 57, 'advisory_active' => 6 ), 'total' => 4, 'more' => false, 'rows' => $rows );
}

/**
 * Notices from the DP for the hub and the board. Server side only.
 *
 * @param array $args q, kind (advisory|safety), state (active|closed), year (YYYY), limit, offset
 * @return array ok=false when there is nothing to show; otherwise rows, total, more, checked,
 *               totals, list_models, list_checked and sample (true for the admin sample).
 */
function j5nc_notices( $args = array() ) {
	$q     = j5nc_text( $args['q'] ?? '', 120 );
	$kind  = in_array( $args['kind'] ?? '', array( 'advisory', 'safety' ), true ) ? $args['kind'] : '';
	$state = in_array( $args['state'] ?? '', array( 'active', 'closed' ), true ) ? $args['state'] : '';
	$year  = preg_match( '/^(19|20)\d{2}$/', (string) ( $args['year'] ?? '' ) ) ? (string) $args['year'] : '';
	$limit = max( 1, min( 100, (int) ( $args['limit'] ?? 25 ) ) );
	$off   = max( 0, (int) ( $args['offset'] ?? 0 ) );
	$fail  = array( 'ok' => false );

	$ckey   = 'j5ncn_' . md5( strtolower( $q ) . "|$kind|$state|$year|$limit|$off" );
	$cached = get_transient( $ckey );
	if ( is_array( $cached ) ) {
		return $cached;
	}
	if ( ! function_exists( 'j5as_on' ) || ! j5as_on() || ! j5nc_rate_ok() ) {
		return $fail;
	}
	$send = array_filter( array( 'q' => $q, 'kind' => $kind, 'state' => $state, 'year' => $year ), 'strlen' );
	$send['limit']  = $limit;
	$send['offset'] = $off;
	$res  = wp_remote_get( add_query_arg( array_map( 'rawurlencode', $send ), j5as_base() . '/nij-notices' ), array(
		'timeout' => J5NC_TIMEOUT,
		'headers' => array( 'X-J5-ArmorSync-Secret' => (string) J5_ARMORSYNC_SECRET, 'Accept' => 'application/json' ),
	) );
	$code = is_wp_error( $res ) ? 0 : (int) wp_remote_retrieve_response_code( $res );
	$body = 200 === $code ? json_decode( (string) wp_remote_retrieve_body( $res ), true ) : null;
	$sample = false;
	if ( 401 === $code ) {
		update_option( 'j5nc_dp_401', time(), false );
	}
	if ( 404 === $code && current_user_can( 'manage_options' ) ) {
		$body   = j5nc_notices_sample();
		$sample = true;
	}
	if ( ! is_array( $body ) || ! isset( $body['rows'] ) || ! is_array( $body['rows'] ) ) {
		return $fail;
	}
	$rows = array();
	foreach ( $body['rows'] as $n ) {
		$row = j5nc_notice_row( $n );
		if ( $row ) {
			$rows[] = $row;
		}
	}
	$t    = is_array( $body['totals'] ?? null ) ? $body['totals'] : array();
	$num  = function ( $v ) { return is_numeric( $v ) ? max( 0, (int) $v ) : null; };
	$data = array(
		'ok'           => true,
		'rows'         => $rows,
		'total'        => $num( $body['total'] ?? null ),
		'more'         => ! empty( $body['more'] ),
		'checked'      => j5nc_date( $body['as_of'] ?? '' ),
		'totals'       => array( 'advisory' => $num( $t['advisory'] ?? null ), 'safety' => $num( $t['safety'] ?? null ), 'advisory_active' => $num( $t['advisory_active'] ?? null ) ),
		'list_models'  => $num( $body['list_models'] ?? null ),
		'list_checked' => j5nc_date( $body['list_as_of'] ?? '' ),
		'sample'       => $sample,
	);
	if ( ! $sample ) {
		set_transient( $ckey, $data, J5NC_CACHE_TTL );
		delete_option( 'j5nc_dp_401' );
	}
	return $data;
}

/** Shared assets for the three pages. */
function j5nc_enqueue( $with_lookup = false ) {
	$dir = get_stylesheet_directory();
	$uri = get_stylesheet_directory_uri();
	wp_enqueue_style( 'j5-nij-check', $uri . '/assets/css/j5-nij-check.css', array(), file_exists( $dir . '/assets/css/j5-nij-check.css' ) ? (string) filemtime( $dir . '/assets/css/j5-nij-check.css' ) : null );
	wp_enqueue_script( 'j5-nij-check', $uri . '/assets/js/j5-nij-check.js', array(), file_exists( $dir . '/assets/js/j5-nij-check.js' ) ? (string) filemtime( $dir . '/assets/js/j5-nij-check.js' ) : null, true );
	wp_localize_script( 'j5-nij-check', 'J5NijCheck', array(
		'route'     => $with_lookup ? esc_url_raw( rest_url( 'j5/v1/nij-check' ) ) : '',
		'nonce'     => $with_lookup && is_user_logged_in() ? wp_create_nonce( 'wp_rest' ) : '', // only so an administrator can see the sample rows before the DP route is live
		'lookup'    => esc_url_raw( j5nc_url( 'lookup' ) ),
		'armorsync' => 'https://armorsync.j5rescue.com/',
	) );
}

/** Breadcrumb for the two tool pages. */
function j5nc_crumbs( $here ) {
	$hub = j5nc_url( 'hub' );
	echo '<nav class="j5nc-crumbs" aria-label="Breadcrumb">';
	echo $hub ? '<a href="' . esc_url( $hub ) . '">NIJ Check Tool</a>' : '<span>NIJ Check Tool</span>';
	echo '<span aria-hidden="true">/</span><span>' . esc_html( $here ) . '</span></nav>';
}

/** Status badge. */
function j5nc_badge( $text, $tone ) {
	return '<span class="j5nc-badge is-' . esc_attr( $tone ) . '">' . esc_html( $text ) . '</span>';
}

/**
 * The disclaimer (Eric's wording, 12/29/2026): a heading with the data line under it. Printed under the search on every checker
 * page and again at the foot of the page, so nobody takes this for an NIJ site.
 */
function j5nc_disclaimer( $where = 'top' ) {
	echo '<div class="j5nc-disc j5nc-disc--' . esc_attr( $where ) . '"><h2 class="j5nc-disc__h">Not Affiliated With Or Endorsed By NIJ</h2><p>Data from the NIJ Compliant Products List and NIJ notices.</p></div>';
}

/**
 * For a GET form: the action without its query string, plus hidden fields for the query it had.
 * (A draft page's address is ?page_id=N, and a GET form drops the action's own query string.)
 */
function j5nc_form_action( $url ) {
	$parts = explode( '?', (string) $url, 2 );
	return $parts[0];
}
function j5nc_form_hidden( $url ) {
	$parts = explode( '?', (string) $url, 2 );
	if ( empty( $parts[1] ) ) {
		return;
	}
	parse_str( $parts[1], $args );
	foreach ( $args as $k => $v ) {
		if ( is_scalar( $v ) ) {
			echo '<input type="hidden" name="' . esc_attr( $k ) . '" value="' . esc_attr( $v ) . '">';
		}
	}
}

/** Shown on inactive soft armor only. Hard armor is not eligible for BVP at all, so it never gets this line. */
if ( ! defined( 'J5NC_BVP_LINE' ) ) {
	define( 'J5NC_BVP_LINE', 'It is not eligible for BVP funds on new orders.' );
}

/** The tool's address. It went live as /nij-checker/ and was renamed the same day; the old address redirects. */
if ( ! defined( 'J5NC_SLUG' ) ) {
	define( 'J5NC_SLUG', 'nij-check-tool' );
}

/** Old address to new, with the rest of the path and the query string kept, once the pages have been renamed. */
add_action( 'template_redirect', function () {
	if ( ! is_404() ) {
		return;
	}
	$uri = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : '';
	if ( ! preg_match( '#^/nij-checker(/[^?]*)?(\?.*)?$#', $uri, $m ) || ! get_page_by_path( J5NC_SLUG ) ) {
		return;
	}
	wp_safe_redirect( home_url( '/' . J5NC_SLUG . ( isset( $m[1] ) && '' !== $m[1] ? $m[1] : '/' ) ) . ( $m[2] ?? '' ), 301 );
	exit;
}, 1 );

/**
 * The tool's own menu: a bar across the top of all three pages with the tool's name and its two
 * tools, the current page marked. Someone who lands on one result from an outside link can see the rest.
 */
function j5nc_toolbar( $here ) {
	$items = array(
		'hub'     => array( 'Tool Home', j5nc_url( 'hub' ) ),
		'lookup'  => array( 'NIJ List Lookup', j5nc_url( 'lookup' ) ),
		'notices' => array( 'NIJ Notice Board', j5nc_url( 'notices' ) ),
	);
	echo '<nav class="j5nc-bar" aria-label="NIJ Check Tool"><div class="j5nc-wrap j5nc-wrap--wide j5nc-bar__in"><span class="j5nc-bar__name">NIJ Check Tool</span><ul>';
	foreach ( $items as $key => $it ) {
		if ( '' === $it[1] ) {
			continue;
		}
		echo '<li><a href="' . esc_url( $it[1] ) . '"' . ( $key === $here ? ' class="is-on" aria-current="page"' : '' ) . '>' . esc_html( $it[0] ) . '</a></li>';
	}
	echo '</ul></div></nav>';
}

/**
 * Company names on the NIJ list, A to Z, for the lookup's manufacturer pick list
 * ({DP}/api/armorsync/nij-manufacturers, WC_NIJ_NOTICES_ROUTE_REPLY_1). Names are exactly as NIJ lists them.
 * Kept 12 hours (the DP reads the list once a morning). Any failure returns an empty list, kept 5 minutes,
 * and the box stays a plain text box.
 */
function j5nc_manufacturers() {
	$cached = get_transient( 'j5nc_mans' );
	if ( is_array( $cached ) ) {
		return $cached;
	}
	$names = array();
	if ( function_exists( 'j5as_on' ) && j5as_on() ) {
		$res  = wp_remote_get( j5as_base() . '/nij-manufacturers', array(
			'timeout' => J5NC_TIMEOUT,
			'headers' => array( 'X-J5-ArmorSync-Secret' => (string) J5_ARMORSYNC_SECRET, 'Accept' => 'application/json' ),
		) );
		$code = is_wp_error( $res ) ? 0 : (int) wp_remote_retrieve_response_code( $res );
		$body = 200 === $code ? json_decode( (string) wp_remote_retrieve_body( $res ), true ) : null;
		if ( is_array( $body ) && isset( $body['manufacturers'] ) && is_array( $body['manufacturers'] ) ) {
			foreach ( $body['manufacturers'] as $name ) {
				$name = is_string( $name ) ? j5nc_text( $name, 120 ) : '';
				if ( '' !== $name ) {
					$names[] = $name;
				}
			}
			$names = array_slice( array_values( array_unique( $names ) ), 0, 3000 );
		}
		if ( 401 === $code ) {
			update_option( 'j5nc_dp_401', time(), false );
		}
	}
	set_transient( 'j5nc_mans', $names, $names ? 12 * HOUR_IN_SECONDS : 5 * MINUTE_IN_SECONDS );
	return $names;
}
