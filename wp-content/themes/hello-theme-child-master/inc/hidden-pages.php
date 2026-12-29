<?php
/**
 * Temporarily withdraw selected pages without changing posts or saved menus.
 * Remove a slug to restore it, or set HX_HIDDEN_PAGES to [] in wp-config.php.
 *
 * @package HelloElementorChild
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'HX_HIDDEN_PAGES' ) ) {
	define( 'HX_HIDDEN_PAGES', [ 'complex-chronic-recovery', 'health-optimization', 'conditions' ] );
}

/** Resolve IDs on this installation. They differ between production and staging. */
function hx_hidden_page_ids() {
	static $ids = null;
	if ( null === $ids ) {
		$ids = [];
		foreach ( HX_HIDDEN_PAGES as $slug ) {
			$page = get_page_by_path( $slug, OBJECT, [ 'page' ] );
			if ( $page ) {
				$ids[] = (int) $page->ID;
			}
		}
	}
	return $ids;
}

/** Match exact local paths, including fragment links and WordPress shortlinks. */
function hx_hidden_page_url( $url ) {
	if ( ! HX_HIDDEN_PAGES || ! is_string( $url ) || '' === $url || '#' === $url[0] ) {
		return false;
	}
	static $home = null;
	if ( null === $home ) {
		$home = wp_parse_url( home_url( '/' ) );
	}
	$parts = wp_parse_url( trim( $url ) );
	if ( ! $parts || ( isset( $parts['host'] ) && 0 !== strcasecmp( $parts['host'], $home['host'] ) )
		|| ( isset( $parts['scheme'] ) && ! in_array( strtolower( $parts['scheme'] ), [ 'http', 'https' ], true ) ) ) {
		return false;
	}
	$path = strtolower( trim( rawurldecode( $parts['path'] ?? '' ), '/' ) );
	$base = trim( $home['path'] ?? '', '/' );
	if ( $base && ( $path === $base || 0 === strpos( $path, $base . '/' ) ) ) {
		$path = ltrim( substr( $path, strlen( $base ) ), '/' );
	}
	if ( '' === $path && ! empty( $parts['query'] ) ) {
		parse_str( $parts['query'], $args );
		$id = $args['page_id'] ?? $args['p'] ?? 0;
		if ( is_numeric( $id ) && $id && in_array( (int) $id, hx_hidden_page_ids(), true ) ) {
			return true;
		}
		$path = $args['pagename'] ?? '';
	}
	return in_array( $path, HX_HIDDEN_PAGES, true );
}

if ( ! HX_HIDDEN_PAGES ) {
	return;
}

/** Preserve authenticated editorial previews and send old bookmarks to the care hub. */
add_action( 'template_redirect', function () {
	if ( ! is_page() || ! in_array( get_queried_object_id(), hx_hidden_page_ids(), true ) ) {
		return;
	}
	if ( ( is_preview() || isset( $_GET['elementor-preview'] ) ) && current_user_can( 'edit_post', get_queried_object_id() ) ) {
		return;
	}
	$hub = get_page_by_path( 'find-your-path', OBJECT, [ 'page' ] );
	$url = $hub && 'publish' === $hub->post_status && ! in_array( (int) $hub->ID, hx_hidden_page_ids(), true )
		? get_permalink( $hub ) : home_url( '/' );
	nocache_headers();
	wp_safe_redirect( $url, 302 );
	exit;
}, 0 );

/** The mobile drawer is built from the same WordPress menu as the desktop header. */
add_filter( 'wp_nav_menu_objects', function ( $items ) {
	return array_filter( $items, function ( $item ) {
		return ! hx_hidden_page_url( $item->url );
	} );
} );

/** Also unlink manually embedded URLs in Elementor and post content. Keep inline prose intact. */
function hx_hidden_content_links( $html ) {
	if ( ! is_string( $html ) || false === stripos( $html, 'href' ) || ! class_exists( 'WP_HTML_Tag_Processor' ) ) {
		return $html;
	}
	if ( ( is_admin() || isset( $_GET['elementor-preview'] ) || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) )
		&& current_user_can( 'edit_pages' ) ) {
		return $html;
	}
	$tags = new WP_HTML_Tag_Processor( $html );
	while ( $tags->next_tag( 'a' ) ) {
		if ( hx_hidden_page_url( $tags->get_attribute( 'href' ) ) ) {
			$tags->remove_attribute( 'href' );
			$tags->remove_attribute( 'target' );
			if ( $tags->has_class( 'elementor-button' ) ) {
				$tags->set_attribute( 'hidden', true );
			}
		}
	}
	return $tags->get_updated_html();
}
add_filter( 'the_content', 'hx_hidden_content_links', 100 );
add_filter( 'elementor/frontend/the_content', 'hx_hidden_content_links', 100 );

/** Includes the theme's secondary search query, page directories, REST lists and core sitemaps. */
add_action( 'pre_get_posts', function ( $query ) {
	if ( $query->is_singular() || ( ! $query->is_search() && ! in_array( 'page', (array) $query->get( 'post_type' ), true ) )
		|| ( is_admin() && ! wp_doing_ajax() ) || ( defined( 'REST_REQUEST' ) && REST_REQUEST && current_user_can( 'edit_pages' ) ) ) {
		return;
	}
	// WP_Query ignores post__not_in when post__in is set. An empty inclusion list would select everything.
	$include = $query->get( 'post__in' );
	if ( $include ) {
		$query->set( 'post__in', array_values( array_diff( $include, hx_hidden_page_ids() ) ) ?: [ 0 ] );
	} else {
		$query->set( 'post__not_in', array_merge( (array) $query->get( 'post__not_in' ), hx_hidden_page_ids() ) );
	}
} );

add_filter( 'wpseo_exclude_from_sitemap_by_post_ids', function ( $ids ) {
	return array_merge( (array) $ids, hx_hidden_page_ids() );
} );

/** REST single-page reads bypass WP_Query. Keep them available to the block editor. */
add_filter( 'rest_pre_dispatch', function ( $result, $server, $request ) {
	if ( preg_match( '~^/wp/v2/pages/(\d+)/?$~', $request->get_route(), $matches )
		&& in_array( (int) $matches[1], hx_hidden_page_ids(), true ) && ! current_user_can( 'edit_post', (int) $matches[1] ) ) {
		return new WP_Error( 'rest_post_invalid_id', __( 'Invalid post ID.' ), [ 'status' => 404 ] );
	}
	return $result;
}, 10, 3 );
