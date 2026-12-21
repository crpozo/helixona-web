<?php
/**
 * SOLI ON THE WEBSITE (December 2026)
 *
 * The golden sphere at the bottom right of every public page. A click opens Soli's phone screen, where a
 * visitor can talk or type questions about Helixona and its website (assets/js/soli-widget.js, soli-widget.css).
 * Same Soli as the patient app; here she answers from the website's own text only, gives no medical advice,
 * and points to Become a Patient or to the phone when a person at the clinic should answer.
 *
 * Two parts:
 * 1) The widget. Settings → Reading → "Soli on the website" turns it on and holds the address of Soli's
 *    service (the AWS function "helixona-soli-web", see infra/soli-web in the repository). It starts on only on
 *    the development site; staging and live stay as they are until someone ticks the box.
 *    wp-config.php can force both: define( 'HX_SOLI_WIDGET', true ); define( 'HX_SOLI_URL', 'https://…/' );
 *    Without an address the sphere still opens and points visitors to the site search and the phone.
 * 2) The website's text for Soli: /?rest_route=/hx/v1/soli-knowledge lists every published page and article
 *    as plain text (what a visitor sees, nothing else). Soli's service reads it every half hour, so she follows
 *    the site as pages change. It is rebuilt in the background twice a day and a few minutes after a page or
 *    article is saved. Only there while the widget is on.
 *
 * @package HelloElementorChild
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'HX_SOLI_KNOWLEDGE_OPTION', 'hx_soli_knowledge' );
define( 'HX_SOLI_BUILD_HOOK', 'hx_soli_knowledge_build' );

function hx_soli_on() {
	if ( defined( 'HX_SOLI_WIDGET' ) ) {
		return (bool) HX_SOLI_WIDGET;
	}
	$opt = get_option( 'hx_soli_widget', '' );
	if ( '' === $opt || false === $opt ) {
		return false !== strpos( (string) wp_parse_url( home_url(), PHP_URL_PATH ), '/development' );
	}
	return '1' === (string) $opt;
}

/** Address of Soli's service (https only), ending in "/"; '' when not set. */
function hx_soli_service_url() {
	$url = defined( 'HX_SOLI_URL' ) ? (string) HX_SOLI_URL : (string) get_option( 'hx_soli_service_url', '' );
	$url = esc_url_raw( trim( $url ), [ 'https' ] );
	return $url ? trailingslashit( $url ) : '';
}

add_action( 'admin_init', function () {
	register_setting( 'reading', 'hx_soli_widget', [
		'type'              => 'string',
		'sanitize_callback' => function ( $v ) {
			return $v ? '1' : '0';
		},
	] );
	register_setting( 'reading', 'hx_soli_service_url', [
		'type'              => 'string',
		'sanitize_callback' => function ( $v ) {
			return esc_url_raw( trim( (string) $v ), [ 'https' ] );
		},
	] );
	add_settings_field( 'hx_soli_widget', 'Soli on the website', function () {
		$forced     = defined( 'HX_SOLI_WIDGET' );
		$url_forced = defined( 'HX_SOLI_URL' );
		$stored     = json_decode( (string) get_option( HX_SOLI_KNOWLEDGE_OPTION, '' ), true );
		?>
		<input type="hidden" name="hx_soli_widget" value="0">
		<label>
			<input type="checkbox" name="hx_soli_widget" value="1" <?php checked( hx_soli_on() ); ?> <?php disabled( $forced ); ?>>
			Show Soli (the golden sphere, bottom right) on every public page
		</label>
		<p style="margin-top:10px;">
			<label for="hx_soli_service_url">Address of Soli's service</label><br>
			<input type="url" class="regular-text code" id="hx_soli_service_url" name="hx_soli_service_url" value="<?php echo esc_attr( $url_forced ? HX_SOLI_URL : get_option( 'hx_soli_service_url', '' ) ); ?>" placeholder="https://….lambda-url.us-west-2.on.aws/" <?php disabled( $url_forced ); ?>>
		</p>
		<p class="description">
			The address is the one printed at the end of the AWS setup ("Send this address back"). While it is empty, Soli opens but only points visitors to the site search and the phone.
			<?php if ( is_array( $stored ) && ! empty( $stored['pages'] ) ) : ?>
				<br>Website text prepared for Soli: <?php echo (int) count( $stored['pages'] ); ?> pages, last prepared <?php echo esc_html( human_time_diff( strtotime( (string) ( $stored['built'] ?? '' ) ) ?: time() ) ); ?> ago.
			<?php elseif ( hx_soli_on() ) : ?>
				<br>The website text for Soli has not been prepared yet; it is prepared in the background within a few minutes.
			<?php endif; ?>
		</p>
		<?php
	}, 'reading' );
} );

/* --------------------------------------------------------------------------
   1) The widget
   -------------------------------------------------------------------------- */

add_action( 'wp_enqueue_scripts', function () {
	if ( ! hx_soli_on() || is_admin() || is_feed() || is_customize_preview() || isset( $_GET['elementor-preview'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
		return;
	}
	$dir = get_stylesheet_directory_uri();
	wp_enqueue_style( 'hx-soli-fonts', 'https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@500;600&family=Jost:wght@400;500;600&display=swap', [], null ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters
	wp_enqueue_style( 'hx-soli-widget', $dir . '/assets/css/soli-widget.css', [], hx_asset_ver( 'assets/css/soli-widget.css' ) );
	wp_enqueue_script( 'hx-soli-widget', $dir . '/assets/js/soli-widget.js', [], hx_asset_ver( 'assets/js/soli-widget.js' ), true );
	$patient = function_exists( 'hx_patient_page_url' ) ? hx_patient_page_url() : '';
	wp_add_inline_script( 'hx-soli-widget', 'window.HX_SOLI = ' . wp_json_encode( [
		'url'        => hx_soli_service_url(),
		'home'       => untrailingslashit( home_url() ),
		'phone'      => '(949) 257-2644',
		'tel'        => 'tel:+19492572644',
		'patientUrl' => $patient ? $patient : home_url( '/become-a-patient/' ),
	] ) . ';', 'before' );
}, 40 );

/* --------------------------------------------------------------------------
   2) The website's text for Soli
   -------------------------------------------------------------------------- */

/** HTML → the plain text a visitor reads. */
function hx_soli_plain( $html ) {
	$html = (string) $html;
	// preg_replace() gives null on a very long page it cannot handle: keep the text as it was in that case.
	foreach ( [
		'#<(script|style|noscript|svg|form|select|template)\b.*?</\1>#is' => ' ',
		'#</(p|div|li|h[1-6]|section|tr)>|<br\s*/?>#i'                     => '. ',
	] as $pattern => $with ) {
		$next = preg_replace( $pattern, $with, $html );
		if ( null !== $next ) {
			$html = $next;
		}
	}
	$text = html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	foreach ( [ '/\s+/u' => ' ', '/(\s*[.,]\s*){2,}/' => '. ' ] as $pattern => $with ) {
		$next = preg_replace( $pattern, $with, $text );
		if ( null !== $next ) {
			$text = $next;
		}
	}
	return trim( $text, " \t\n\r\0\x0B.," );
}

/** Search words per page slug, from the site search's own keyword map (search/keywords-2026.php). */
function hx_soli_page_terms() {
	$out = [];
	if ( ! function_exists( 'hx_search_keywords' ) ) {
		return $out;
	}
	foreach ( (array) hx_search_keywords() as $entry ) {
		foreach ( (array) ( $entry['targets'] ?? [] ) as $target ) {
			if ( ! empty( $target['page'] ) ) {
				$slug         = (string) $target['page'];
				$out[ $slug ] = array_values( array_unique( array_merge( $out[ $slug ] ?? [], array_map( 'strval', (array) ( $entry['terms'] ?? [] ) ) ) ) );
			}
		}
	}
	return $out;
}

/** id => rendered content, the same way the site's own REST API gives it. */
function hx_soli_rendered( $type ) {
	$out = [];
	for ( $page = 1; $page <= 6; $page++ ) {
		$req = new WP_REST_Request( 'GET', '/wp/v2/' . $type );
		$req->set_query_params( [ 'per_page' => 100, 'page' => $page, '_fields' => 'id,content' ] );
		$res = rest_do_request( $req );
		if ( $res->is_error() ) {
			break;
		}
		$rows = (array) rest_get_server()->response_to_data( $res, false );
		foreach ( $rows as $row ) {
			if ( isset( $row['id'] ) ) {
				$out[ (int) $row['id'] ] = (string) ( $row['content']['rendered'] ?? '' );
			}
		}
		if ( count( $rows ) < 100 ) {
			break;
		}
	}
	return $out;
}

/** What a visitor sees on a page drawn by a theme template (its content is not stored in the page itself). */
function hx_soli_public_text( $url ) {
	$res = wp_remote_get( $url, [
		'timeout'     => 8,
		'redirection' => 0,
		'user-agent'  => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Safari/537.36',
		'cookies'     => [],
	] );
	if ( is_wp_error( $res ) || 200 !== (int) wp_remote_retrieve_response_code( $res ) ) {
		return '';
	}
	$html = (string) wp_remote_retrieve_body( $res );
	if ( ! preg_match( '#<main\b.*</main>#is', $html, $m ) ) {
		return '';
	}
	return hx_soli_plain( preg_replace( '#<(header|footer|nav)\b.*?</\1>#is', ' ', $m[0] ) );
}

/**
 * Build the text and keep it (one option, not loaded with every page view).
 *
 * @return array|null the knowledge, or null when another build is running or nothing usable came out
 */
function hx_soli_build_knowledge() {
	if ( get_transient( 'hx_soli_building' ) ) {
		return null;
	}
	set_transient( 'hx_soli_building', 1, 5 * MINUTE_IN_SECONDS );
	if ( function_exists( 'set_time_limit' ) ) {
		@set_time_limit( 120 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
	}

	$started  = time();
	$home     = untrailingslashit( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ) );
	$front    = (int) get_option( 'page_on_front' );
	$skip_ids = function_exists( 'hx_redirected_page_ids' ) ? array_map( 'intval', (array) hx_redirected_page_ids() ) : [];
	$skip     = [ 'home', 'new-intake', 'blog' ];
	if ( defined( 'HX_HOME_COPY_SLUG' ) ) {
		$skip[] = HX_HOME_COPY_SLUG;
	}
	$terms    = hx_soli_page_terms();
	$rendered = hx_soli_rendered( 'pages' ) + hx_soli_rendered( 'posts' );
	$pages    = [];

	$posts = get_posts( [
		'post_type'        => [ 'page', 'post' ],
		'post_status'      => 'publish',
		'has_password'     => false,
		'numberposts'      => 500,
		'orderby'          => 'title',
		'order'            => 'ASC',
		'suppress_filters' => true,
	] );
	foreach ( $posts as $p ) {
		if ( in_array( (int) $p->ID, $skip_ids, true ) || ( $p->ID !== $front && in_array( $p->post_name, $skip, true ) ) ) {
			continue;
		}
		$url  = get_permalink( $p );
		$path = (string) wp_parse_url( $url, PHP_URL_PATH );
		if ( $home && 0 === strpos( $path, $home ) ) {
			$path = substr( $path, strlen( $home ) );
		}
		$path  = '/' . ltrim( trailingslashit( $path ), '/' );
		$title = $p->ID === $front ? 'Home' : html_entity_decode( wp_strip_all_tags( get_the_title( $p ) ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$text  = hx_soli_plain( $rendered[ (int) $p->ID ] ?? '' );
		if ( strlen( $text ) < 200 && time() - $started < 40 ) {
			$seen = hx_soli_public_text( $url );
			if ( strlen( $seen ) > strlen( $text ) ) {
				$text = $seen;
			}
		}
		if ( strlen( $text ) < 80 && function_exists( 'hx_search_summary' ) ) {
			$text = trim( $text . ' ' . hx_soli_plain( hx_search_summary( $p ) ) );
		}
		if ( '' === $title || strlen( $text ) < 40 ) {
			continue;
		}
		$pages[] = [
			'path'  => $path,
			'title' => $title,
			'text'  => function_exists( 'mb_substr' ) ? mb_substr( $text, 0, 60000 ) : substr( $text, 0, 60000 ),
			'terms' => $terms[ $p->post_name ] ?? [],
		];
	}

	delete_transient( 'hx_soli_building' );
	if ( count( $pages ) < 5 ) {
		return null;
	}
	$knowledge = [
		'site'  => untrailingslashit( home_url() ),
		'built' => gmdate( 'c' ),
		'pages' => $pages,
	];
	$json = wp_json_encode( $knowledge );
	if ( $json ) {
		update_option( HX_SOLI_KNOWLEDGE_OPTION, $json, false );
	}
	return $knowledge;
}
add_action( HX_SOLI_BUILD_HOOK, 'hx_soli_build_knowledge' );

/** Twice a day while the widget is on; nothing scheduled while it is off. */
add_action( 'init', function () {
	$next = wp_next_scheduled( HX_SOLI_BUILD_HOOK );
	if ( hx_soli_on() ) {
		if ( ! $next ) {
			wp_schedule_event( time() + 60, 'twicedaily', HX_SOLI_BUILD_HOOK );
		}
	} elseif ( $next ) {
		wp_clear_scheduled_hook( HX_SOLI_BUILD_HOOK );
	}
}, 25 );

/** A page or article was saved: prepare the text again in a few minutes (once, however many saves there are). */
function hx_soli_knowledge_soon() {
	if ( hx_soli_on() && ! wp_next_scheduled( 'hx_soli_knowledge_build_once' ) ) {
		wp_schedule_single_event( time() + 3 * MINUTE_IN_SECONDS, 'hx_soli_knowledge_build_once' );
	}
}
add_action( 'hx_soli_knowledge_build_once', 'hx_soli_build_knowledge' );
add_action( 'save_post_page', 'hx_soli_knowledge_soon' );
add_action( 'save_post_post', 'hx_soli_knowledge_soon' );
add_action( 'update_option_hx_soli_widget', 'hx_soli_knowledge_soon' );

add_action( 'rest_api_init', function () {
	if ( ! hx_soli_on() ) {
		return;
	}
	register_rest_route( 'hx/v1', '/soli-knowledge', [
		'methods'             => 'GET',
		'permission_callback' => '__return_true', // public pages only: the same text any visitor can read
		'callback'            => function () {
			$stored = json_decode( (string) get_option( HX_SOLI_KNOWLEDGE_OPTION, '' ), true );
			if ( ! is_array( $stored ) || empty( $stored['pages'] ) ) {
				$stored = hx_soli_build_knowledge(); // first time only
			} elseif ( time() - (int) strtotime( (string) ( $stored['built'] ?? '' ) ) > 14 * HOUR_IN_SECONDS ) {
				hx_soli_knowledge_soon(); // the background run did not happen: ask for one, serve what we have
			}
			if ( ! is_array( $stored ) || empty( $stored['pages'] ) ) {
				return new WP_Error( 'hx_soli_not_ready', 'The website text is being prepared.', [ 'status' => 503 ] );
			}
			$res = new WP_REST_Response( $stored, 200 );
			$res->header( 'Cache-Control', 'public, max-age=600' );
			return $res;
		},
	] );
} );
