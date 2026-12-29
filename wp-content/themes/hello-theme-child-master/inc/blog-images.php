<?php
/**
 * Photography for the hand-built Elementor posts index.
 *
 * @package HelloElementorChild
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The cards are linked containers, independent of each post's featured image.
 * Only substitute the original selections. A new choice in Elementor wins.
 */
function hx_blog_card_photos( $html ) {
	if ( false === strpos( $html, 'data-elementor-type="archive"' ) || ! class_exists( 'WP_HTML_Tag_Processor' ) ) {
		return $html;
	}

	// Post slug => original Elementor attachment, replacement media library slug.
	$photos = [
		'the-plastics-we-dont-notice' => [ 8161, 'glass-jars-with-beans-lentils-and-rice-on-a-wooden-kitchen-table' ],
		'can-a-beautiful-space-help-you-heal' => [ 8006, 'halo-therapy-salt-room' ],
		'a-new-era-of-healing-begins-in-irvine' => [ 2545, 'clinic-building' ],
		'advanced-laboratory-testing' => [ 7245, 'advanced-diagnostics' ],
		'the-future-of-medicine-whole-person-care-and-the-movement-toward-true-healing' => [ 2545, 'biocharger' ],
		'sample-blog-3' => [ 1888, 'whatsapp-image-2025-11-01-at-16-30-00-2' ],
	];
	$media = get_posts( [
		'post_type'              => 'attachment',
		'post_status'            => 'inherit',
		'post_mime_type'         => 'image',
		'post_name__in'          => array_column( $photos, 1 ),
		'numberposts'            => count( $photos ),
		'update_post_term_cache' => false,
	] );
	$ids  = array_column( $media, 'ID', 'post_name' );
	$tags = new WP_HTML_Tag_Processor( $html );
	$slug = '';
	while ( $tags->next_tag( [ 'tag_closers' => 'visit' ] ) ) {
		if ( 'A' === $tags->get_tag() ) {
			$slug = '';
			if ( ! $tags->is_tag_closer() && $tags->has_class( 'e-con' ) ) {
				$slug = basename( (string) wp_parse_url( $tags->get_attribute( 'href' ), PHP_URL_PATH ) );
			}
		}
		if ( ! $slug || 'IMG' !== $tags->get_tag() ) {
			continue;
		}

		$tags->set_attribute( 'sizes', '(max-width: 767px) calc(100vw - 30px), (max-width: 1024px) 36vw, 320px' );
		if ( ! isset( $photos[ $slug ] ) ) {
			continue;
		}
		list( $old, $replacement ) = $photos[ $slug ];
		if ( ! $tags->has_class( 'wp-image-' . $old ) || ! isset( $ids[ $replacement ] ) ) {
			continue;
		}

		$id    = $ids[ $replacement ];
		$image = wp_get_attachment_image_src( $id, 'medium_large' );
		if ( ! $image ) {
			continue;
		}
		$tags->set_attribute( 'src', $image[0] );
		$tags->set_attribute( 'width', $image[1] );
		$tags->set_attribute( 'height', $image[2] );
		$tags->set_attribute( 'class', 'attachment-medium_large size-medium_large wp-image-' . $id );
		$tags->set_attribute( 'alt', '' ); // The link already includes the article title.
		$srcset = wp_get_attachment_image_srcset( $id, 'medium_large' );
		if ( $srcset ) {
			$tags->set_attribute( 'srcset', $srcset );
		} else {
			$tags->remove_attribute( 'srcset' );
		}
	}
	return $tags->get_updated_html();
}

add_action( 'wp', function () {
	if ( ( ! is_home() && ! is_archive() ) || is_front_page() || is_admin() || is_feed() || is_embed() || is_preview()
		|| is_customize_preview() || isset( $_GET['elementor-preview'] ) || wp_doing_ajax() ) {
		return;
	}
	add_filter( 'elementor/frontend/the_content', 'hx_blog_card_photos', 98 );
	add_action( 'wp_enqueue_scripts', function () {
		$file = 'assets/css/blog-images.css';
		wp_enqueue_style( 'hx-blog-images', get_stylesheet_directory_uri() . '/' . $file, [ 'hello-elementor-child-style' ], hx_asset_ver( $file ) );
	}, 60 );
} );
