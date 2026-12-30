<?php
/**
 * Template Name: J5 NIJ Check Tool (Hub)
 * Template Post Type: page
 *
 * Hub for the public NIJ Compliant Products List & Notice Check Tool (/nij-check-tool/).
 * Two tools hang off it: the NIJ List Lookup (template-j5-nij-check.php) and the NIJ
 * Notice Board (template-j5-nij-notices.php). The counts and the latest notices come
 * from the DP through j5nc_notices() while the page is built; when the DP cannot be
 * reached those two blocks are left out and the rest of the page still works.
 *
 * The "Link To This Tool" block is there on purpose: this page is meant to be
 * linked from policy manuals, training material and articles.
 *
 * Module inc/j5-nij-check.php, styles assets/css/j5-nij-check.css,
 * script assets/js/j5-nij-check.js, page setup tools/nij-check-apply.sh.
 *
 * @package j5-theme
 */

if ( ! defined( 'ABSPATH' ) ) exit;

add_action( 'wp_enqueue_scripts', function () { j5nc_enqueue( false ); } );

$j5h_lookup  = j5nc_url( 'lookup' );
$j5h_notices = j5nc_url( 'notices' );
$j5h_self    = get_permalink();
$j5h_data    = j5nc_notices( array( 'limit' => 4 ) );
$j5h_badge   = '<a href="' . esc_url( $j5h_self ) . '">Check Armor On The NIJ List</a>';

get_header();
?>
<div id="primary" class="site-main j5nc"><?php /* header.php already opens the page main element; only one per page */ ?>

	<?php j5nc_toolbar( 'hub' ); ?>

	<header class="j5nc-hero j5nc-hero--hub">
		<div class="j5nc-wrap j5nc-wrap--wide">
			<p class="j5nc-eyebrow">Free Public Tool. No Login.</p>
			<h1 class="j5nc-h1 j5nc-h1--hub">NIJ Compliant Products List <span>&amp; Notice Check Tool</span></h1>
			<p class="j5nc-lead">Look up any body armor model on the NIJ Compliant Products List, and read every NIJ Advisory and Safety Notice in one place. We pull both from NIJ every morning. Same facts for every manufacturer.</p>

			<form class="j5nc-form j5nc-form--hub" action="<?php echo esc_url( j5nc_form_action( $j5h_lookup ? $j5h_lookup : $j5h_self ) ); ?>" method="get" role="search">
				<?php j5nc_form_hidden( $j5h_lookup ? $j5h_lookup : $j5h_self ); ?>
				<div class="j5nc-field j5nc-field--q">
					<label for="j5nc-hq">Manufacturer Or Model</label>
					<input type="search" id="j5nc-hq" name="q" maxlength="120" autocomplete="off" autocapitalize="off" spellcheck="false" placeholder="As it reads on the armor's label" required>
				</div>
				<button type="submit" class="j5nc-btn">Check The List</button>
			</form>
			<?php j5nc_disclaimer(); ?>

			<?php if ( ! empty( $j5h_data['ok'] ) && $j5h_data['list_models'] ) : ?>
				<dl class="j5nc-stats">
					<div><dd><?php echo esc_html( number_format_i18n( $j5h_data['list_models'] ) ); ?></dd><dt>Models On The NIJ List</dt></div>
					<?php if ( null !== $j5h_data['totals']['advisory'] ) : ?><div><dd><?php echo esc_html( number_format_i18n( $j5h_data['totals']['advisory'] ) ); ?></dd><dt>NIJ Advisory Notices</dt></div><?php endif; ?>
					<?php if ( null !== $j5h_data['totals']['safety'] ) : ?><div><dd><?php echo esc_html( number_format_i18n( $j5h_data['totals']['safety'] ) ); ?></dd><dt>NIJ Safety Notices</dt></div><?php endif; ?>
					<?php if ( $j5h_data['list_checked'] ) : ?><div><dd class="is-gold"><?php echo esc_html( $j5h_data['list_checked'] ); ?></dd><dt>NIJ List Last Checked</dt></div><?php endif; ?>
				</dl>
			<?php endif; ?>
		</div>
	</header>

	<section class="j5nc-band j5nc-band--alt">
		<div class="j5nc-wrap j5nc-wrap--wide">
			<h2 class="j5nc-h2">Two Tools</h2>
			<div class="j5nc-tools">
				<div class="j5nc-tool">
					<p class="j5nc-eyebrow">Tool 1</p>
					<h3 class="j5nc-h3">NIJ List Lookup</h3>
					<p>Type a manufacturer, a model, or both. You get every matching listing with its threat rating, standard, NIJ status and any notice against it: on the list, no longer made, suspended or removed.</p>
					<?php if ( $j5h_lookup ) : ?><div><a class="j5nc-btn j5nc-btn--ghost" href="<?php echo esc_url( $j5h_lookup ); ?>">Look Up A Model</a></div><?php endif; ?>
				</div>
				<div class="j5nc-tool">
					<p class="j5nc-eyebrow">Tool 2</p>
					<h3 class="j5nc-h3">NIJ Notice Board</h3>
					<p>Every NIJ Advisory Notice and Safety Notice, newest first. Filter by open or closed, by year, or search a manufacturer. Each one links straight to NIJ's own notice.</p>
					<?php if ( $j5h_notices ) : ?><div><a class="j5nc-btn j5nc-btn--ghost" href="<?php echo esc_url( $j5h_notices ); ?>">Browse NIJ Notices</a></div><?php endif; ?>
				</div>
			</div>
		</div>
	</section>

	<?php if ( ! empty( $j5h_data['ok'] ) && $j5h_data['rows'] ) : ?>
	<section class="j5nc-band">
		<div class="j5nc-wrap j5nc-wrap--wide">
			<div class="j5nc-headrow">
				<h2 class="j5nc-h2">Latest NIJ Notices</h2>
				<?php if ( $j5h_notices ) : ?><a href="<?php echo esc_url( $j5h_notices ); ?>">See All Notices</a><?php endif; ?>
			</div>
			<?php if ( ! empty( $j5h_data['sample'] ) ) : ?><p class="j5nc-msg is-sample">Sample data. The Dealer Portal notices route is not live yet, so only administrators see these rows.</p><?php endif; ?>
			<ul class="j5nc-latest">
				<?php foreach ( $j5h_data['rows'] as $n ) : ?>
					<li>
						<span class="j5nc-latest__date"><?php echo esc_html( $n['issued'] ); ?></span>
						<span class="j5nc-latest__who"><strong><?php echo esc_html( $n['manufacturer'] ? $n['manufacturer'] : $n['title'] ); ?></strong><?php if ( $n['model'] ) : ?><br><span>Model <?php echo esc_html( $n['model'] ); ?></span><?php endif; ?></span>
						<span class="j5nc-latest__no"><?php if ( $n['url'] ) : ?><a href="<?php echo esc_url( $n['url'] ); ?>" rel="noopener" target="_blank"><?php echo esc_html( $n['label'] ); ?></a><?php else : echo esc_html( $n['label'] ); endif; ?></span>
						<?php if ( 'other' !== $n['kind'] ) { echo j5nc_badge( $n['open'] ? 'Open' : 'Closed', $n['open'] ? 'bad' : 'mute' ); } // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					</li>
				<?php endforeach; ?>
			</ul>
		</div>
	</section>
	<?php endif; ?>

	<section class="j5nc-band j5nc-band--alt">
		<div class="j5nc-wrap j5nc-wrap--wide j5nc-two">
			<div>
				<p class="j5nc-eyebrow">For Agencies, Trainers &amp; Writers</p>
				<h2 class="j5nc-h2">Link To This Tool</h2>
				<p>Put it in a policy manual, a training handout, a grant packet or an article. It is free to link, and you do not need to ask. A link to one model opens straight on that result.</p>
				<p>Want the badge on your own site? Copy the code and paste it where you want it to show.</p>
			</div>
			<div class="j5nc-linkbox">
				<p class="j5nc-linkbox__label" id="j5nc-l1">Page Link</p>
				<div class="j5nc-copy"><code id="j5nc-link"><?php echo esc_html( $j5h_self ); ?></code><button type="button" class="j5nc-copy__btn" data-j5nc-copy="j5nc-link" aria-describedby="j5nc-l1">Copy</button></div>
				<p class="j5nc-linkbox__label" id="j5nc-l2">Badge Code</p>
				<div class="j5nc-copy"><code id="j5nc-code"><?php echo esc_html( $j5h_badge ); ?></code><button type="button" class="j5nc-copy__btn" data-j5nc-copy="j5nc-code" aria-describedby="j5nc-l2">Copy</button></div>
				<p class="j5nc-linkbox__label">How The Badge Looks</p>
				<a class="j5nc-badgelink" href="<?php echo esc_url( $j5h_self ); ?>"><span class="j5nc-badgelink__mark" aria-hidden="true">J5</span><span><strong>Check Armor On The NIJ List</strong><br><small>Free NIJ CPL &amp; notice check tool</small></span></a>
			</div>
		</div>
	</section>

	<section class="j5nc-band">
		<div class="j5nc-wrap j5nc-wrap--wide j5nc-two">
			<div>
				<h2 class="j5nc-h2">Where The Data Comes From</h2>
				<p>The listings come from the NIJ Compliant Products List. The notices come from NIJ's Advisory and Safety Notice board at CJTTEC. We read both every morning and show the date on every result.</p>
				<p>This site is not affiliated with or endorsed by NIJ. J5 Rescue Supply is a private company and is not part of NIJ or CJTTEC. NIJ's own list is the official record, and every result links back to it.</p>
			</div>
			<div>
				<h2 class="j5nc-h2">Who Runs This</h2>
				<p>ArmorSync is owned by J5 Rescue Supply, a body armor dealer. You can track armor from any manufacturer or dealer, and every NIJ notice goes out the same way no matter who sold it. You never have to buy from us, and your records are yours to export.</p>
				<p><a href="https://armorsync.j5rescue.com/">Track Your Armor Free With ArmorSync</a></p>
			</div>
		</div>
	</section>

	<div class="j5nc-wrap j5nc-wrap--wide"><?php j5nc_disclaimer( 'foot' ); ?></div>

</div>
<?php
get_footer();
