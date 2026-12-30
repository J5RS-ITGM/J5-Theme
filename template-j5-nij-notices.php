<?php
/**
 * Template Name: J5 NIJ Notice Board
 * Template Post Type: page
 *
 * Tool 2 of the public NIJ checker (/nij-checker/notices/): every NIJ Advisory Notice
 * and Safety Notice, newest first, each linked to NIJ's own notice. Built on the server
 * from the DP (j5nc_notices() in inc/j5-nij-check.php), so every notice is in the page
 * HTML and the filters are plain links: it works with scripts off.
 *
 * Filters ride in the query string: ?nq= (search), ?kind=advisory|safety,
 * ?state=active|closed, ?yr=YYYY, ?pg=N. ("nq", "yr" and "pg" because WordPress keeps
 * "s", "year" and "page"/"paged" for itself.)
 *
 * Eric's rules hold here too: the same facts for every manufacturer, no product
 * suggestion, never tell anyone to pull armor (the NIJ notice is linked and speaks for
 * itself), "manufacturer" not "maker", dates as 12/29/2026.
 *
 * @package j5-theme
 */

if ( ! defined( 'ABSPATH' ) ) exit;

add_action( 'wp_enqueue_scripts', function () { j5nc_enqueue( false ); } );

const J5NB_PER_PAGE = 25;

$j5b_q     = isset( $_GET['nq'] ) ? j5nc_text( wp_unslash( $_GET['nq'] ), 120 ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
$j5b_kind  = isset( $_GET['kind'] ) && in_array( $_GET['kind'], array( 'advisory', 'safety' ), true ) ? (string) $_GET['kind'] : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
$j5b_state = isset( $_GET['state'] ) && in_array( $_GET['state'], array( 'active', 'closed' ), true ) ? (string) $_GET['state'] : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
$j5b_year  = isset( $_GET['yr'] ) && preg_match( '/^(19|20)\d{2}$/', (string) $_GET['yr'] ) ? (string) $_GET['yr'] : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
$j5b_page  = isset( $_GET['pg'] ) ? max( 1, min( 400, (int) $_GET['pg'] ) ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

$j5b_self = get_permalink();
$j5b_data = j5nc_notices( array( 'q' => $j5b_q, 'kind' => $j5b_kind, 'state' => $j5b_state, 'year' => $j5b_year, 'limit' => J5NB_PER_PAGE, 'offset' => ( $j5b_page - 1 ) * J5NB_PER_PAGE ) );
$j5b_ok   = ! empty( $j5b_data['ok'] );

/** This page with the current search and year kept, and the given filter changes applied. */
$j5b_url = function ( $change = array() ) use ( $j5b_self, $j5b_q, $j5b_kind, $j5b_state, $j5b_year ) {
	$args = array_filter( array_merge( array( 'nq' => $j5b_q, 'kind' => $j5b_kind, 'state' => $j5b_state, 'yr' => $j5b_year ), $change ), 'strlen' );
	return $args ? add_query_arg( array_map( 'rawurlencode', $args ), $j5b_self ) : $j5b_self;
};
$j5b_chips = array(
	array( 'All Notices', array( 'kind' => '', 'state' => '' ), '' === $j5b_kind && '' === $j5b_state ),
	array( 'Open Only', array( 'kind' => '', 'state' => 'active' ), '' === $j5b_kind && 'active' === $j5b_state ),
	array( 'Advisory Notices', array( 'kind' => 'advisory', 'state' => '' ), 'advisory' === $j5b_kind ),
	array( 'Safety Notices', array( 'kind' => 'safety', 'state' => '' ), 'safety' === $j5b_kind ),
	array( 'Closed', array( 'kind' => '', 'state' => 'closed' ), '' === $j5b_kind && 'closed' === $j5b_state ),
);
$j5b_filtered = '' !== $j5b_q || '' !== $j5b_kind || '' !== $j5b_state || '' !== $j5b_year;

/* Filtered and deeper pages are views of the same board: keep them out of the index, follow the links. */
if ( $j5b_filtered || $j5b_page > 1 ) {
	add_filter( 'rank_math/frontend/robots', function ( $robots ) {
		$robots['index']  = 'noindex';
		$robots['follow'] = 'follow';
		return $robots;
	} );
}

get_header();
?>
<div id="primary" class="site-main j5nc"><?php /* header.php already opens the page main element; only one per page */ ?>

	<header class="j5nc-hero">
		<div class="j5nc-wrap j5nc-wrap--wide">
			<?php j5nc_crumbs( 'NIJ Notice Board' ); ?>
			<h1 class="j5nc-h1">NIJ Advisory &amp; Safety Notices</h1>
			<p class="j5nc-lead">Every notice NIJ has posted about a body armor model, newest first. Each one links to NIJ's own notice, which is the official word.</p>
			<?php j5nc_disclaimer(); ?>
			<?php if ( $j5b_ok && null !== $j5b_data['totals']['advisory'] ) : ?>
				<dl class="j5nc-stats">
					<div><dd><?php echo esc_html( number_format_i18n( $j5b_data['totals']['advisory'] ) ); ?></dd><dt>Advisory Notices</dt></div>
					<?php if ( null !== $j5b_data['totals']['safety'] ) : ?><div><dd><?php echo esc_html( number_format_i18n( $j5b_data['totals']['safety'] ) ); ?></dd><dt>Safety Notices</dt></div><?php endif; ?>
					<?php if ( null !== $j5b_data['totals']['advisory_active'] ) : ?><div><dd><?php echo esc_html( number_format_i18n( $j5b_data['totals']['advisory_active'] ) ); ?></dd><dt>Advisory Notices Open Today</dt></div><?php endif; ?>
					<?php if ( $j5b_data['checked'] ) : ?><div><dd class="is-gold"><?php echo esc_html( $j5b_data['checked'] ); ?></dd><dt>Notice Board Last Checked</dt></div><?php endif; ?>
				</dl>
			<?php endif; ?>
		</div>
	</header>

	<section class="j5nc-band">
		<div class="j5nc-wrap j5nc-wrap--wide">
			<form class="j5nc-form j5nc-form--board" action="<?php echo esc_url( j5nc_form_action( $j5b_self ) ); ?>" method="get" role="search">
				<?php j5nc_form_hidden( $j5b_self ); ?>
				<?php if ( $j5b_kind ) : ?><input type="hidden" name="kind" value="<?php echo esc_attr( $j5b_kind ); ?>"><?php endif; ?>
				<?php if ( $j5b_state ) : ?><input type="hidden" name="state" value="<?php echo esc_attr( $j5b_state ); ?>"><?php endif; ?>
				<div class="j5nc-field j5nc-field--q">
					<label for="j5nc-nq">Search Manufacturer Or Model</label>
					<input type="search" id="j5nc-nq" name="nq" maxlength="120" value="<?php echo esc_attr( $j5b_q ); ?>" autocomplete="off" spellcheck="false">
				</div>
				<div class="j5nc-field">
					<label for="j5nc-yr">Year</label>
					<select id="j5nc-yr" name="yr">
						<option value="">All Years</option>
						<?php for ( $y = (int) wp_date( 'Y' ); $y >= 2005; $y-- ) : ?>
							<option value="<?php echo esc_attr( $y ); ?>"<?php selected( (string) $y, $j5b_year ); ?>><?php echo esc_html( $y ); ?></option>
						<?php endfor; ?>
					</select>
				</div>
				<button type="submit" class="j5nc-btn">Search Notices</button>
			</form>

			<nav class="j5nc-chips" aria-label="Filter notices">
				<?php foreach ( $j5b_chips as $c ) : ?>
					<a href="<?php echo esc_url( $j5b_url( $c[1] ) ); ?>" class="j5nc-chip<?php echo $c[2] ? ' is-on' : ''; ?>"<?php echo $c[2] ? ' aria-current="true"' : ''; ?>><?php echo esc_html( $c[0] ); ?></a>
				<?php endforeach; ?>
			</nav>

			<?php if ( ! $j5b_ok ) : ?>
				<p class="j5nc-msg">The notice board is not available right now. Please try again in a little while. NIJ posts its notices at <a href="https://cjttec.org/" rel="noopener" target="_blank">cjttec.org</a>.</p>
			<?php elseif ( ! $j5b_data['rows'] ) : ?>
				<p class="j5nc-msg">No notices match that search. Check the spelling, or <a href="<?php echo esc_url( $j5b_self ); ?>">see all notices</a>.</p>
			<?php else : ?>
				<?php if ( ! empty( $j5b_data['sample'] ) ) : ?><p class="j5nc-msg is-sample">Sample data. The Dealer Portal notices route is not live yet, so only administrators see these rows. Visitors see "not available".</p><?php endif; ?>
				<table class="j5nc-table">
					<thead><tr><th scope="col">Issued</th><th scope="col">Notice</th><th scope="col">Manufacturer</th><th scope="col">Model</th><th scope="col">Status</th><th scope="col">Source</th></tr></thead>
					<tbody>
						<?php foreach ( $j5b_data['rows'] as $n ) : ?>
							<tr>
								<td data-l="Issued"><?php echo esc_html( $n['issued'] ); ?></td>
								<th scope="row" data-l="Notice"><?php echo esc_html( $n['label'] ); ?></th>
								<td data-l="Manufacturer"><?php echo esc_html( $n['manufacturer'] ? $n['manufacturer'] : ( 'other' !== $n['kind'] ? $n['title'] : '' ) ); ?></td>
								<td data-l="Model"><?php echo esc_html( $n['model'] ); ?></td>
								<td data-l="Status"><?php if ( 'other' !== $n['kind'] ) { echo j5nc_badge( $n['open'] ? 'Open' : 'Closed', $n['open'] ? 'bad' : 'mute' ); } // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td>
								<td data-l="Source"><?php if ( $n['url'] ) : ?><a href="<?php echo esc_url( $n['url'] ); ?>" rel="noopener" target="_blank">Read At NIJ</a><?php endif; ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
				<p class="j5nc-checked">
					<?php
					$j5b_from = ( $j5b_page - 1 ) * J5NB_PER_PAGE + 1;
					$j5b_to   = $j5b_from + count( $j5b_data['rows'] ) - 1;
					echo esc_html( 'Showing ' . $j5b_from . ' to ' . $j5b_to . ( null !== $j5b_data['total'] ? ' of ' . number_format_i18n( $j5b_data['total'] ) : '' ) . '.' . ( $j5b_data['checked'] ? ' Notice board checked ' . $j5b_data['checked'] . '.' : '' ) );
					?>
				</p>
				<p class="j5nc-pager">
					<?php if ( $j5b_page > 1 ) : ?><a class="j5nc-btn j5nc-btn--ghost" href="<?php echo esc_url( $j5b_url( array( 'pg' => $j5b_page > 2 ? (string) ( $j5b_page - 1 ) : '' ) ) ); ?>">Newer Notices</a><?php endif; ?>
					<?php if ( $j5b_data['more'] ) : ?><a class="j5nc-btn j5nc-btn--ghost" href="<?php echo esc_url( $j5b_url( array( 'pg' => (string) ( $j5b_page + 1 ) ) ) ); ?>">Older Notices</a><?php endif; ?>
				</p>
			<?php endif; ?>
		</div>
	</section>

	<section class="j5nc-band j5nc-band--alt">
		<div class="j5nc-wrap j5nc-wrap--wide j5nc-two">
			<div>
				<h2 class="j5nc-h2">Advisory Notice</h2>
				<p>NIJ has a question about a model and is reviewing it. While the notice is open it counts against the model, even if the Compliant Products List still reads Active. When NIJ closes one, the closing notice says how the review ended.</p>
			</div>
			<div>
				<h2 class="j5nc-h2">Safety Notice</h2>
				<p>NIJ removed the model from the Compliant Products List. The notice says what NIJ found and what it recommends. Read it in full on NIJ's site.</p>
			</div>
		</div>
	</section>

	<section class="j5nc-band">
		<div class="j5nc-wrap j5nc-wrap--wide j5nc-cta">
			<div>
				<h2 class="j5nc-h2">Hear About The Next Notice</h2>
				<p>ArmorSync checks your own armor against this board every morning and tells you when a notice names something you have. It is free for armor from any manufacturer or dealer, up to 15 units.</p>
			</div>
			<a class="j5nc-btn" href="https://armorsync.j5rescue.com/">Track Your Armor Free</a>
		</div>
	</section>

	<div class="j5nc-wrap j5nc-wrap--wide"><?php j5nc_disclaimer( 'foot' ); ?></div>

</div>
<?php
get_footer();
