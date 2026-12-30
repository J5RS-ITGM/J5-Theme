<?php
/**
 * J5 Rescue Supply — standalone theme functions
 *
 * Migrated from astra-child (2026-09). No parent theme.
 * Loads inc/ modules via J5-<AREA>-REQUIRES marker blocks.
 *
 * @package astra-child
 */

if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Version constant. Name kept from the child theme for compatibility —
 * inc/j5-cart-checkout-setup.php (and possibly future modules) reference it.
 */
define( 'CHILD_THEME_ASTRA_CHILD_VERSION', '2.0.0' );

// === J5-THEME-SETUP-REQUIRES-START ===
// Standalone theme declarations (title tag, thumbnails, WooCommerce support,
// custom logo, HTML5). Previously supplied by the Astra parent.
require_once get_stylesheet_directory() . '/inc/j5-theme-setup.php';

// Self-hosted brand fonts (Bebas Neue, Barlow, Barlow Condensed, JetBrains Mono,
// Chakra Petch) loaded site-wide. Replaces all Google Fonts requests.
require_once get_stylesheet_directory() . '/inc/j5-fonts.php';
// Front-end performance: inline fonts, skip unused WC/MXM CSS, defer non-critical JS.
require_once get_stylesheet_directory() . '/inc/j5-perf.php';

// Free shipping threshold + body armor exclusion (reads WooCommerce setting).
require_once get_stylesheet_directory() . '/inc/j5-free-shipping.php';

// LE-only purchases require an approved LE / Licensed Security ID (j5-verification pipeline -> DP).
require_once get_stylesheet_directory() . '/inc/j5-le-verification.php';
// Branded ID approved / rejected emails (WooCommerce > Settings > Emails).
require_once get_stylesheet_directory() . '/inc/j5-id-emails.php';
// Order status view (order received + My Account > View order) and the email link to it.
require_once get_stylesheet_directory() . '/inc/j5-order-view.php';
// My Account > Service Discount page (shows the coupon from any approved claim) + dashboard card.
require_once get_stylesheet_directory() . '/inc/j5-service-discount.php';

// Per-product Request a Quote button / quote-only mode (DP _j5_quote_mode or tags).
require_once get_stylesheet_directory() . '/inc/j5-quote-mode.php';
// Retired products (closeout / discontinued): No longer carried panel + in-stock alternatives.
require_once get_stylesheet_directory() . '/inc/j5-closeout.php';
// [j5_threat_matrix]: DP armor spec (_j5_armor_spec) on product pages (Specifications tab).
require_once get_stylesheet_directory() . '/inc/j5-threat-matrix.php';
// [j5_spec_tables]: DP verified spec tables (_j5_spec_tables) on the Specifications tab + Product additionalProperty. J5-SPEC-TABLES
require_once get_stylesheet_directory() . '/inc/j5-spec-tables.php';
// My Account registration spam guard: honeypot, time trap, per-IP limit. J5-REGISTER-GUARD
require_once get_stylesheet_directory() . '/inc/j5-register-guard.php';
// DP product options / add-ons (_j5_options): product page, cart price, order line meta for the DP.
require_once get_stylesheet_directory() . '/inc/j5-product-options.php';
// Factory order savings: page line (no number) + auto-applied virtual coupon in cart (DP _j5_factory_discount).
require_once get_stylesheet_directory() . '/inc/j5-factory-savings.php';
// ArmorSync in-stock plates on plate product pages: live from the DP, masked serials, age discount in cart. Off until wp-config sets J5_ARMORSYNC_SECRET.
require_once get_stylesheet_directory() . '/inc/j5-armorsync-units.php';
// Check Your Armor: public NIJ checker. Store route j5/v1/nij-check calls the DP server side with the ArmorSync secret. WC_NIJ_CHECKER_CONTRACT_1.
require_once get_stylesheet_directory() . '/inc/j5-nij-check.php';
// Plate singles: pages open on "Set of 2 plates"; 2+ single plates in the cart combine into sets. See file header.
require_once get_stylesheet_directory() . '/inc/j5-plate-singles.php';
// Named discount rows (Factory order savings / Plate Age Discount / Coupon: CODE) in emails, documents, thank-you; per-line "Savings" meta.
require_once get_stylesheet_directory() . '/inc/j5-order-discounts.php';
// === J5-DEALS-REWARDS-REQUIRES-START === (WC_DEALS_BUNDLES_CONTRACT_1, WC_REWARDS_CONTRACT_1, 2026-12-10)
require_once get_stylesheet_directory() . '/inc/j5-deals.php';            // PUT/GET /j5/v1/deals, deal coupons j5-deal-<id>
require_once get_stylesheet_directory() . '/inc/j5-bundles.php';          // bundle pages + component lines, coupons j5-bundle-<id>
require_once get_stylesheet_directory() . '/inc/j5-rewards/j5-rewards.php'; // /j5/v1/rewards*, ledger, Reward Center
require_once get_stylesheet_directory() . '/inc/j5-home-rewards-deals.php'; // home page Rewards + Deals & Bundles sections
require_once get_stylesheet_directory() . '/inc/j5-home-settings.php'; // J5 Apps > Home Page: Shop by Category show/hide + cards
// === J5-DEALS-REWARDS-REQUIRES-END ===
// Shipping rates/totals rounded to cents: MxMerchant rejects sub-cent shipAmount (orders cancelled unpaid).
require_once get_stylesheet_directory() . '/inc/j5-shipping-rounding.php';
// Documents: Receipt / Invoice / Packing slip PDFs (emails, My Account, wp-admin). Self-contained in inc/j5-documents/.
require_once get_stylesheet_directory() . '/inc/j5-documents/j5-documents.php';

// Cart Recovery: abandoned-cart reminders + unpaid-checkout follow-up. Settings in WooCommerce > Cart Recovery. Self-contained in inc/j5-cart-recovery/.
require_once get_stylesheet_directory() . '/inc/j5-cart-recovery/j5-cart-recovery.php';

// [j5_rfq] native quote page: live DP catalog search, submits to the DP quote inbox.
require_once get_stylesheet_directory() . '/inc/j5-rfq.php';

// Our thankyou.php renders its own order summary; drop WC's default details table so it doesn't print twice.
add_action( 'init', function () { remove_action( 'woocommerce_thankyou', 'woocommerce_order_details_table', 10 ); } );
// === J5-THEME-SETUP-REQUIRES-END ===

/**
 * Enqueue the base stylesheet. No parent dependency — this theme is the base.
 */
function child_enqueue_styles() {
	wp_enqueue_style(
		'astra-child-theme-css',
		get_stylesheet_directory_uri() . '/style.css',
		array(),
		CHILD_THEME_ASTRA_CHILD_VERSION,
		'all'
	);
}
add_action( 'wp_enqueue_scripts', 'child_enqueue_styles', 15 );


add_action('wp_logout','auto_redirect_after_logout');

function auto_redirect_after_logout(){
  wp_safe_redirect( home_url() );
  exit;
}
// === J5-CAT-CONTENT-REQUIRES-START ===
// Editable category pages: native description above grid + buyer's guide below.
require_once get_stylesheet_directory() . '/inc/j5-category-content.php';
// Rich category layout (wp-admin editable sections; enable per category). J5-RICH-CAT
require_once get_stylesheet_directory() . '/inc/j5-rich-category.php';
// Brand pages on WooCommerce Brands (Products -> Brands). J5-BRANDS
require_once get_stylesheet_directory() . '/inc/j5-brands.php';
// Brand logos and facts pushed from the dealer portal (PUT /j5/v1/brands). J5-BRANDS-HUB
require_once get_stylesheet_directory() . '/inc/j5-brands-hub.php';
// DP 404 monitor: Rank Math 404 log out, 301s in via Redirection (WC_404_REDIRECTS_CONTRACT_1). J5-DP404
require_once get_stylesheet_directory() . '/inc/j5-dp-404.php';
// 301s for old category/brand paths and 410 for retired filter archives, only on real 404s. J5-LEGACY-URLS
require_once get_stylesheet_directory() . '/inc/j5-legacy-urls.php';
// N/A variation attributes + Law Enforcement Only flag. J5-FLAGS
require_once get_stylesheet_directory() . '/inc/j5-product-flags.php';
// Spec Sheets tab (PDF links to the B2 Media bucket). J5-SPECSHEETS
require_once get_stylesheet_directory() . '/inc/j5-spec-sheets.php';
// NIJ Certified badge + shop filter, from portal meta _j5_nij_certified. J5-NIJ
require_once get_stylesheet_directory() . '/inc/j5-nij-certified.php';
// Product badges under the name: NIJ Certified, Made in the USA (tag made-in-usa), Life Safety Guarantee (tag life-safety-guarantee). J5-BADGES
require_once get_stylesheet_directory() . '/inc/j5-product-badges.php';
// Life Safety Replacement Guarantee page (83814): page CSS + badge link. J5-GUARANTEE
require_once get_stylesheet_directory() . '/inc/j5-guarantee-page.php';
// === J5-CAT-CONTENT-REQUIRES-END ===

// Storefront SKU display (real DP SKUs, never the WC ID). J5-SKU-DISPLAY
require_once get_stylesheet_directory() . '/inc/j5-sku-display.php';

// J5 Home Template setup
require_once get_stylesheet_directory() . '/inc/j5-home-setup.php';
require_once get_stylesheet_directory() . '/inc/j5-typeahead-endpoint.php';

// J5 Shop + Single Product templates
require_once get_stylesheet_directory() . '/inc/j5-shop-setup.php';
// Brand priority on listings: HESCO, then HighCom, then the rest; Featured sort = menu_order ASC. J5-BRAND-FIRST
require_once get_stylesheet_directory() . '/inc/j5-brand-priority.php';


// J5 Dev Pages - no-cache enforcement (2026-04-17)
require_once get_stylesheet_directory() . '/inc/j5-dev-nocache.php';

// J5 structured product description shortcodes
require_once get_stylesheet_directory() . '/inc/j5-description-shortcodes.php';

// J5 structured product specifications shortcodes
require_once get_stylesheet_directory() . '/inc/j5-specs-shortcodes.php';

// J5 specifications metabox (admin UI for _j5_spec_content)
require_once get_stylesheet_directory() . '/inc/j5-specs-metabox.php';

// J5 Cart & Checkout template routing + assets
require_once get_stylesheet_directory() . '/inc/j5-cart-checkout-setup.php';

// J5 Checkout
require_once get_stylesheet_directory() . '/inc/j5-checkout-setup.php';

/* === J5-CART-REQUIRE-START === */
if ( file_exists( get_stylesheet_directory() . '/inc/j5-cart-setup.php' ) ) {
    require_once get_stylesheet_directory() . '/inc/j5-cart-setup.php';
}
/* === J5-CART-REQUIRE-END === */
add_filter( 'woocommerce_shipping_calculator_enable_postcode', '__return_true', 99 );


/* === J5-CHROME-REQUIRE-START === */
if ( file_exists( get_stylesheet_directory() . '/inc/j5-chrome-setup.php' ) ) {
    require_once get_stylesheet_directory() . '/inc/j5-chrome-setup.php';
}
/* === J5-CHROME-REQUIRE-END === */
// ----- J5 News archive helpers -----
   require_once get_stylesheet_directory() . '/inc/j5-news-setup.php';

// === J5-SINGLE-POST-REQUIRES-START ===
require_once get_stylesheet_directory() . '/inc/j5-single-setup.php';
// Per-post image options: full (uncropped) featured image on the post page + separate card image. J5-POST-IMAGES
require_once get_stylesheet_directory() . '/inc/j5-post-images.php';
// === J5-SINGLE-POST-REQUIRES-END ===
// === J5-LANDING-REQUIRES-START ===
// Added by j5-landing-patch install.sh. Remove this block (including
// sentinels) to uninstall the landing page system.
require_once get_stylesheet_directory() . '/inc/j5-landing-config.php';
require_once get_stylesheet_directory() . '/inc/j5-landing-bootstrap.php';
// === J5-LANDING-REQUIRES-END ===

// === J5-ARCHIVE-RENDER-REQUIRES-START ===
require_once get_stylesheet_directory() . '/inc/j5-archive-config.php';
require_once get_stylesheet_directory() . '/inc/j5-archive-render.php';

add_action( 'wp_enqueue_scripts', function() {
    if ( function_exists( 'is_shop' ) && ( is_shop() || is_product_category() || is_product_tag() || is_post_type_archive( 'product' ) ) ) {
	wp_enqueue_style(
	    'j5-archive',
	    get_stylesheet_directory_uri() . '/assets/css/j5-archive.css',
	    array(),
	    '1.0.0'
	);
    }
}, 25 );
// === J5-ARCHIVE-RENDER-REQUIRES-END ===

// === J5-MOBILE-UX-REQUIRES-START ===
require_once get_stylesheet_directory() . '/inc/j5-variation-price.php';
require_once get_stylesheet_directory() . '/inc/j5-mobile-nav.php';
// === J5-MOBILE-UX-REQUIRES-END ===

// === J5-VAR-CASCADE-REQUIRES-START ===
require_once get_stylesheet_directory() . '/inc/j5-variation-display.php';
// === J5-VAR-CASCADE-REQUIRES-END ===

// === J5-VAR-CONFIG-REQUIRES-START ===
require_once get_stylesheet_directory() . '/inc/j5-variation-config.php';
require_once get_stylesheet_directory() . '/inc/j5-swatches-dp.php'; // J5-SW: DP swatches feed, PUT/GET /j5/v1/swatches
// === J5-VAR-CONFIG-REQUIRES-END ===

// === J5-PORTAL-FLAG-REQUIRES-START ===
require_once get_stylesheet_directory() . '/inc/j5-portal-flag.php';
// === J5-PORTAL-FLAG-REQUIRES-END ===

// === J5-MODIFIED-GUARD-REQUIRES-START ===
// No-op product saves (REST/cron/CLI) keep their old post_modified. inc/j5-product-modified-guard.php
require_once get_stylesheet_directory() . '/inc/j5-product-modified-guard.php';
// === J5-MODIFIED-GUARD-REQUIRES-END ===

// === J5-FULFILLMENT-REQUIRES-START ===
require_once get_stylesheet_directory() . '/inc/j5-fulfillment.php';
if ( is_admin() ) {
	require_once get_stylesheet_directory() . '/inc/j5-fulfillment-admin.php';
}
// === J5-FULFILLMENT-REQUIRES-END ===

// === J5-HUB-DEFINITIONS-REQUIRES-START ===
// Read-only REST endpoint exposing fulfillment + acknowledgment definitions
// for hub vocabulary sync. Loaded unconditionally: rest_api_init fires on
// front-end requests, not only in wp-admin.
require_once get_stylesheet_directory() . '/inc/j5-hub-definitions.php';
// POST /wp-json/j5/v1/cache-flush: DP clears stale object cache between parent and variation updates (J5-DP-CACHE-1).
require_once get_stylesheet_directory() . '/inc/j5-dp-cache.php';
// POST /wp-json/j5/v1/order-substitution: DP sets the "Substituted with" detail on a paid order's line item, no recalculation (WC_ORDER_SUBSTITUTION_CONTRACT_1).
require_once get_stylesheet_directory() . '/inc/j5-order-substitution.php';
// === J5-HUB-DEFINITIONS-REQUIRES-END ===

// === J5-ACKNOWLEDGMENTS-REQUIRES-START ===
require_once get_stylesheet_directory() . '/inc/j5-acknowledgments.php';
if ( is_admin() ) {
	require_once get_stylesheet_directory() . '/inc/j5-acknowledgments-admin.php';
}
// === J5-ACKNOWLEDGMENTS-REQUIRES-END ===

// === J5-ANNOUNCEMENTS-REQUIRES-START ===
require_once get_stylesheet_directory() . '/inc/j5-announcements.php';
if ( is_admin() ) {
	// Menu module defines J5_APPS_MENU (checked by the admin pages), load first.
	require_once get_stylesheet_directory() . '/inc/j5-apps-menu.php';
	require_once get_stylesheet_directory() . '/inc/j5-announcements-admin.php';
}
// === J5-ANNOUNCEMENTS-REQUIRES-END ===

// === J5-HOLIDAY-REQUIRES-START ===
// Holiday overlay: chimney logo, garland + lights, snow, Christmas hero, gift ideas strip.
// Off until switched on in J5 Apps > Holiday Overlay; shuts itself off by date. See inc/j5-holiday.php.
require_once get_stylesheet_directory() . '/inc/j5-holiday.php';
if ( is_admin() ) {
	require_once get_stylesheet_directory() . '/inc/j5-holiday-admin.php';
}
// === J5-HOLIDAY-REQUIRES-END ===

// === J5-SHIPPING-RESTRICTIONS-REQUIRES-START ===
require_once get_stylesheet_directory() . '/inc/j5-shipping-restrictions.php';
require_once get_stylesheet_directory() . '/inc/j5-shipping-rules-dp.php'; // DP-pushed rules + /j5/v1/shipping-rules
require_once get_stylesheet_directory() . '/inc/j5-shipping-rates-dp.php'; // DP-pushed rates + /j5/v1/shipping-rates + J5 shipping method
require_once get_stylesheet_directory() . '/inc/j5-cart-zip-state.php'; // cart ZIP box -> country + state, so the estimate follows the ZIP. J5-CART-ZIP-1
if ( is_admin() ) {
	require_once get_stylesheet_directory() . '/inc/j5-shipping-restrictions-admin.php';
}
// === J5-SHIPPING-RESTRICTIONS-REQUIRES-END ===

// === J5-ARMOR-REFERENCE-REQUIRES-START ===
// Armor Comparison Tool: DP pushes per-category feeds to /wp-json/j5/v1/armor-reference/<category>;
// [j5_armor_compare] renders the server-side table + compare UI from the stored feed. J5-ARMOR-REF
require_once get_stylesheet_directory() . '/inc/j5-armor-reference.php';
// Links to the Armor Comparison Tool: home feature, plate Ballistics tab, HESCO guide + NIJ article callouts. J5-COMPARE-LINKS
require_once get_stylesheet_directory() . '/inc/j5-compare-links.php';
// DP "A vs B" comparison section on product pages: [j5_compare], meta _j5_armor_compare. J5-COMPARE-SECTION
require_once get_stylesheet_directory() . '/inc/j5-compare-section.php';
// Type show/hide + order per category: J5 Apps > Armor Comparison (also used at render, so not admin-only).
require_once get_stylesheet_directory() . '/inc/j5-armor-reference-admin.php';
// === J5-ARMOR-REFERENCE-REQUIRES-END ===

// === J5-GUIDES-REQUIRES-START ===
// FAQPage JSON-LD from a post's "Common questions" section (H2 containing "question" + H3 pairs). J5-FAQ
require_once get_stylesheet_directory() . '/inc/j5-faq-schema.php';
require_once get_stylesheet_directory() . '/inc/j5-tekto-faq.php'; // J5-TEKTO-FAQ: links from /brand/tekto/ and Tekto product pages to the Tekto FAQ page
// [j5_plate_sizing]: real-text plate sizing chart (chest to SAPI size, cut equivalents). J5-SIZING
require_once get_stylesheet_directory() . '/inc/j5-plate-sizing.php';
// [j5_threat_grid]: lineup-wide rounds x models hit grid from DP _j5_armor_spec (after j5-threat-matrix). J5-THREATGRID
require_once get_stylesheet_directory() . '/inc/j5-threat-grid.php';
// Phone stacking for guide tables (data-label from the header row). J5-GUIDE-TABLES
require_once get_stylesheet_directory() . '/inc/j5-guide-tables.php';
// === J5-GUIDES-REQUIRES-END ===

// === J5-PRODUCT-SCHEMA-REQUIRES-START ===
// Completes Rank Math's Product JSON-LD from DP data: brand, GTIN, MPN,
// availability, per-product return policy, ProductGroup for variable products.
require_once get_stylesheet_directory() . '/inc/j5-product-schema.php';
// === J5-PRODUCT-SCHEMA-REQUIRES-END ===

// === J5-RELATED-REQUIRES-START ===
// Related gear: same subcategory first, then its parent (inc/j5-related-products.php).
require_once get_stylesheet_directory() . '/inc/j5-related-products.php';
// === J5-RELATED-REQUIRES-END ===

// === J5-GONE-REQUIRES-START ===
// 410 Gone for retired URLs, only when they would otherwise 404 (inc/j5-gone.php).
require_once get_stylesheet_directory() . '/inc/j5-gone.php';

// J5-OUTAGE-1: temporary service notice, off unless option j5_outage_notice is set.
require_once get_stylesheet_directory() . '/inc/j5-outage-notice.php';
// === J5-GONE-REQUIRES-END ===

// === J5-COMMENT-GUARD-REQUIRES-START ===
// Invisible spam guard for product reviews and comments (inc/j5-comment-guard.php).
require_once get_stylesheet_directory() . '/inc/j5-comment-guard.php';
// === J5-COMMENT-GUARD-REQUIRES-END ===

/* === J5-MOBILE-INLINE-START === */
/**
 * J5 Mobile CSS — inlined via wp_head priority 999
 * 
 * External stylesheet approach was unable to override desktop rules on this
 * site (LiteSpeed optimization pipeline interaction). Inline injection at
 * priority 999 runs after every other stylesheet load and applies reliably.
 * Real DOM selectors confirmed via grep on rendered HTML.
 */
add_action( 'wp_head', 'j5_mobile_inline_css', 999 );
function j5_mobile_inline_css() {
    if ( ! function_exists( 'is_shop' ) ) return;
    if ( ! ( is_shop() || is_product_category() || is_product_tag() || is_post_type_archive( 'product' ) ) ) return;
    ?>
<style id="j5-mobile-inline">
/* Universal overflow guards (apply at all widths) */
body.j5-shop-template,
body.j5-shop-template .j5-shop,
body.j5-shop-template .j5-container {
    overflow-x: hidden;
    max-width: 100%;
}

@media (max-width: 640px) {
    body.j5-shop-template * {
	box-sizing: border-box;
    }
    body.j5-shop-template .j5-shop-layout,
    body.j5-shop-template .j5-container {
	padding-left: 12px !important;
	padding-right: 12px !important;
    }
    body.j5-shop-template .j5-shop-layout {
	grid-template-columns: 1fr !important;
    }
    body.j5-shop-template .j5-filters {
	margin-bottom: 20px !important;
    }
    body.j5-shop-template .j5-prod-grid {
	grid-template-columns: repeat(2, minmax(0, 1fr)) !important;
	gap: 8px !important;
	width: 100% !important;
	max-width: 100% !important;
    }
    body.j5-shop-template .j5-prod-card {
	min-width: 0 !important;
	max-width: 100% !important;
	overflow: hidden !important;
    }
    body.j5-shop-template .j5-prod-img-wrap,
    body.j5-shop-template .j5-prod-img-wrap img {
	max-width: 100% !important;
    }
    body.j5-shop-template .j5-prod-img-wrap img {
	height: auto !important;
    }
    body.j5-shop-template .j5-prod-body {
	padding: 10px !important;
    }
    body.j5-shop-template .j5-prod-brand-row {
	margin-bottom: 4px !important;
    }
    body.j5-shop-template .j5-prod-brand {
	font-size: 9px !important;
	letter-spacing: 0.10em !important;
    }
    body.j5-shop-template .j5-prod-rating {
	font-size: 10px !important;
    }
    body.j5-shop-template .j5-prod-name {
	font-size: 12px !important;
	line-height: 1.3 !important;
	margin-bottom: 6px !important;
	display: -webkit-box !important;
	-webkit-line-clamp: 2 !important;
	-webkit-box-orient: vertical !important;
	overflow: hidden !important;
    }
    body.j5-shop-template .j5-prod-specs {
	display: none !important;
    }
    body.j5-shop-template .j5-prod-price-row {
	flex-direction: column !important;
	align-items: stretch !important;
	gap: 6px !important;
	padding-top: 6px !important;
    }
    body.j5-shop-template .j5-prod-price,
    body.j5-shop-template .j5-prod-price .woocommerce-Price-amount,
    body.j5-shop-template .j5-prod-price .amount {
	font-size: 14px !important;
	line-height: 1 !important;
	text-align: left !important;
	width: 100% !important;
    }
    body.j5-shop-template .j5-prod-add {
	font-size: 11px !important;
	padding: 8px 10px !important;
	width: 100% !important;
	text-align: center !important;
	white-space: nowrap !important;
	letter-spacing: 0.10em !important;
    }
    body.j5-shop-template .j5-prod-badge {
	font-size: 8px !important;
	padding: 2px 5px !important;
	letter-spacing: 0.10em !important;
    }
    body.j5-shop-template .j5-prod-sku {
	font-size: 9px !important;
	margin-top: 6px !important;
    }
    body.j5-shop-template .j5-toolbar-inner {
	flex-wrap: wrap !important;
	gap: 8px !important;
	padding-right: 0 !important;
    }
    body.j5-shop-template .j5-result-count {
	flex-basis: 100% !important;
	font-size: 11px !important;
    }
    body.j5-shop-template .j5-toolbar-actions {
	flex-wrap: wrap !important;
	gap: 6px !important;
	width: 100% !important;
    }
    body.j5-shop-template .j5-sort-form,
    body.j5-shop-template .j5-perpage-form {
	flex: 1 1 auto !important;
	min-width: 0 !important;
    }
    body.j5-shop-template .j5-sort-select,
    body.j5-shop-template .j5-perpage-form select {
	width: 100% !important;
	min-width: 0 !important;
	max-width: 100% !important;
    }
    body.j5-shop-template .j5-view-toggle {
	flex-shrink: 0 !important;
    }
    body.j5-shop-template .j5-view-toggle button {
	width: 36px !important;
	height: 36px !important;
	flex-shrink: 0 !important;
    }
    body.j5-shop-template .j5-pill {
	font-size: 9px !important;
	padding: 4px 7px !important;
    }
}
@media (max-width: 380px) {
    body.j5-shop-template .j5-prod-name {
	font-size: 11px !important;
    }
    body.j5-shop-template .j5-prod-price,
    body.j5-shop-template .j5-prod-price .amount {
	font-size: 13px !important;
    }
}
</style>
    <?php
}
/* === J5-MOBILE-INLINE-END === */


/* === J5-SERVICE-START === */

// Require the metabox + block patterns modules.
require_once get_stylesheet_directory() . '/inc/j5-service-meta.php';
require_once get_stylesheet_directory() . '/inc/j5-service-patterns.php';

/**
 * Inline-inject service page CSS at wp_head priority 999.
 *
 * Uses the same workaround pattern as J5-MOBILE-INLINE — the external
 * stylesheet pipeline is unreliable through LiteSpeed UCSS / Critical CSS,
 * so we inject the CSS directly into <head>. Single source of truth is
 * still the file at assets/css/j5-service.css.
 *
 * Gated to pages that actually use the service template, so we don't add
 * weight to every page on the site.
 */
add_action( 'wp_head', 'j5_service_inline_css', 999 );
function j5_service_inline_css() {
	if ( ! is_page() ) {
		return;
	}
	if ( ! is_page_template( 'template-j5-service.php' ) ) {
		return;
	}

	$css_path = get_stylesheet_directory() . '/assets/css/j5-service.css';
	if ( ! file_exists( $css_path ) ) {
		return;
	}

	// Read once per request — small file, cached by OPcache file stat.
	$css = file_get_contents( $css_path );
	if ( empty( $css ) ) {
		return;
	}

	echo "\n<style id=\"j5-service-inline\">\n" . $css . "\n</style>\n";
}

/**
 * Also enqueue the external stylesheet as a backup. If the LiteSpeed pipeline
 * issue is ever resolved, this will pick up the rules cleanly. If it's still
 * broken, the inline injection above is authoritative — duplicates don't hurt.
 *
 * Comment this out if you want to rely only on inline injection.
 */
add_action( 'wp_enqueue_scripts', 'j5_service_enqueue_css' );
function j5_service_enqueue_css() {
	if ( ! is_page() || ! is_page_template( 'template-j5-service.php' ) ) {
		return;
	}
	wp_enqueue_style(
		'j5-service',
		get_stylesheet_directory_uri() . '/assets/css/j5-service.css',
		array(),
		filemtime( get_stylesheet_directory() . '/assets/css/j5-service.css' )
	);
}

/* === J5-SERVICE-END === */

/* === J5-FORMS-START === */

// Native contact + quote form engine (replaces Formidable).
// Provides [j5_contact_form] and [j5_quote_form] shortcodes,
// j5_submission custom post type, Settings → J5 Forms admin page,
// honeypot + time-trap spam protection, and optional Odoo CRM push.
require_once get_stylesheet_directory() . '/inc/j5-forms.php';

/* === J5-FORMS-END === */

// === J5-ACCOUNT-V1 START ===
require_once get_stylesheet_directory() . '/inc/j5-account-setup.php'; // J5-ACCOUNT-V1
// === J5-ACCOUNT-V1 END ===
