<?php
/**
 * Cart ZIP -> state (J5-CART-ZIP-1, 2026-12-07).
 *
 * The cart's shipping box (woocommerce/cart/shipping-calculator.php) asks only for a ZIP. WooCommerce
 * needs a country to use it: with no country it throws the ZIP away and resets the customer to the
 * shop's base address, so every cart was priced as if it shipped to Bolingbrook, IL. DP zones and the
 * expedited tiers price by state, so the estimate (and 2nd Day Air's tier) ignored the ZIP entirely.
 *
 * This fills in country and state from the ZIP's first three digits (USPS ZIP prefix ranges) before
 * WooCommerce saves the address. It only runs when the post has a US-style ZIP and no state. The
 * checkout still uses the full address the buyer types, so this only affects the cart estimate and
 * the state the checkout form starts with.
 *
 * Puerto Rico, the US Virgin Islands and Guam come back as their own countries (how WooCommerce lists
 * them); APO/FPO ZIPs come back as US with state AA / AE / AP.
 *
 * @package J5 Theme
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * [ country, state ] for a US ZIP, or null when the ZIP isn't one.
 *
 * @param string $zip
 * @return array|null
 */
function j5_zip_to_region( $zip ) {
	if ( ! preg_match( '/^\s*(\d{3})\d{2}(?:\s*-?\s*\d{4})?\s*$/', (string) $zip, $m ) ) {
		return null;
	}
	$p = (int) $m[1];
	// [ first prefix, last prefix, state code or "country:XX" ] from the USPS three digit ZIP prefix list.
	static $ranges = array(
		array( 5, 5, 'NY' ), array( 6, 7, 'country:PR' ), array( 8, 8, 'country:VI' ), array( 9, 9, 'country:PR' ),
		array( 10, 27, 'MA' ), array( 28, 29, 'RI' ), array( 30, 38, 'NH' ), array( 39, 49, 'ME' ),
		array( 50, 54, 'VT' ), array( 55, 55, 'MA' ), array( 56, 59, 'VT' ), array( 60, 69, 'CT' ),
		array( 70, 89, 'NJ' ), array( 90, 98, 'AE' ), array( 100, 149, 'NY' ), array( 150, 196, 'PA' ),
		array( 197, 199, 'DE' ), array( 200, 200, 'DC' ), array( 201, 201, 'VA' ), array( 202, 205, 'DC' ),
		array( 206, 219, 'MD' ), array( 220, 246, 'VA' ), array( 247, 268, 'WV' ), array( 270, 289, 'NC' ),
		array( 290, 299, 'SC' ), array( 300, 319, 'GA' ), array( 320, 339, 'FL' ), array( 340, 340, 'AA' ),
		array( 341, 349, 'FL' ), array( 350, 369, 'AL' ), array( 370, 385, 'TN' ), array( 386, 397, 'MS' ),
		array( 398, 399, 'GA' ), array( 400, 427, 'KY' ), array( 430, 459, 'OH' ), array( 460, 479, 'IN' ),
		array( 480, 499, 'MI' ), array( 500, 528, 'IA' ), array( 530, 549, 'WI' ), array( 550, 567, 'MN' ),
		array( 569, 569, 'DC' ), array( 570, 577, 'SD' ), array( 580, 588, 'ND' ), array( 590, 599, 'MT' ),
		array( 600, 629, 'IL' ), array( 630, 658, 'MO' ), array( 660, 679, 'KS' ), array( 680, 693, 'NE' ),
		array( 700, 714, 'LA' ), array( 716, 729, 'AR' ), array( 730, 731, 'OK' ), array( 733, 733, 'TX' ),
		array( 734, 749, 'OK' ), array( 750, 799, 'TX' ), array( 800, 816, 'CO' ), array( 820, 831, 'WY' ),
		array( 832, 838, 'ID' ), array( 840, 847, 'UT' ), array( 850, 865, 'AZ' ), array( 870, 884, 'NM' ),
		array( 885, 885, 'TX' ), array( 889, 898, 'NV' ), array( 900, 961, 'CA' ), array( 962, 966, 'AP' ),
		array( 967, 968, 'HI' ), array( 969, 969, 'country:GU' ), array( 970, 979, 'OR' ), array( 980, 994, 'WA' ),
		array( 995, 999, 'AK' ),
	);
	foreach ( $ranges as $r ) {
		if ( $p >= $r[0] && $p <= $r[1] ) {
			return 0 === strpos( $r[2], 'country:' ) ? array( substr( $r[2], 8 ), '' ) : array( 'US', $r[2] );
		}
	}
	return null;
}

/** Cart ZIP box: supply country + state from the ZIP so WooCommerce keeps it. */
add_filter( 'woocommerce_cart_calculate_shipping_address', function ( $address ) {
	if ( ! is_array( $address ) || ! empty( $address['state'] ) ) {
		return $address;
	}
	$country = strtoupper( (string) ( $address['country'] ?? '' ) );
	if ( '' !== $country && 'US' !== $country ) {
		return $address;
	}
	$region = j5_zip_to_region( $address['postcode'] ?? '' );
	if ( ! $region ) {
		return $address;
	}
	$address['country'] = $region[0];
	$address['state']   = $region[1];
	return $address;
}, 10 );
