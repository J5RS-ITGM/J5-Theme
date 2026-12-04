<?php
/**
 * Template Name: J5 NIJ Body Armor Guide
 * Template Post Type: page
 *
 * "NIJ Certified Body Armor" guide: old vs new NIJ levels, 0101.06 vs 0101.07,
 * rifle test rounds, the transition timeline, BVP and how to check the CPL.
 * Built like template-j5-why-j5.php: content lives in this file, styles in
 * assets/css/j5-nij.css. Create / update the page with tools/nij-guide-apply.sh.
 *
 * Terms follow the Why J5 page: NIJ certified = on the NIJ Compliant Products
 * List for that standard; NIJ compliant = the maker says it meets the standard
 * but it is not on the list; tested to NIJ = tested against the standard's rounds.
 *
 * Test rounds and reference velocities are from NIJ Standard 0123.00.
 * FAQ: one array renders the visible Q&A and the FAQPage JSON-LD.
 * Links are filterable: j5_nij_links. Last fact check: December 2026.
 *
 * @package j5-theme
 */

if ( ! defined( 'ABSPATH' ) ) exit;

$j5n = apply_filters( 'j5_nij_links', array(
	'shop'     => home_url( '/body-armor/' ),
	'compare'  => function_exists( 'j5_armor_compare_url' ) && j5_armor_compare_url() ? j5_armor_compare_url( 'j5ac-plate' ) : home_url( '/armor-comparison/' ),
	'tracking' => home_url( '/body-armor-tracking-recall-alerts/' ),
	'why'      => home_url( '/why-choose-j5-armor-dealer/' ),
	'contact'  => home_url( '/contact-us/' ),
	'cpl'      => 'https://cjttec.org/compliance-testing-program/compliant-product-lists/',
	'phone'    => '(630) 442-4938',
	'tel'      => '+16304424938',
	'email'    => 'info@j5rescue.com',
) );

$j5n_updated = 'December 2026';

/* Old level => new level. state: gone | same | new */
$j5n_map = array(
	array( 'Level IIA', 'Soft armor', 'Dropped', 'No new level', 'gone' ),
	array( 'Level II', 'Soft armor', 'HG1', 'Handgun', 'same' ),
	array( 'Level IIIA', 'Soft armor', 'HG2', 'Handgun', 'same' ),
	array( 'Level III', 'Hard plate', 'RF1', 'Rifle, more test rounds', 'same' ),
	array( 'None', '"III+" was never an NIJ level', 'RF2', 'New rifle level', 'new' ),
	array( 'Level IV', 'Hard plate', 'RF3', 'Rifle, armor piercing', 'same' ),
);

/* Topic, 0101.06, 0101.07 */
$j5n_compare = array(
	array( 'Published', 'July 2008', 'November 2023' ),
	array( 'Level Names', 'IIA, II, IIIA, III, IV', 'HG1, HG2, RF1, RF2, RF3' ),
	array( 'Where Levels Are Defined', 'Inside the standard itself', 'A separate standard, NIJ 0123.00, so threats can be updated on their own' ),
	array( 'Rifle Plate Testing', 'Level III: one round (7.62x51mm M80)', 'RF1: three rounds, adding 7.62x39mm mild steel core and 5.56mm M193' ),
	array( 'Mid-Level Rifle Rating', 'None. "Level III+" plates showed extra threats tested at a lab, but III+ was not an NIJ level', 'RF2: the RF1 rounds plus 5.56mm M855 green tip' ),
	array( 'Lowest Soft Armor Level', 'Level IIA', 'HG1 (IIA was dropped)' ),
	array( 'Test Methods', 'Written into the standard', 'Built on ASTM methods, with improved testing for armor designed for women' ),
	array( 'New Models Accepted', 'No, closed January 5, 2024', 'Yes' ),
	array( 'Compliant Products List', 'Still active, expected through at least the end of 2029', 'First list published in 2026 and growing' ),
);

/* Rifle rounds: name, velocity, Level III (.06), RF1, RF2, RF3 */
$j5n_rifle = array(
	array( '7.62x51mm M80 Ball', '2,780 ft/s', 1, 1, 1, 0 ),
	array( '7.62x39mm Mild Steel Core', '2,400 ft/s', 0, 1, 1, 0 ),
	array( '5.56mm M193', '3,250 ft/s', 0, 1, 1, 0 ),
	array( '5.56mm M855 Green Tip', '3,115 ft/s', 0, 0, 1, 0 ),
	array( '.30-06 M2 Armor Piercing', '2,880 ft/s', 0, 0, 0, 1 ),
);

$j5n_faq = array(
	array( 'What is the difference between NIJ certified and NIJ compliant?', 'On our site, NIJ certified means the model is on the NIJ Compliant Products List for its standard. NIJ compliant means the maker says it meets the standard, but it is not on the list. NIJ\'s own list is called the Compliant Products List, which is why the two words get mixed up.' ),
	array( 'Is my NIJ 0101.06 armor still certified?', 'Yes, as long as the model is still active on the 0101.06 Compliant Products List and has no NIJ safety notice. NIJ plans to keep the 0101.06 list active through at least the end of 2029.' ),
	array( 'What is NIJ Level 3A called now?', 'Level IIIA is now NIJ HG2 under the 0101.07 standard.' ),
	array( 'What is NIJ Level 3 called now?', 'NIJ Level III is now RF1. RF1 is tested against more rounds than Level III was, adding 7.62x39mm mild steel core and 5.56mm M193.' ),
	array( 'What is NIJ Level 4 called now?', 'NIJ Level IV is now RF3, tested against .30-06 M2 armor piercing.' ),
	array( 'What is NIJ RF2?', 'RF2 is a new level that includes all RF1 rounds plus 5.56mm M855 green tip. It gives M855, a threat many "Level III+" plates were already tested against, its own NIJ level.' ),
	array( 'Does RF3 stop everything RF2 stops?', 'Not necessarily. NIJ tests RF3 with one round, the .30-06 M2 armor piercing. It is not tested against the RF1 and RF2 rounds, so check the manufacturer\'s spec sheet for those threats.' ),
	array( 'Is RF2+ or Level III+ an NIJ rating?', 'No. Plus ratings are not NIJ levels. Manufacturers used them to show a plate was also tested against threats beyond its NIJ level, such as M855, at a certified lab. Check the spec sheet for the exact rounds.' ),
	array( 'What happened to NIJ Level IIA?', 'Level IIA was dropped. There is no equivalent level under NIJ 0101.07.' ),
);

/*
 * Test rounds. Rounds with an 'img' entry use J5's own photos (assets/img/nij/,
 * file stem, width, height in px); any round without one is drawn. Everything is shown at one
 * shared scale (2.3 px per mm of overall length), so sizes compare honestly.
 * case: brass | steel. bullet: rn | jsp | jhp | spitzer. tip: paint color or ''.
 * rim: rimless (extraction groove) | rimmed. Straight cases have no shoulder.
 */
$j5n_carts = array(
	'9mm'    => array( 'name' => '9mm Luger', 'oal' => 29.7, 'case' => 19.2, 'head' => 9.96, 'body' => 9.9, 'mouth' => 9.6, 'bul' => 9.02, 'rim' => 'rimless', 'bullet' => 'rn', 'mat' => 'brass', 'tip' => '', 'img' => array( 'round-9mm', 70, 205 ) ),
	'357'    => array( 'name' => '.357 Magnum', 'oal' => 40.0, 'case' => 32.8, 'head' => 11.2, 'body' => 9.6, 'mouth' => 9.6, 'bul' => 9.07, 'rim' => 'rimmed', 'bullet' => 'jsp', 'mat' => 'brass', 'tip' => '', 'img' => array( 'round-357', 33, 133 ) ),
	'44'     => array( 'name' => '.44 Magnum', 'oal' => 40.9, 'case' => 32.6, 'head' => 13.1, 'body' => 11.6, 'mouth' => 11.5, 'bul' => 10.9, 'rim' => 'rimmed', 'bullet' => 'jhp', 'mat' => 'brass', 'tip' => '', 'img' => array( 'round-44', 94, 282 ) ),
	'm80'    => array( 'name' => '7.62x51mm M80', 'oal' => 71.1, 'case' => 51.2, 'head' => 11.9, 'body' => 11.9, 'sh_d' => 11.5, 'sh_h' => 39.6, 'neck' => 8.8, 'bul' => 7.82, 'rim' => 'rimless', 'bullet' => 'spitzer', 'mat' => 'brass', 'tip' => '', 'img' => array( 'round-m80', 76, 491 ) ),
	'msc'    => array( 'name' => '7.62x39mm MSC', 'oal' => 56.0, 'case' => 38.7, 'head' => 11.35, 'body' => 11.35, 'sh_d' => 10.1, 'sh_h' => 30.5, 'neck' => 8.6, 'bul' => 7.9, 'rim' => 'rimless', 'bullet' => 'spitzer', 'mat' => 'steel', 'tip' => '', 'img' => array( 'round-msc', 71, 386 ) ),
	'm193'   => array( 'name' => '5.56mm M193', 'oal' => 57.4, 'case' => 44.7, 'head' => 9.6, 'body' => 9.58, 'sh_d' => 9.0, 'sh_h' => 39.6, 'neck' => 6.43, 'bul' => 5.7, 'rim' => 'rimless', 'bullet' => 'spitzer', 'mat' => 'brass', 'tip' => '', 'img' => array( 'round-m193', 64, 396 ) ),
	'm855'   => array( 'name' => '5.56mm M855', 'oal' => 57.4, 'case' => 44.7, 'head' => 9.6, 'body' => 9.58, 'sh_d' => 9.0, 'sh_h' => 39.6, 'neck' => 6.43, 'bul' => 5.7, 'rim' => 'rimless', 'bullet' => 'spitzer', 'mat' => 'brass', 'tip' => '#3f8f3a', 'img' => array( 'round-m855', 74, 396 ) ),
	'm2ap'   => array( 'name' => '.30-06 M2 AP', 'oal' => 84.8, 'case' => 63.3, 'head' => 12.0, 'body' => 11.96, 'sh_d' => 11.2, 'sh_h' => 49.5, 'neck' => 8.6, 'bul' => 7.82, 'rim' => 'rimless', 'bullet' => 'spitzer', 'mat' => 'brass', 'tip' => '#1b1b1b', 'img' => array( 'round-m2ap', 83, 585 ) ),
);

/* Level => formerly, rounds: cart key, load, speed, note */
$j5n_levels = array(
	'HG1' => array( 'Formerly Level II', array(
		array( '9mm', '124 gr FMJ RN', '1,305 ft/s', '' ),
		array( '357', '158 gr JSP', '1,430 ft/s', '' ),
	) ),
	'HG2' => array( 'Formerly NIJ Level 3A (IIIA)', array(
		array( '9mm', '124 gr FMJ RN', '1,470 ft/s', '' ),
		array( '44', '240 gr JHP', '1,430 ft/s', '' ),
	) ),
	'RF1' => array( 'Formerly Level III', array(
		array( 'm80', '149 gr FMJ Ball', '2,780 ft/s', '' ),
		array( 'msc', 'Mild steel core', '2,400 ft/s', '' ),
		array( 'm193', '56 gr Ball', '3,250 ft/s', '' ),
	) ),
	'RF2' => array( 'New in 0101.07', array(
		array( 'm80', '149 gr FMJ Ball', '2,780 ft/s', '' ),
		array( 'msc', 'Mild steel core', '2,400 ft/s', '' ),
		array( 'm193', '56 gr Ball', '3,250 ft/s', '' ),
		array( 'm855', '61.8 gr, green tip', '3,115 ft/s', 'Added in RF2' ),
	) ),
	'RF3' => array( 'Formerly Level IV', array(
		array( 'm2ap', '165.7 gr AP, black tip', '2,880 ft/s', '' ),
	) ),
);

if ( ! function_exists( 'j5nij_round_svg' ) ) {
	/** One cartridge, standing tip up, at $s px per mm. Returns an inline SVG. */
	function j5nij_round_svg( $c, $s = 2.3 ) {
		static $n = 0; $n++;
		$wmm = max( $c['head'], $c['body'] ) + 1; $W = round( $wmm * $s, 1 ); $H = round( $c['oal'] * $s + 2, 1 );
		$cx = $W / 2;
		$X = function ( $r ) use ( $cx, $s ) { return round( $cx + $r * $s, 2 ); };
		$Y = function ( $h ) use ( $H, $s ) { return round( $H - 1 - $h * $s, 2 ); };
		/* case outline, right side from the base up, as [half-width mm, height mm] */
		$hd = $c['head'] / 2; $bd = $c['body'] / 2;
		if ( 'rimmed' === $c['rim'] ) {
			$pts = array( array( $hd, 0 ), array( $hd, 1.4 ), array( $bd, 1.6 ) );
		} else {
			$g = $hd * 0.82;
			$pts = array( array( $hd, 0 ), array( $hd, 1.2 ), array( $g, 1.5 ), array( $g, 2.2 ), array( $bd, 3.0 ) );
		}
		if ( isset( $c['sh_d'] ) ) {
			$pts[] = array( $c['sh_d'] / 2, $c['sh_h'] );
			$pts[] = array( $c['neck'] / 2, $c['sh_h'] + ( $c['sh_d'] - $c['neck'] ) * 0.75 );
			$pts[] = array( $c['neck'] / 2, $c['case'] );
		} else {
			$pts[] = array( $c['mouth'] / 2, $c['case'] );
		}
		$right = array(); $left = array();
		foreach ( $pts as $p ) { $right[] = $X( $p[0] ) . ',' . $Y( $p[1] ); $left[] = $X( -$p[0] ) . ',' . $Y( $p[1] ); }
		$case_d = 'M' . implode( ' L', $right ) . ' L' . implode( ' L', array_reverse( $left ) ) . ' Z';

		/* bullet */
		$b = $c['bul'] / 2; $m = $c['case'] - 0.2; $t = $c['oal']; $L = $t - $m;
		switch ( $c['bullet'] ) {
			case 'spitzer':
				$h0 = $m + $L * 0.32;
				$bul_d = sprintf( 'M%s,%s L%s,%s C%s,%s %s,%s %s,%s C%s,%s %s,%s %s,%s L%s,%s Z',
					$X( -$b ), $Y( $m ), $X( -$b ), $Y( $h0 ),
					$X( -$b ), $Y( $h0 + ( $t - $h0 ) * 0.5 ), $X( -$b * 0.28 ), $Y( $t - $L * 0.06 ), $X( 0 ), $Y( $t ),
					$X( $b * 0.28 ), $Y( $t - $L * 0.06 ), $X( $b ), $Y( $h0 + ( $t - $h0 ) * 0.5 ), $X( $b ), $Y( $h0 ),
					$X( $b ), $Y( $m ) );
				break;
			case 'jhp':
				$h0 = $m + $L * 0.3; $f = $b * 0.62;
				$bul_d = sprintf( 'M%s,%s L%s,%s C%s,%s %s,%s %s,%s L%s,%s C%s,%s %s,%s %s,%s L%s,%s Z',
					$X( -$b ), $Y( $m ), $X( -$b ), $Y( $h0 ),
					$X( -$b ), $Y( $t - $L * 0.15 ), $X( -$f * 1.15 ), $Y( $t ), $X( -$f ), $Y( $t ),
					$X( $f ), $Y( $t ),
					$X( $f * 1.15 ), $Y( $t ), $X( $b ), $Y( $t - $L * 0.15 ), $X( $b ), $Y( $h0 ),
					$X( $b ), $Y( $m ) );
				break;
			default: /* rn, jsp */
				$h0 = $m + $L * 0.22;
				$bul_d = sprintf( 'M%s,%s L%s,%s C%s,%s %s,%s %s,%s C%s,%s %s,%s %s,%s L%s,%s Z',
					$X( -$b ), $Y( $m ), $X( -$b ), $Y( $h0 ),
					$X( -$b ), $Y( $t - $L * 0.1 ), $X( -$b * 0.5 ), $Y( $t ), $X( 0 ), $Y( $t ),
					$X( $b * 0.5 ), $Y( $t ), $X( $b ), $Y( $t - $L * 0.1 ), $X( $b ), $Y( $h0 ),
					$X( $b ), $Y( $m ) );
		}

		$id = 'j5nij-c' . $n;
		$out  = '<svg class="j5nij-cart" width="' . $W . '" height="' . $H . '" viewBox="0 0 ' . $W . ' ' . $H . '" role="img" aria-label="' . esc_attr( $c['name'] ) . ' cartridge, drawn to scale">';
		$out .= '<defs><clipPath id="' . $id . '"><path d="' . $bul_d . '"/></clipPath></defs>';
		$out .= '<path d="' . $bul_d . '" fill="url(#j5nij-g-copper)"/>';
		if ( 'jsp' === $c['bullet'] ) { /* exposed lead nose */
			$out .= '<rect clip-path="url(#' . $id . ')" x="0" y="0" width="' . $W . '" height="' . $Y( $m + $L * 0.45 ) . '" fill="url(#j5nij-g-lead)"/>';
		}
		if ( 'jhp' === $c['bullet'] ) { /* hollow point cavity */
			$out .= '<path d="M' . $X( -$b * 0.32 ) . ',' . $Y( $t ) . ' L' . $X( 0 ) . ',' . $Y( $t - 2.2 ) . ' L' . $X( $b * 0.32 ) . ',' . $Y( $t ) . ' Z" fill="#1a0d06"/>';
		}
		if ( $c['tip'] ) { /* painted tip */
			$out .= '<rect clip-path="url(#' . $id . ')" x="0" y="0" width="' . $W . '" height="' . $Y( $t - 6 ) . '" fill="' . esc_attr( $c['tip'] ) . '" opacity=".88"/>';
		}
		$out .= '<path d="' . $bul_d . '" fill="none" stroke="rgba(255,255,255,.22)" stroke-width=".7"/>'; /* edge so dark tips read on the dark page */
		$out .= '<path d="' . $case_d . '" fill="url(#j5nij-g-' . ( 'steel' === $c['mat'] ? 'steel' : 'brass' ) . ')"/>';
		$out .= '<rect x="' . $X( -$hd ) . '" y="' . $Y( 0.35 ) . '" width="' . round( $hd * 2 * $s, 2 ) . '" height="' . round( 0.35 * $s, 2 ) . '" fill="rgba(0,0,0,.35)"/>';
		$out .= '</svg>';
		return $out;
	}
}

if ( ! function_exists( 'j5nij_round_art' ) ) {
	/** Photo when the round has one, otherwise the to-scale drawing. Same 2.3 px/mm scale either way. */
	function j5nij_round_art( $c, $s = 2.3 ) {
		if ( empty( $c['img'] ) ) return j5nij_round_svg( $c, $s );
		list( $stem, $iw, $ih ) = $c['img'];
		$h = (int) round( $c['oal'] * $s ); $w = (int) max( 1, round( $h * $iw / $ih ) );
		$base = get_stylesheet_directory_uri() . '/assets/img/nij/' . $stem;
		return '<picture><source srcset="' . esc_url( $base . '.webp' ) . '" type="image/webp"><img class="j5nij-cart" src="' . esc_url( $base . '.png' ) . '" width="' . $w . '" height="' . $h . '" alt="' . esc_attr( $c['name'] ) . ' test round" loading="lazy" decoding="async"></picture>';
	}
}

if ( ! function_exists( 'j5nij_level_card' ) ) {
	/** A level card: name, what it replaced, and its test rounds standing on a shelf. */
	function j5nij_level_card( $lvl, $data, $carts, $art = 0 ) {
		$is_new = ( 'RF2' === $lvl );
		echo '<div class="j5nij-lc' . ( $is_new ? ' is-new' : '' ) . '">';
		echo '<div class="j5nij-lc__top"><b>' . esc_html( $lvl ) . '</b><span>' . esc_html( $data[0] ) . '</span></div>';
		if ( ! $art ) {
			foreach ( $data[1] as $r ) { $art = max( $art, $carts[ $r[0] ]['oal'] ); }
		}
		echo '<ul class="j5nij-shelf" style="--n:' . count( $data[1] ) . ';--art:' . ceil( $art * 2.3 + 4 ) . 'px">';
		foreach ( $data[1] as $r ) {
			$c = $carts[ $r[0] ];
			echo '<li' . ( $r[3] ? ' class="is-added"' : '' ) . '>';
			echo '<span class="j5nij-shelf__art">' . j5nij_round_art( $c ) . '</span>';
			echo '<b>' . esc_html( $c['name'] ) . '</b>';
			echo '<small>' . esc_html( $r[1] ) . '</small>';
			echo '<i>' . esc_html( $r[2] ) . '</i>';
			if ( $r[3] ) echo '<em>' . esc_html( $r[3] ) . '</em>';
			echo '</li>';
		}
		echo '</ul></div>';
	}
}

add_action( 'wp_enqueue_scripts', function () {
	$f = get_stylesheet_directory() . '/assets/css/j5-nij.css';
	wp_enqueue_style( 'j5-nij', get_stylesheet_directory_uri() . '/assets/css/j5-nij.css', array(), file_exists( $f ) ? (string) filemtime( $f ) : null );
} );

add_action( 'wp_head', function () use ( $j5n_faq ) {
	$items = array();
	foreach ( $j5n_faq as $qa ) {
		$items[] = array( '@type' => 'Question', 'name' => $qa[0], 'acceptedAnswer' => array( '@type' => 'Answer', 'text' => $qa[1] ) );
	}
	echo '<script type="application/ld+json">' . wp_json_encode( array( '@context' => 'https://schema.org', '@type' => 'FAQPage', 'mainEntity' => $items ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . '</script>' . "\n";
}, 40 );

$j5n_arrow = '<svg class="j5nij-arw" viewBox="0 0 34 14" aria-hidden="true"><path d="M1 7h28M23 1l7 6-7 6" fill="none" stroke="currentColor" stroke-width="2"/></svg>';
$j5n_yes   = '<span class="j5nij-yes" role="img" aria-label="Tested">&#10003;</span>';
$j5n_no    = '<span class="j5nij-no" role="img" aria-label="Not tested">&ndash;</span>';

get_header();
?>
<div id="primary" class="site-main j5nij"><?php /* header.php already opens the page main element; only one per page */ ?>
	<svg width="0" height="0" style="position:absolute" aria-hidden="true" focusable="false"><defs>
		<linearGradient id="j5nij-g-brass" x1="0" x2="1"><stop offset="0" stop-color="#5a4218"/><stop offset=".3" stop-color="#e9c97c"/><stop offset=".55" stop-color="#c49a48"/><stop offset="1" stop-color="#4e3914"/></linearGradient>
		<linearGradient id="j5nij-g-steel" x1="0" x2="1"><stop offset="0" stop-color="#2e302a"/><stop offset=".3" stop-color="#8f937c"/><stop offset=".55" stop-color="#62664f"/><stop offset="1" stop-color="#26281f"/></linearGradient>
		<linearGradient id="j5nij-g-copper" x1="0" x2="1"><stop offset="0" stop-color="#4a2210"/><stop offset=".3" stop-color="#e0965f"/><stop offset=".55" stop-color="#a8582f"/><stop offset="1" stop-color="#3e1c0c"/></linearGradient>
		<linearGradient id="j5nij-g-lead" x1="0" x2="1"><stop offset="0" stop-color="#3c3f44"/><stop offset=".35" stop-color="#c2c5ca"/><stop offset=".6" stop-color="#7d8086"/><stop offset="1" stop-color="#34373b"/></linearGradient>
	</defs></svg>

	<!-- HERO -->
	<header class="j5nij-hero">
		<div class="j5nij-wrap">
			<p class="j5nij-eyebrow">NIJ Body Armor Guide</p>
			<h1 class="j5nij-h1">NIJ Certified Body Armor: <span>0101.06 vs 0101.07</span></h1>
			<p class="j5nij-lead">Level IIIA is becoming HG2. Level III is becoming RF1. There is a new level called RF2, and sellers are using terms like "0101.07 ready" that don't mean what they sound like. Here's what changed, what it means for the armor you have now, and how to check that the armor you buy is really on the NIJ list.</p>
			<div class="j5nij-ctas">
				<a class="j5nij-btn j5nij-btn--red" href="<?php echo esc_url( $j5n['shop'] ); ?>">Shop Body Armor</a>
				<a class="j5nij-btn j5nij-btn--ghost" href="<?php echo esc_url( $j5n['compare'] ); ?>">Compare Plates &rarr;</a>
			</div>
			<ul class="j5nij-points" aria-label="At a glance">
				<li><b>HG1 and HG2</b><span>New names for Level II and IIIA</span></li>
				<li><b>RF1, RF2, RF3</b><span>Three rifle levels, one of them new</span></li>
				<li><b>Both Lists Count</b><span>0101.06 stays active through at least 2029</span></li>
				<li><b>Updated <?php echo esc_html( $j5n_updated ); ?></b><span>Rounds and speeds from NIJ 0123.00</span></li>
			</ul>
		</div>
	</header>

	<div class="j5nij-wrap j5nij-body">

		<!-- LEVEL MAP -->
		<section class="j5nij-sec" id="levels">
			<h2 class="j5nij-h2">Old NIJ Levels vs New NIJ Levels</h2>
			<p>NIJ renamed every level so you can tell at a glance what the armor is rated for. HG stands for handgun and RF stands for rifle.</p>
			<figure class="j5nij-map" aria-label="How NIJ 0101.06 levels carry over to NIJ 0101.07">
				<div class="j5nij-map__top"><span>NIJ 0101.06 (Old)</span><span></span><span>NIJ 0101.07 (New)</span></div>
				<?php foreach ( $j5n_map as $m ) : ?>
					<div class="j5nij-map__row is-<?php echo esc_attr( $m[4] ); ?>">
						<span class="j5nij-lvl j5nij-lvl--old"><b><?php echo esc_html( $m[0] ); ?></b><small><?php echo esc_html( $m[1] ); ?></small></span>
						<?php echo $j5n_arrow; // static SVG ?>
						<span class="j5nij-lvl j5nij-lvl--new"><b><?php echo esc_html( $m[2] ); ?></b><small><?php echo esc_html( $m[3] ); ?></small></span>
					</div>
				<?php endforeach; ?>
				<figcaption>Gold marks the level that is new in 0101.07. Level IIA was dropped with no replacement.</figcaption>
			</figure>
		</section>

		<!-- COMPARISON TABLE -->
		<section class="j5nij-sec" id="comparison">
			<h2 class="j5nij-h2">NIJ 0101.06 vs 0101.07 Comparison</h2>
			<p>NIJ Standard 0101.07 was released in November 2023, the first update to the ballistic standard since 2008. It's more than a rename.</p>
			<table class="j5nij-cmp">
				<thead><tr><th scope="col">Topic</th><th scope="col">NIJ 0101.06</th><th scope="col">NIJ 0101.07</th></tr></thead>
				<tbody>
				<?php foreach ( $j5n_compare as $c ) : ?>
					<tr>
						<th scope="row"><?php echo esc_html( $c[0] ); ?></th>
						<td data-label="NIJ 0101.06"><?php echo esc_html( $c[1] ); ?></td>
						<td data-label="NIJ 0101.07" class="is-new"><?php echo esc_html( $c[2] ); ?></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		</section>

		<!-- CERTIFIED / COMPLIANT / TESTED -->
		<section class="j5nij-sec" id="certified">
			<h2 class="j5nij-h2">What "NIJ Certified" Really Means</h2>
			<p>Most people shop for "NIJ certified body armor." Three claims get mixed up all the time, and only one of them means the armor is on the NIJ list:</p>
			<div class="j5nij-claims">
				<div class="j5nij-claim is-cert"><b>NIJ Certified</b><span>The model is on the NIJ Compliant Products List for that standard.</span></div>
				<div class="j5nij-claim"><b>NIJ Compliant</b><span>The maker says it meets the standard. It is not on the NIJ list.</span></div>
				<div class="j5nij-claim"><b>Tested to NIJ</b><span>The maker tested it against the standard's rounds.</span></div>
			</div>
			<p>Why the confusion? NIJ's list is called the Compliant Products List, so "compliant" gets used both for listed armor and for armor that was never submitted. That's why we only call a model certified when it's on the list. On our product pages, only those models carry the NIJ Certified badge.</p>
			<ul class="j5nij-list">
				<li><b>The program is voluntary.</b> Manufacturers choose to submit their models to the NIJ Compliance Testing Program. Armor that was never submitted isn't on the list, whatever the marketing says.</li>
				<li><b>It's by model, not by brand.</b> One plate from a manufacturer can be listed while another isn't.</li>
				<li><b>It doesn't end at the first test.</b> Listed models go through Follow-up Inspection and Testing, so NIJ keeps checking production armor.</li>
				<li><b>NIJ only covers body armor.</b> NIJ has never tested or certified ballistic backpacks, blankets or briefcases.</li>
			</ul>
		</section>

		<!-- HANDGUN LEVELS -->
		<section class="j5nij-sec" id="handgun-levels">
			<h2 class="j5nij-h2">NIJ Handgun Levels: HG1 and HG2</h2>
			<div class="j5nij-lcs j5nij-lcs--hg">
				<?php foreach ( array( 'HG1', 'HG2' ) as $lvl ) j5nij_level_card( $lvl, $j5n_levels[ $lvl ], $j5n_carts, 40.9 ); /* tallest handgun round: .44 Mag, so shelves line up */ ?>
			</div>
			<p class="j5nij-note">Test rounds shown to scale by overall length.</p>
			<p>HG2 is the highest handgun level and what most patrol officers wear. One change from Level IIIA: the old .357 SIG test round was replaced with a faster 9mm. HG2 is still handgun armor and isn't rated for rifle rounds.</p>
		</section>

		<!-- RIFLE LEVELS -->
		<section class="j5nij-sec" id="rifle-levels">
			<h2 class="j5nij-h2">NIJ Rifle Levels: RF1, RF2 and RF3</h2>
			<p>This is the biggest change between the two standards. Under 0101.06, a Level III plate only had to stop one round. Here is what each rifle level is tested against now.</p>
			<div class="j5nij-lcs j5nij-lcs--rf">
				<?php foreach ( array( 'RF1', 'RF2', 'RF3' ) as $lvl ) j5nij_level_card( $lvl, $j5n_levels[ $lvl ], $j5n_carts, 84.8 ); /* tallest rifle round: .30-06, so shelves line up */ ?>
			</div>
			<p class="j5nij-note">Shown at the same scale as the handgun rounds. The M855 green tip and M2 AP black tip are how these rounds are marked.</p>
			<h3 class="j5nij-h3">Old Level III vs the New Rifle Levels</h3>
			<figure class="j5nij-fig">
				<table class="j5nij-ladder">
					<colgroup><col class="c1"><col><col><col><col></colgroup>
					<thead><tr><th scope="col">Test Round</th><th scope="col">Level III <small>(.06)</small></th><th scope="col">RF1</th><th scope="col" class="is-rf2">RF2</th><th scope="col">RF3</th></tr></thead>
					<tbody>
					<?php foreach ( $j5n_rifle as $r ) : ?>
						<tr>
							<th scope="row"><?php echo esc_html( $r[0] ); ?><small><?php echo esc_html( $r[1] ); ?></small></th>
							<td><?php echo $r[2] ? $j5n_yes : $j5n_no; ?></td>
							<td><?php echo $r[3] ? $j5n_yes : $j5n_no; ?></td>
							<td class="is-rf2"><?php echo $r[4] ? $j5n_yes : $j5n_no; ?></td>
							<td><?php echo $r[5] ? $j5n_yes : $j5n_no; ?></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
				<figcaption>Speeds are NIJ 0123.00 reference velocities. Old Level IV was tested with the same .30-06 M2 AP round as RF3.</figcaption>
			</figure>

			<h3 class="j5nij-h3">NIJ RF1 (Formerly NIJ Level 3 / Level III)</h3>
			<p>RF1 keeps the 7.62x51mm M80 round from Level III and adds 7.62x39mm mild steel core (the common AK round) and fast 5.56mm M193. Some plates sold as Level III over the years were never designed for those two threats. RF1 closes that gap.</p>

			<h3 class="j5nij-h3">NIJ RF2 (New)</h3>
			<p>RF2 includes every RF1 round plus 5.56mm M855 "green tip," a widely available steel penetrator round. For years manufacturers covered it with "Level III+" plates, tested at certified labs against M855 and other threats they chose. Plus ratings were never NIJ levels, though, so which extra rounds a plate was tested against varied from maker to maker. RF2 makes M855 part of an official NIJ level, and for many patrol plate programs it's likely to become the practical balance between weight and protection.</p>

			<h3 class="j5nij-h3">NIJ RF3 (Formerly NIJ Level 4 / Level IV)</h3>
			<p>RF3 is the top rifle level, tested against .30-06 M2 armor piercing. These plates are usually the heaviest option and common for SWAT, entry teams and other high risk roles. NIJ's RF3 test uses only the M2 AP round, so if you need protection against the RF1 and RF2 rounds too, check the manufacturer's spec sheet or <a href="<?php echo esc_url( $j5n['compare'] ); ?>">compare plates side by side</a>.</p>
		</section>

		<!-- TIMELINE -->
		<section class="j5nij-sec" id="transition">
			<h2 class="j5nij-h2">Where the Transition Stands Today</h2>
			<ol class="j5nij-tl">
				<li><b>November 2023</b><span>NIJ 0101.07 and NIJ 0123.00 published.</span></li>
				<li><b>January 5, 2024</b><span>NIJ stops accepting new armor models for 0101.06 testing.</span></li>
				<li><b>2024 to 2025</b><span>Hard armor, then soft armor, begins testing to 0101.07.</span></li>
				<li><b>2026</b><span>The first 0101.07 Compliant Products List is published.</span></li>
				<li class="is-end"><b>Through at Least 2029</b><span>The 0101.06 Compliant Products List stays active.</span></li>
			</ol>
			<p><b>Bottom line:</b> both lists count right now. Armor on the active 0101.06 list is still NIJ certified, and new models keep being added to the 0101.07 list.</p>
			<p>One thing to watch for: some sellers call armor "0101.07 ready." If a model isn't on the 0101.07 list yet, it isn't 0101.07 certified, whatever the label says.</p>
		</section>

		<!-- REPLACE? -->
		<section class="j5nij-sec" id="replace">
			<h2 class="j5nij-h2">Do You Need to Replace Your 0101.06 Armor?</h2>
			<p>Not because of the new standard. If your vest or plates are a model on the active 0101.06 list, they're still certified armor, and the new standard doesn't make them unsafe. Certification belongs to the model, though, not your individual armor. Once your armor is past the manufacturer's ballistic warranty, the maker no longer stands behind its performance, and most recommend replacing it.</p>
			<p>What should drive replacement is the same as always: warranty and service life, damage, fit, and any NIJ safety notice on your specific model. When it's time to buy, look at 0101.07 listed models, especially for rifle plates, where RF1 and RF2 are tested against more threats than old Level III.</p>
		</section>

		<!-- BVP -->
		<section class="j5nij-sec j5nij-sec--callout" id="bvp">
			<h2 class="j5nij-h2">Buying With BVP Grant Funds</h2>
			<p>If your agency uses the Bulletproof Vest Partnership (BVP) program, armor bought with BVP funds must:</p>
			<ul class="j5nij-list">
				<li>Be on the NIJ Compliant Products List as of the date it was ordered</li>
				<li>Be uniquely fitted to the officer</li>
				<li>Be made in the United States</li>
			</ul>
			<p>Agencies also need a written mandatory wear policy for uniformed patrol officers. BVP reimburses up to 50 percent of the cost of eligible armor. Both 0101.06 and 0101.07 listed vests have been eligible during the transition. Always check the current year's BVP guidance before ordering.</p>
		</section>

		<!-- VERIFY -->
		<section class="j5nij-sec" id="check-the-list">
			<h2 class="j5nij-h2">How to Check the NIJ Certification List</h2>
			<ol class="j5nij-steps">
				<li><span class="n">1</span><span>Get the exact <b>model number</b> from the quote and the armor label, not just the product name.</span></li>
				<li><span class="n">2</span><span>Open the <a href="<?php echo esc_url( $j5n['cpl'] ); ?>" target="_blank" rel="noopener">NIJ Compliant Products Lists</a> on the CJTTEC site and choose the ballistic armor list for the right standard.</span></li>
				<li><span class="n">3</span><span>Confirm the model, the manufacturer and the protection level all match what you're being sold.</span></li>
				<li><span class="n">4</span><span>Check NIJ's Advisory and Safety Notices for that model.</span></li>
				<li><span class="n">5</span><span>For larger purchases, ask the seller for the model's Notice of Compliance.</span></li>
			</ol>
		</section>

		<!-- J5 TRACKING -->
		<section class="j5nij-sec" id="tracking">
			<h2 class="j5nij-h2">How We Track the Armor We Sell</h2>
			<p>When NIJ pulls a model from the list, the people wearing it need to know. Armor bought from resellers, surplus or marketplaces may be old, damaged or a delisted model, and there's no record tying it to the person wearing it if a recall comes.</p>
			<p>That's why we built an armor tracking system. We're an authorized distributor, so our armor comes direct from the manufacturer, and every plate is scanned when it reaches us: maker, model, cut, size, lot, serial number, manufacture date and warranty. Each order comes with a disposition listing the lot and serial numbers of your plates, so if your model ever gets an NIJ advisory or recall, we can reach the people actually wearing it.</p>
			<p><a href="<?php echo esc_url( $j5n['tracking'] ); ?>">See how armor tracking works</a> or read <a href="<?php echo esc_url( $j5n['why'] ); ?>">why buy armor from J5</a>.</p>
		</section>

		<!-- FAQ -->
		<section class="j5nij-sec" id="questions">
			<h2 class="j5nij-h2">Common Questions</h2>
			<div class="j5nij-faq">
				<?php foreach ( $j5n_faq as $qa ) : ?>
					<details class="j5nij-faq__item">
						<summary><h3><?php echo esc_html( $qa[0] ); ?></h3></summary>
						<p><?php echo esc_html( $qa[1] ); ?></p>
					</details>
				<?php endforeach; ?>
			</div>
		</section>
	</div>

	<!-- CTA -->
	<section class="j5nij-cta">
		<div class="j5nij-wrap j5nij-cta__inner">
			<div>
				<h2 class="j5nij-h2">Questions About NIJ Levels?</h2>
				<p>Ask us which plates are on the 0101.07 list, or how to buy with BVP funds. Email <a href="mailto:<?php echo esc_attr( $j5n['email'] ); ?>"><?php echo esc_html( $j5n['email'] ); ?></a> or call.</p>
			</div>
			<div class="j5nij-ctas">
				<a class="j5nij-btn j5nij-btn--red" href="<?php echo esc_url( $j5n['shop'] ); ?>">Shop Body Armor</a>
				<a class="j5nij-btn j5nij-btn--ghost" href="tel:<?php echo esc_attr( $j5n['tel'] ); ?>"><?php echo esc_html( $j5n['phone'] ); ?></a>
			</div>
		</div>
	</section>

</div>
<?php
get_footer();
