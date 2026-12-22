<?php
/**
 * Template Name: J5 Client Portal & QuarterMaster
 * Template Post Type: page
 *
 * Agency landing page for the J5 Client Portal and the QuarterMaster
 * uniform & equipment workflow. Content lives in this file (like the RFQ
 * page); styles in assets/css/j5-portal.css (shared with the For Agencies
 * hub, template-j5-agencies.php, and template-j5-armorsync.php). Feature
 * names, roles and order stages mirror the DP client portal
 * (frontend-client) so the page describes what agencies actually get.
 *
 * Links are filterable: j5_portal_links.
 */

if ( ! defined( 'ABSPATH' ) ) exit;

$j5p = apply_filters( 'j5_portal_links', array(
	'signin'    => 'https://portal.j5rescue.com/',
	'setup'     => home_url( '/contact-us/' ),
	'quote'     => home_url( '/request-a-quote/' ),
	'armorsync' => home_url( '/armorsync/' ),
	'phone'     => '(630) 442-4938',
	'tel'       => '+16304424938',
	'email'     => 'info@j5rescue.com',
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
				<p class="j5qm-eyebrow">Client Portal + QuarterMaster</p>
				<h1 class="j5qm-h1">Your Agency's Gear.<span>One Portal.</span></h1>
				<p class="j5qm-lead">The J5 Client Portal gives your agency or organization one place to order, track and issue uniforms and equipment. QuarterMaster builds the workflow around the way your agency already runs, from sizing day to the person who signs for it.</p>
				<div class="j5qm-ctas">
					<a class="j5qm-btn j5qm-btn--red" href="<?php echo esc_url( $j5p['setup'] ); ?>">Set Up Your Agency</a>
					<a class="j5qm-btn j5qm-btn--ghost" href="<?php echo esc_url( $j5p['signin'] ); ?>">Portal Sign In &rarr;</a>
				</div>
			</div>

			<div class="j5qm-track" aria-hidden="true">
				<div class="j5qm-track__head"><span>Open tracker &middot; Patrol vests 2026</span><em>14 officers</em></div>
				<div class="j5qm-track__row"><span>Ofc. Smith</span><span class="j5qm-pill is-ok">Delivered</span></div>
				<div class="j5qm-track__row"><span>Ofc. Johnson</span><span class="j5qm-pill is-go">Shipped</span></div>
				<div class="j5qm-track__row"><span>Sgt. Williams</span><span class="j5qm-pill is-go">In production</span></div>
				<div class="j5qm-track__row"><span>Ofc. Brown</span><span class="j5qm-pill is-warn">Sizing</span></div>
				<div class="j5qm-track__row"><span>Ofc. Davis</span><span class="j5qm-pill">Intent</span></div>
				<div class="j5qm-track__foot"><span>9 of 14 sized</span><span>Payee: Department</span></div>
			</div>
		</div>
	</section>

	<!-- GUARANTEE -->
	<section class="j5qm-sec j5qm-sec--alt">
		<div class="j5qm-wrap">
			<h2 class="j5qm-h2">Our Fastest Service. Guaranteed.</h2>
			<p class="j5qm-sub">QuarterMaster agencies go to the front of the line on the three things that slow most departments down.</p>
			<div class="j5qm-grid">
				<div class="j5qm-card j5qm-card--red"><h3 class="j5qm-h3">Body Armor</h3><p>Your carrier configurations, placards and panels are already on file, so every order starts from your agency's spec instead of a blank form.</p></div>
				<div class="j5qm-card j5qm-card--red"><h3 class="j5qm-h3">Sizing</h3><p>Send sizing forms to the whole roster. Officers size themselves or your quartermaster does it, and the results land straight in the order.</p></div>
				<div class="j5qm-card j5qm-card--red"><h3 class="j5qm-h3">Order Processing</h3><p>Approved orders come to us already sized, configured and assigned to an officer. Nothing to chase down, nothing to re-key.</p></div>
			</div>
		</div>
	</section>

	<!-- QUARTERMASTER WORKFLOW -->
	<section class="j5qm-sec">
		<div class="j5qm-wrap">
			<p class="j5qm-eyebrow">QuarterMaster</p>
			<h2 class="j5qm-h2">Uniform And Equipment Workflows, Built Around Your Agency.</h2>
			<p class="j5qm-sub">QuarterMaster connects your roster, your gear specs and your purchasing rules to our ordering. Every department runs differently, so we set it up to match yours: who orders, who approves and who pays.</p>

			<ol class="j5qm-flow">
				<li><span class="j5qm-flow__n">01</span><b>Set Up Your Agency</b><span>We load your roster, carrier configurations and placards, and set who pays: the department, the officer, or a split.</span></li>
				<li><span class="j5qm-flow__n">02</span><b>Size Your People</b><span>Open a tracker and send sizing forms. You see who's done and who's still outstanding, right on the page.</span></li>
				<li><span class="j5qm-flow__n">03</span><b>Order &amp; Approve</b><span>Officer requests can route to your quartermaster for approval first, or go straight through. Your call.</span></li>
				<li><span class="j5qm-flow__n">04</span><b>Track Every Unit</b><span>Each officer moves through the same stages, from intent and sizing through production, shipping and delivery.</span></li>
				<li><span class="j5qm-flow__n">05</span><b>Issue &amp; Keep It Current</b><span>Armor gets assigned to the officer who wears it, with serials and warranty dates on record for the next replacement cycle.</span></li>
			</ol>

			<div class="j5qm-stages" aria-label="Order stages">
				<span>Intent</span><span>Sizing</span><span>Ordered</span><span>In Production</span><span>Shipped</span><span>Delivered</span><span class="is-last">Issued</span>
			</div>
		</div>
	</section>

	<!-- PORTAL FEATURES -->
	<section class="j5qm-sec j5qm-sec--alt">
		<div class="j5qm-wrap">
			<p class="j5qm-eyebrow">Client Portal</p>
			<h2 class="j5qm-h2">Everything Your Department Buys From Us, In One Place.</h2>
			<div class="j5qm-grid">
				<div class="j5qm-card"><h3 class="j5qm-h3">Roles &amp; Permissions</h3><p>Admins, quartermasters, purchasing and officers each see what they need and nothing they don't. Approvals are on or off per agency.</p></div>
				<div class="j5qm-card"><h3 class="j5qm-h3">Order History</h3><p>Every order your agency has placed, searchable, with line items and who it was for. Reordering is quick.</p></div>
				<div class="j5qm-card"><h3 class="j5qm-h3">Documents</h3><p>Quotes, invoices, policies and the rest of your paperwork, kept in one place. No more digging through email.</p></div>
				<div class="j5qm-card"><h3 class="j5qm-h3">Order Tracking</h3><p>Live status from the moment an order is placed, with partial shipments and tracking numbers as they happen.</p></div>
				<div class="j5qm-card"><h3 class="j5qm-h3">Equipment Tracking</h3><p>Everything your agency holds, with lot, serial and expiration dates. Scan a barcode with a handheld scanner or a phone camera to pull it up.</p></div>
				<div class="j5qm-card"><h3 class="j5qm-h3">Issuance</h3><p>Assign gear to the officer who carries it, reassign it, take it back. Expiring items are flagged at 90 and 30 days.</p></div>
			</div>
		</div>
	</section>

	<!-- ROLES -->
	<section class="j5qm-sec">
		<div class="j5qm-wrap">
			<p class="j5qm-eyebrow">Who Uses It</p>
			<h2 class="j5qm-h2">One Login For Everyone In The Chain.</h2>
			<div class="j5qm-grid j5qm-grid--4">
				<div class="j5qm-card"><h3 class="j5qm-h3">Admin</h3><p>Runs the account. Invites users, sets roles and approval rules, and sees every order and document.</p></div>
				<div class="j5qm-card"><h3 class="j5qm-h3">Quartermaster</h3><p>Manages trackers, sizing, the roster, armor and equipment. Can approve orders when your agency turns that on.</p></div>
				<div class="j5qm-card"><h3 class="j5qm-h3">Purchasing</h3><p>Places orders that go straight through, with order history, invoices and documents at hand.</p></div>
				<div class="j5qm-card"><h3 class="j5qm-h3">Officer</h3><p>Sizes themselves, sees their own armor and gear, and requests what they need. Requests can require approval.</p></div>
			</div>
			<p class="j5qm-note">Titles match your world. Fire and EMS see Chief / Admin, Quartermaster / Logistics, General Purchasing and Line Personnel. Businesses and private security teams get Admin and Purchaser accounts.</p>
		</div>
	</section>

	<!-- ARMORSYNC MODULE -->
	<section class="j5qm-sec j5qm-sec--alt j5qm-band">
		<div class="j5qm-wrap j5qm-band__inner">
			<div>
				<p class="j5qm-eyebrow">Add-On Module</p>
				<h2 class="j5qm-h2">Add ArmorSync For Armor Records.</h2>
				<p>Switch on ArmorSync and every plate, vest, shield and helmet gets a serial record that is checked for NIJ notices and recalls, right next to your orders.</p>
			</div>
			<a class="j5qm-btn j5qm-btn--ghost" href="<?php echo esc_url( $j5p['armorsync'] ); ?>">See What ArmorSync Does</a>
		</div>
	</section>

	<!-- CTA -->
	<section class="j5qm-cta">
		<div class="j5qm-wrap">
			<h2 class="j5qm-h2">Bring Your Agency Onto QuarterMaster.</h2>
			<p>Tell us how your department orders today. We'll set up the portal around it and get your people sized.</p>
			<div class="j5qm-ctas">
				<a class="j5qm-btn j5qm-btn--red" href="<?php echo esc_url( $j5p['setup'] ); ?>">Set Up Your Agency</a>
				<a class="j5qm-btn j5qm-btn--ghost" href="tel:<?php echo esc_attr( $j5p['tel'] ); ?>"><?php echo esc_html( $j5p['phone'] ); ?></a>
			</div>
			<p class="j5qm-cta__fine">Already set up? <a href="<?php echo esc_url( $j5p['signin'] ); ?>">Sign in to the portal</a> &middot; Need a one-off price? <a href="<?php echo esc_url( $j5p['quote'] ); ?>">Request a quote</a></p>
		</div>
	</section>

</main>
<?php
get_footer();
