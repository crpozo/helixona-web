<?php
/**
 * Present the existing Advanced Diagnostics introduction and its related services.
 * The Elementor page and the technology entry share the same published copy.
 *
 * @package HelloElementorChild
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'wp', function () {
	if ( ! is_singular( [ 'page', 'technology' ] ) || is_front_page() || is_admin() || is_feed()
		|| is_embed() || is_preview() || is_customize_preview() || wp_doing_ajax()
		|| isset( $_GET['elementor-preview'] ) || isset( $_GET['elementor_library'] ) ) {
		return;
	}
	$post = get_queried_object();
	if ( 'advanced-diagnostics' !== $post->post_name || $post->post_parent || post_password_required( $post ) ) {
		return;
	}

	add_action( 'wp_enqueue_scripts', function () {
		$file = 'assets/css/advanced-diagnostics.css';
		wp_enqueue_style( 'hx-advanced-diagnostics', get_stylesheet_directory_uri() . '/' . $file, [ 'hx-design-system' ], hx_asset_ver( $file ) );
	}, 70 );
	add_filter( 'the_content', 'hx_advanced_diagnostics_content', 90 );
} );

/**
 * Promote the opening sentence and split the long paragraph without changing
 * its wording. Leave subsequent editorial changes and unrelated loops alone.
 */
function hx_advanced_diagnostics_content( $content ) {
	if ( ! in_the_loop() || get_the_ID() !== get_queried_object_id() ) {
		return $content;
	}

	$formatted = preg_replace(
		'~<p(?: class="wp-block-paragraph")?>\s*(?:<span style="[^"]*">)?'
		. '(At Helixona,[^.<>]+\.)\s+(Our advanced diagnostics suite [^<>]+)\s+'
		. '(Our diagnostics are designed [^<>]+)(?:</span>)?\s*</p>~u',
		'<h2 class="hx-dx-title">$1</h2><p>$2</p><p>$3</p>',
		$content,
		1,
		$count
	);
	if ( ! $count || null === $formatted ) {
		return $content;
	}

	// Follow the Diagnostics group on Our Services. Only link published pages on this site.
	$services = [
		'inbody-970-body-composition-analysis'  => 'InBody Analysis',
		'autonomic-nervous-system-ans-testing' => 'ANS Testing',
		'righteye-diagnostics'                 => 'RightEye Diagnostics',
		'mead-analysis'                        => 'MEAD Analysis',
	];
	$links = '';
	foreach ( $services as $slug => $label ) {
		$url = hx_service_page_url( $slug );
		if ( $url ) {
			$links .= sprintf(
				'<a href="%s">%s<span aria-hidden="true">→</span></a>',
				esc_url( $url ),
				esc_html( $label )
			);
		}
	}
	if ( ! $links ) {
		return $formatted;
	}

	return $formatted . '<nav class="hx-dx-links" aria-labelledby="hx-dx-heading">'
		. '<h2 id="hx-dx-heading">Explore our diagnostic tests</h2>'
		. '<div>' . $links . '</div></nav>';
}
