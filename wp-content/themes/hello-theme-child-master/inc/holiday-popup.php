<?php
/**
 * "THE 12 DAYS OF CHRISTMAS" POP-UP (December 2026)
 *
 * Shows one graphic per day on every public page, in California time:
 *   Dec 1–12  → that day's offer (assets/img/xmas-2026/day-01.webp … day-12.webp)
 *   Dec 13–25 → the summary of all twelve (summary.webp)
 *   Dec 26 →  → nothing (the files are not even loaded)
 *
 * Once per day per browser, on every page of the site (whichever one the visitor opens first that
 * day): once shown it stays away until the next California day, even if the browser is closed and
 * reopened. The day is remembered in the browser (localStorage, plus a two-day cookie).
 *
 * The date is worked out in the browser (assets/js/holiday-popup.js) so a cached page never
 * shows yesterday's graphic. Preview any day with ?xmas=1 … ?xmas=12, or ?xmas=13 (summary).
 * Header: a small animated Christmas tree next to "Book Now" (Dec 1–25) links to /holiday-specials/,
 * which lists the specials unlocked so far (page-templates/holiday-specials.php).
 * Turn the whole thing off with define( 'HX_XMAS_POPUP', false ); in wp-config.php.
 *
 * @package HelloElementorChild
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'HX_XMAS_YEAR', 2026 );
define( 'HX_XMAS_TZ', 'America/Los_Angeles' );

/** The graphics in order: 12 days, then the summary. Alt text = what the graphic says. */
/**
 * The graphics' file names carry a random suffix so tomorrow's special cannot be opened by guessing its address.
 * Order: day 1 … day 12, then the summary.
 */
function hx_xmas_files() {
	return [
		'day-01-fd6378a7d9.webp',
		'day-02-cf0dc2e2a1.webp',
		'day-03-ed3e7e0215.webp',
		'day-04-abbcb218ee.webp',
		'day-05-83d3db3578.webp',
		'day-06-a877cb3e22.webp',
		'day-07-5281a67ede.webp',
		'day-08-42df4c54ce.webp',
		'day-09-1395a84cc1.webp',
		'day-10-5cd81f2f39.webp',
		'day-11-0768afe230.webp', // updated 2026-12-03 (corrected wording)
		'day-12-923e0d746d.webp',
		'summary-5809f4395d.webp',
	];
}

/**
 * ?xmas=N (1–12 = that day, 13 = summary / everything): look ahead before the day comes.
 * Staff only (logged in, able to edit pages); also allowed on a debug site such as the local Docker.
 */
function hx_xmas_preview() {
	$n = isset( $_GET['xmas'] ) ? (int) $_GET['xmas'] : 0; // phpcs:ignore WordPress.Security.NonceVerification
	if ( $n < 1 || $n > 13 ) {
		return 0;
	}
	return ( current_user_can( 'edit_pages' ) || ( defined( 'WP_DEBUG' ) && WP_DEBUG ) ) ? $n : 0;
}

/** Today's graphic (California): 1–12 on those days, 13 (the summary) on Dec 13–25, 0 out of season. */
function hx_xmas_today_index() {
	$now = new DateTime( 'now', new DateTimeZone( HX_XMAS_TZ ) );
	if ( $now->format( 'Y-m' ) !== HX_XMAS_YEAR . '-12' || (int) $now->format( 'j' ) > 25 ) {
		return 0;
	}
	return min( 13, (int) $now->format( 'j' ) );
}

function hx_xmas_items() {
	$files = hx_xmas_files();
	$days = [
		'Day 1. A Partridge in a Pear Tree: A Nano Bath Just for Me! Buy a bundle of anything, get a complimentary Hydrogen Nano Bath. Offer available December 1 through Christmas.',
		'Day 2. Two Turtle Doves: Two Breaths of Love! Buy 1, get 1 Hydrogen Inhalation for free. Offer available December 2 through Christmas.',
		'Day 3. Three French Hens: Three Ways to Begin! Try it bundle: Nano Bath, Hydrogen Inhalation and Salt Room discovery pack, 50% off. Offer available December 3 through Christmas.',
		'Day 4. Four Calling Birds: Four EBOOs Flowing! Buy a bundle of 3 EBOO, get 1 free. Offer available December 4 through Christmas.',
		'Day 5. Five Golden Rings: Five Gifts to Explore! Try 3, get 2 free: try the Hydrogen Nano Bath, Salt Room and BioCharger, and get 2 more sessions free of your choice. Offer available December 5 through Christmas.',
		'Day 6. Six Geese A-Laying: Six Lasers A-Shining! Bundle of 6 Erchonia Laser, get 3 sessions free. Offer available December 6 through Christmas.',
		'Day 7. Seven Swans A-Swimming: Seven Sessions of Serenity! Purchase 5 Himalayan Salt Room sessions and receive 2 complimentary Hydrogen Inhalation sessions. Offer available December 7 through Christmas.',
		'Day 8. Eight Maids A-Milking: Eight Sessions A-Glowing! Enjoy 25% off an 8-session package combining 4 Erchonia Laser and 4 BioCharger sessions. Offer available December 8 through Christmas.',
		'Day 9. Nine Ladies Dancing: Nine PRPs Advancing! 20% off a bundle of 9 PRP sessions. Offer available December 9 through Christmas.',
		'Day 10. Ten Lords A-Leaping: Ten BioChargers Beaming! Buy 5, get 5 BioCharger community sessions free. Offer available December 10 through Christmas.',
		'Day 11. Eleven Pipers Piping: New Therapies Worth Trying! 20% off all bundles of new modalities: Hydrogen Nano Bath, Hydrogen Inhalation, Oxygen Nano Bath and Salt Room. Offer available December 11 through Christmas.',
		'Day 12. Twelve Drummers Drumming: Holiday Savings for Everyone! 20% off any cash bundle. Offer available December 12 through Christmas.',
	];
	$dir   = get_stylesheet_directory_uri() . '/assets/img/xmas-2026/';
	$items = [];
	foreach ( $days as $i => $alt ) {
		$file    = $files[ $i ];
		$items[] = [ 'src' => $dir . $file . '?ver=' . hx_asset_ver( 'assets/img/xmas-2026/' . $file ), 'w' => 1080, 'h' => 1080, 'alt' => 'The 12 Days of Christmas at Helixona. ' . $alt ];
	}
	$items[] = [
		'src'  => $dir . $files[12] . '?ver=' . hx_asset_ver( 'assets/img/xmas-2026/' . $files[12] ),
		'w'    => 1103,
		'h'    => 1426,
		'tall' => true,
		'alt'  => 'The 12 Days of Christmas at Helixona: a new holiday special begins each day and remains available through Christmas. ' . implode( ' ', array_map( function ( $alt ) {
			return preg_replace( '/\s*Offer available December \d+ through Christmas\.$/', '', $alt );
		}, $days ) ) . ' Offers begin on their listed day and remain available through Christmas.',
	];
	return $items;
}

/* --------------------------------------------------------------------------
   Holiday Specials page (/holiday-specials/): the specials unlocked so far.
   The header's Christmas tree (assets/js/holiday-tree.js) links to it.
   -------------------------------------------------------------------------- */

define( 'HX_XMAS_PAGE_SLUG', 'holiday-specials' );
define( 'HX_XMAS_PAGE_TEMPLATE', 'page-templates/holiday-specials.php' );

function hx_xmas_is_specials_page() {
	return is_page() && is_page_template( HX_XMAS_PAGE_TEMPLATE );
}

/**
 * How many specials are unlocked today (California): 0 before Dec 1, the day number on Dec 1–12,
 * 12 from Dec 13 through Christmas, -1 once the offers have ended.
 * Staff can look ahead with ?xmas=N (logged in, able to edit pages).
 */
function hx_xmas_unlocked() {
	$preview = hx_xmas_preview();
	if ( $preview ) {
		return min( 12, $preview );
	}
	$ymd = ( new DateTime( 'now', new DateTimeZone( HX_XMAS_TZ ) ) )->format( 'Y-m-d' );
	if ( $ymd < HX_XMAS_YEAR . '-12-01' ) {
		return 0;
	}
	if ( $ymd > HX_XMAS_YEAR . '-12-25' ) {
		return -1;
	}
	return min( 12, (int) substr( $ymd, 8, 2 ) );
}

/** Created once, published. Deleting the page later is respected. */
add_action( 'init', function () {
	if ( get_option( 'hx_xmas_page' ) ) {
		return;
	}
	$id = hx_ensure_page( HX_XMAS_PAGE_SLUG, 'Holiday Specials', HX_XMAS_PAGE_TEMPLATE, 'publish' );
	if ( $id ) {
		update_post_meta( $id, '_hx_landing_auto', 1 );
		update_option( 'hx_xmas_page', $id );
	}
}, 23 );

/** The page changes every midnight (California): never serve a stored copy. */
add_action( 'template_redirect', function () {
	if ( ! hx_xmas_is_specials_page() ) {
		return;
	}
	if ( ! defined( 'DONOTCACHEPAGE' ) ) {
		define( 'DONOTCACHEPAGE', true );
	}
	do_action( 'litespeed_control_set_nocache', 'holiday specials unlock daily' );
	nocache_headers();
}, 2 );

add_filter( 'body_class', function ( $classes ) {
	if ( hx_xmas_is_specials_page() ) {
		$classes[] = 'hx-landing-page';
		$classes[] = 'hx-holiday-specials-page';
	}
	/*
	 * The header's holiday layout (holiday-popup.css) is in the HTML from the start instead of being
	 * switched on by the script after the page shows, so the menu is drawn in its final place.
	 * hx-xmas-wide only does anything at 1500px and up; holiday-tree.js still takes it away when the
	 * header turns out to be too narrow, or when it is not the season on the visitor's calendar.
	 */
	if ( hx_xmas_should_load() && ( hx_xmas_tree_day() || hx_xmas_preview() ) ) {
		$classes[] = 'hx-xmas-on';
		$classes[] = 'hx-xmas-wide';
	}
	return $classes;
} );

/** Dec 1–25 on the server (California time): the days the header tree is shown. */
function hx_xmas_tree_day() {
	$ymd = ( new DateTime( 'now', new DateTimeZone( HX_XMAS_TZ ) ) )->format( 'Y-m-d' );
	return $ymd >= ( HX_XMAS_YEAR . '-12-01' ) && $ymd <= ( HX_XMAS_YEAR . '-12-25' );
}

/* Right after the header's HTML: put the tree and the "Holiday Specials" button in it before it is drawn. */
add_action( 'elementor/theme/after_do_header', function () {
	if ( hx_xmas_should_load() ) {
		echo '<script>window.hxTreeBoot&&window.hxTreeBoot();</script>' . "\n";
	}
} );

/** Roughly "is it the season" on the server (a day of margin each side; the browser decides the exact day). */
function hx_xmas_in_season() {
	$now = new DateTime( 'now', new DateTimeZone( HX_XMAS_TZ ) );
	$ymd = $now->format( 'Y-m-d' );
	return $ymd >= ( HX_XMAS_YEAR . '-11-30' ) && $ymd <= ( HX_XMAS_YEAR . '-12-26' );
}

function hx_xmas_should_load() {
	if ( defined( 'HX_XMAS_POPUP' ) && ! HX_XMAS_POPUP ) {
		return false;
	}
	if ( is_admin() || is_feed() || is_embed() || isset( $_GET['elementor-preview'] ) || is_customize_preview() ) { // phpcs:ignore WordPress.Security.NonceVerification
		return false;
	}
	return hx_xmas_in_season() || hx_xmas_preview() || hx_xmas_is_specials_page();
}

/** The graphics a page may show: today's, plus the previewed one for staff. Keyed by number (1–13). */
function hx_xmas_page_items() {
	$items = hx_xmas_items();
	$out   = [];
	foreach ( array_filter( [ hx_xmas_today_index(), hx_xmas_preview() ] ) as $n ) {
		$out[ (string) $n ] = $items[ $n - 1 ];
	}
	return $out;
}

/** Start downloading today's graphic with the page itself, so the pop-up can open at once. */
add_action( 'wp_head', function () {
	if ( ! hx_xmas_should_load() ) {
		return;
	}
	$items = hx_xmas_items();
	$index = hx_xmas_preview() ?: hx_xmas_today_index();
	if ( $index ) {
		echo '<link rel="preload" as="image" fetchpriority="high" href="' . esc_url( $items[ $index - 1 ]['src'] ) . '">' . "
";
	}
}, 1 );

add_action( 'wp_enqueue_scripts', function () {
	if ( ! hx_xmas_should_load() ) {
		return;
	}
	$dir = get_stylesheet_directory_uri();
	wp_enqueue_style( 'hx-holiday-popup', $dir . '/assets/css/holiday-popup.css', [], hx_asset_ver( 'assets/css/holiday-popup.css' ) );
	// In the <head>, deferred: it is fetched while the page is still arriving and runs the moment the HTML is parsed.
	wp_enqueue_script( 'hx-holiday-popup', $dir . '/assets/js/holiday-popup.js', [], hx_asset_ver( 'assets/js/holiday-popup.js' ), [ 'in_footer' => false, 'strategy' => 'defer' ] );
	// The header's Christmas tree (+ the zoom on the Holiday Specials page). In the <head> and not deferred,
	// so it is ready when the page calls it right after the header (above). It only needs window.HX_XMAS.
	wp_enqueue_script( 'hx-holiday-tree', $dir . '/assets/js/holiday-tree.js', [], hx_asset_ver( 'assets/js/holiday-tree.js' ), [ 'in_footer' => false ] );
	if ( hx_xmas_is_specials_page() ) {
		wp_enqueue_style( 'hx-job-landing', $dir . '/assets/css/job-landing.css', [ 'hello-elementor-child-style' ], hx_asset_ver( 'assets/css/job-landing.css' ) );
		wp_enqueue_style( 'hx-landing-page', $dir . '/assets/css/landing-page.css', [ 'hx-job-landing' ], hx_asset_ver( 'assets/css/landing-page.css' ) );
	}
	wp_add_inline_script( 'hx-holiday-popup', 'window.HX_XMAS = ' . wp_json_encode( [
		'year'      => HX_XMAS_YEAR,
		'tz'        => HX_XMAS_TZ,
		'today'     => ( new DateTime( 'now', new DateTimeZone( HX_XMAS_TZ ) ) )->format( 'Y-m-d' ),
		// Only today's graphic (and the one being previewed) is sent: the specials still locked are not in the page.
		'items'     => (object) hx_xmas_page_items(),
		'preview'   => hx_xmas_preview(),
		'onSpecials' => hx_xmas_is_specials_page(),
		'bookUrl'   => home_url( '/booking/' ),
		'specialsUrl'   => home_url( '/' . HX_XMAS_PAGE_SLUG . '/' ),
		'specialsLabel' => 'Holiday Specials',
		'bookLabel' => 'Book Now',
		'cookie'    => 'hx_xmas_' . HX_XMAS_YEAR,
		'path'      => defined( 'COOKIEPATH' ) && COOKIEPATH ? COOKIEPATH : '/',
	] ) . ';', 'before' );
}, 40 );
