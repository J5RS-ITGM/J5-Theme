<?php
/**
 * J5 Fulfillment Status
 * ---------------------
 * Hub-owned presentation + purchasability override for the product stock
 * banner. The hub is the source of truth; it publishes a fulfillment status
 * as product meta and the theme renders the banner and gates the cart.
 *
 * We deliberately do NOT overload WC's inventory states (onbackorder, etc.)
 * for these promises — "made to order" is a fulfillment intent, not a stock
 * shortage. Purchasability for genuinely unavailable statuses (out /
 * discontinued) is enforced here in the theme AND should be enforced hub-side
 * by not publishing a buyable stock status; the cart gate below is a
 * presentation guard, not a substitute for correct inventory data.
 *
 * Meta contract (published by the hub to WC product meta):
 *   _j5_fulfillment            string  status slug ('' / absent = normal)
 *                                      Built-in slugs: in_stock, special,
 *                                      made_to_order, on_order, in_production,
 *                                      final_stock, out, discontinued.
 *                                      Unknown slugs render as special.
 *   _j5_fulfillment_arrival    string  in_production arrival window,
 *                                      start|end as YYYY-MM-DD|YYYY-MM-DD
 *                                      Custom slugs may be added via
 *                                      Settings → J5 Fulfillment.
 *   _j5_fulfillment_note       string  optional sublabel override
 *   _j5_fulfillment_eta        string  optional ISO date (on_order)
 *                                      The three keys above also arrive on
 *                                      each VARIATION (DP, Oct 2026); see
 *                                      J5-VAR-FULFILLMENT-1 at the bottom.
 *   _j5_fulfillment_mixed      string  parent only: 'yes' when options differ
 *   _j5_fulfillment_summary    string  parent only: e.g. "2 of 6 ready to ship"
 *   _j5_fulfillment_replaces   string  optional comma/space list of product IDs
 *                                      that replace this item; rendered by any
 *                                      status with 'replacements' => true
 *                                      (discontinued, final_stock)
 *
 * Status labels, default notes, visual state, and buyability are editable in
 * wp-admin (Settings → J5 Fulfillment); see inc/j5-fulfillment-admin.php.
 * These are global label definitions, not per-product data, so editing them
 * does not conflict with the hub being the source of truth for product data.
 *
 * A set status OVERRIDES the inventory-derived banner for simple and variable
 * products. For variable products it also locks the banner so j5-shop.js does
 * not flip it on variation select (per-option availability dots still update).
 *
 * @package astra-child
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Whitelist of visual states the theme knows how to render, with a label for
 * the admin UI. Every status (built-in or custom) maps to one of these so the
 * banner has a color and the swatch/card dots resolve. Adding a brand-new
 * visual state requires CSS, so custom statuses reuse these four.
 *
 * @return array slug => human label
 */
function j5_fulfillment_states() {
	return array(
		'in'           => 'Green (available)',
		'special'      => 'Gold (special / lead time)',
		'out'          => 'Red (unavailable)',
		'discontinued' => 'Muted (discontinued)',
	);
}

/**
 * Seed/default statuses. Used to initialize the editable option on first load
 * and as a fallback if the option is ever emptied. Keyed by slug (the value
 * the hub publishes to _j5_fulfillment).
 *
 * 'replacements' => true means the status renders the "see these instead"
 * block from _j5_fulfillment_replaces. This is decoupled from buyability so a
 * status can be BOTH purchasable and show successors (final_stock).
 *
 * 'banner_lock' => true pins the stock banner to this status on variable
 * products, so variation selection cannot overwrite it. Use it only when the
 * status asserts something the per-variation data cannot — a lead time, an
 * inbound shipment, a discontinuation. Leave it false for statuses that merely
 * restate availability ('in_stock', 'special'); locking those freezes the
 * banner on a stale headline while the option pills correctly show otherwise.
 *
 * @return array
 */
function j5_fulfillment_default_types() {
	return array(
		'in_stock' => array(
			'state'        => 'in',
			'label'        => 'IN STOCK',
			'note'         => 'ready to ship',
			'buyable'      => true,
			'replacements' => false,
			'banner_lock'  => false,
			'ack'          => '',
		),
		'special' => array(
			'state'        => 'special',
			'label'        => 'SPECIAL ORDER',
			'note'         => 'ships from manufacturer · allow extra time',
			'buyable'      => true,
			'replacements' => false,
			'banner_lock'  => false,
			'ack'          => 'special_order',
		),
		'made_to_order' => array(
			'state'        => 'special',
			'label'        => 'MADE TO ORDER',
			'note'         => 'built to spec · extended lead time',
			'buyable'      => true,
			'replacements' => false,
			'banner_lock'  => true,
			'ack'          => 'made_to_order',
		),
		'on_order' => array(
			'state'        => 'special',
			'label'        => 'ON ORDER',
			'note'         => 'inbound stock · contact us for ETA',
			'buyable'      => true,
			'replacements' => false,
			'banner_lock'  => true,
			'ack'          => '',
		),
		// J5-IN-PRODUCTION-1: DP vendor confirmed the build; arrival window in
		// _j5_fulfillment_arrival. Same logic as special (buyable on backorder,
		// special_order ack, BackOrder schema); only the banner is blue.
		'in_production' => array(
			'state'        => 'special',
			'label'        => 'IN PRODUCTION',
			'note'         => 'being built now · arrival date to follow',
			'buyable'      => true,
			'replacements' => false,
			'banner_lock'  => false,
			'ack'          => 'special_order',
		),
		'final_stock' => array(
			'state'        => 'special',
			'label'        => 'FINAL STOCK',
			'note'         => 'discontinued · limited units remaining',
			'buyable'      => true,
			'replacements' => true,
			'banner_lock'  => true,
			'ack'          => '',
		),
		'out' => array(
			'state'        => 'out',
			'label'        => 'OUT OF STOCK',
			'note'         => 'contact us for ETA',
			'buyable'      => false,
			'replacements' => false,
			'banner_lock'  => true,
			'ack'          => '',
		),
		'discontinued' => array(
			'state'        => 'discontinued',
			'label'        => 'DISCONTINUED',
			'note'         => 'no longer available',
			'buyable'      => false,
			'replacements' => true,
			'banner_lock'  => true,
			'ack'          => '',
		),
	);
}

/**
 * Option key holding the editable status definitions.
 */
const J5_FULFILLMENT_OPTION = 'j5_fulfillment_types';

/**
 * Active status definitions — editable via Settings → J5 Fulfillment.
 * Reads the option, seeding it from defaults the first time. Each entry is
 * validated so a malformed option can never break rendering.
 *
 * @return array
 */
function j5_fulfillment_types() {
	$stored = get_option( J5_FULFILLMENT_OPTION, null );

	if ( ! is_array( $stored ) || empty( $stored ) ) {
		return j5_fulfillment_default_types();
	}

	$valid_states = array_keys( j5_fulfillment_states() );
	// Back-compat seed for the 'ack' field (see below). Special order and made
	// to order promise different things — one is sourced for the buyer, the
	// other is built for them — so they carry separate acknowledgments rather
	// than sharing one generic lead-time notice.
	$ack_seed     = array(
		'special'       => 'special_order',
		'made_to_order' => 'made_to_order',
		'in_production' => 'special_order',
	);
	$clean        = array();

	foreach ( $stored as $slug => $def ) {
		$slug = sanitize_key( $slug );
		if ( '' === $slug || ! is_array( $def ) ) {
			continue;
		}
		$state = isset( $def['state'] ) && in_array( $def['state'], $valid_states, true )
			? $def['state']
			: 'in';
		$clean[ $slug ] = array(
			'state'        => $state,
			'label'        => isset( $def['label'] ) ? (string) $def['label'] : strtoupper( str_replace( '_', ' ', $slug ) ),
			'note'         => isset( $def['note'] ) ? (string) $def['note'] : '',
			'buyable'      => ! empty( $def['buyable'] ),
			// Back-compat: status lists saved before the 'replacements' flag
			// existed have no such key. 'discontinued' always showed the
			// replacement block, so default it on when the key is absent.
			'replacements' => array_key_exists( 'replacements', $def )
				? ! empty( $def['replacements'] )
				: ( 'discontinued' === $slug ),
			// Back-compat: status lists saved before 'banner_lock' existed have
			// no such key. Before this flag the banner locked whenever ANY
			// status was set, which froze correct per-variation availability on
			// variable products (a Small marked SPECIAL ORDER still showed a
			// green IN STOCK headline).
			//
			// The lock should hold only for statuses asserting a parent-level
			// truth the per-variation data cannot express: a lead time, an
			// inbound shipment, a discontinuation. Two statuses assert nothing
			// extra and must stay live — 'in_stock', and 'special', which is
			// precisely what a WC backorder already means and is the state the
			// JS derives per variation anyway. Locking either one would freeze
			// the signal that varies most.
			'banner_lock'  => array_key_exists( 'banner_lock', $def )
				? ! empty( $def['banner_lock'] )
				: ! in_array( $slug, array( 'in_stock', 'special' ), true ),
			// Acknowledgment implied by this status. Any product carrying the
			// status inherits this acknowledgment slug on top of its own
			// _j5_acknowledgments meta, so the buyer must affirm the lead-time
			// terms before checkout and the affirmation is recorded on the
			// order.
			//
			// Back-compat: status lists saved before this field existed have no
			// such key. Default it on for the two statuses that promise a lead
			// time rather than stock on hand — those are the orders where the
			// buyer is agreeing to wait, and where that agreement is worth
			// recording. Every other status defaults to none.
			//
			// The slug is only a reference; j5_ack_for_product() validates it
			// against j5_ack_definitions() and silently drops it if no such
			// acknowledgment exists. A dangling reference therefore degrades to
			// "no gate" rather than breaking checkout.
			'ack'          => array_key_exists( 'ack', $def )
				? sanitize_key( (string) $def['ack'] )
				: ( isset( $ack_seed[ $slug ] ) ? $ack_seed[ $slug ] : '' ),
		);
	}

	if ( empty( $clean ) ) {
		return j5_fulfillment_default_types();
	}

	// J5-IN-PRODUCTION-1: saved status lists predate in_production; add it so a
	// DP push never resolves to nothing. Saving J5 Apps -> Fulfillment keeps it.
	if ( ! isset( $clean['in_production'] ) ) {
		$defaults               = j5_fulfillment_default_types();
		$clean['in_production'] = $defaults['in_production'];
	}

	return $clean;
}

/**
 * Format an expected-arrival date relative to today.
 *
 * Deliberately vague at distance and precise up close, which matches how
 * reliable a supplier ETA actually is: "arriving in about 3 weeks" two months
 * out, "arriving this week" when it's imminent. Avoids the staleness of a
 * hardcoded "ETA 2-3 weeks" that still says 2-3 weeks a month later.
 *
 * A date in the past means the shipment is late — say so plainly rather than
 * rendering a negative interval or silently showing nothing.
 *
 * @param string $iso Date string (ISO 'YYYY-MM-DD' preferred; anything
 *                    strtotime() understands is accepted).
 * @return string Human phrase, or '' if unparseable.
 */
function j5_format_eta( $iso ) {
	$ts = strtotime( $iso );
	if ( false === $ts ) {
		return '';
	}

	// Compare date-to-date in site time; ignore time-of-day.
	$today  = strtotime( current_time( 'Y-m-d' ) );
	$target = strtotime( gmdate( 'Y-m-d', $ts ) );
	$days   = (int) round( ( $target - $today ) / DAY_IN_SECONDS );

	if ( $days < 0 ) {
		$text = 'arrival delayed · contact us for status';
	} elseif ( 0 === $days ) {
		$text = 'arriving today';
	} elseif ( 1 === $days ) {
		$text = 'arriving tomorrow';
	} elseif ( $days <= 7 ) {
		$text = 'arriving this week';
	} elseif ( $days <= 14 ) {
		$text = 'arriving in about 2 weeks';
	} elseif ( $days <= 35 ) {
		$weeks = (int) max( 2, round( $days / 7 ) );
		$text  = sprintf( 'arriving in about %d weeks', $weeks );
	} elseif ( $days <= 75 ) {
		$text = 'arriving in about 2 months';
	} else {
		$months = (int) max( 2, round( $days / 30 ) );
		$text   = sprintf( 'arriving in about %d months', $months );
	}

	/**
	 * Filter the rendered ETA phrase.
	 *
	 * @param string $text Human phrase.
	 * @param int    $days Whole days until arrival (negative = overdue).
	 * @param string $iso  Original stored value.
	 */
	return apply_filters( 'j5_eta_text', $text, $days, $iso );
}

/**
 * J5-IN-PRODUCTION-1: parse _j5_fulfillment_arrival "YYYY-MM-DD|YYYY-MM-DD"
 * (start|end, same day twice for a one-day window). Bad input = null.
 *
 * @return array{start: string, end: string}|null
 */
function j5_parse_arrival( $raw ) {
	$raw = trim( (string) $raw );
	if ( '' === $raw ) {
		return null;
	}
	$parts = array_map( 'trim', explode( '|', $raw ) );
	$start = $parts[0];
	$end   = isset( $parts[1] ) && '' !== $parts[1] ? $parts[1] : $start;
	$ok    = function ( $d ) {
		return (bool) preg_match( '/^\d{4}-\d{2}-\d{2}$/', $d ) && checkdate( (int) substr( $d, 5, 2 ), (int) substr( $d, 8, 2 ), (int) substr( $d, 0, 4 ) );
	};
	if ( ! $ok( $start ) || ! $ok( $end ) ) {
		return null;
	}
	if ( $end < $start ) {
		list( $start, $end ) = array( $end, $start );
	}
	return array( 'start' => $start, 'end' => $end );
}

/**
 * "Est. arrival Nov 11 to Nov 13, 2026" / "Est. arrival Nov 11, 2026" /
 * "Est. arrival Dec 30, 2026 to Jan 2, 2027".
 */
function j5_arrival_text( $start, $end ) {
	$s = strtotime( $start . ' 12:00:00 UTC' );
	$e = strtotime( $end . ' 12:00:00 UTC' );
	if ( $start === $end ) {
		$text = 'Est. arrival ' . gmdate( 'M j, Y', $s );
	} elseif ( gmdate( 'Y', $s ) === gmdate( 'Y', $e ) ) {
		$text = 'Est. arrival ' . gmdate( 'M j', $s ) . ' to ' . gmdate( 'M j, Y', $e );
	} else {
		$text = 'Est. arrival ' . gmdate( 'M j, Y', $s ) . ' to ' . gmdate( 'M j, Y', $e );
	}
	return apply_filters( 'j5_arrival_text', $text, $start, $end );
}

/**
 * Banner look for a resolved status: its tone when set (in_production = info,
 * blue), else its state. Display only; logic keeps using 'state'.
 */
function j5_fulfillment_banner_state( $f ) {
	if ( ! is_array( $f ) ) {
		return '';
	}
	return ! empty( $f['tone'] ) ? $f['tone'] : $f['state'];
}

/**
 * Resolve the active fulfillment override for a product, if any.
 *
 * Returns an array (type, state, label, note, buyable, replacements,
 * banner_lock, replaces[]) or null
 * when there is no override and normal stock rendering should apply.
 *
 * @param WC_Product|int $product
 * @return array|null
 */
function j5_get_fulfillment( $product ) {
	if ( is_numeric( $product ) ) {
		$product = wc_get_product( $product );
	}
	if ( ! $product instanceof WC_Product ) {
		return null;
	}

	$type = sanitize_key( (string) $product->get_meta( '_j5_fulfillment', true ) );

	$types = j5_fulfillment_types();

	// J5-FACTORY-ORDER-1: a factory order with no status yet still resolves,
	// as a special order, so the lead time is never silently dropped.
	$lead = j5_product_lead_weeks( $product );
	if ( ( '' === $type || ! isset( $types[ $type ] ) ) && null !== $lead && isset( $types['special'] ) ) {
		$type = 'special';
	}

	if ( '' === $type ) {
		return null;
	}
	// J5-IN-PRODUCTION-1: a slug this theme doesn't know yet (a new DP state)
	// renders as a special order instead of disappearing.
	$raw_type = $type;
	if ( ! isset( $types[ $type ] ) ) {
		if ( ! isset( $types['special'] ) ) {
			return null;
		}
		$type = 'special';
	}

	$def  = $types[ $type ];
	$note = trim( wp_strip_all_tags( (string) $product->get_meta( '_j5_fulfillment_note', true ) ) );

	// Parse replacement product IDs (discontinued successors).
	$replaces_raw = (string) $product->get_meta( '_j5_fulfillment_replaces', true );
	$replaces     = array();
	if ( '' !== $replaces_raw ) {
		foreach ( preg_split( '/[\s,]+/', $replaces_raw ) as $rid ) {
			$rid = absint( $rid );
			if ( $rid ) {
				$replaces[] = $rid;
			}
		}
		$replaces = array_values( array_unique( $replaces ) );
	}

	// Expected arrival date (_j5_fulfillment_eta, ISO YYYY-MM-DD). Rendered
	// relative to today so it stays accurate as the date approaches, instead
	// of a hardcoded "2-3 weeks" that silently rots. An explicit
	// _j5_fulfillment_note always wins — that's the escape hatch for nuance a
	// single date can't express (e.g. split batches arriving per size).
	$eta_raw  = trim( (string) $product->get_meta( '_j5_fulfillment_eta', true ) );
	$eta_text = ( '' !== $eta_raw ) ? j5_format_eta( $eta_raw ) : '';

	// Note precedence: explicit note → relative ETA → status default.
	if ( '' !== $note ) {
		$resolved_note = $note;
	} elseif ( '' !== $eta_text ) {
		$resolved_note = $eta_text;
	} else {
		$resolved_note = $def['note'];
	}

	// J5-FACTORY-ORDER-1: a lead time is the more specific promise, so it
	// replaces the label and note. State, buyability and ack stay those of
	// the status (special), so the banner color, cart and schema don't change.
	$label = $def['label'];
	$tone  = '';
	if ( 'in_production' === $type ) {
		// J5-IN-PRODUCTION-1: blue banner; note from DP, else the arrival window.
		$tone    = 'info';
		$arrival = j5_parse_arrival( $product->get_meta( '_j5_fulfillment_arrival', true ) );
		if ( $arrival && $arrival['end'] < current_time( 'Y-m-d' ) ) {
			$resolved_note = 'In production, arriving soon';
		} elseif ( '' !== $note ) {
			$resolved_note = $note;
		} elseif ( $arrival ) {
			$resolved_note = j5_arrival_text( $arrival['start'], $arrival['end'] );
		} else {
			$resolved_note = $def['note'];
		}
	} elseif ( null !== $lead ) {
		$label         = j5_factory_label();
		$resolved_note = $lead['text'];
	}

	return array(
		'type'         => $type,
		'raw_type'     => $raw_type,
		'state'        => $def['state'],
		'tone'         => $tone,
		'label'        => $label,
		'note'         => $resolved_note,
		'lead'         => $lead,
		'eta'          => $eta_raw,
		'buyable'      => (bool) $def['buyable'],
		'replacements' => ! empty( $def['replacements'] ),
		'banner_lock'  => ! empty( $def['banner_lock'] ),
		'ack'          => isset( $def['ack'] ) ? (string) $def['ack'] : '',
		'replaces'     => $replaces,
	);
}

/**
 * The acknowledgment slug implied by a product's fulfillment status, if any.
 *
 * Kept as a thin accessor so the acknowledgments module can ask the question
 * without reaching into the status definition array itself. Returns '' when
 * the product has no status, or its status implies no acknowledgment.
 *
 * Variations inherit the parent's status (the meta is parent-level), which
 * matches how j5_ack_for_product() resolves product-attached acknowledgments.
 *
 * @param WC_Product|int $product
 * @return string Acknowledgment slug, or '' for none.
 */
function j5_fulfillment_ack_slug( $product ) {
	$f = j5_get_fulfillment( $product );

	return ( is_array( $f ) && ! empty( $f['ack'] ) ) ? sanitize_key( $f['ack'] ) : '';
}

/**
 * Whether a fulfillment override forbids purchase.
 *
 * @param array|null $f Result of j5_get_fulfillment().
 * @return bool
 */
function j5_fulfillment_blocks_cart( $f ) {
	return is_array( $f ) && false === $f['buyable'];
}

/**
 * Render the "see these instead" replacement block. Shown for any status whose
 * definition sets 'replacements' => true (discontinued, final_stock, or a
 * custom status). Server-rendered (crawlable) so link equity flows to the
 * successors. Falls back to a contact line when no replacements are configured.
 *
 * Copy varies by buyability: a still-purchasable status (final stock) should
 * not claim the product is unavailable.
 *
 * @param array $f Result of j5_get_fulfillment().
 */
function j5_render_discontinued_block( $f ) {
	if ( ! is_array( $f ) || empty( $f['replacements'] ) ) {
		return;
	}

	$still_buyable = ! empty( $f['buyable'] );
	$heading       = $still_buyable
		? 'Discontinued — final units available'
		: 'This product has been discontinued';
	$subline       = $still_buyable
		? 'Once these sell out, consider:'
		: 'Consider these current alternatives:';

	$replacements = array();
	foreach ( $f['replaces'] as $rid ) {
		$rp = wc_get_product( $rid );
		if ( $rp && $rp->is_visible() && 'publish' === get_post_status( $rid ) ) {
			$replacements[] = $rp;
		}
	}

	echo '<div class="j5-discontinued-block">';

	if ( ! empty( $replacements ) ) {
		echo '<div class="j5-discontinued-head">' . esc_html( $heading ) . '</div>';
		echo '<p class="j5-discontinued-sub">' . esc_html( $subline ) . '</p>';
		echo '<div class="j5-discontinued-alts">';
		foreach ( $replacements as $rp ) {
			$img = $rp->get_image( 'woocommerce_thumbnail', array( 'alt' => function_exists( 'j5_product_image_alt' ) ? j5_product_image_alt( $rp->get_image_id(), $rp->get_name() ) : $rp->get_name() ) ); // J5-IMG-ALT
			printf(
				'<a class="j5-alt-card" href="%1$s"><span class="j5-alt-thumb">%2$s</span><span class="j5-alt-info"><span class="j5-alt-name">%3$s</span><span class="j5-alt-price">%4$s</span></span></a>',
				esc_url( get_permalink( $rp->get_id() ) ),
				$img, // WC-generated <img>, already escaped by core.
				esc_html( $rp->get_name() ),
				wp_kses_post( $rp->get_price_html() )
			);
		}
		echo '</div>';
	} else {
		echo '<div class="j5-discontinued-head">' . esc_html( $heading ) . '</div>';
		echo '<p class="j5-discontinued-sub">Contact us and we\'ll help you find a comparable replacement.</p>';
		echo '<a class="j5-discontinued-contact" href="' . esc_url( home_url( '/contact/' ) ) . '">Contact Us →</a>';
	}

	echo '</div>';
}

/* ============================================================================
 *  J5-VAR-FULFILLMENT-1 (2026-10-18) — per-variation availability banner
 *
 *  The dealer portal (DP) now publishes _j5_fulfillment / _note / _eta on each
 *  VARIATION, plus two parent keys:
 *    _j5_fulfillment_mixed    'yes' when sellable options differ, else ''
 *    _j5_fulfillment_summary  plain text, e.g. "2 of 6 options ready to ship"
 *
 *  The banner is presentation only. Add to cart stays gated by each
 *  variation's WC stock_status (instock / onbackorder buyable, outofstock
 *  not), exactly as before.
 * ========================================================================== */

/**
 * Parent-level "options differ" flag and summary line for a variable product.
 *
 * @param WC_Product $product
 * @return array { mixed: bool, summary: string }
 */
function j5_fulfillment_mixed( $product ) {
	if ( ! $product instanceof WC_Product || ! $product->is_type( 'variable' ) ) {
		return array( 'mixed' => false, 'summary' => '' );
	}

	$mixed   = 'yes' === strtolower( trim( (string) $product->get_meta( '_j5_fulfillment_mixed', true ) ) );
	$summary = trim( wp_strip_all_tags( (string) $product->get_meta( '_j5_fulfillment_summary', true ) ) );

	return array( 'mixed' => $mixed, 'summary' => $summary );
}

/**
 * Expose each variation's own fulfillment status to the variations JSON the
 * front end reads (found_variation). Resolved through j5_get_fulfillment(), so
 * labels come from J5 Apps -> Fulfillment and the note follows the usual
 * precedence: variation note -> relative ETA -> status default.
 *
 * A variation with no _j5_fulfillment yet (published before DP's per-variation
 * sweep) gets no key, and j5-shop.js falls back to the stock_status-derived
 * banner it has always used. That is deliberately NOT the parent status: the
 * parent carries the BEST status across options, so falling back to it would
 * show IN STOCK on an option that is out.
 */
add_filter( 'woocommerce_available_variation', function ( $data, $product, $variation ) {
	if ( ! $variation instanceof WC_Product_Variation ) {
		return $data;
	}

	$f = j5_get_fulfillment( $variation );
	if ( ! is_array( $f ) ) {
		return $data;
	}

	$data['j5_fulfillment'] = array(
		'type'  => $f['type'],
		'state' => $f['state'],
		'tone'  => $f['tone'],
		'label' => $f['label'],
		'note'  => $f['note'],
	);

	return $data;
}, 20, 3 );

/* ============================================================================
 *  J5-FACTORY-ORDER-1 (2026-10-20) — factory order with a lead time
 *
 *  DP's third no-stock policy. Per variation (or simple product), DP pushes:
 *    stock_status        onbackorder           (buyable, same as special)
 *    _j5_fulfillment     special
 *    _j5_fulfillment_note "Ships in 4 to 6 weeks"
 *    _j5_lead_weeks      "4-6" | "4" | ""      ("" = not a factory order)
 *
 *  Factory = onbackorder AND _j5_lead_weeks parses. Anything else falls back
 *  to plain special order, so a variation leaving factory order (DP sends "")
 *  reverts on its own. The visual state stays 'special' (gold), the cart and
 *  the special_order acknowledgment are unchanged, and the schema stays
 *  BackOrder (inc/j5-product-schema.php reads the state, not the label).
 * ========================================================================== */

/**
 * Parse a lead-time value: "4", "4-6", "4 - 6", "4–6", "4 to 6".
 *
 * @param string $raw
 * @return array|null { min: int, max: int } or null when empty/invalid.
 */
function j5_parse_lead_weeks( $raw ) {
	$raw = trim( (string) $raw );
	if ( '' === $raw ) {
		return null;
	}
	if ( ! preg_match( '/^(\d{1,3})(?:\s*(?:-|\x{2013}|\x{2014}|to)\s*(\d{1,3}))?$/iu', $raw, $m ) ) {
		return null;
	}
	$min = (int) $m[1];
	$max = isset( $m[2] ) && '' !== $m[2] ? (int) $m[2] : $min;
	if ( $min < 1 ) {
		return null;
	}
	if ( $max < $min ) {
		list( $min, $max ) = array( $max, $min );
		if ( $min < 1 ) {
			return null;
		}
	}
	return array( 'min' => $min, 'max' => $max );
}

/**
 * Shopper-facing lead-time line: "Ships in 4 to 6 weeks" / "Ships in 4 weeks".
 *
 * @param int $min
 * @param int $max
 * @return string
 */
function j5_lead_weeks_text( $min, $max ) {
	if ( $min === $max ) {
		$text = sprintf( 'Ships in %d %s', $min, 1 === $min ? 'week' : 'weeks' );
	} else {
		$text = sprintf( 'Ships in %d to %d weeks', $min, $max );
	}
	return apply_filters( 'j5_lead_weeks_text', $text, $min, $max );
}

/**
 * Compact lead time for option labels: "4-6 weeks" / "4 weeks" / "1 week".
 *
 * @param int $min
 * @param int $max
 * @return string
 */
function j5_lead_weeks_short( $min, $max ) {
	if ( $min === $max ) {
		$text = sprintf( '%d %s', $min, 1 === $min ? 'week' : 'weeks' );
	} else {
		$text = sprintf( '%d-%d weeks', $min, $max );
	}
	return apply_filters( 'j5_lead_weeks_short', $text, $min, $max );
}

/**
 * Banner headline for a factory order. Filterable.
 *
 * @return string
 */
function j5_factory_label() {
	return (string) apply_filters( 'j5_factory_label', 'FACTORY ORDER' );
}

/**
 * The factory lead time for a product or variation, or null when it is not a
 * factory order (not on backorder, or no usable _j5_lead_weeks).
 *
 * @param WC_Product $product
 * @return array|null { min, max, text }
 */
function j5_product_lead_weeks( $product ) {
	if ( ! $product instanceof WC_Product || 'onbackorder' !== $product->get_stock_status() ) {
		return null;
	}
	$lead = j5_parse_lead_weeks( $product->get_meta( '_j5_lead_weeks', true ) );
	if ( null === $lead ) {
		return null;
	}
	$lead['text'] = j5_lead_weeks_text( $lead['min'], $lead['max'] );
	return $lead;
}

/**
 * Expose the lead time to the variations JSON. j5_stock_state stays
 * 'special' so every existing consumer keeps working; j5-shop.js reads
 * j5_lead_text to label the option and the banner.
 */
add_filter( 'woocommerce_available_variation', function ( $data, $product, $variation ) {
	if ( ! $variation instanceof WC_Product_Variation ) {
		return $data;
	}
	$lead = j5_product_lead_weeks( $variation );
	if ( null !== $lead ) {
		$data['j5_lead_text']  = $lead['text'];
		// Compact form for pills and dropdown options: "4-6 weeks".
		$data['j5_lead_short'] = j5_lead_weeks_short( $lead['min'], $lead['max'] );
	}
	// J5-IN-PRODUCTION-1: an in-production option is labeled "In production"
	// on pills and dropdown options (not "Special order"), through the same
	// path factory lead times use. j5_stock_state stays 'special'.
	$f = j5_get_fulfillment( $variation );
	if ( is_array( $f ) && 'in_production' === $f['type'] ) {
		$data['j5_lead_text']     = $f['note'];
		$data['j5_lead_short']    = 'In production';
		$data['j5_in_production'] = true;
	}
	return $data;
}, 21, 3 );

/* ============================================================================
 *  J5-CARD-STOCK-1 (2026-11-10) — stock badge on product cards (shop,
 *  category, related products, home)
 *
 *  Cards used $product->is_in_stock(), which WooCommerce answers TRUE for
 *  backorder, so special orders showed a green IN STOCK. The badge now
 *  follows the same rules as the product page:
 *    - a parent status that pins the banner (banner_lock: made to order,
 *      on order, final stock, out, discontinued) shows that status;
 *    - otherwise each option is judged on its own: stock_status first
 *      (instock / onbackorder / outofstock), then its _j5_fulfillment when
 *      that says something stricter than "in";
 *    - a variable product is IN STOCK when any option is in stock, else
 *      SPECIAL ORDER (IN PRODUCTION when every special option is being
 *      built), else OUT OF STOCK.
 *  The parent's own in_stock/special meta is NOT trusted for variable
 *  products: it carries the best status across options.
 * ========================================================================== */

/** 'in' | 'special' | 'production' | 'out' for one product or variation ID. */
function j5_card_stock_state_for_id( $id ) {
	$status = (string) get_post_meta( $id, '_stock_status', true );
	$state  = 'onbackorder' === $status ? 'special' : ( 'outofstock' === $status ? 'out' : 'in' );

	$type = sanitize_key( (string) get_post_meta( $id, '_j5_fulfillment', true ) );
	if ( '' !== $type ) {
		$types = j5_fulfillment_types();
		$fs    = isset( $types[ $type ]['state'] ) ? $types[ $type ]['state'] : 'special';
		if ( 'discontinued' === $fs ) {
			$fs = 'out';
		}
		// A status can only make an option stricter than its stock says.
		$rank = array( 'in' => 0, 'special' => 1, 'out' => 2 );
		if ( isset( $rank[ $fs ] ) && $rank[ $fs ] > $rank[ $state ] ) {
			$state = $fs;
		}
		if ( 'in_production' === $type && 'special' === $state ) {
			$state = 'production';
		}
	}
	return $state;
}

/**
 * Card badge for a product: array( 'class' => ..., 'label' => ... ) or null.
 *
 * @param WC_Product $product
 * @return array|null
 */
function j5_card_stock_badge( $product ) {
	if ( ! $product instanceof WC_Product ) {
		return null;
	}
	$look = array(
		'in'         => array( 'class' => 'stock', 'label' => '● IN STOCK' ),
		'special'    => array( 'class' => 'special', 'label' => '● SPECIAL ORDER' ),
		'production' => array( 'class' => 'production', 'label' => '● IN PRODUCTION' ),
		'out'        => array( 'class' => 'out', 'label' => 'OUT OF STOCK' ),
	);

	// A pinned parent status speaks for the whole product.
	$f = j5_get_fulfillment( $product );
	if ( is_array( $f ) && ! empty( $f['banner_lock'] ) ) {
		$s     = 'in' === $f['state'] ? 'in' : ( 'special' === $f['state'] ? 'special' : 'out' );
		$badge = $look[ $s ];
		$badge['label'] = ( 'out' === $s ? '' : '● ' ) . strtoupper( wp_specialchars_decode( (string) $f['label'], ENT_QUOTES ) );
		return apply_filters( 'j5_card_stock_badge', $badge, $product );
	}

	if ( $product->is_type( 'variable' ) ) {
		$ids = $product->get_visible_children();
		if ( ! $ids ) {
			return apply_filters( 'j5_card_stock_badge', null, $product );
		}
		update_meta_cache( 'post', $ids );
		$seen = array();
		foreach ( $ids as $vid ) {
			$seen[ j5_card_stock_state_for_id( $vid ) ] = true;
		}
		if ( isset( $seen['in'] ) ) {
			$s = 'in';
		} elseif ( isset( $seen['special'] ) ) {
			$s = 'special';
		} elseif ( isset( $seen['production'] ) ) {
			$s = 'production';
		} else {
			$s = 'out';
		}
	} else {
		$s = j5_card_stock_state_for_id( $product->get_id() );
	}

	return apply_filters( 'j5_card_stock_badge', $look[ $s ], $product );
}
