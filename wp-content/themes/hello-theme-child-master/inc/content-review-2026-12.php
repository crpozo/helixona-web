<?php
/**
 * CONTENT REVIEW · DECEMBER 2026
 *
 * Fixes for content that lives in WordPress (Elementor), run once per site by the
 * "content updates" runner in functions.php:
 *   - Blog cards that linked into /staging/ → this site's own copy of each article
 *   - InnerFlow Therapy (no longer offered): page retired, 301 to /services-and-tech/, mentions removed
 *   - Conditions page: browser tab said "Energetics"
 *   - "A New Era of Healing": subheading from the lab-testing article, and Dr. Haliko as current team
 *
 *   - "Move-In Day" (same story as "Building Hope"): retired, 301 to it, blog card removed
 *   - "Building Hope": the permanent home is open (it said "opening in Q2 of 2026")
 *   - Information for Referring Providers: Dr. Haliko no longer works here
 *
 *   - Home "Experience True Healing": the H-E-L-I-X-O-N-A letters and words → the logo
 *
 * Undo: before the first change the page's Elementor data is kept in the custom field
 * _hx_backup_2026_12, and InnerFlow only becomes a draft.
 *
 * @package HelloElementorChild
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'HX_INNERFLOW_SLUG', 'innerflow-therapy' );

/**
 * wp_update_post() for updates that run on a visitor's request. Without a logged-in editor WordPress
 * filters the whole post through KSES, which would strip the <style>, <button>… of the page's HTML widgets.
 */
function hx_cr_update_post( array $fields ) {
	$kses = false !== has_filter( 'content_save_pre', 'wp_filter_post_kses' );
	if ( $kses ) {
		kses_remove_filters();
	}
	$result = wp_update_post( wp_slash( $fields ), true );
	if ( $kses ) {
		kses_init_filters();
	}
	return $result && ! is_wp_error( $result );
}

/** Apply $edit( string ): string to every text in an Elementor tree. */
function hx_cr_map_strings( $value, callable $edit ) {
	if ( is_string( $value ) ) {
		return $edit( $value );
	}
	if ( is_array( $value ) ) {
		foreach ( $value as $key => $item ) {
			$value[ $key ] = hx_cr_map_strings( $item, $edit );
		}
	}
	return $value;
}

/** Edit every text of a post: its Elementor data and its plain content. */
function hx_cr_edit_post( $post_id, callable $edit ) {
	$post = get_post( $post_id );
	$raw  = get_post_meta( $post_id, '_elementor_data', true );
	if ( is_string( $raw ) && '' !== $raw ) {
		$data = json_decode( $raw, true );
		if ( ! is_array( $data ) ) {
			return false;
		}
		$new = hx_cr_map_strings( $data, $edit );
		if ( $new !== $data ) {
			add_post_meta( $post_id, '_hx_backup_2026_12', wp_slash( $raw ), true );
			update_post_meta( $post_id, '_elementor_data', wp_slash( wp_json_encode( $new ) ) );
			delete_post_meta( $post_id, '_elementor_css' );
			delete_post_meta( $post_id, '_elementor_element_cache' );
		}
	}
	$content = $edit( $post->post_content );
	$ok      = $content === $post->post_content || hx_cr_update_post( [ 'ID' => $post_id, 'post_content' => $content ] );
	hx_cu_flush_elementor();
	return $ok;
}

/* Blog cards ---------------------------------------------------------------- */

/** /staging/2025/11/04/move-in-day/ → this site's address of the article with that slug. */
function hx_cr_article_links( $text ) {
	return preg_replace_callback(
		'#^(?:https?://(?:www\.)?helixona\.com)?/staging/\d{4}/\d{2}/\d{2}/([a-z0-9-]+)/?$#',
		function ( $m ) {
			$post = get_page_by_path( $m[1], OBJECT, 'post' );
			return ( $post && 'publish' === $post->post_status ) ? get_permalink( $post ) : $m[0];
		},
		$text
	);
}

function hx_cr_blog_links() {
	global $wpdb;
	$ids = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		"SELECT p.ID FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID
		WHERE m.meta_key = '_elementor_data' AND m.meta_value LIKE '%staging%20__%' AND p.post_status = 'publish'"
	);
	$ok  = true;
	foreach ( $ids as $id ) {
		$ok = hx_cr_edit_post( (int) $id, 'hx_cr_article_links' ) && $ok;
	}
	return $ok;
}

/* InnerFlow ----------------------------------------------------------------- */

function hx_cr_without_innerflow( $text ) {
	if ( false === stripos( $text, 'innerflow' ) ) {
		return $text;
	}
	$text = preg_replace( '#<div class="ans-card"[^>]*>\s*<h3>\s*InnerFlow[^<]*</h3>\s*</div>\s*#i', '', $text );
	$text = preg_replace( '#<h3>\s*InnerFlow[^<]*</h3>\s*#i', '', $text );
	$text = str_replace( 'SCENAR, Erchonia Laser, and InnerFlow', 'SCENAR, and Erchonia Laser', $text );
	return preg_replace( '#, InnerFlow(?=,)#i', '', $text );
}

function hx_cr_innerflow_mentions() {
	$ok = true;
	foreach ( [ 'understanding-insurance-at-helixona', 'wellness-longevity-office-visits', 'services-and-tech' ] as $slug ) {
		$page = get_page_by_path( $slug, OBJECT, 'page' );
		if ( ! $page ) {
			continue;
		}
		foreach ( [ '_yoast_wpseo_metadesc', '_yoast_wpseo_opengraph-description', '_yoast_wpseo_twitter-description' ] as $key ) {
			$old = (string) get_post_meta( $page->ID, $key, true );
			$new = hx_cr_without_innerflow( $old );
			if ( $new !== $old ) {
				update_post_meta( $page->ID, $key, wp_slash( $new ) );
				hx_cr_update_post( [ 'ID' => $page->ID ] ); // Yoast rebuilds its copy when the page is saved.
			}
		}
		$ok = hx_cr_edit_post( $page->ID, 'hx_cr_without_innerflow' ) && $ok;
	}
	return $ok;
}

function hx_cr_innerflow_retire() {
	$page = get_page_by_path( HX_INNERFLOW_SLUG, OBJECT, 'page' );
	return ! $page || 'publish' !== $page->post_status || hx_cr_update_post( [ 'ID' => $page->ID, 'post_status' => 'draft' ] );
}

/** The retired page's address → treatments page. Editors can still preview the draft (?page_id=…&preview=true). */
add_action( 'template_redirect', function () {
	if ( is_admin() || is_preview() ) {
		return;
	}
	$path = trim( (string) wp_parse_url( add_query_arg( [] ), PHP_URL_PATH ), '/' );
	$old  = trim( (string) wp_parse_url( home_url( '/' . HX_INNERFLOW_SLUG . '/' ), PHP_URL_PATH ), '/' );
	if ( $path === $old ) {
		wp_safe_redirect( home_url( '/services-and-tech/' ), 301 );
		exit;
	}
}, 1 );

/* Conditions page title ------------------------------------------------------ */

function hx_cr_conditions_title() {
	$page = get_page_by_path( 'conditions', OBJECT, 'page' );
	return ! $page || 'Energetics' !== $page->post_title || hx_cr_update_post( [ 'ID' => $page->ID, 'post_title' => 'Conditions We Help' ] );
}

/* "A New Era of Healing Begins in Irvine" ------------------------------------ */

function hx_cr_new_era() {
	$post = get_page_by_path( 'a-new-era-of-healing-begins-in-irvine', OBJECT, 'post' );
	if ( ! $post ) {
		return true;
	}
	$raw  = get_post_meta( $post->ID, '_elementor_data', true );
	$data = is_string( $raw ) ? json_decode( $raw, true ) : null;
	if ( is_array( $data ) ) {
		// The heading widget copied from "Advanced Laboratory Testing".
		$drop = function ( $nodes ) use ( &$drop ) {
			$keep = [];
			foreach ( $nodes as $node ) {
				if ( 'heading' === ( $node['widgetType'] ?? '' ) && 'Identifying the Lead Actors in Your Health' === trim( wp_strip_all_tags( (string) ( $node['settings']['title'] ?? '' ) ) ) ) {
					continue;
				}
				if ( ! empty( $node['elements'] ) ) {
					$node['elements'] = $drop( $node['elements'] );
				}
				$keep[] = $node;
			}
			return $keep;
		};
		$new = $drop( $data );
		if ( $new !== $data ) {
			add_post_meta( $post->ID, '_hx_backup_2026_12', wp_slash( $raw ), true );
			update_post_meta( $post->ID, '_elementor_data', wp_slash( wp_json_encode( $new ) ) );
		}
	}
	return hx_cr_edit_post( $post->ID, function ( $text ) {
		$text = preg_replace( '#<h2[^>]*>\s*Identifying the Lead Actors in Your Health\s*</h2>\s*#', '', $text );
		// Only the paragraph that presents Dr. Haliko as part of the current team.
		return preg_replace( '#<p[^>]*>(?:(?!</p>).)*working alongside(?:(?!</p>).)*Haliko(?:(?!</p>).)*</p>\s*#s', '', $text );
	} );
}

/* "Move-In Day" → "Building Hope" ------------------------------------------- */

/**
 * Take the "Move-In Day" card out of the Blogs template(s). Only the card itself: the container around all
 * the cards has the same link stored (unused), so anything that holds other containers is kept.
 * Works from the backup when there is one: the first version of this update removed that outer container on staging.
 */
function hx_cr_move_in_card() {
	global $wpdb;
	$ids  = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		"SELECT DISTINCT p.ID FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID
		WHERE m.meta_key IN ( '_elementor_data', '_hx_backup_2026_12_move_in' ) AND m.meta_value LIKE '%move-in-day%' AND p.post_status = 'publish'"
	);
	$drop = function ( $nodes ) use ( &$drop ) {
		$keep = [];
		foreach ( $nodes as $node ) {
			if ( 'container' === ( $node['elType'] ?? '' ) && preg_match( '#/move-in-day/?$#', (string) ( $node['settings']['link']['url'] ?? '' ) )
				&& ! in_array( 'container', array_column( $node['elements'] ?? [], 'elType' ), true ) ) {
				continue;
			}
			if ( ! empty( $node['elements'] ) ) {
				$node['elements'] = $drop( $node['elements'] );
			}
			$keep[] = $node;
		}
		return $keep;
	};
	foreach ( $ids as $id ) {
		$raw  = get_post_meta( $id, '_hx_backup_2026_12_move_in', true ) ?: get_post_meta( $id, '_elementor_data', true );
		$data = is_string( $raw ) ? json_decode( $raw, true ) : null;
		if ( ! is_array( $data ) ) {
			return false;
		}
		$new = $drop( $data );
		if ( $new !== $data ) {
			add_post_meta( $id, '_hx_backup_2026_12_move_in', wp_slash( $raw ), true );
			update_post_meta( $id, '_elementor_data', wp_slash( wp_json_encode( $new ) ) );
			delete_post_meta( $id, '_elementor_css' );
			delete_post_meta( $id, '_elementor_element_cache' );
		}
	}
	hx_cu_flush_elementor();
	return true;
}

function hx_cr_move_in_retire() {
	$post = get_page_by_path( 'move-in-day', OBJECT, 'post' );
	return ! $post || 'publish' !== $post->post_status || hx_cr_update_post( [ 'ID' => $post->ID, 'post_status' => 'draft' ] );
}

add_action( 'template_redirect', function () {
	if ( is_admin() || is_preview() || ! preg_match( '#/\d{4}/\d{2}/\d{2}/move-in-day/?$#', (string) wp_parse_url( add_query_arg( [] ), PHP_URL_PATH ) ) ) {
		return;
	}
	$post = get_page_by_path( 'sample-blog-3', OBJECT, 'post' ); // "Building Hope: The First Days of Helixona"
	if ( $post && 'publish' === $post->post_status ) {
		wp_safe_redirect( get_permalink( $post ), 301 );
		exit;
	}
}, 1 );

function hx_cr_building_hope() {
	$post = get_page_by_path( 'sample-blog-3', OBJECT, 'post' );
	if ( ! $post ) {
		return true;
	}
	$ok = hx_cr_edit_post( $post->ID, function ( $text ) {
		if ( false === strpos( $text, 'Q2 of 2026' ) ) {
			return $text;
		}
		$text = preg_replace( '#,\s*opening in\s*(?:<[^>]+>\s*)*Q2 of 2026(?:\s*</[^>]+>)*\s*(?:<[^>/]+>)?,\s*will take#u', ' is now open, and it takes', $text );
		return str_replace(
			[ 'It will be a true healing haven', 'Every detail is being designed' ],
			[ 'It is a true healing haven', 'Every detail was designed' ],
			$text
		);
	} );
	$now = get_post_meta( $post->ID, '_elementor_data', true ) . get_post( $post->ID )->post_content;
	return $ok && false === strpos( $now, 'Q2 of 2026' );
}

/* Information for Referring Providers --------------------------------------- */

function hx_cr_referring_haliko() {
	$page = get_page_by_path( 'information-for-referring-providers', OBJECT, 'page' );
	return ! $page || hx_cr_edit_post( $page->ID, function ( $text ) {
		return preg_replace( '#<li[^>]*>(?:(?!</?li).)*Haliko(?:(?!</?li).)*</li>\s*#s', '', $text );
	} );
}

/* Home: H-E-L-I-X-O-N-A letters → logo --------------------------------------- */

/** The logo with dark letters (the site's logos are white, for black backgrounds), in the media library. */
function hx_cr_dark_logo_id() {
	$id = (int) get_option( 'hx_dark_logo_id' );
	if ( $id && wp_get_attachment_url( $id ) ) {
		return $id;
	}
	require_once ABSPATH . 'wp-admin/includes/file.php';
	require_once ABSPATH . 'wp-admin/includes/media.php';
	require_once ABSPATH . 'wp-admin/includes/image.php';
	$tmp = wp_tempnam( 'helixona-logo-dark.png' );
	if ( ! $tmp || ! copy( get_stylesheet_directory() . '/assets/img/helixona-logo-dark.png', $tmp ) ) {
		return 0;
	}
	$id = media_handle_sideload( [ 'name' => 'helixona-logo-dark.png', 'tmp_name' => $tmp ], 0, 'Helixona' );
	if ( is_wp_error( $id ) ) {
		@unlink( $tmp ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		return 0;
	}
	update_post_meta( $id, '_wp_attachment_image_alt', 'Helixona' );
	update_option( 'hx_dark_logo_id', $id, false );
	return $id;
}

function hx_cr_home_logo() {
	$home_id = (int) get_option( 'page_on_front' );
	$raw     = $home_id ? get_post_meta( $home_id, '_elementor_data', true ) : '';
	if ( ! is_string( $raw ) || ( false === strpos( $raw, 'Innovations Unknown' ) && false === strpos( $raw, '"9270ef6"' ) ) ) {
		return true;
	}
	$data = json_decode( $raw, true );
	$logo = is_array( $data ) ? hx_cr_dark_logo_id() : 0;
	if ( ! $logo ) {
		return false;
	}
	$found = false;
	$walk  = function ( &$nodes ) use ( &$walk, &$found, $logo ) {
		foreach ( $nodes as &$node ) {
			// The grid with the eight letters (only if it still holds them), or the logo a first version put there.
			$id = $node['id'] ?? '';
			if ( '9270ef6' === $id || ( '9270ef5' === $id && 8 === count( $node['elements'] ?? [] ) ) ) {
				$node  = [
					'id'         => '9270ef6',
					'elType'     => 'widget',
					'widgetType' => 'image',
					'isInner'    => false,
					'settings'   => [
						'image'        => [ 'id' => $logo, 'url' => wp_get_attachment_url( $logo ), 'alt' => 'Helixona', 'source' => 'library' ],
						'image_size'   => 'full',
						'align'        => 'center',
						'_element_width' => 'inherit', // full width of the row, so "center" is the centre of the section
						'width'        => [ 'unit' => 'px', 'size' => 520, 'sizes' => [] ],
						'width_mobile' => [ 'unit' => '%', 'size' => 90, 'sizes' => [] ],
						'_padding'     => [ 'unit' => 'px', 'top' => '24', 'right' => '0', 'bottom' => '24', 'left' => '0', 'isLinked' => false ],
					],
					'elements'   => [],
				];
				$found = true;
			} elseif ( ! empty( $node['elements'] ) ) {
				$walk( $node['elements'] );
			}
		}
	};
	$walk( $data );
	if ( ! $found ) {
		return false;
	}
	add_post_meta( $home_id, '_hx_backup_2026_12_home_logo', wp_slash( $raw ), true );
	update_post_meta( $home_id, '_elementor_data', wp_slash( wp_json_encode( $data ) ) );
	delete_post_meta( $home_id, '_elementor_css' );
	delete_post_meta( $home_id, '_elementor_element_cache' );
	hx_cu_flush_elementor();
	return true;
}

add_filter( 'hx_content_updates', function ( $updates ) {
	$updates['review-2026-12:blog-links']         = 'hx_cr_blog_links';
	$updates['review-2026-12:innerflow-mentions'] = 'hx_cr_innerflow_mentions';
	$updates['review-2026-12:innerflow-retire']   = 'hx_cr_innerflow_retire';
	$updates['review-2026-12:conditions-title']   = 'hx_cr_conditions_title';
	$updates['review-2026-12:new-era']            = 'hx_cr_new_era';
	$updates['review-2026-12:move-in-card-only']  = 'hx_cr_move_in_card';
	$updates['review-2026-12:move-in-retire']     = 'hx_cr_move_in_retire';
	$updates['review-2026-12:building-hope']      = 'hx_cr_building_hope';
	$updates['review-2026-12:referring-haliko']   = 'hx_cr_referring_haliko';
	$updates['review-2026-12:home-logo-centred'] = 'hx_cr_home_logo';
	return $updates;
} );
