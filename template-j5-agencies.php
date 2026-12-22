<?php
/**
 * Template Name: J5 For Agencies
 * Template Post Type: page
 *
 * Hub page for agencies and organizations. Sends the visitor down one of two
 * paths: ArmorSync (stand alone armor tracking, template-j5-armorsync.php) or
 * the Client Portal & QuarterMaster (template-j5-portal.php). Content lives in
 * this file; styles in assets/css/j5-portal.css (shared by all three pages).
 * Create / update the page with content/pages/create-agency-pages.php.
 *
 * Links are filterable: j5_agencies_links.
 *
 * @package j5-theme
 */

if ( ! defined( 'ABSPATH' ) ) exit;

$j5a = apply_filters( 'j5_agencies_links', array(
	'armorsync' => home_url( '/armorsync/' ),
	'portal'    => home_url( '/client-portal/' ),
	'setup'     => home_url( '/contact-us/' ),
	'signin'    => 'https://portal.j5rescue.com/',
	'hero_img'  => content_url( '/uploads/2026/11/body-armor-tracking-card.jpg' ),
	'phone'     => '(630) 442-4938',
	'tel'       => '+16304424938',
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
				<p class="j5qm-eyebrow">For Agencies &amp; Organizations</p>
				<h1 class="j5qm-h1">Order It, Issue It,<span>Know Who Has It.</span></h1>
				<p class="j5qm-lead">The J5 Client Portal gives your agency one place to order, track and issue uniforms and equipment. Start with armor tracking alone, or run the whole process through QuarterMaster.</p>
				<div class="j5qm-ctas">
					<a class="j5qm-btn j5qm-btn--red" href="<?php echo esc_url( $j5a['setup'] ); ?>">Set Up Your Agency</a>
					<a class="j5qm-btn j5qm-btn--ghost" href="#j5qm-pick">See The Two Options</a>
				</div>
			</div>
			<img class="j5qm-hero__img" src="<?php echo esc_url( $j5a['hero_img'] ); ?>" width="1600" height="1200" alt="Client Portal equipment list showing armor by lot, serial number, assignment and status">
		</div>
	</section>

	<!-- SELECT WHAT YOU NEED -->
	<section class="j5qm-sec j5qm-sec--alt" id="j5qm-pick">
		<div class="j5qm-wrap">
			<div class="j5qm-pick">
				<h2 class="j5qm-h2 j5qm-pick__start">Select What You Need</h2>
				<div class="j5qm-pick__stem j5qm-pick__stem--arrow" aria-hidden="true"></div>
				<div class="j5qm-pick__q">
					<h3 class="j5qm-h3">What Does Your Agency Need To Manage?</h3>
					<p>Pick the one that fits today. You can add the other later.</p>
				</div>
				<div class="j5qm-pick__stem" aria-hidden="true"></div>
				<div class="j5qm-pick__branches">
					<div class="j5qm-pick__branch">
						<p class="j5qm-pick__ans">Ballistic Armor Only</p>
						<div class="j5qm-pick__stem j5qm-pick__stem--arrow" aria-hidden="true"></div>
						<div class="j5qm-pick__card">
							<h3 class="j5qm-h3">ArmorSync</h3>
							<p class="j5qm-pick__desc">Standalone access to our ballistic armor tracking database. Every ballistic plate, soft armor panel, helmet, and shield is attached to a traceable record. Set alerts and notifications, and rest easier knowing you will hear about an advisory or recall early.</p>
							<p class="j5qm-pick__fine">Free for armor bought from J5. Armor bought elsewhere is free up to 15 units, with paid plans from $200 a year.</p>
							<div><a class="j5qm-btn j5qm-btn--ghost" href="<?php echo esc_url( $j5a['armorsync'] ); ?>">See ArmorSync</a></div>
						</div>
					</div>
					<div class="j5qm-pick__branch">
						<p class="j5qm-pick__ans">Ordering, Sizing &amp; Issuance</p>
						<div class="j5qm-pick__stem j5qm-pick__stem--arrow" aria-hidden="true"></div>
						<div class="j5qm-pick__card">
							<h3 class="j5qm-h3">Client Portal &amp; QuarterMaster</h3>
							<p class="j5qm-pick__desc">Your agency's ordering account, plus a uniform and equipment workflow set up around the way your agency already runs, from sizing day to the person who signs for it.</p>
							<p class="j5qm-pick__fine">ArmorSync can be switched on as a module, so armor records sit next to your orders under the same login.</p>
							<div><a class="j5qm-btn j5qm-btn--ghost" href="<?php echo esc_url( $j5a['portal'] ); ?>">See Client Portal &amp; QuarterMaster</a></div>
						</div>
					</div>
				</div>
			</div>
		</div>
	</section>

	<!-- WHO USES IT -->
	<section class="j5qm-sec">
		<div class="j5qm-wrap">
			<p class="j5qm-eyebrow">Who Uses It</p>
			<h2 class="j5qm-h2">Public Safety And Private Teams.</h2>
			<div class="j5qm-grid">
				<div class="j5qm-card"><h3 class="j5qm-h3">Law Enforcement &amp; Corrections</h3><p>Police departments, sheriff's offices and corrections. Uniforms, soft armor carriers, rifle plates, shields and helmets, issued by name.</p></div>
				<div class="j5qm-card"><h3 class="j5qm-h3">Fire &amp; EMS</h3><p>Set up your own units and assign armor to the engine, truck or medic unit, so it stays with the rig through every shift change.</p></div>
				<div class="j5qm-card"><h3 class="j5qm-h3">Private Security &amp; Businesses</h3><p>Security companies and businesses get the same portal access as public agencies. Equipment can be assigned to anyone on your roster.</p></div>
			</div>
		</div>
	</section>

	<!-- CTA -->
	<section class="j5qm-cta">
		<div class="j5qm-wrap">
			<h2 class="j5qm-h2">Get Your Agency Set Up.</h2>
			<p>Tell us who you are and what you want to track or order. We will set up the login and walk you through it.</p>
			<div class="j5qm-ctas">
				<a class="j5qm-btn j5qm-btn--red" href="<?php echo esc_url( $j5a['setup'] ); ?>">Set Up Your Agency</a>
				<a class="j5qm-btn j5qm-btn--ghost" href="tel:<?php echo esc_attr( $j5a['tel'] ); ?>"><?php echo esc_html( $j5a['phone'] ); ?></a>
			</div>
			<p class="j5qm-cta__fine">Already set up? <a href="<?php echo esc_url( $j5a['signin'] ); ?>">Sign in to the portal</a></p>
		</div>
	</section>

</main>
<?php
get_footer();
