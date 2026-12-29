<?php
/**
 * Front-end design system for the inner pages. Keep the homepage, WP editor
 * and Elementor data independent of the public layout.
 *
 * @package HelloElementorChild
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** One accessible title and one primary action, as on Our Services. */
function hx_design_banner( $title, $label, $url, $new_tab = false, $image = '' ) {
	$plain  = wp_strip_all_tags( $title );
	$length = strlen( $plain );
	$size   = $length > 72 ? ' hx-banner--long' : ( $length > 36 ? ' hx-banner--medium' : '' );
	// Keep long medical terms together at phone widths.
	if ( ! $size && preg_match( '/[a-z]{12,}/i', $plain ) ) {
		$size = ' hx-banner--wide-word';
	}
	$photo = $image ? ' style="--hx-banner-photo:url(&quot;' . esc_url( $image ) . '&quot;)"' : '';
	return '<section id="hx-hero" class="hx-banner' . $size . '" aria-labelledby="hx-page-title"' . $photo . '>'
		. '<div class="hx-banner__inner"><h1 id="hx-page-title">' . esc_html( $title ) . '</h1>'
		. '<a class="hx-banner__action" href="' . esc_url( $url ) . '"'
		. ( $new_tab ? ' target="_blank" rel="noopener"' : '' ) . '>' . esc_html( $label ) . '</a>'
		. '</div></section>';
}

/** Preserve working destinations. Some older Elementor buttons were labels without links. */
function hx_design_banner_action( $markup ) {
	$tags = new WP_HTML_Tag_Processor( $markup );
	if ( $tags->next_tag( [ 'tag_name' => 'A', 'class_name' => 'elementor-button' ] ) ) {
		$href = $tags->get_attribute( 'href' );
		if ( $href && '#' !== $href && false === strpos( $href, '/helixiona-2025v2/' )
			&& preg_match( '~<span class="elementor-button-text">(.+?)</span>~s', $markup, $link ) ) {
			return [ trim( wp_strip_all_tags( $link[1] ) ), $href, '_blank' === $tags->get_attribute( 'target' ) ];
		}
	}

	if ( is_singular( 'post' ) ) {
		return [ 'Back to Blog', home_url( '/blog/' ) ];
	}
	if ( is_page( 'about-us' ) ) {
		return [ 'Our Story', '#about-story' ];
	}
	if ( is_page( 'booking' ) ) {
		return [ 'View Therapies', '#hx-page-body' ];
	}
	if ( is_page( 'contact-us' ) ) {
		return [ 'Call (949) 257-2644', 'tel:9492572644' ];
	}
	if ( is_page( [ 'careers', 'information-for-referring-providers', 'referring-providers' ] ) ) {
		return [ 'Contact Us', home_url( '/contact-us/' ) ];
	}
	if ( is_page( 'news-media' ) ) {
		return [ 'Latest Feature', '#hx-page-body' ];
	}
	if ( is_page( [ 'team-founders', 'our-story' ] ) ) {
		return [ 'About Us', home_url( '/about-us/' ) ];
	}
	if ( false !== stripos( $markup, 'Our Technology' ) || false !== stripos( $markup, 'Our Services and Treatments' ) ) {
		return [ 'Our Services', home_url( '/services-and-tech/' ) ];
	}
	return [ 'Request To Be A Patient', home_url( '/become-a-patient/' ) ];
}

/**
 * Swap only the simple title row in the rendered Elementor copy. Two adjacent
 * top-level containers delimit that row, even if nested widgets change depth.
 * Never replace an unrecognised layout, form, custom HTML or post listing.
 */
function hx_design_elementor( $html ) {
	if ( false !== strpos( $html, 'class="hx-banner' ) ) {
		return $html;
	}
	$parent = '~<div\b[^>]*\bclass="elementor-element [^"]*\be-parent\b[^"]*"[^>]*>~';
	if ( ! preg_match( $parent, $html, $first, PREG_OFFSET_CAPTURE ) ) {
		return $html;
	}
	list( $opening, $start ) = $first[0];
	if ( ! preg_match( $parent, $html, $next, PREG_OFFSET_CAPTURE, $start + strlen( $opening ) ) ) {
		return $html;
	}
	$end = $next[0][1];
	$row = substr( $html, $start, $end - $start );
	if ( strlen( $row ) > 9000 || ! preg_match( '~<h1\b[^>]*>(.*?)</h1>~s', $row, $heading )
		|| preg_match( '~data-widget_type="(?!(?:heading|text-editor|button)\.default")|<(?:form|video|img|iframe)\b~i', $row ) ) {
		return $html;
	}

	$title  = trim( wp_strip_all_tags( $heading[1] ) );
	$action = hx_design_banner_action( $row );
	// Preserve the live container, including Elementor's per-page background, overlay,
	// mobile image and slideshow settings. Only replace the contents of the row.
	$frame = new WP_HTML_Tag_Processor( $opening );
	$frame->next_tag();
	$frame->add_class( 'hx-banner-frame' );
	$banner = $frame->get_updated_html() . hx_design_banner( $title, ...$action ) . '</div>';
	// The careers and provider banners also contain introductory copy.
	if ( preg_match( '~<(h2|p)\b[^>]*>(.*?)</\1>~s', $row, $intro ) ) {
		$banner .= '<p class="hx-page-intro">' . esc_html( trim( wp_strip_all_tags( $intro[2] ) ) ) . '</p>';
	}
	$body = substr( $html, $end );
	if ( '#hx-page-body' === $action[1] ) {
		$tags = new WP_HTML_Tag_Processor( $body );
		if ( $tags->next_tag() && ! $tags->get_attribute( 'id' ) ) {
			$tags->set_attribute( 'id', 'hx-page-body' );
			$body = $tags->get_updated_html();
		}
	}
	return substr( $html, 0, $start ) . $banner . $body;
}

/** WordPress default single template, Elementor pages, and the two legacy roadmap widgets. */
function hx_design_content( $content ) {
	if ( ! in_the_loop() || get_the_ID() !== get_queried_object_id() || post_password_required() ) {
		return $content;
	}
	if ( false !== strpos( $content, 'data-elementor-type="wp-' ) ) {
		$content = hx_design_elementor( $content );
		if ( is_page( 'about-us' ) ) {
			$content = str_replace( '<div class="hlx-about">', '<div class="hlx-about" id="about-story">', $content );
			$content = preg_replace( '~(<section class="hlx-hero">\s*<div class="hlx-wrap">\s*<div class="hlx-rule"></div>\s*)<h1>(.*?)</h1>~s', '$1<h2>$2</h2>', $content, 1 ) ?? $content;
		}
		if ( false !== strpos( $content, 'class="hx-mcas-hero"' ) ) {
			$content = preg_replace( '~(<div class="hx-mcas-hero-text">\s*<div class="hx-gold-line"></div>\s*)<h1>(.*?)</h1>~s', '$1<h2>$2</h2>', $content, 1 ) ?? $content;
		}
		if ( false !== strpos( $content, 'class="hx-hero hx-section-hero"' ) ) {
			$content = preg_replace_callback(
				'~<header id="hx-hero" class="hx-hero hx-section-hero">.*?<h1[^>]*>(.*?)</h1>(.*?)</header>~s',
				function ( $match ) {
					// Retain the background defined in the original roadmap widget.
					$banner = hx_design_banner( wp_strip_all_tags( $match[1] ), 'Explore the Roadmap', '#hx-core-framework' );
					$tags   = new WP_HTML_Tag_Processor( $banner );
					$tags->next_tag( 'section' );
					$tags->add_class( 'hx-hero' );
					return $tags->get_updated_html()
						. '<div class="hx-page-intro">' . $match[2] . '</div>';
				},
				$content, 1
			) ?? $content;
		}
		return $content;
	}

	$action = [ 'Request To Be A Patient', home_url( '/become-a-patient/' ) ];
	if ( is_singular( 'post' ) ) {
		$action = [ 'Back to Blog', home_url( '/blog/' ) ];
	} elseif ( is_singular( 'job-openings' ) ) {
		$action = [ 'View Careers', home_url( '/careers/' ) ];
	} elseif ( is_singular( 'technology' ) ) {
		$action = [ 'Our Services', home_url( '/services-and-tech/' ) ];
	}
	return hx_design_banner( get_the_title(), ...$action ) . '<div class="hx-reading">' . $content . '</div>';
}

add_action( 'wp', function () {
	if ( is_front_page() || is_admin() || is_feed() || is_embed() || is_preview() || is_customize_preview()
		|| isset( $_GET['elementor-preview'] ) || isset( $_GET['elementor_library'] ) || wp_doing_ajax() ) {
		return;
	}
	$variant = 'page';
	if ( is_home() || is_archive() ) {
		$variant = 'archive';
		add_filter( 'elementor/frontend/the_content', function ( $html ) {
			return false !== strpos( $html, 'data-elementor-type="archive"' ) ? hx_design_elementor( $html ) : $html;
		}, 95 );
	} elseif ( is_search() ) {
		$variant = 'search';
	} elseif ( is_singular( [ 'page', 'post', 'technology', 'job-openings' ] ) ) {
		add_filter( 'hello_elementor_page_title', '__return_false' );
		add_filter( 'the_content', 'hx_design_content', 95 );
		if ( is_page( 'open-house' ) ) {
			$variant = 'event';
		} elseif ( is_page( 'about-us' ) ) {
			$variant = 'about';
		} elseif ( is_singular( [ 'post', 'technology', 'job-openings' ] ) ) {
			$variant = 'article';
		} elseif ( is_page_template( 'page-templates/landing-page.php' ) ) {
			$variant = 'landings';
		}
	} else {
		return;
	}

	add_filter( 'body_class', function ( $classes ) use ( $variant ) {
		$classes[] = 'hxds';
		$classes[] = 'hxds-' . $variant;
		return $classes;
	} );

	add_action( 'wp_enqueue_scripts', function () use ( $variant ) {
		$base = 'assets/css/design-system.css';
		$dir  = get_stylesheet_directory_uri() . '/';
		wp_enqueue_style( 'hx-design-system', $dir . $base, [ 'hello-elementor-child-style', 'fuentes-personalizadas' ], hx_asset_ver( $base ) );
		if ( in_array( $variant, [ 'about', 'event', 'landings', 'article' ], true ) ) {
			$page = 'assets/css/design-' . $variant . '.css';
			wp_enqueue_style( 'hx-design-' . $variant, $dir . $page, [ 'hx-design-system' ], hx_asset_ver( $page ) );
		}
	}, 60 );
} );
