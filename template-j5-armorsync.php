<?php
/**
 * Template Name: J5 ArmorSync
 * Template Post Type: page
 *
 * ArmorSync (stand alone armor tracking) page on j5rescue.com. Copy, features
 * and plan prices mirror armorsync.j5rescue.com; if a plan price changes
 * there, change it here too. Content lives in this file; styles in
 * assets/css/j5-portal.css (shared with the For Agencies hub and the Client
 * Portal page). Create / update the page with
 * content/pages/create-agency-pages.php.
 *
 * Links are filterable: j5_armorsync_links.
 *
 * @package j5-theme
 */

if ( ! defined( 'ABSPATH' ) ) exit;

$j5s = apply_filters( 'j5_armorsync_links', array(
	'request'  => 'https://armorsync.j5rescue.com/site/armorsync/request-access',
	'signin'   => 'https://armorsync.j5rescue.com/login',
	'portal'   => home_url( '/client-portal/' ),
	'quote'    => home_url( '/request-a-quote/' ),
	'hero_img' => content_url( '/uploads/2026/11/body-armor-tracking-card.jpg' ),
	'phone'    => '(630) 442-4938',
	'tel'      => '+16304424938',
) );

add_action( 'wp_enqueue_scripts', function () {
	$f = get_stylesheet_directory() . '/assets/css/j5-portal.css';
	wp_enqueue_style( 'j5-portal', get_stylesheet_directory_uri() . '/assets/css/j5-portal.css', array(), file_exists( $f ) ? (string) filemtime( $f ) : null );
} );

get_header();
?>
<main id="primary" class="site-main j5qm">

	<!-- HERO -->
	<section class="j5qm-hero">
		<div class="j5qm-wrap j5qm-hero__grid">
			<div class="j5qm-hero__copy">
				<p class="j5qm-eyebrow">ArmorSync For Police, Fire, EMS &amp; Security</p>
				<h1 class="j5qm-h1">If The NIJ Issued An Advisory Notice,<span>Would You Know?</span></h1>
				<p class="j5qm-lead">Acquisition, disposition and inventory tracking for ballistic protection. Free with a qualifying purchase, or affordable paid plans to upload your own equipment.</p>
				<div class="j5qm-ctas">
					<a class="j5qm-btn j5qm-btn--red" href="<?php echo esc_url( $j5s['request'] ); ?>">Request Access</a>
					<a class="j5qm-btn j5qm-btn--ghost" href="#j5qm-pricing">Check Pricing</a>
				</div>
			</div>
			<img class="j5qm-hero__img" src="<?php echo esc_url( $j5s['hero_img'] ); ?>" width="1600" height="1200" alt="Equipment list showing armor by lot, serial number, assignment and status">
		</div>
	</section>

	<!-- ARMOR PROFILE -->
	<section class="j5qm-sec j5qm-sec--alt">
		<div class="j5qm-wrap">
			<p class="j5qm-eyebrow">Armor Profile</p>
			<h2 class="j5qm-h2">A Serial Record For Every Piece Of Armor.</h2>
			<p class="j5qm-lead">Every plate, vest, shield and helmet gets a profile: who made it, which model, the lot and serial number, when the warranty runs out and what it is rated to stop. When a notice names a model, you search it and get the serial numbers and the names.</p>
		</div>
	</section>

	<!-- FEATURES -->
	<section class="j5qm-sec">
		<div class="j5qm-wrap">
			<p class="j5qm-eyebrow">Features</p>
			<h2 class="j5qm-h2">What Your Department Can Do With It.</h2>
			<div class="j5qm-grid">
				<div class="j5qm-card"><h3 class="j5qm-h3">Armor Issuance &amp; Assignment</h3><p>Issue each unit to an officer, or to a unit you name yourself: an engine, a medic unit, a SWAT locker. Every assignment is dated.</p></div>
				<div class="j5qm-card"><h3 class="j5qm-h3">Armor Lifecycle Tracking</h3><p>From the day it is made to the day its warranty ends. See what runs out this year before budget time.</p></div>
				<div class="j5qm-card"><h3 class="j5qm-h3">Daily NIJ Compliance Check</h3><p>Your models are run against the NIJ Compliant Products List every morning.</p></div>
				<div class="j5qm-card"><h3 class="j5qm-h3">Import/Export Your Inventory</h3><p>Start with the spreadsheet you already keep. Take everything back out to Excel whenever an auditor or a grant asks.</p></div>
				<div class="j5qm-card"><h3 class="j5qm-h3">Officers See Their Own Armor</h3><p>Each officer can sign in and see what is issued to them, and nobody else's.</p></div>
				<div class="j5qm-card"><h3 class="j5qm-h3">Hear From Us First</h3><p>When an advisory notice or a manufacturer recall covers something on your list, we call or email you.</p></div>
			</div>
		</div>
	</section>

	<!-- PRICING -->
	<section class="j5qm-sec j5qm-sec--alt" id="j5qm-pricing">
		<div class="j5qm-wrap">
			<p class="j5qm-eyebrow">Pricing</p>
			<h2 class="j5qm-h2">Priced By How Many Units You Track.</h2>
			<p class="j5qm-sub">A plate set counts as one unit.</p>
			<div class="j5qm-price">
				<div class="j5qm-card j5qm-card--red">
					<p class="j5qm-eyebrow">Included</p>
					<p class="j5qm-price__amt">$0</p>
					<p>Armor you buy from J5 is tracked free, at any quantity. Your records are created when we ship. Armor bought elsewhere counts toward the plans.</p>
				</div>
				<ul class="j5qm-price__rows">
					<li><div><b>Starter</b> <span>Up to 15 units</span></div><b>Free</b></li>
					<li><div><b>Small Department</b> <span>Up to 100 units</span></div><b>$200 a year</b></li>
					<li><div><b>Mid-Size Department</b> <span>Up to 250 units</span></div><b>$500 a year</b></li>
					<li><div><b>Large Department</b> <span>Up to 1,000 units</span></div><b>$1,200 a year</b></li>
					<li><div><b>Larger Than That</b> <span>Over 1,000 units</span></div><b>Contact us</b></li>
				</ul>
			</div>
		</div>
	</section>

	<!-- CLIENT PORTAL CROSS-LINK -->
	<section class="j5qm-sec j5qm-band">
		<div class="j5qm-wrap j5qm-band__inner">
			<div>
				<p class="j5qm-eyebrow">Need More Than Armor Tracking?</p>
				<h2 class="j5qm-h2">ArmorSync Also Runs Inside The Client Portal.</h2>
				<p>If your agency wants ordering, sizing and issuance handled in the same place, ArmorSync works as a module of the Client Portal &amp; QuarterMaster.</p>
			</div>
			<a class="j5qm-btn j5qm-btn--ghost" href="<?php echo esc_url( $j5s['portal'] ); ?>">See Client Portal &amp; QuarterMaster</a>
		</div>
	</section>

	<!-- CTA -->
	<section class="j5qm-cta">
		<div class="j5qm-wrap">
			<h2 class="j5qm-h2">Get Your Department Set Up.</h2>
			<p>Tell us who you are and roughly how much armor you have. Most departments have a login the same business day.</p>
			<div class="j5qm-ctas">
				<a class="j5qm-btn j5qm-btn--red" href="<?php echo esc_url( $j5s['request'] ); ?>">Request Access</a>
				<a class="j5qm-btn j5qm-btn--ghost" href="tel:<?php echo esc_attr( $j5s['tel'] ); ?>"><?php echo esc_html( $j5s['phone'] ); ?></a>
			</div>
			<p class="j5qm-cta__fine">Already have a login? <a href="<?php echo esc_url( $j5s['signin'] ); ?>">Sign in to ArmorSync</a> &middot; Buying armor? <a href="<?php echo esc_url( $j5s['quote'] ); ?>">Request a quote</a></p>
		</div>
	</section>

</main>
<?php
get_footer();
