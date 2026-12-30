<?php
/**
 * Links to the Armor Comparison Tool from the rest of the site
 * -----------------------------------------------------------
 *   j5_armor_compare_url( $hash )        tool URL ('' while the page isn't published)
 *   j5_home_compare_feature()            home page section (template-j5-home.php, after Shop by Category)
 *   j5_compare_product_link( $product )  "Compare this plate" callout at the end of a plate's Ballistics tab;
 *                                        the link pre-adds this plate in the tool (j5_compare_listing_key)
 *   the_content filter                   callout in the HESCO plates guide and the NIJ levels article,
 *                                        placed before their "Common questions" section
 *
 * Page 97935 = the tool page (slug armor-comparison). Post 11262 = HESCO plates guide.
 *
 * @package j5-theme
 */

if ( ! defined( 'ABSPATH' ) ) exit;

if ( ! defined( 'J5_COMPARE_PAGE_ID' ) ) define( 'J5_COMPARE_PAGE_ID', 97935 );
if ( ! defined( 'J5_HESCO_GUIDE_ID' ) )  define( 'J5_HESCO_GUIDE_ID', 11262 );

function j5_armor_compare_url( $hash = '' ) {
	$id = (int) apply_filters( 'j5_compare_page_id', J5_COMPARE_PAGE_ID );
	if ( ! $id || 'publish' !== get_post_status( $id ) ) return '';
	return get_permalink( $id ) . ( $hash ? '#' . ltrim( $hash, '#' ) : '' );
}

/** Published URL of the NIJ levels article (newest published post with "NIJ" in its title), cached for a day. */
function j5_nij_article_url() {
	$url = get_transient( 'j5_nij_article_url' );
	if ( false === $url ) {
		$url = '';
		$q = get_posts( array( 'post_type' => 'post', 'post_status' => 'publish', 's' => 'NIJ', 'posts_per_page' => 10, 'orderby' => 'date', 'order' => 'DESC', 'no_found_rows' => true ) );
		foreach ( $q as $p ) if ( false !== stripos( $p->post_title, 'NIJ' ) ) { $url = get_permalink( $p ); break; }
		set_transient( 'j5_nij_article_url', $url, DAY_IN_SECONDS );
	}
	return (string) apply_filters( 'j5_nij_article_url', $url );
}

/** Up to four Level IV plate listings for the home preview: featured makers first, one row per listing. */
function j5_home_compare_preview_rows() {
	if ( ! function_exists( 'j5_armor_ref_feed' ) ) return array();
	$feed = j5_armor_ref_feed( 'plate' );
	if ( ! $feed || empty( $feed['models'] ) ) return array();
	$featured = function_exists( 'j5_armor_ref_featured_makers' ) ? j5_armor_ref_featured_makers( 'plate' ) : array();
	$fams = array();
	foreach ( $feed['models'] as $m ) {
		$s = isset( $m['specs'] ) && is_array( $m['specs'] ) ? $m['specs'] : array();
		if ( 'IV' !== strtoupper( trim( (string) ( $s['level'] ?? '' ) ) ) ) continue;
		$k = function_exists( 'j5_armor_ref_fam_key' ) ? j5_armor_ref_fam_key( $m ) : $m['slug'];
		if ( ! isset( $fams[ $k ] ) ) $fams[ $k ] = array( 'name' => ! empty( $m['family'] ) ? $m['family'] : $m['model'], 'maker' => $m['manufacturer'], 'std' => (string) ( $s['standard'] ?? '' ), 'cert' => false, 'w' => array() );
		if ( ! empty( $s['nij_certified'] ) && ( true === $s['nij_certified'] || preg_match( '/^(yes|true|1)$/i', (string) $s['nij_certified'] ) ) ) $fams[ $k ]['cert'] = true;
		if ( isset( $s['weight_lb'] ) && is_numeric( $s['weight_lb'] ) ) $fams[ $k ]['w'][] = (float) $s['weight_lb'];
	}
	$rank = function ( $maker ) use ( $featured ) { foreach ( $featured as $i => $f ) if ( '' !== $f && false !== stripos( $maker, $f ) ) return $i; return 99; };
	uasort( $fams, function ( $a, $b ) use ( $rank ) { $r = $rank( $a['maker'] ) - $rank( $b['maker'] ); return $r ? $r : ( $b['cert'] - $a['cert'] ); } );
	$out = array();
	foreach ( $fams as $f ) {
		if ( ! $f['w'] ) continue;
		$lo = min( $f['w'] ); $hi = max( $f['w'] );
		$fmt = function ( $n ) { return rtrim( rtrim( number_format( $n, 2, '.', '' ), '0' ), '.' ); };
		$out[] = array( 'name' => $f['name'], 'maker' => $f['maker'], 'std' => trim( $f['std'] . ( $f['cert'] ? ' · Certified' : '' ), ' ·' ), 'w' => ( $lo === $hi ? $fmt( $lo ) : $fmt( $lo ) . '–' . $fmt( $hi ) ) . ' lb' );
		if ( count( $out ) >= 4 ) break;
	}
	return $out;
}

function j5_home_compare_feature() {
	$url = j5_armor_compare_url();
	if ( '' === $url ) return;
	$rows  = j5_home_compare_preview_rows();
	$guide = 'publish' === get_post_status( J5_HESCO_GUIDE_ID ) ? get_permalink( J5_HESCO_GUIDE_ID ) : '';
	$nij   = j5_nij_article_url();
	$check = '<span class="j5-hc-chk" aria-hidden="true"><svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><path d="M5 12l5 5 9-10"/></svg></span>';
	?>
	<!-- === J5-HOME-COMPARE-START === -->
	<section class="j5-block j5-block-alt j5-home-compare" aria-labelledby="j5-home-compare-t">
		<div class="j5-container j5-home-compare__grid">
			<div class="j5-home-compare__copy">
				<h2 id="j5-home-compare-t" class="j5-block-title">Compare Armor, <span class="accent">Side by Side.</span></h2>
				<p class="j5-home-compare__desc">A resource for anyone buying armor, not a sales pitch. We compiled the specs straight from each manufacturer's spec sheet, including many brands we don't sell. Filter by threat level, NIJ certification, cut and weight, open any plate to see its spec sheet, then line them up and compare up to six at a time.</p>
				<ul class="j5-home-compare__list">
					<li><?php echo $check; ?>Hesco, HighCom, RMA, LTC, USI, Safariland and many more</li>
					<li><?php echo $check; ?>NIJ certification checked against the NIJ Compliant Products List (CPL)</li>
					<li><?php echo $check; ?>Flags comparisons of unequal products, but allows comparison regardless</li>
					<li><?php echo $check; ?>See each manufacturer's spec sheet. If we don't have the sheet, the plate isn't in this tool</li>
				</ul>
				<div class="j5-home-compare__ctas">
					<a href="<?php echo esc_url( $url ); ?>" class="j5-btn j5-btn-primary">Compare Plates <span class="arrow">&rarr;</span></a>
					<?php if ( $guide ) : ?><a href="<?php echo esc_url( $guide ); ?>" class="j5-btn j5-btn-ghost">HESCO Plates Guide</a><?php endif; ?>
				</div>
				<p class="j5-home-compare__note">Plates are live. Helmets, soft armor and ballistic shields are coming soon.<?php if ( $nij ) : ?> <a href="<?php echo esc_url( $nij ); ?>">What NIJ levels mean</a><?php endif; ?></p>
			</div>
			<?php if ( $rows ) : ?>
			<a class="j5-home-compare__preview" href="<?php echo esc_url( $url ); ?>" aria-label="Open the armor comparison tool">
				<span class="j5-home-compare__bar" aria-hidden="true"><i></i><i></i><i></i><span><?php echo esc_html( preg_replace( '#^https?://(www\.)?#', '', untrailingslashit( $url ) ) ); ?></span></span>
				<span class="j5-home-compare__body" aria-hidden="true">
					<span class="j5-home-compare__lv">Level IV <small>Full-size plates</small></span>
					<?php foreach ( $rows as $i => $r ) : ?>
						<span class="j5-home-compare__row">
							<span class="j5-home-compare__m"><b><?php echo esc_html( $r['name'] ); ?></b><em><?php echo esc_html( $r['maker'] ); ?></em></span>
							<span class="j5-home-compare__kv"><em>Standard</em><?php echo esc_html( $r['std'] ); ?></span>
							<span class="j5-home-compare__kv"><em>Weight</em><b><?php echo esc_html( $r['w'] ); ?></b></span>
							<span class="j5-home-compare__pill<?php echo 0 === $i ? ' is-on' : ''; ?>"><?php echo 0 === $i ? '&#10003; Comparing' : '+ Compare'; ?></span>
						</span>
					<?php endforeach; ?>
				</span>
			</a>
			<?php endif; ?>
		</div>
	</section>
	<!-- === J5-HOME-COMPARE-END === -->
	<?php
}

/** True when the product is a plate (any product category with "plate" in its name or slug). */
function j5_product_is_plate( $product ) {
	$product = $product instanceof WC_Product ? $product : wc_get_product( $product );
	if ( ! $product ) return false;
	$id    = $product->get_parent_id() ? $product->get_parent_id() : $product->get_id();
	$terms = get_the_terms( $id, 'product_cat' );
	if ( ! $terms || is_wp_error( $terms ) ) return false;
	foreach ( $terms as $t ) if ( false !== stripos( $t->slug . ' ' . $t->name, 'plate' ) ) return true;
	return false;
}

function j5_compare_callout( $title, $text, $url, $cta ) {
	return '<aside class="j5-cmp-callout"><div class="j5-cmp-callout__t">' . esc_html( $title ) . '</div><p>' . esc_html( $text ) . '</p><a class="j5-cmp-callout__a" href="' . esc_url( $url ) . '">' . esc_html( $cta ) . ' <span aria-hidden="true">&rarr;</span></a></aside>';
}

/**
 * Tool listing key (the row's data-fam) for a product, from the plate feed's
 * wc_product_url. '' when no model in the feed links to this product.
 */
function j5_compare_listing_key( $product, $category = 'plate' ) {
	$product = $product instanceof WC_Product ? $product : wc_get_product( $product );
	if ( ! $product || ! function_exists( 'j5_armor_ref_feed' ) || ! function_exists( 'j5_armor_ref_fam_key' ) ) return '';
	$id   = $product->get_parent_id() ? $product->get_parent_id() : $product->get_id();
	$path = function ( $u ) { $p = wp_parse_url( (string) $u, PHP_URL_PATH ); return strtolower( untrailingslashit( (string) $p ) ); };
	$mine = $path( get_permalink( $id ) );
	$feed = j5_armor_ref_feed( $category );
	if ( '' === $mine || ! $feed || empty( $feed['models'] ) ) return '';
	foreach ( $feed['models'] as $m ) {
		if ( ! empty( $m['wc_product_url'] ) && $path( $m['wc_product_url'] ) === $mine ) return j5_armor_ref_fam_key( $m );
	}
	return '';
}

/**
 * End of a plate's Ballistics tab. When the tool lists this plate, the link
 * carries #j5ac-plate/add/<listing key> and the tool adds it to the compare
 * picks on load (assets/js/j5-armor-compare.js J5-AC-ADD).
 */
function j5_compare_product_link( $product ) {
	if ( ! j5_product_is_plate( $product ) ) return '';
	$key = j5_compare_listing_key( $product );
	$url = j5_armor_compare_url( 'j5ac-plate' . ( '' !== $key ? '/add/' . rawurlencode( $key ) : '' ) );
	if ( '' === $url ) return '';
	return j5_compare_callout( 'Compare this plate with others', 'See how it stacks up against plates from other manufacturers: weight, coverage, sizes, certification and special threats, all from their spec sheets.', $url, 'Open the armor comparison tool' );
}

/** HESCO guide and NIJ article: callout before the "Common questions" H2 (or at the end). */
add_filter( 'the_content', function ( $html ) {
	if ( ! is_singular( 'post' ) || ! in_the_loop() || ! is_main_query() ) return $html;
	$url = j5_armor_compare_url( 'j5ac-plate' );
	if ( '' === $url ) return $html;
	$id  = get_the_ID();
	$nij = j5_nij_article_url();
	$is_nij = $nij && untrailingslashit( get_permalink( $id ) ) === untrailingslashit( $nij );
	if ( J5_HESCO_GUIDE_ID !== (int) $id && ! $is_nij ) return $html;
	$box = $is_nij
		? j5_compare_callout( 'See NIJ levels plate by plate', 'Our armor comparison tool lists plates by NIJ level and standard, shows which are on the NIJ Compliant Products List, and lines them up side by side.', $url, 'Compare plates by NIJ level' )
		: j5_compare_callout( 'Compare HESCO with other brands', 'Line up HESCO plates against HighCom, RMA, LTC, USI, Safariland and more, using each manufacturer\'s own spec sheet.', $url, 'Open the armor comparison tool' );
	if ( preg_match( '#<h2[^>]*>[^<]*question#i', $html, $m, PREG_OFFSET_CAPTURE ) ) return substr( $html, 0, $m[0][1] ) . $box . substr( $html, $m[0][1] );
	return $html . $box;
}, 20 );

/** Callout styles: posts use j5-single.css, products j5-shop.css; this small block covers both. */
add_action( 'wp_head', function () {
	if ( ! ( is_singular( 'post' ) || ( function_exists( 'is_product' ) && is_product() ) ) ) return;
	echo '<style id="j5-cmp-callout">.j5-cmp-callout{margin:28px 0;padding:18px 20px;border:1px solid #4a3e22;border-left:3px solid #d4a044;border-radius:6px;background:#17140c;color:#e6e3da;overflow-wrap:anywhere}.j5-cmp-callout__t{font-family:"Barlow Condensed",sans-serif;font-weight:700;font-size:17px;letter-spacing:.08em;text-transform:uppercase;color:#f0bc5a;margin:0 0 6px}.j5-cmp-callout p{margin:0 0 10px;font-size:15px;line-height:1.5;color:#e6e3da}.j5-cmp-callout__a,.j5-cmp-callout__a:visited{font-family:"Barlow Condensed",sans-serif;font-weight:700;font-size:14px;letter-spacing:.12em;text-transform:uppercase;color:#f0bc5a;text-decoration:underline;text-underline-offset:3px}.j5-cmp-callout__a:hover{color:#fff}</style>' . "\n";
}, 30 );

/**
 * Home page "Armor Resources" section (Eric, 12/30/2026). Sits where the Compare Armor feature
 * was and covers all four reference tools, the comparison tool included, under the same name as
 * the header menu item. j5_home_compare_feature() above is kept but no longer called by the home template.
 * Cards whose page is missing or unpublished are left out; with none, nothing prints.
 */
function j5_home_armor_resources() {
	$page = function ( $path ) {
		$p = get_page_by_path( $path );
		return ( $p && 'publish' === $p->post_status ) ? get_permalink( $p ) : '';
	};
	$hub   = $page( 'nij-check-tool' );
	$cards = array(
		array( 'NIJ List Lookup', 'See if a body armor model is on the NIJ Compliant Products List, and what NIJ says about it today.', 'Look Up A Model', $page( 'nij-check-tool/list-lookup' ) ),
		array( 'NIJ Notice Board', 'Every NIJ Advisory Notice and Safety Notice, newest first, each linked to NIJ.', 'Browse Notices', $page( 'nij-check-tool/notices' ) ),
		array( 'NIJ Armor Guide', 'What the NIJ levels and the 0101.06 and 0101.07 standards mean.', 'Read The Guide', $page( 'nij-certified-body-armor' ) ),
		array( 'Armor Comparison Tool', 'Plates side by side, with specs straight from each manufacturer\'s spec sheet.', 'Compare Plates', j5_armor_compare_url() ),
	);
	$cards = array_values( array_filter( $cards, function ( $c ) { return '' !== $c[3]; } ) );
	if ( ! $cards ) return;
	?>
	<!-- === J5-HOME-RESOURCES-START === -->
	<section class="j5-block j5-block-alt j5-home-compare j5-home-res" aria-labelledby="j5-home-res-t">
		<div class="j5-container j5-home-compare__grid">
			<div class="j5-home-compare__copy">
				<h2 id="j5-home-res-t" class="j5-block-title">Armor <span class="accent">Resources.</span></h2>
				<p class="j5-home-compare__desc">Free tools for anyone buying or issuing body armor, whether you buy from us or not. Check a model against the NIJ list, read NIJ's notices, learn what the levels mean and compare plates side by side.</p>
				<?php if ( $hub ) : ?>
				<div class="j5-home-compare__ctas">
					<a href="<?php echo esc_url( $hub ); ?>" class="j5-btn j5-btn-primary">Open The NIJ Check Tool <span class="arrow">&rarr;</span></a>
				</div>
				<?php endif; ?>
				<p class="j5-home-compare__note">Not affiliated with or endorsed by NIJ. Data from the NIJ Compliant Products List and NIJ notices.</p>
			</div>
			<div class="j5-home-res__cards">
				<?php foreach ( $cards as $c ) : ?>
					<a class="j5-home-res__card" href="<?php echo esc_url( $c[3] ); ?>">
						<span class="j5-home-res__t"><?php echo esc_html( $c[0] ); ?></span>
						<span class="j5-home-res__d"><?php echo esc_html( $c[1] ); ?></span>
						<span class="j5-home-res__go"><?php echo esc_html( $c[2] ); ?> <span class="arrow" aria-hidden="true">&rarr;</span></span>
					</a>
				<?php endforeach; ?>
			</div>
		</div>
	</section>
	<!-- === J5-HOME-RESOURCES-END === -->
	<?php
}
