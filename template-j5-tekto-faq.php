<?php
/**
 * Template Name: J5 Tekto Knives FAQ
 * Template Post Type: page
 *
 * Tekto Knives FAQ (/tekto-knives-faq/), WC_TEKTO_FAQ_PAGE_HANDOFF_1 (12/22/2026).
 * Built like template-j5-nij-guide.php: content lives in this file, styles in
 * assets/css/j5-brand-faq.css. Create / update the page with tools/tekto-faq-apply.sh.
 *
 * One array ($j5t_faq) renders the visible questions and the FAQPage JSON-LD, so the
 * two always match. Every answer is in the server-rendered HTML (no accordion script).
 * BreadcrumbList is printed here too: Rank Math does not print one on pages.
 *
 * Tekto facts ("Per Tekto ...") come from tektoknives.com/pages/faq and the DP product
 * content. The no-ship state list mirrors the DP restriction "Automatic knife shipping
 * restrictions" as read on 12/22/2026 (MN, NM, WA, DC, NY, NJ, MD, CA). If the DP list
 * changes, change $j5t_states here or filter j5_tekto_faq_blocked_states.
 * Eric's calls (12/22/2026): the A2 Badger ships to California (blade under 2 inches),
 * J5 is named as an authorized Tekto dealer, and the warranty answer points to Tekto only.
 *
 * Links are filterable: j5_tekto_faq_links.
 *
 * @package j5-theme
 */

if ( ! defined( 'ABSPATH' ) ) exit;

$j5t = apply_filters( 'j5_tekto_faq_links', array(
	'brand'    => home_url( '/brand/tekto/' ),
	'brands'   => home_url( '/brands/' ),
	'a2'       => home_url( '/tekto-a2-badger/' ),
	'a3'       => home_url( '/tekto-a3-delta/' ),
	'a4'       => home_url( '/tekto-a4-humvee/' ),
	'a5'       => home_url( '/tekto-a5-spry/' ),
	'f1'       => home_url( '/tekto-f1-alpha/' ),
	'f2'       => home_url( '/tekto-f2-bravo/' ),
	'f3'       => home_url( '/tekto-f3-charlie/' ),
	'warranty' => 'https://tektoknives.com/',
	'contact'  => home_url( '/contact-us/' ),
) );

$j5t_names = array(
	'a2' => 'Tekto A2 Badger',
	'a3' => 'Tekto A3 Delta',
	'a4' => 'Tekto A4 Humvee',
	'a5' => 'Tekto A5 Spry',
	'f1' => 'Tekto F1 Alpha',
	'f2' => 'Tekto F2 Bravo',
	'f3' => 'Tekto F3 Charlie',
);
/* Knife name linked to its product page. */
$k = function ( $key ) use ( $j5t, $j5t_names ) {
	return '<a href="' . esc_url( $j5t[ $key ] ) . '">' . esc_html( $j5t_names[ $key ] ) . '</a>';
};

/* States J5 does not ship automatic knives to. Mirrors the DP restriction (see header). */
$j5t_states = apply_filters( 'j5_tekto_faq_blocked_states', array( 'Minnesota', 'New Mexico', 'Washington', 'Washington DC', 'New York', 'New Jersey', 'Maryland', 'California' ) );
$j5t_last   = array_pop( $j5t_states );
$j5t_list   = $j5t_states ? implode( ', ', $j5t_states ) . ' or ' . $j5t_last : $j5t_last;

/* Group => [ anchor, [ [ question anchor, question, answer HTML ], ... ] ] */
$j5t_faq = array(
	'About Tekto' => array( 'about', array(
		array( 'where-made', 'Where are Tekto knives made?',
			'Tekto designs and tests its knives in Maine. Per Tekto, its automatic and OTF knives are assembled in the USA from domestic and imported parts, its folding knives are made with domestic and overseas partners, and the X1 Atlas fixed blade is made entirely in the USA.' ),
		array( 'are-they-good', 'Are Tekto knives good?',
			'Tekto builds its knives around proven steels: titanium coated D2 on the ' . $k( 'a2' ) . ', ' . $k( 'a3' ) . ', ' . $k( 'a4' ) . ' and F series folders, and CPM S35VN on the ' . $k( 'a5' ) . '. Every genuine Tekto is covered by Tekto\'s lifetime warranty against defects in materials and workmanship. Compare the specs on each knife page and pick the size and action you need.' ),
		array( 'a-vs-f-series', 'What is the difference between Tekto\'s A series and F series?',
			'The A series are automatic knives: the A2 Badger, A4 Humvee and A5 Spry are out the front (OTF) knives, and the A3 Delta is a side opening automatic. The F series (' . $k( 'f1' ) . ', ' . $k( 'f2' ) . ', ' . $k( 'f3' ) . ') are manual folding knives that you open by hand.' ),
	) ),
	'OTF Knives' => array( 'otf', array(
		array( 'what-is-otf', 'What is an OTF knife?',
			'OTF means out the front. The blade slides straight out of the front of the handle when you push the button forward, and goes back in when you pull the button back. Tekto\'s A2 Badger, A4 Humvee and A5 Spry are dual action OTF knives, so one button both extends and retracts the blade.' ),
		array( 'which-otf', 'Which Tekto OTF should I choose?',
			'The ' . $k( 'a2' ) . ' is the compact choice, with a 1.85 inch tanto blade and a weight of 2.18 oz. The ' . $k( 'a5' ) . ' has a 3.50 inch S35VN blade and weighs 3.49 oz. The ' . $k( 'a4' ) . ' is the full size OTF, with a 3.80 inch serrated double edge D2 blade.' ),
		array( 'otf-care', 'My OTF won\'t fully open or close. What should I do?',
			'Per Tekto, push or pull the button fully in one firm motion. If it still sticks, close the blade, keep your fingers clear of the opening, blow compressed air into it, add a drop of light oil and cycle the blade a few times. If that does not fix it, do not open the handle: send it to Tekto under the warranty, because disassembly is not covered.' ),
	) ),
	'Steel And Care' => array( 'steel-care', array(
		array( 'steel', 'What steel do Tekto knives use?',
			'D2 tool steel with a titanium coating on the A2 Badger, A3 Delta, A4 Humvee, F1 Alpha, F2 Bravo and F3 Charlie, and CPM S35VN on the A5 Spry. The exact hardness for each knife is on its product page.' ),
		array( 'care', 'How do I take care of my Tekto knife?',
			'Keep it clean and dry, and put a little oil on the pivot or blade now and then. Wipe the blade after cutting anything wet, salty or acidic. If a spot of rust shows up, clean and dry it, then oil it.' ),
		array( 'sharpening', 'Can Tekto sharpen my knife?',
			'Yes. Per Tekto, you can send a knife in for sharpening and a tune up for a flat fee, and every warranty repair comes back sharpened.' ),
	) ),
	'Warranty' => array( 'warranty', array(
		array( 'warranty-cover', 'What does the Tekto warranty cover?',
			'Tekto covers every genuine Tekto knife for its life against defects in materials and workmanship, and the coverage transfers to a new owner. It does not cover misuse, disassembly or modification, neglect, improper sharpening, or lost or stolen knives. Claims go through the Lifetime Warranty form on <a href="' . esc_url( $j5t['warranty'] ) . '" rel="noopener nofollow">tektoknives.com</a>.' ),
	) ),
	'Laws And Shipping' => array( 'laws-shipping', array(
		array( 'legal', 'Are Tekto OTF knives legal where I live?',
			'Knife laws change by state, county and city, and you are responsible for the rules where you live and carry. Check your local laws before you order an automatic knife.' ),
		array( 'california-a2-badger', 'Is the Tekto A2 Badger California legal?',
			'California\'s switchblade law (Penal Code 17235 and 21510) applies to automatic knives with a blade of 2 inches or longer. The ' . $k( 'a2' ) . ' has a 1.85 inch blade, which is under that limit, so J5 ships the A2 Badger to California. Cities and counties can set their own rules, and you are responsible for the laws where you live and carry.' ),
		array( 'no-ship-states', 'Which states does J5 not ship automatic knives to?',
			'J5 does not ship automatic knives (OTF and side opening) to ' . esc_html( $j5t_list ) . '. The one exception is the Tekto A2 Badger, which J5 ships to California because its blade is under 2 inches.' ),
		array( 'how-shipped', 'How does J5 ship automatic knives?',
			'Federal law (18 U.S.C. 1716) bars automatic knives from the US mail, so J5 ships them by UPS or FedEx, never USPS. Tekto\'s manual folding knives (F1 Alpha, F2 Bravo, F3 Charlie) are not automatic knives.' ),
	) ),
);

$j5t_url = get_permalink();

add_action( 'wp_enqueue_scripts', function () {
	$f = get_stylesheet_directory() . '/assets/css/j5-brand-faq.css';
	wp_enqueue_style( 'j5-brand-faq', get_stylesheet_directory_uri() . '/assets/css/j5-brand-faq.css', array(), file_exists( $f ) ? (string) filemtime( $f ) : null );
} );

/* FAQPage + BreadcrumbList. Answer text is the visible answer with the link tags stripped. */
add_action( 'wp_head', function () use ( $j5t_faq, $j5t, $j5t_url ) {
	$items = array();
	foreach ( $j5t_faq as $group ) {
		foreach ( $group[1] as $qa ) {
			$items[] = array(
				'@type'          => 'Question',
				'name'           => $qa[1],
				'acceptedAnswer' => array( '@type' => 'Answer', 'text' => wp_strip_all_tags( $qa[2] ) ),
			);
		}
	}
	$crumbs = array(
		array( 'Home', home_url( '/' ) ),
		array( 'Brands', $j5t['brands'] ),
		array( 'Tekto', $j5t['brand'] ),
		array( 'FAQ', $j5t_url ),
	);
	$list = array();
	foreach ( $crumbs as $i => $c ) {
		$list[] = array( '@type' => 'ListItem', 'position' => $i + 1, 'name' => $c[0], 'item' => $c[1] );
	}
	$flags = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE;
	echo '<script type="application/ld+json">' . wp_json_encode( array( '@context' => 'https://schema.org', '@type' => 'FAQPage', 'mainEntity' => $items ), $flags ) . '</script>' . "\n";
	echo '<script type="application/ld+json">' . wp_json_encode( array( '@context' => 'https://schema.org', '@type' => 'BreadcrumbList', 'itemListElement' => $list ), $flags ) . '</script>' . "\n";
}, 40 );

get_header();
?>
<div id="primary" class="site-main j5bf"><?php /* header.php already opens the page main element; only one per page */ ?>

	<header class="j5bf-hero">
		<div class="j5bf-wrap">
			<nav class="j5bf-crumbs" aria-label="Breadcrumb">
				<a href="<?php echo esc_url( home_url( '/' ) ); ?>">Home</a><span aria-hidden="true">/</span>
				<a href="<?php echo esc_url( $j5t['brands'] ); ?>">Brands</a><span aria-hidden="true">/</span>
				<a href="<?php echo esc_url( $j5t['brand'] ); ?>">Tekto</a><span aria-hidden="true">/</span>
				<span>FAQ</span>
			</nav>
			<h1 class="j5bf-h1">Tekto Knives FAQ</h1>
			<p class="j5bf-lead">J5 Rescue Supply is an authorized Tekto dealer and carries Tekto automatic OTF knives and manual folding knives. Here are straight answers to the questions buyers ask most, with links to each knife.</p>
			<ul class="j5bf-jump" aria-label="On this page">
				<?php foreach ( $j5t_faq as $title => $group ) : ?>
					<li><a href="#<?php echo esc_attr( $group[0] ); ?>"><?php echo esc_html( $title ); ?></a></li>
				<?php endforeach; ?>
				<li><a href="#knives">The Knives</a></li>
			</ul>
		</div>
	</header>

	<div class="j5bf-wrap j5bf-body">
		<?php foreach ( $j5t_faq as $title => $group ) : ?>
			<section class="j5bf-group" id="<?php echo esc_attr( $group[0] ); ?>">
				<h2 class="j5bf-h2"><?php echo esc_html( $title ); ?></h2>
				<?php foreach ( $group[1] as $qa ) : ?>
					<div class="j5bf-qa" id="<?php echo esc_attr( $qa[0] ); ?>">
						<h3><?php echo esc_html( $qa[1] ); ?></h3>
						<p><?php echo wp_kses( $qa[2], array( 'a' => array( 'href' => true, 'rel' => true ) ) ); ?></p>
					</div>
				<?php endforeach; ?>
			</section>
		<?php endforeach; ?>

		<section class="j5bf-group" id="knives">
			<h2 class="j5bf-h2">The Knives</h2>
			<ul class="j5bf-knives">
				<?php foreach ( $j5t_names as $key => $name ) : ?>
					<li><a href="<?php echo esc_url( $j5t[ $key ] ); ?>"><?php echo esc_html( $name ); ?></a></li>
				<?php endforeach; ?>
			</ul>
			<p class="j5bf-more"><a href="<?php echo esc_url( $j5t['brand'] ); ?>">Shop All Tekto Knives</a> &middot; Still have a question? <a href="<?php echo esc_url( $j5t['contact'] ); ?>">Contact us</a></p>
		</section>
	</div>

</div>
<?php
get_footer();
