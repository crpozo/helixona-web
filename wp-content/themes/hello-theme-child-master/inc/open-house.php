<?php
/**
 * GRAND OPENING & OPEN HOUSE (Friday, January 22, 2027)
 *
 * Page   : /open-house/ (created automatically, template page-templates/open-house.php). Sign-up is on Eventbrite.
 * Header : a small animated door and an "Open House" button next to "Book Now", on every page
 *          (assets/js/open-house.js, assets/css/open-house.css).
 * After the event ends the header goes back to normal by itself and the page says the event is over.
 *
 * @package HelloElementorChild
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'HX_OH_SLUG', 'open-house' );
define( 'HX_OH_TEMPLATE', 'page-templates/open-house.php' );
define( 'HX_OH_TICKETS', 'https://www.eventbrite.com/e/a-celebration-of-health-healing-helixonas-grand-opening-open-house-tickets-2008106963986' );
define( 'HX_OH_STARTS', '2027-01-22T13:00:00-08:00' );
define( 'HX_OH_PHOTO', 'https://helixona.com/wp-content/uploads/2025/12/clinic-building.jpeg' );
define( 'HX_OH_SUMMARY', 'Join us Friday, January 22, 2027 in Irvine, California for Helixona\'s Grand Opening and Open House: talks, technology demonstrations, facility tours and refreshments. Free with RSVP.' );
if ( ! defined( 'HX_OH_ENDS' ) ) {
	define( 'HX_OH_ENDS', '2027-01-22T18:00:00-08:00' );
}

function hx_oh_is_over() {
	return time() >= strtotime( HX_OH_ENDS );
}

function hx_oh_is_page() {
	return is_page() && is_page_template( HX_OH_TEMPLATE );
}

/** Is the header icon on? */
function hx_oh_in_header() {
	return ! hx_oh_is_over() && ! is_admin() && ! is_feed() && ! is_embed() && ! is_customize_preview()
		&& ! isset( $_GET['elementor-preview'] ); // phpcs:ignore WordPress.Security.NonceVerification
}

/** Created once, published. Deleting the page later is respected. */
add_action( 'init', function () {
	if ( get_option( 'hx_oh_page' ) ) {
		return;
	}
	$id = hx_ensure_page( HX_OH_SLUG, 'Open House', HX_OH_TEMPLATE, 'publish' );
	if ( $id ) {
		update_option( 'hx_oh_page', $id );
	}
}, 23 );

/** The page changes when the event ends: never serve a stored copy. */
add_action( 'template_redirect', function () {
	if ( ! hx_oh_is_page() ) {
		return;
	}
	if ( ! defined( 'DONOTCACHEPAGE' ) ) {
		define( 'DONOTCACHEPAGE', true );
	}
	do_action( 'litespeed_control_set_nocache', 'open house page changes when the event ends' );
	nocache_headers();
}, 2 );

add_filter( 'body_class', function ( $classes ) {
	if ( hx_oh_is_page() ) {
		$classes[] = 'hx-landing-page';
	}
	/*
	 * The header's layout with the icon is in the HTML from the start, so the menu is drawn in its final
	 * place. hx-hs-wide only does anything at 1500px and up; open-house.js takes it away when the header
	 * turns out to be too narrow for the button.
	 */
	if ( hx_oh_in_header() ) {
		$classes[] = 'hx-hs-on';
		$classes[] = 'hx-hs-wide';
	}
	return $classes;
} );

/* Right after the header's HTML: put the icon and the button in it before it is drawn. */
add_action( 'elementor/theme/after_do_header', function () {
	if ( hx_oh_in_header() ) {
		echo '<script>window.hxOpenHouseBoot&&window.hxOpenHouseBoot();</script>' . "\n";
	}
} );

add_action( 'wp_enqueue_scripts', function () {
	$dir = get_stylesheet_directory_uri();
	if ( hx_oh_is_page() ) {
		wp_enqueue_style( 'hx-job-landing', $dir . '/assets/css/job-landing.css', [ 'hello-elementor-child-style' ], hx_asset_ver( 'assets/css/job-landing.css' ) );
		wp_enqueue_style( 'hx-landing-page', $dir . '/assets/css/landing-page.css', [ 'hx-job-landing' ], hx_asset_ver( 'assets/css/landing-page.css' ) );
	}
	if ( hx_oh_in_header() || hx_oh_is_page() ) {
		wp_enqueue_style( 'hx-open-house', $dir . '/assets/css/open-house.css', [], hx_asset_ver( 'assets/css/open-house.css' ) );
	}
	if ( hx_oh_in_header() ) {
		// In the <head> and not deferred, so it is ready when the page calls it right after the header (above).
		wp_enqueue_script( 'hx-open-house', $dir . '/assets/js/open-house.js', [], hx_asset_ver( 'assets/js/open-house.js' ), [ 'in_footer' => false ] );
		wp_add_inline_script( 'hx-open-house', 'window.HX_OPEN_HOUSE = ' . wp_json_encode( [
			'url'   => home_url( '/' . HX_OH_SLUG . '/' ),
			'label' => 'Open House',
			'ends'  => HX_OH_ENDS,
		] ) . ';', 'before' );
	}
}, 40 );

/* Search and social: title, description and photo through Yoast, and the event itself for Google. */
add_filter( 'wpseo_title', function ( $title ) {
	return hx_oh_is_page() ? 'Grand Opening & Open House, January 22, 2027 - Helixona' : $title;
} );
foreach ( [ 'wpseo_metadesc', 'wpseo_opengraph_desc' ] as $hx_oh_filter ) {
	add_filter( $hx_oh_filter, function ( $desc ) {
		return hx_oh_is_page() ? HX_OH_SUMMARY : $desc;
	} );
}
add_action( 'wpseo_add_opengraph_images', function ( $images ) {
	if ( hx_oh_is_page() ) {
		$images->add_image( HX_OH_PHOTO );
	}
} );
add_action( 'wp_head', function () {
	if ( ! hx_oh_is_page() || hx_oh_is_over() ) {
		return;
	}
	echo '<script type="application/ld+json">' . wp_json_encode( [
		'@context'            => 'https://schema.org',
		'@type'               => 'Event',
		'name'                => 'A Celebration of Health & Healing: Helixona\'s Grand Opening & Open House',
		'description'         => HX_OH_SUMMARY,
		'image'               => HX_OH_PHOTO,
		'startDate'           => HX_OH_STARTS,
		'endDate'             => HX_OH_ENDS,
		'eventStatus'         => 'https://schema.org/EventScheduled',
		'eventAttendanceMode' => 'https://schema.org/OfflineEventAttendanceMode',
		'location'            => [
			'@type'   => 'Place',
			'name'    => 'Helixona',
			'address' => [
				'@type'           => 'PostalAddress',
				'streetAddress'   => '114 Pacifica, Suite 150',
				'addressLocality' => 'Irvine',
				'addressRegion'   => 'CA',
				'postalCode'      => '92618',
				'addressCountry'  => 'US',
			],
		],
		'organizer'           => [ '@type' => 'Organization', 'name' => 'Helixona', 'url' => home_url( '/' ) ],
		'offers'              => [ '@type' => 'Offer', 'price' => '0', 'priceCurrency' => 'USD', 'availability' => 'https://schema.org/InStock', 'url' => HX_OH_TICKETS ],
	] ) . '</script>' . "\n";
}, 6 );
