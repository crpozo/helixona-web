<?php
/**
 * Four-page design pilot. Only the public staging site opts in.
 * Keep the front page, site chrome, other posts and shared templates independent.
 *
 * @package HelloElementorChild
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'wp', function () {
	if ( ! is_singular( [ 'page', 'post' ] ) || is_front_page() || is_feed() || is_embed()
		|| is_preview() || is_customize_preview() || isset( $_GET['elementor-preview'] ) ) {
		return;
	}
	if ( '/staging' !== untrailingslashit( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ) ) ) {
		return;
	}

	// IDs vary between the Elementor copies and the production database.
	$pilot = [
		'page' => [
			'about-us'            => 'about',
			'health-optimization' => 'health',
			'open-house'          => 'event',
		],
		'post' => [
			'the-future-of-medicine-whole-person-care-and-the-movement-toward-true-healing' => 'article',
		],
	];
	$object  = get_queried_object();
	$variant = $pilot[ $object->post_type ][ $object->post_name ] ?? '';
	if ( ! $variant || $object->post_parent ) {
		return;
	}

	add_filter( 'body_class', function ( $classes ) use ( $variant ) {
		$classes[] = 'hxds-pilot';
		$classes[] = 'hxds-' . $variant;
		return $classes;
	} );

	add_action( 'wp_enqueue_scripts', function () use ( $variant ) {
		$base = 'assets/css/design-pilot.css';
		$page = 'assets/css/pilot-' . $variant . '.css';
		$dir  = get_stylesheet_directory_uri() . '/';
		wp_enqueue_style( 'hx-design-pilot', $dir . $base, [ 'hello-elementor-child-style', 'fuentes-personalizadas' ], hx_asset_ver( $base ) );
		wp_enqueue_style( 'hx-pilot-' . $variant, $dir . $page, [ 'hx-design-pilot' ], hx_asset_ver( $page ) );
	}, 60 );

	if ( 'about' === $variant ) {
		// The Elementor hero already provides the page title.
		add_filter( 'hello_elementor_page_title', '__return_false' );
		add_filter( 'the_content', 'hx_design_pilot_about_content', 99 );
	}
} );

/**
 * Link the empty About Us button to its story without writing to Elementor.
 * The custom HTML widget also repeats the banner's heading level.
 */
function hx_design_pilot_about_content( $content ) {
	if ( ! in_the_loop() || get_the_ID() !== get_queried_object_id() || ! class_exists( 'WP_HTML_Tag_Processor' ) ) {
		return $content;
	}

	$content = preg_replace(
		'~(<section class="hlx-hero">\s*<div class="hlx-wrap">\s*<div class="hlx-rule"></div>\s*)<h1>(.*?)</h1>~s',
		'$1<h2>$2</h2>',
		$content,
		1
	) ?? $content;

	$tags = new WP_HTML_Tag_Processor( $content );
	if ( ! $tags->next_tag( [ 'tag_name' => 'A', 'class_name' => 'elementor-button' ] )
		|| null !== $tags->get_attribute( 'href' ) || 'button' !== $tags->get_attribute( 'role' ) ) {
		return $content;
	}
	$tags->remove_attribute( 'role' );
	$tags->set_attribute( 'href', '#about-story' );
	if ( ! $tags->next_tag( [ 'tag_name' => 'DIV', 'class_name' => 'hlx-about' ] ) || $tags->get_attribute( 'id' ) ) {
		return $content;
	}
	$tags->set_attribute( 'id', 'about-story' );
	return $tags->get_updated_html();
}
