<?php
/**
 * Template Name: J5 NIJ List Lookup
 * Template Post Type: page
 *
 * Tool 1 of the public NIJ Check Tool (/nij-check-tool/list-lookup/, WC_NIJ_CHECKER_CONTRACT_1,
 * 12/29/2026). The visitor types a manufacturer, a model, or both; the page shows what NIJ
 * says about that armor today. The data comes from the DP through this site's own route
 * (inc/j5-nij-check.php): the browser never calls the DP and never sees the secret.
 * A link with ?q= opens straight on that search, which is what "Copy Link To This Result" hands out.
 *
 * Eric's rules for this page (contract section 4), kept in the copy and the script:
 * the same facts and layout for every brand, no product suggestion or quote button on
 * any result, never tell an agency to pull armor (link the NIJ notice and let it speak),
 * no blame on departments, "manufacturer" not "maker", dates as 12/29/2026, one item
 * per line, and "NIJ list checked <date>" on every result.
 *
 * Styles assets/css/j5-nij-check.css, script assets/js/j5-nij-check.js.
 * Create / update the pages with tools/nij-check-apply.sh.
 *
 * @package j5-theme
 */

if ( ! defined( 'ABSPATH' ) ) exit;

add_action( 'wp_enqueue_scripts', function () { j5nc_enqueue( true ); } );

$j5l_notices = j5nc_url( 'notices' );
$j5l_mans    = j5nc_manufacturers(); // empty until the DP route is live: the box is then a plain text box

get_header();
?>
<div id="primary" class="site-main j5nc"><?php /* header.php already opens the page main element; only one per page */ ?>

	<?php j5nc_toolbar( 'lookup' ); ?>

	<header class="j5nc-hero">
		<div class="j5nc-wrap j5nc-wrap--wide">
			<h1 class="j5nc-h1">NIJ List Lookup</h1>
			<p class="j5nc-lead">Type the manufacturer, the model, or both, the way they read on the armor's label. Use the manufacturer box alone to browse that company's listings. You will see what NIJ says about that armor today, with any NIJ Advisory or Safety Notice behind it.</p>

			<form class="j5nc-form" id="j5nc-form" action="<?php echo esc_url( get_permalink() ); ?>" method="get" role="search">
				<div class="j5nc-field">
					<label for="j5nc-man">Manufacturer</label>
					<div class="j5nc-combo">
						<input type="search" id="j5nc-man" name="manufacturer" maxlength="120" autocomplete="off" autocapitalize="off" spellcheck="false" placeholder="<?php echo $j5l_mans ? 'Type or pick a manufacturer' : 'Example: Hesco'; ?>"<?php echo $j5l_mans ? ' role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="j5nc-mans"' : ''; ?>>
						<?php if ( $j5l_mans ) : /* our own short list under the box: the browser's built-in one fills the whole screen */ ?>
							<ul class="j5nc-combo__list" id="j5nc-mans" role="listbox" aria-label="Manufacturers" hidden></ul>
							<script type="application/json" id="j5nc-mans-data"><?php echo wp_json_encode( array_values( $j5l_mans ), JSON_HEX_TAG | JSON_HEX_AMP ); ?></script>
						<?php endif; ?>
					</div>
				</div>
				<div class="j5nc-field j5nc-field--q">
					<label for="j5nc-q">Model</label>
					<input type="search" id="j5nc-q" name="q" maxlength="120" autocomplete="off" autocapitalize="off" spellcheck="false" placeholder="Example: 3810">
				</div>
				<div class="j5nc-field">
					<label for="j5nc-kind">Armor Type</label>
					<select id="j5nc-kind" name="kind">
						<option value="">All Armor</option>
						<option value="hard">Hard Armor (Plates)</option>
						<option value="soft">Soft Armor</option>
					</select>
				</div>
				<button type="submit" class="j5nc-btn" id="j5nc-go">Check The List</button>
			</form>
			<?php j5nc_disclaimer(); ?>
			<noscript><p class="j5nc-msg">This lookup needs JavaScript turned on in your browser.</p></noscript>
		</div>
	</header>

	<div class="j5nc-wrap">
		<section class="j5nc-results" id="j5nc-results" aria-live="polite" aria-busy="false"></section>
	</div>

	<section class="j5nc-band j5nc-band--alt">
		<div class="j5nc-wrap">
			<h2 class="j5nc-h2">What The Results Mean</h2>
			<dl class="j5nc-key">
				<?php foreach ( j5nc_standings() as $s ) : ?>
					<div><dt><?php echo j5nc_badge( $s[0], $s[1] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></dt><dd><?php echo esc_html( $s[2] . ( 'No Longer Made' === $s[0] ? ' Soft armor in this group is not eligible for BVP funds on new orders.' : '' ) ); ?></dd></div>
				<?php endforeach; ?>
			</dl>
			<?php if ( $j5l_notices ) : ?><p>Want every notice in one list? Open the <a href="<?php echo esc_url( $j5l_notices ); ?>">NIJ Notice Board</a>.</p><?php endif; ?>
		</div>
	</section>

	<section class="j5nc-band">
		<div class="j5nc-wrap">
			<h2 class="j5nc-h2">Who Runs This</h2>
			<p>ArmorSync is owned by J5 Rescue Supply, a body armor dealer. You can track armor from any manufacturer or dealer, and every NIJ notice goes out the same way no matter who sold it. You never have to buy from us, and your records are yours to export.</p>
			<p><a class="j5nc-btn j5nc-btn--ghost" href="https://armorsync.j5rescue.com/">Track Your Armor Free</a></p>
			<?php j5nc_disclaimer( 'foot' ); ?>
		</div>
	</section>

</div>
<?php
get_footer();
