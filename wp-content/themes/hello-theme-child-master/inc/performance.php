<?php
/**
 * PAGE SPEED
 *
 * Makes every public page lighter without touching its content. It works on the finished HTML of
 * the page, so it is the same on the live site, staging and development, whatever each one says:
 *
 *   - Style sheets: the 25 or so small files of a page become one file (kept in
 *     wp-content/uploads/hx-perf/, rebuilt by itself when any of them changes).
 *   - Scripts: they run after the page is drawn instead of holding it back, in their original order.
 *   - Google Analytics / Tag Manager: loaded at the visitor's first tap, scroll or key, or a few
 *     seconds after the page has finished loading, whichever comes first.
 *   - Images: JPG and PNG files from the media library are also saved as WebP (and the big
 *     background images in a phone size) and those are sent instead. The originals are never
 *     changed. The copies are made in the background, a few at a time, so a page can take a few
 *     visits to be at its lightest.
 *   - Fonts: text shows at once in a fallback font, the icon fonts are only loaded on pages that
 *     use them, and font files the browser would refuse anyway are no longer asked for (see
 *     hx_perf_local_fonts() for the Google Fonts that have never shown on this site).
 *
 * Look at a page without any of this: add ?hx_perf=0 to its address.
 * Turn it off for the whole site: define( 'HX_PERF', false ); in wp-config.php.
 * A page that cannot be processed is sent as it was.
 *
 * @package HelloElementorChild
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'HX_PERF_VER', '21' );

/** Longest side, in pixels, of a background image sent to phones. */
define( 'HX_PERF_PHONE_W', 960 );

/* --------------------------------------------------------------------------
   When it runs
   -------------------------------------------------------------------------- */

function hx_perf_on() {
	static $on = null;
	if ( null !== $on ) {
		return $on;
	}
	$on = true;
	if ( defined( 'HX_PERF' ) && ! HX_PERF ) {
		$on = false;
	} elseif ( is_admin() || wp_doing_ajax() || wp_doing_cron() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST ) ) {
		$on = false;
	} elseif ( 'GET' !== ( isset( $_SERVER['REQUEST_METHOD'] ) ? $_SERVER['REQUEST_METHOD'] : 'GET' ) ) {
		$on = false;
	} elseif ( isset( $_GET['hx_perf'] ) && '0' === $_GET['hx_perf'] ) { // phpcs:ignore WordPress.Security.NonceVerification
		$on = false;
	} elseif ( isset( $_GET['elementor-preview'] ) || isset( $_GET['elementor_library'] ) || isset( $_GET['preview'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
		$on = false; // the Elementor editor and previews get the page as WordPress built it
	}
	return $on;
}

add_action( 'template_redirect', function () {
	if ( ! hx_perf_on() || is_feed() || is_embed() || is_robots() || is_customize_preview() || is_preview() ) {
		return;
	}
	ob_start( 'hx_perf_buffer' );
}, -1000 );

/** The emoji script and its style: the site's text does not need them. */
add_action( 'init', function () {
	if ( defined( 'HX_PERF' ) && ! HX_PERF ) {
		return;
	}
	remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
	remove_action( 'wp_print_styles', 'print_emoji_styles' );
	remove_action( 'wp_enqueue_scripts', 'wp_enqueue_emoji_styles' );
} );

function hx_perf_buffer( $html ) {
	if ( ! is_string( $html ) || strlen( $html ) < 1000 || false === stripos( $html, '</head>' ) || false === stripos( $html, '</body>' ) ) {
		return $html;
	}
	foreach ( headers_list() as $h ) {
		if ( 0 === stripos( $h, 'content-type:' ) && false === stripos( $h, 'text/html' ) ) {
			return $html;
		}
	}
	try {
		$t0  = microtime( true );
		$out = hx_perf_process( $html );
		if ( ! is_string( $out ) || strlen( $out ) < 1000 ) {
			return $html;
		}
		return $out . "\n<!-- hx-perf " . HX_PERF_VER . ' ' . hx_perf_note() . ' ' . round( ( microtime( true ) - $t0 ) * 1000 ) . 'ms -->';
	} catch ( \Throwable $e ) {
		return $html . "\n<!-- hx-perf: page sent as it was (" . esc_html( get_class( $e ) ) . ') -->';
	}
}

/** Short notes for the comment at the end of the page (what was done, for checking a site from outside). */
function hx_perf_note( $add = null ) {
	static $notes = [];
	if ( null !== $add ) {
		$notes[] = $add;
		return '';
	}
	return implode( ' ', $notes );
}

/* --------------------------------------------------------------------------
   Addresses and folders
   -------------------------------------------------------------------------- */

function hx_perf_ctx() {
	static $c = null;
	if ( null !== $c ) {
		return $c;
	}
	$up   = wp_upload_dir( null, false );
	$site = wp_parse_url( site_url( '/' ) );
	$c    = [
		'host'        => strtolower( ( isset( $site['host'] ) ? $site['host'] : '' ) . ( isset( $site['port'] ) ? ':' . $site['port'] : '' ) ),
		// Folder on disk <- address path, most specific first.
		'roots'       => [],
		'uploads_dir' => untrailingslashit( wp_normalize_path( $up['basedir'] ) ),
		'uploads_url' => untrailingslashit( $up['baseurl'] ),
		'cache_dir'   => untrailingslashit( wp_normalize_path( $up['basedir'] ) ) . '/hx-perf',
		'cache_url'   => untrailingslashit( $up['baseurl'] ) . '/hx-perf',
	];
	foreach ( [
		[ $up['baseurl'], $up['basedir'] ],
		[ content_url(), WP_CONTENT_DIR ],
		[ includes_url(), ABSPATH . WPINC ],
		[ site_url( '/' ), ABSPATH ],
	] as $pair ) {
		$path = (string) wp_parse_url( $pair[0], PHP_URL_PATH );
		$c['roots'][] = [ '/' . trim( $path, '/' ), untrailingslashit( wp_normalize_path( $pair[1] ) ) ];
	}
	$c['uploads_path'] = '/' . trim( (string) wp_parse_url( $up['baseurl'], PHP_URL_PATH ), '/' );
	return $c;
}

/** The file on this server behind an address of this site, or '' (another site, not a file, outside WordPress). */
function hx_perf_url_to_path( $url ) {
	$c   = hx_perf_ctx();
	$url = html_entity_decode( trim( (string) $url ), ENT_QUOTES );
	if ( '' === $url || 0 === strpos( $url, 'data:' ) ) {
		return '';
	}
	if ( preg_match( '#^(?:https?:)?//([^/]+)(/[^?\#]*)?#i', $url, $m ) ) {
		if ( strtolower( $m[1] ) !== $c['host'] ) {
			return '';
		}
		$path = isset( $m[2] ) ? $m[2] : '/';
	} elseif ( '/' === $url[0] ) {
		$path = preg_replace( '/[?#].*$/', '', $url );
	} else {
		return '';
	}
	$path = rawurldecode( $path );
	if ( false !== strpos( $path, '..' ) || false !== strpos( $path, "\0" ) ) {
		return '';
	}
	foreach ( $c['roots'] as $root ) {
		list( $prefix, $dir ) = $root;
		if ( '/' === $prefix ) {
			$rest = $path;
		} elseif ( 0 === strpos( $path, $prefix . '/' ) ) {
			$rest = substr( $path, strlen( $prefix ) );
		} else {
			continue;
		}
		$file = $dir . $rest;
		if ( is_file( $file ) && is_readable( $file ) ) {
			return $file;
		}
	}
	return '';
}

/** Attributes of an HTML tag as name => value (names in lower case; a bare attribute has the value true). */
function hx_perf_attrs( $tag ) {
	$out = [];
	if ( preg_match_all( '/\s([a-zA-Z_:][-a-zA-Z0-9_:.]*)(?:\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'>]+)))?/', $tag, $m, PREG_SET_ORDER ) ) {
		foreach ( $m as $a ) {
			$name = strtolower( $a[1] );
			if ( isset( $a[4] ) && '' !== $a[4] ) {
				$out[ $name ] = $a[4];
			} elseif ( isset( $a[3] ) && '' !== $a[3] ) {
				$out[ $name ] = $a[3];
			} elseif ( isset( $a[2] ) && ( '' !== $a[2] || false !== strpos( $a[0], '=' ) ) ) {
				$out[ $name ] = $a[2];
			} else {
				$out[ $name ] = true;
			}
		}
	}
	return $out;
}

/** preg_replace_callback that gives the text back unchanged when the pattern cannot be applied. */
function hx_perf_replace( $pattern, $callback, $text ) {
	$out = preg_replace_callback( $pattern, $callback, $text );
	return null === $out ? $text : $out;
}

/* --------------------------------------------------------------------------
   The page
   -------------------------------------------------------------------------- */

function hx_perf_process( $html ) {
	$html     = hx_perf_icons( $html );
	$html     = hx_perf_inline_styles( $html );
	$head_end = stripos( $html, '</head>' );
	$head     = substr( $html, 0, $head_end );
	$body     = substr( $html, $head_end );

	list( $head, $bg_map ) = hx_perf_styles( $head, $body );
	$slide                 = [];
	$body                  = hx_perf_slideshows( $body, $slide );
	$head                  = hx_perf_hero_preload( $head, $body, $bg_map, $slide );

	$html  = $head . $body;
	$delay = [];
	$html  = hx_perf_scripts( $html, $delay );
	$html  = hx_perf_images( $html, false !== strpos( $head, 'rel="preload" as="image" fetchpriority="high"' ) );

	if ( $delay ) {
		$loader = '<script>(function(){var u=' . wp_json_encode( array_values( array_unique( $delay ) ) ) . ',d=0;function go(){if(d)return;d=1;u.forEach(function(s){var e=document.createElement("script");e.async=true;e.src=s;document.head.appendChild(e)})}'
			. '["pointerdown","keydown","touchstart","scroll","wheel","mousemove"].forEach(function(t){addEventListener(t,go,{once:true,passive:true})});'
			. 'function later(){setTimeout(go,5000)}if(document.readyState==="complete")later();else addEventListener("load",later)})();</script>';
		$pos    = strripos( $html, '</body>' );
		$html   = substr( $html, 0, $pos ) . $loader . substr( $html, $pos );
	}
	return $html;
}

/* --------------------------------------------------------------------------
   Icon font
   -------------------------------------------------------------------------- */

/**
 * Material Symbols: the whole set is a 3.9 MB font. Google sends only the icons named in the address,
 * so the page asks for the ones it shows (a few KB). If a script later shows an icon that was not in
 * the page, the whole set is loaded then, as before.
 */
function hx_perf_icons( $html ) {
	if ( false === stripos( $html, 'Material+Symbols' ) || false === strpos( $html, 'material-symbols-' ) ) {
		return $html;
	}
	if ( ! preg_match_all( '/<link\b[^>]*Material\+Symbols[^>]*>/i', $html, $m, PREG_OFFSET_CAPTURE ) ) {
		return $html;
	}
	preg_match_all( '/class=(["\'])[^"\']*\bmaterial-symbols-[a-z]+[^"\']*\1[^>]*>\s*([a-z0-9_]+)\s*</', $html, $n );
	$names = array_values( array_unique( $n[2] ) );
	sort( $names, SORT_STRING );
	if ( ! $names || count( $names ) > 150 ) {
		return $html;
	}
	$head_end = (int) stripos( $html, '</head>' );
	$seen     = [];
	$full     = [];
	$edits    = [];
	foreach ( $m[0] as $hit ) {
		list( $tag, $at ) = $hit;
		$a = hx_perf_attrs( $tag );
		if ( empty( $a['rel'] ) || 'stylesheet' !== strtolower( (string) $a['rel'] ) || empty( $a['href'] ) || isset( $a['onload'] ) ) {
			continue;
		}
		$href = html_entity_decode( (string) $a['href'], ENT_QUOTES );
		if ( ! preg_match( '#^(?:https?:)?//fonts\.googleapis\.com/css2\?#i', $href ) || false !== strpos( $href, 'icon_names=' ) || false !== strpos( $href, 'text=' ) ) {
			continue;
		}
		if ( isset( $seen[ $href ] ) ) {
			$edits[] = [ $at, strlen( $tag ), '' ]; // the same file asked for twice
			continue;
		}
		$seen[ $href ] = true;
		$full[]        = $href;
		$new           = '<link rel="stylesheet" href="' . esc_url( $href . '&icon_names=' . implode( ',', $names ) ) . '"';
		// In the head the style-sheet step takes it from here; further down it is loaded without holding the page.
		$new    .= $at > $head_end ? ' media="print" onload="this.media=\'all\'">' : ' media="all">';
		$edits[] = [ $at, strlen( $tag ), $new ];
	}
	if ( ! $full ) {
		return $html;
	}
	usort( $edits, function ( $x, $y ) {
		return $y[0] - $x[0];
	} );
	foreach ( $edits as $e ) {
		$html = substr( $html, 0, $e[0] ) . $e[2] . substr( $html, $e[0] + $e[1] );
	}
	$watch = '<script>(function(){var have=' . wp_json_encode( array_fill_keys( $names, 1 ) ) . ',full=' . wp_json_encode( $full ) . ',done=0,t=0,ob;'
		. 'function chk(){if(done)return;var e=document.querySelectorAll(\'[class*="material-symbols-"]\');for(var i=0;i<e.length;i++){var x=(e[i].textContent||"").trim();'
		. 'if(x&&!have[x]){done=1;if(ob)ob.disconnect();full.forEach(function(h){var l=document.createElement("link");l.rel="stylesheet";l.href=h;document.head.appendChild(l)});return}}}'
		. 'if(window.MutationObserver){ob=new MutationObserver(function(){clearTimeout(t);t=setTimeout(chk,150)});ob.observe(document.documentElement,{childList:true,subtree:true,characterData:true})}'
		. 'if(document.readyState==="loading")addEventListener("DOMContentLoaded",chk);else chk()})();</script>';
	$pos   = strripos( $html, '</body>' );
	return false === $pos ? $html : substr( $html, 0, $pos ) . $watch . substr( $html, $pos );
}

/* --------------------------------------------------------------------------
   Style sheets
   -------------------------------------------------------------------------- */

/**
 * One file instead of many. Returns the new <head> and, for the first-screen preload, the background
 * images the style sheets give to Elementor elements ( element id => [ 'd' => address, 'm' => phone address ] ).
 */
function hx_perf_styles( $head, $body ) {
	$c = hx_perf_ctx();
	if ( ! preg_match_all( '/<link\b[^>]*>/i', $head, $m, PREG_OFFSET_CAPTURE ) ) {
		return [ $head, [] ];
	}
	$files   = []; // [ path, media, address ]
	$tags    = []; // [ offset, length ] of the tags that go into the one file
	$edits   = []; // [ offset, length, replacement ] for the other tags
	$sig     = HX_PERF_VER . '|' . (int) get_option( 'hx_perf_gen', 0 ) . '|' . $c['uploads_url'] . '|' . (int) hx_perf_local_fonts();
	foreach ( $m[0] as $hit ) {
		list( $tag, $at ) = $hit;
		$a = hx_perf_attrs( $tag );
		if ( empty( $a['rel'] ) || 'stylesheet' !== strtolower( (string) $a['rel'] ) || empty( $a['href'] ) || isset( $a['onload'] ) || isset( $a['disabled'] ) ) {
			continue;
		}
		$href = html_entity_decode( (string) $a['href'], ENT_QUOTES );
		$path = hx_perf_url_to_path( $href );
		if ( '' === $path ) {
			// Icon and web fonts from other sites: not at all when the page does not use them, otherwise without holding the page back.
			if ( preg_match( '#font-?awesome#i', $href ) && ! preg_match( '/class=["\'][^"\']*\bfa(?:[srb]|-solid|-regular|-brands)?\s+fa-/', $body ) ) {
				$edits[] = [ $at, strlen( $tag ), '' ];
			} elseif ( false !== stripos( $href, 'Material+Symbols' ) && false === strpos( $body, 'material-symbols-' ) ) {
				$edits[] = [ $at, strlen( $tag ), '' ];
			} elseif ( preg_match( '#^(?:https?:)?//(?:fonts\.googleapis\.com|cdnjs\.cloudflare\.com|use\.fontawesome\.com)/#i', $href ) && ( ! isset( $a['media'] ) || 'all' === $a['media'] ) ) {
				$async   = preg_replace( '/\smedia=(["\'])[^"\']*\1/i', '', $tag );
				$async   = preg_replace( '/\s*\/?>$/', ' media="print" onload="this.media=\'all\'">', $async );
				$edits[] = [ $at, strlen( $tag ), $async . '<noscript>' . $tag . '</noscript>' ];
			}
			continue;
		}
		if ( '.css' !== strtolower( substr( $path, -4 ) ) ) {
			continue;
		}
		$media   = isset( $a['media'] ) && true !== $a['media'] ? trim( (string) $a['media'] ) : 'all';
		$files[] = [ $path, $media, $href ];
		$tags[]  = [ $at, strlen( $tag ) ];
		$sig    .= '|' . $path . ':' . filemtime( $path ) . ':' . filesize( $path ) . ':' . $media;
	}

	$bg_map = [];
	if ( count( $files ) > 1 ) {
		$key  = substr( md5( $sig ), 0, 16 );
		$file = $c['cache_dir'] . '/c-' . $key . '.css';
		$map  = $c['cache_dir'] . '/c-' . $key . '.json';
		if ( ! is_file( $file ) || ! is_file( $map ) ) {
			hx_perf_build_css( $files, $file, $map );
		}
		if ( is_file( $file ) && is_file( $map ) ) {
			$bg_map = json_decode( (string) file_get_contents( $map ), true );
			$bg_map = is_array( $bg_map ) ? $bg_map : [];
			$first  = true;
			foreach ( $tags as $t ) {
				$edits[] = [ $t[0], $t[1], $first ? '<link rel="stylesheet" id="hx-perf-css" href="' . esc_url( $c['cache_url'] . '/c-' . $key . '.css' ) . '" media="all">' : '' ];
				$first   = false;
			}
			hx_perf_note( 'css=' . count( $files ) . '>1' );
		}
	}

	usort( $edits, function ( $x, $y ) {
		return $y[0] - $x[0];
	} );
	foreach ( $edits as $e ) {
		$head = substr( $head, 0, $e[0] ) . $e[2] . substr( $head, $e[0] + $e[1] );
	}
	return [ $head, $bg_map ];
}

/**
 * Elementor's copies of the Google Fonts (Roboto, Open Sans, Inter, Roboto Slab) are listed in style sheets
 * that still point at the old development address. A browser does not accept a font from another site
 * unless that site allows it, and that one does not: those fonts have never shown on this site, and
 * visitors see their device's own sans-serif font instead.
 *
 * By default the page keeps looking the way it does today: those dead font declarations are left out
 * (the browser no longer asks for files it then throws away). To show the fonts the design names, from
 * this site's own copies of the files, add  define( 'HX_PERF_LOCAL_FONTS', true );  to wp-config.php.
 * The text then changes font and may wrap differently, so look at the pages after turning it on.
 * The lasting fix is in WordPress: Elementor > Tools > Regenerate Files & Data (and clearing the
 * Google Fonts files there) rewrites those style sheets with this site's address.
 */
function hx_perf_local_fonts() {
	return (bool) apply_filters( 'hx_perf_local_fonts', defined( 'HX_PERF_LOCAL_FONTS' ) && HX_PERF_LOCAL_FONTS );
}

/** Writes the one style sheet and the list of its background images. Nothing is written if any part fails. */
function hx_perf_build_css( $files, $dest, $map_dest ) {
	$c   = hx_perf_ctx();
	$css = '';
	foreach ( $files as $f ) {
		list( $path, $media, $href ) = $f;
		$part = file_get_contents( $path );
		if ( false === $part ) {
			return;
		}
		$part = preg_replace( '/^\xEF\xBB\xBF/', '', $part );
		$part = preg_replace( '/@charset\s+[^;]+;/i', '', $part );
		$part = preg_replace( '#/\*.*?\*/#s', '', $part );
		if ( null === $part ) {
			return;
		}
		// Addresses inside the file are written from where the file is: make them stand on their own.
		$base = preg_replace( '#[^/]*$#', '', (string) wp_parse_url( $href, PHP_URL_PATH ) );
		$part = hx_perf_replace( '/url\(\s*(["\']?)([^"\')]+)\1\s*\)/i', function ( $u ) use ( $base, $c ) {
			$url = trim( $u[2] );
			if ( preg_match( '#^(?:data:|\#|about:)#i', $url ) ) {
				return $u[0];
			}
			if ( preg_match( '#^(?:https?:)?//([^/]+)(/.*)$#i', $url, $p ) ) {
				// A file this site also has in its own media library (style sheets copied from the old development
				// address). Web fonts are a case apart, see hx_perf_local_fonts().
				if ( preg_match( '/\.(?:woff2?|ttf|otf|eot)(?:[?\#]|$)/i', $p[2] ) && ! hx_perf_local_fonts() ) {
					return $u[0];
				}
				if ( strtolower( $p[1] ) !== $c['host'] && preg_match( '#/wp-content/uploads/([^?\#]+)#', $p[2], $rel ) && false === strpos( $rel[1], '..' ) && is_file( $c['uploads_dir'] . '/' . rawurldecode( $rel[1] ) ) ) {
					return 'url("' . $c['uploads_path'] . '/' . $rel[1] . '")';
				}
				return $u[0];
			}
			if ( '/' !== $url[0] ) {
				$url = $base . $url;
				// Tidy "folder/../" steps.
				do {
					$url = preg_replace( '#/(?!\.\.)[^/]+/\.\./#', '/', $url, 1, $n );
				} while ( $n );
				$url = str_replace( '/./', '/', $url );
			}
			return 'url("' . $url . '")';
		}, $part );
		if ( preg_match( '/@import\b/i', $part ) ) {
			return; // rare; such a page keeps its separate files
		}
		$css .= ( 'all' === $media || '' === $media ) ? $part . "\n" : '@media ' . $media . '{' . $part . "}\n";
	}

	// Web fonts: text shows at once in a fallback font while a font is on its way, and the declarations
	// for alphabets the site is not written in (Cyrillic, Greek, Vietnamese: hundreds of them in the
	// Google Fonts files) are left out. Text in those alphabets would simply use the device's own font.
	$dead = [];
	$css  = hx_perf_replace( '/@font-face\s*\{([^}]*)\}/i', function ( $f ) use ( $c, &$dead ) {
		// Fonts the style sheet asks from another WordPress site's media library: browsers refuse them (see hx_perf_local_fonts).
		if ( preg_match_all( '#url\(\s*["\']?(?:https?:)?//([^/"\')]+)(/[^"\')]*)#i', $f[1], $srcs, PREG_SET_ORDER ) ) {
			foreach ( $srcs as $src ) {
				if ( strtolower( $src[1] ) !== $c['host'] && false !== strpos( $src[2], '/wp-content/uploads/' ) ) {
					if ( preg_match( '/font-family\s*:\s*["\']?([^;"\']+)/i', $f[1], $fam ) ) {
						$dead[ trim( $fam[1] ) ] = true;
					}
					return '';
				}
			}
		}
		if ( preg_match( '/unicode-range\s*:\s*([^;}]+)/i', $f[1], $range ) ) {
			$r = strtoupper( trim( $range[1] ) );
			if ( false === strpos( $r, 'U+0000-00FF' ) && 0 !== strpos( $r, 'U+0100' ) && false === strpos( $r, 'U+00' ) ) {
				return '';
			}
		}
		return false !== stripos( $f[1], 'font-display' ) ? $f[0] : '@font-face{' . rtrim( trim( $f[1] ), ';' ) . ';font-display:swap}';
	}, $css );

	// One declaration per font left out above, for a single character nobody uses and with no file behind
	// it. The name stays taken, so the browser goes on to the next font of each list, as it does today,
	// also on a device that happens to have a font of that name installed.
	foreach ( array_keys( $dead ) as $family ) {
		$css .= '@font-face{font-family:"' . str_replace( [ '"', '\\' ], '', $family ) . '";src:url("data:font/woff2;base64,") format("woff2");unicode-range:U+F8FF}';
	}

	// Background images: the WebP copy, and a phone-sized one for the big ones.
	$map = [];
	$css = hx_perf_css_backgrounds( $css, $map );

	// Lighter to send: no line breaks or spaces that mean nothing.
	$css = preg_replace( '/\s+/', ' ', $css );
	$css = preg_replace( '/\s*([{};,>])\s*/', '$1', $css );
	$css = str_replace( ';}', '}', (string) $css );
	if ( '' === trim( $css ) ) {
		return;
	}

	if ( ! hx_perf_mkdir( dirname( $dest ) ) ) {
		return;
	}
	$tmp = $dest . '.' . wp_rand() . '.tmp';
	if ( false === file_put_contents( $tmp, $css ) || ! rename( $tmp, $dest ) ) {
		@unlink( $tmp ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		return;
	}
	file_put_contents( $map_dest, wp_json_encode( $map ) );

	// Files of earlier versions of the style sheets, after a week.
	foreach ( (array) glob( dirname( $dest ) . '/c-*.*' ) as $old ) {
		if ( is_file( $old ) && filemtime( $old ) < time() - WEEK_IN_SECONDS ) {
			@unlink( $old ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		}
	}
}

/** Where the page's own content starts in the HTML: after the header template (0 when that cannot be told). */
function hx_perf_content_at( $html ) {
	// Only real tags: the same words also appear inside the site's custom CSS.
	if ( preg_match_all( '/<[a-z]+\s[^<>]*\bdata-elementor-type="([a-z-]+)"/', $html, $m, PREG_OFFSET_CAPTURE ) ) {
		foreach ( $m[1] as $t ) {
			if ( in_array( $t[0], [ 'wp-page', 'wp-post', 'single-page', 'single-post', 'single', 'archive', 'search-results', 'error-404', 'product', 'loop-item', 'landing-page' ], true ) ) {
				return $t[1];
			}
		}
	}
	if ( preg_match( '/<main\b/i', $html, $m, PREG_OFFSET_CAPTURE ) ) {
		return $m[0][1];
	}
	return 0;
}

/**
 * Background images in a piece of CSS: the WebP copy, and a phone-sized one for the big ones.
 * $map receives, per Elementor element, the image it was given ( id => [ 'd' => address, 'm' => phone address ] ).
 */
function hx_perf_css_backgrounds( $css, &$map ) {
	return hx_perf_replace( '/([^{}]+)\{([^{}]*\b(background(?:-image)?)\s*:([^{};]*url\(\s*["\']?([^"\')]+)["\']?\s*\)[^{};]*)[^{}]*)\}/i', function ( $r ) use ( &$map, $css ) {
		$src = hx_perf_url_to_path( $r[5] );
		if ( '' === $src || ! preg_match( '/\.(?:jpe?g|png)$/i', $src ) ) {
			return $r[0];
		}
		$out  = $r[0];
		$full = hx_perf_variant( $src, 0 );
		$url  = $full ? $full : $r[5];
		if ( $full ) {
			$out = str_replace( $r[5], $full, $out );
		}
		// Only for rules that are not already inside an @media block.
		$before = strstr( $css, $r[0], true );
		$nested = false === $before || substr_count( $before, '{' ) !== substr_count( $before, '}' );
		$size   = $nested ? false : @getimagesize( $src ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		$phone  = '';
		// A value with more than the one image (a gradient over it, a second image) is repeated whole for
		// phones, which is only safe for "background-image"; the short "background" would reset the rest.
		$plain = 1 === substr_count( strtolower( $r[4] ), 'url(' ) && false === stripos( $r[4], 'gradient(' );
		$long  = 'background-image' === strtolower( $r[3] );
		if ( $size && $size[0] > HX_PERF_PHONE_W * 1.3 && ( $plain || $long ) ) {
			$phone = (string) hx_perf_variant( $src, HX_PERF_PHONE_W );
			if ( $phone ) {
				$value = $plain ? 'url("' . $phone . '")' : trim( str_replace( $r[5], $phone, preg_replace( '/\s*!important\s*$/i', '', $r[4] ) ) );
				$out  .= '@media(max-width:767px){' . trim( $r[1] ) . '{background-image:' . $value . ( false !== stripos( $r[4], '!important' ) ? '!important' : '' ) . '}}';
			}
		}
		if ( ! $nested && preg_match( '/\.elementor-element-([a-z0-9]+)/', $r[1], $id ) && ! isset( $map[ $id[1] ] ) ) {
			$map[ $id[1] ] = [ 'd' => $url, 'm' => $phone ];
		}
		return $out;
	}, $css );
}

/** The same for the CSS written inside the page (Additional CSS, a page's own <style>). */
function hx_perf_inline_styles( $html ) {
	return hx_perf_replace( '#(<style\b[^>]*>)(.*?)(</style>)#is', function ( $m ) {
		if ( ! preg_match( '/url\([^)]*\.(?:jpe?g|png)/i', $m[2] ) ) {
			return $m[0];
		}
		$map = [];
		return $m[1] . hx_perf_css_backgrounds( $m[2], $map ) . $m[3];
	}, $html );
}

/**
 * Elementor "slideshow" backgrounds: their photos are named in the element's settings and put on the page
 * by a script, so they are neither in a style sheet nor in an <img>. The settings get the WebP copies, phones
 * get the phone-size ones, and $first receives the first photo when the slideshow opens the page.
 */
function hx_perf_slideshows( $body, &$first ) {
	$mark = 'background_slideshow_gallery&quot;:[{';
	$at   = strpos( $body, $mark );
	if ( false === $at ) {
		return $body;
	}
	$start  = hx_perf_content_at( $body );
	$on_top = $start && $at > $start && $at - $start < 3000;
	$phone  = [];
	$seen   = 0;
	$body   = hx_perf_replace( '/<[a-z]+\b[^>]*\sdata-settings="([^"]*background_slideshow_gallery&quot;:\[\{[^"]*)"[^>]*>/', function ( $m ) use ( &$phone, &$first, &$seen, $on_top ) {
		$val  = $m[1];
		$json = json_decode( html_entity_decode( $val, ENT_QUOTES ), true );
		if ( ! is_array( $json ) || empty( $json['background_slideshow_gallery'] ) || ! is_array( $json['background_slideshow_gallery'] ) ) {
			return $m[0];
		}
		foreach ( array_values( $json['background_slideshow_gallery'] ) as $i => $item ) {
			$url = is_array( $item ) && isset( $item['url'] ) ? (string) $item['url'] : '';
			$src = preg_match( '/\.(?:jpe?g|png)$/i', $url ) ? hx_perf_url_to_path( $url ) : '';
			if ( ! $src ) {
				continue;
			}
			$full  = (string) hx_perf_variant( $src, 0 );
			$small = (string) hx_perf_variant( $src, HX_PERF_PHONE_W );
			$use   = $full ? $full : $url;
			if ( $full ) {
				$val = str_replace( esc_attr( str_replace( '/', '\\/', $url ) ), esc_attr( str_replace( '/', '\\/', $full ) ), $val );
			}
			if ( $small ) {
				$phone[ str_replace( '/', '\\/', $use ) ] = str_replace( '/', '\\/', $small );
			}
			if ( 0 === $seen && 0 === $i && $on_top ) {
				$first = [ 'd' => $use, 'm' => $small, 'id' => preg_match( '/\belementor-element-([a-z0-9]+)/', $m[0], $id ) ? $id[1] : '' ];
			}
		}
		++$seen;
		return str_replace( $m[1], $val, $m[0] );
	}, $body );

	$pos = strripos( $body, '</body>' );
	if ( $phone && false !== $pos ) {
		// Runs while the page is read, before Elementor looks at the settings.
		$swap = '<script data-hx-keep>(function(){if(!window.matchMedia||!matchMedia("(max-width:767px)").matches)return;var m=' . wp_json_encode( $phone ) . ';'
			. 'document.querySelectorAll(\'[data-settings*="background_slideshow_gallery"]\').forEach(function(e){var s=e.getAttribute("data-settings");for(var k in m)s=s.split(k).join(m[k]);e.setAttribute("data-settings",s)})})();</script>';
		$body = substr( $body, 0, $pos ) . $swap . substr( $body, $pos );
	}
	return $body;
}

/**
 * The first block of the page with a background image (the "hero") is what a visitor sees first, and the
 * browser only learns about that image after reading the style sheet. Tell it in the <head>.
 */
function hx_perf_hero_preload( $head, $body, $bg_map, $slide = [] ) {
	$start = hx_perf_content_at( $body );
	$bg    = [];
	// The first element of the content, and only when it is right where the content starts: on a page
	// that is not built with Elementor the next such element is the footer.
	if ( $start && $bg_map && preg_match( '/class="elementor-element elementor-element-([a-z0-9]+)[\s"]/', $body, $el, PREG_OFFSET_CAPTURE, $start )
		&& $el[0][1] - $start < 3000 && ! empty( $bg_map[ $el[1][0] ] ) ) {
		$bg = $bg_map[ $el[1][0] ];
		hx_perf_note( 'hero=' . $el[1][0] );
	} elseif ( $slide ) {
		$bg = $slide;
		hx_perf_note( 'hero=slideshow' );
	}
	if ( ! $bg ) {
		return $head;
	}
	$tag = '';
	// The slideshow is put on the page by a script. Until then its box shows the same first photo, placed
	// the same way, so the top of the page does not wait for the script.
	if ( ! empty( $bg['id'] ) ) {
		$rule = '.elementor-element.elementor-element-' . $bg['id'] . '{background-size:cover;background-position:center;background-image:url("%s")}';
		$tag .= '<style id="hx-perf-slide">' . ( ! empty( $bg['m'] )
			? '@media(max-width:767px){' . sprintf( $rule, esc_url( $bg['m'] ) ) . '}@media(min-width:768px){' . sprintf( $rule, esc_url( $bg['d'] ) ) . '}'
			: sprintf( $rule, esc_url( $bg['d'] ) ) ) . '</style>' . "\n";
	}
	if ( ! empty( $bg['m'] ) ) {
		$tag .= '<link rel="preload" as="image" fetchpriority="high" href="' . esc_url( $bg['m'] ) . '" media="(max-width:767px)">' . "\n";
		$tag .= '<link rel="preload" as="image" fetchpriority="high" href="' . esc_url( $bg['d'] ) . '" media="(min-width:768px)">' . "\n";
	} else {
		$tag .= '<link rel="preload" as="image" fetchpriority="high" href="' . esc_url( $bg['d'] ) . '">' . "\n";
	}
	// Early in the <head>, but after the viewport line: the browser needs it to know which of the two applies.
	if ( preg_match( '/<meta\s+name=["\']viewport["\'][^>]*>/i', $head, $vp, PREG_OFFSET_CAPTURE ) ) {
		$at = $vp[0][1] + strlen( $vp[0][0] );
		return substr( $head, 0, $at ) . "\n" . $tag . substr( $head, $at );
	}
	return $head . $tag;
}

/* --------------------------------------------------------------------------
   Scripts
   -------------------------------------------------------------------------- */

/**
 * Every script waits until the page has been read, and they still run in the order they were written:
 * files get "defer"; scripts written in the page are turned into deferred ones too (a data: address), so
 * a snippet that needs jQuery still finds it. Analytics is taken out and loaded later (see $delay).
 */
function hx_perf_scripts( $html, &$delay ) {
	$count = 0;
	$out   = hx_perf_replace( '#<script\b([^>]*)>(.*?)</script>#is', function ( $s ) use ( &$delay, &$count ) {
		$a    = hx_perf_attrs( '<script' . $s[1] . '>' );
		$type = isset( $a['type'] ) && true !== $a['type'] ? strtolower( trim( $a['type'] ) ) : '';
		if ( '' !== $type && ! in_array( $type, [ 'text/javascript', 'application/javascript' ], true ) ) {
			return $s[0]; // JSON data, modules, speculation rules, templates
		}
		if ( isset( $a['data-hx-keep'] ) || isset( $a['nomodule'] ) ) {
			return $s[0];
		}
		$src = isset( $a['src'] ) && true !== $a['src'] ? html_entity_decode( $a['src'], ENT_QUOTES ) : '';
		$id  = isset( $a['id'] ) && true !== $a['id'] ? $a['id'] : '';

		if ( '' !== $src ) {
			if ( preg_match( '#^(?:https?:)?//(?:www\.)?(?:googletagmanager\.com/(?:gtag/js|gtm\.js)|google-analytics\.com/)#i', $src ) ) {
				$delay[] = $src;
				return '';
			}
			// Tailwind's browser build writes the page's styles: it has to run before the page is drawn.
			if ( false !== strpos( $src, 'cdn.tailwindcss.com' ) || isset( $a['defer'] ) || isset( $a['async'] ) ) {
				return $s[0];
			}
			// The header's Open House icon is drawn while the header is read: keep it in place, inside the page.
			if ( 'hx-open-house-js' === $id ) {
				$file = hx_perf_url_to_path( $src );
				$code = $file ? file_get_contents( $file ) : false;
				return ( false !== $code && false === stripos( $code, '</script' ) ) ? '<script id="' . esc_attr( $id ) . '">' . $code . '</script>' : $s[0];
			}
			++$count;
			return '<script' . $s[1] . ' defer>' . $s[2] . '</script>';
		}

		$code = trim( $s[2] );
		if ( '' === $code ) {
			return $s[0];
		}
		// These only set values or have to run where they are written.
		if ( 0 === strpos( $id, 'google_gtagjs' ) || preg_match( '/tailwind\.config|hxOpenHouseBoot|window\.HX_(?:XMAS|OPEN_HOUSE)\s*=|document\.write/', $code ) ) {
			return $s[0];
		}
		++$count;
		$keep = '' !== $id ? ' id="' . esc_attr( $id ) . '"' : '';
		return '<script' . $keep . ' defer src="data:text/javascript;charset=utf-8,' . hx_perf_data_uri( $code ) . '"></script>';
	}, $html );
	hx_perf_note( 'js=' . $count );
	if ( $count ) {
		/*
		 * Scripts used to run while the page was still being read (document.readyState "loading"), and the
		 * many that say "if the page is still loading, wait for DOMContentLoaded, otherwise start now" all
		 * waited, and then started in the order they were written (jQuery's ready callbacks first, since
		 * jQuery comes first). Deferred scripts run when the page has just been read, where that check
		 * says "start now", so a late script could start ahead of Elementor's own start-up (this is what
		 * broke the mobile menu panel). Until DOMContentLoaded they are told the page is still loading,
		 * which keeps the starting order exactly as it was.
		 */
		$shim = '<script data-hx-keep>(function(d){try{Object.defineProperty(d,"readyState",{configurable:true,get:function(){return"loading"}});'
			. 'd.addEventListener("DOMContentLoaded",function(){delete d.readyState},true)}catch(e){}})(document);</script>';
		$out  = preg_replace( '/<head\b[^>]*>/i', '$0' . $shim, $out, 1 );
	}
	return $out;
}

/**
 * Script text for a data: address. Only what has to be escaped is escaped (quotes, &, #, %, <, >, line
 * breaks, tabs), so the page stays about as small as with the script written in it.
 */
function hx_perf_data_uri( $code ) {
	static $back = null;
	if ( null === $back ) {
		$back = [];
		foreach ( str_split( " !'()*+,/:;=?@[]{}|^\$" ) as $ch ) {
			$back[ '%' . strtoupper( bin2hex( $ch ) ) ] = $ch;
		}
	}
	return strtr( rawurlencode( $code ), $back );
}

/* --------------------------------------------------------------------------
   Images
   -------------------------------------------------------------------------- */

/** <img>: the WebP copy where there is one, and images below the first screen wait until they are needed. */
function hx_perf_images( $html, $hero_is_background = false ) {
	// Where the page's own content starts (after the header), and whether WordPress already chose a first image.
	$content_at = hx_perf_content_at( $html );
	$first_kept   = $hero_is_background || (bool) preg_match( '/<img\b[^>]*\bfetchpriority=["\']high/i', $html );
	$webp         = 0;

	if ( ! preg_match_all( '/<img\b[^>]*>/i', $html, $all, PREG_OFFSET_CAPTURE ) ) {
		return $html;
	}
	// Text inside scripts is not page markup, even when it looks like a tag.
	$scripts = [];
	if ( preg_match_all( '#<script\b[^>]*>.*?</script>#is', $html, $sc, PREG_OFFSET_CAPTURE ) ) {
		foreach ( $sc[0] as $block ) {
			$scripts[] = [ $block[1], $block[1] + strlen( $block[0] ) ];
		}
	}
	$edits = [];
	foreach ( $all[0] as $hit ) {
		list( $tag, $at ) = $hit;
		foreach ( $scripts as $range ) {
			if ( $at > $range[0] && $at < $range[1] ) {
				continue 2;
			}
		}
		$new = $tag;

		$new = hx_perf_replace( '/\s(src|srcset)=(["\'])([^"\']+)\2/i', function ( $p ) use ( &$webp ) {
			$val = hx_perf_replace( '#[^\s,]+\.(?:jpe?g|png)(?:\?[^\s,]*)?(?=\s|,|$)#i', function ( $u ) use ( &$webp ) {
				$src = hx_perf_url_to_path( $u[0] );
				$to  = $src ? hx_perf_variant( $src, 0 ) : '';
				if ( $to ) {
					++$webp;
					return $to;
				}
				return $u[0];
			}, $p[3] );
			return ' ' . $p[1] . '=' . $p[2] . $val . $p[2];
		}, $new );

		// The first screen is a background image (already asked for in the <head>): the first <img> comes after it.
		if ( $hero_is_background && $at > $content_at && $content_at ) {
			$new = preg_replace( '/\sfetchpriority=(["\'])high\1/i', '', $new );
		}
		if ( $at > $content_at && $content_at && ! preg_match( '/\s(?:loading|fetchpriority)=/i', $new ) ) {
			// Only when the tag says how big the image is: the space is kept for it and nothing moves when it arrives.
			if ( $first_kept && preg_match( '/\swidth=["\']?\d/i', $new ) && preg_match( '/\sheight=["\']?\d/i', $new ) ) {
				$new = substr( $new, 0, 4 ) . ' loading="lazy"' . substr( $new, 4 );
			}
			$first_kept = true;
		}
		if ( ! preg_match( '/\sdecoding=/i', $new ) ) {
			$new = substr( $new, 0, 4 ) . ' decoding="async"' . substr( $new, 4 );
		}
		if ( $new !== $tag ) {
			$edits[] = [ $at, strlen( $tag ), $new ];
		}
	}
	foreach ( array_reverse( $edits ) as $e ) {
		$html = substr( $html, 0, $e[0] ) . $e[2] . substr( $html, $e[0] + $e[1] );
	}
	hx_perf_note( 'webp=' . $webp . ' todo=' . count( hx_perf_queue() ) );
	return $html;
}

/**
 * The address of the lighter copy of an image ($width 0 = same size), or '' when there is none yet.
 * A missing copy is put on the list to be made in the background.
 */
function hx_perf_variant( $src, $width ) {
	$c   = hx_perf_ctx();
	$src = wp_normalize_path( $src );
	if ( 0 === strpos( $src, $c['cache_dir'] . '/' ) ) {
		return '';
	}
	if ( 0 === strpos( $src, $c['uploads_dir'] . '/' ) ) {
		$rel = 'i/' . substr( $src, strlen( $c['uploads_dir'] ) + 1 );
	} elseif ( 0 === strpos( $src, wp_normalize_path( WP_CONTENT_DIR ) . '/' ) ) {
		$rel = 'o/' . substr( $src, strlen( wp_normalize_path( WP_CONTENT_DIR ) ) + 1 );
	} else {
		return '';
	}
	$rel .= ( $width ? '.w' . (int) $width : '' ) . '.webp';
	$dest = $c['cache_dir'] . '/' . $rel;
	if ( is_file( $dest ) && filemtime( $dest ) >= filemtime( $src ) ) {
		return $c['cache_url'] . '/' . implode( '/', array_map( 'rawurlencode', explode( '/', $rel ) ) );
	}
	// An empty mark is from an earlier version that could not read some PNGs: those get one more try.
	if ( is_file( $dest . '.skip' ) && filesize( $dest . '.skip' ) && filemtime( $dest . '.skip' ) >= filemtime( $src ) ) {
		return ''; // tried before: the copy would not be lighter, or the image cannot be read
	}
	if ( ! get_option( 'hx_perf_nowebp' ) ) {
		hx_perf_queue( [ $src, (int) $width, $dest ] );
	}
	return '';
}

/** The copies this page asked for and did not find. */
function hx_perf_queue( $add = null ) {
	static $q = [];
	if ( $add ) {
		$q[ $add[2] ] = $add;
	}
	return $q;
}

/** Creates a folder inside the cache, with an empty index.html in each level so its contents are not listed. */
function hx_perf_mkdir( $dir ) {
	$c = hx_perf_ctx();
	if ( ! wp_mkdir_p( $dir ) ) {
		return false;
	}
	$dir = untrailingslashit( wp_normalize_path( $dir ) );
	while ( 0 === strpos( $dir, $c['cache_dir'] ) ) {
		if ( ! is_file( $dir . '/index.html' ) ) {
			@file_put_contents( $dir . '/index.html', '' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		}
		if ( $dir === $c['cache_dir'] ) {
			break;
		}
		$dir = dirname( $dir );
	}
	return true;
}

/** The GD library first: it needs less memory than ImageMagick on shared hosting. */
function hx_perf_editors( $editors ) {
	return [ 'WP_Image_Editor_GD', 'WP_Image_Editor_Imagick' ];
}

/** Makes one copy. True when a file was written. */
function hx_perf_make( $src, $width, $dest ) {
	if ( ! is_file( $src ) ) {
		return false;
	}
	if ( is_file( $dest ) && filemtime( $dest ) >= filemtime( $src ) ) {
		return false;
	}
	if ( ! hx_perf_mkdir( dirname( $dest ) ) ) {
		return false;
	}
	// Marked as "do not try again" before starting, so an image that makes the server give up half way
	// (memory, time) is left alone from then on. The mark is taken away when the copy is written.
	file_put_contents( $dest . '.skip', '1' );

	$size = @getimagesize( $src ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
	if ( ! $size || ! in_array( $size[2], [ IMAGETYPE_JPEG, IMAGETYPE_PNG ], true ) || $size[0] * $size[1] > 30000000 ) {
		return false;
	}
	if ( $width && $size[0] <= $width ) {
		return false;
	}
	wp_raise_memory_limit( 'image' );
	// An open image takes about 5 bytes per pixel, and the resized copy a little more.
	$limit = wp_convert_hr_to_bytes( (string) ini_get( 'memory_limit' ) );
	if ( $limit > 0 && memory_get_usage() + $size[0] * $size[1] * 7 > $limit ) {
		return false;
	}
	$tmp = dirname( $dest ) . '/tmp-' . wp_rand() . '.webp';
	// Byte 25 of a PNG is its colour type; 3 means a palette. WordPress's GD editor stops the whole request
	// when asked to write one of those as WebP, so they are converted to full colour by hand first.
	$palette = IMAGETYPE_PNG === $size[2] && 3 === ord( (string) substr( (string) file_get_contents( $src, false, null, 25, 1 ), 0, 1 ) );
	if ( $palette ) {
		if ( ! function_exists( 'imagecreatefrompng' ) || ! function_exists( 'imagepalettetotruecolor' ) || ! function_exists( 'imagewebp' ) ) {
			return false;
		}
		$im = @imagecreatefrompng( $src ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		if ( ! $im || ! imagepalettetotruecolor( $im ) ) {
			return false;
		}
		if ( $width ) {
			$im = imagescale( $im, $width );
			if ( ! $im ) {
				return false;
			}
		}
		imagealphablending( $im, false );
		imagesavealpha( $im, true );
		$saved = imagewebp( $im, $tmp, $width ? 70 : 78 ) ? [ 'path' => $tmp ] : false;
	} else {
		add_filter( 'wp_image_editors', 'hx_perf_editors', 99 );
		$editor = wp_get_image_editor( $src, [ 'output_mime_type' => 'image/webp' ] );
		remove_filter( 'wp_image_editors', 'hx_perf_editors', 99 );
		if ( is_wp_error( $editor ) ) {
			if ( ! wp_image_editor_supports( [ 'output_mime_type' => 'image/webp' ] ) ) {
				update_option( 'hx_perf_nowebp', 1, false ); // this server cannot write WebP: stop asking
				@unlink( $dest . '.skip' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
			}
			return false;
		}
		if ( $width ) {
			$done = $editor->resize( $width, null, false );
			if ( is_wp_error( $done ) ) {
				return false;
			}
		}
		$editor->set_quality( $width ? 70 : 78 );
		$saved = $editor->save( $tmp, 'image/webp' );
	}
	if ( ! $saved || is_wp_error( $saved ) || empty( $saved['path'] ) || ! is_file( $saved['path'] ) || ! filesize( $saved['path'] ) ) {
		@unlink( $tmp ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		return false;
	}
	// A same-size copy has to be clearly lighter, or the original stays.
	if ( ! $width && filesize( $saved['path'] ) > 0.9 * filesize( $src ) ) {
		unlink( $saved['path'] );
		return false;
	}
	if ( ! rename( $saved['path'], $dest ) ) {
		@unlink( $saved['path'] ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		return false;
	}
	@unlink( $dest . '.skip' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
	return true;
}

/** Works through the list for a few seconds. One run at a time. */
function hx_perf_work( $seconds ) {
	$list = get_option( 'hx_perf_todo', [] );
	if ( ! is_array( $list ) || ! $list ) {
		return;
	}
	if ( get_transient( 'hx_perf_lock' ) ) {
		return;
	}
	set_transient( 'hx_perf_lock', 1, 60 );
	// If an image stops the run, the next one does not have to wait for the lock to run out.
	register_shutdown_function( 'delete_transient', 'hx_perf_lock' );
	if ( function_exists( 'set_time_limit' ) ) {
		@set_time_limit( 120 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
	}
	$until = microtime( true ) + $seconds;
	while ( $list && microtime( true ) < $until ) {
		$job = array_shift( $list );
		// The list is saved before each image: if this one stops the run, the next run starts after it.
		update_option( 'hx_perf_todo', $list, false );
		if ( ! is_array( $job ) || 3 !== count( $job ) ) {
			continue;
		}
		// Left behind by a run that was cut short.
		foreach ( (array) glob( dirname( (string) $job[2] ) . '/tmp-*.webp' ) as $old ) {
			if ( is_file( $old ) && filemtime( $old ) < time() - 300 ) {
				@unlink( $old ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
			}
		}
		try {
			$made = hx_perf_make( (string) $job[0], (int) $job[1], (string) $job[2] );
		} catch ( \Throwable $e ) {
			$made = false;
		}
		if ( $made ) {
			// The style sheet is rebuilt with the new copy.
			update_option( 'hx_perf_gen', (int) get_option( 'hx_perf_gen', 0 ) + 1, false );
		}
		if ( get_option( 'hx_perf_nowebp' ) ) {
			$list = [];
			update_option( 'hx_perf_todo', $list, false );
		}
	}
	if ( ! $list ) {
		delete_option( 'hx_perf_since' );
	}
	delete_transient( 'hx_perf_lock' );
	if ( $list && ! wp_next_scheduled( 'hx_perf_cron' ) ) {
		wp_schedule_single_event( time() + 20, 'hx_perf_cron' );
	}
}

/**
 * Asks this same site for a page that does nothing but work on the list, without waiting for it.
 * This server only answers browsers, so WordPress's own scheduled tasks are not started by visits.
 */
function hx_perf_call_worker() {
	if ( get_transient( 'hx_perf_lock' ) || get_transient( 'hx_perf_called' ) ) {
		return;
	}
	set_transient( 'hx_perf_called', 1, 15 );
	wp_remote_get(
		add_query_arg( 'hx_perf_work', '1', home_url( '/' ) ),
		[
			'timeout'    => 0.01,
			'blocking'   => false,
			'sslverify'  => apply_filters( 'https_local_ssl_verify', false ),
			'user-agent' => 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0 Safari/537.36',
		]
	);
}

add_action( 'template_redirect', function () {
	if ( ! isset( $_GET['hx_perf_work'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
		return;
	}
	if ( function_exists( 'ignore_user_abort' ) ) {
		ignore_user_abort( true );
	}
	nocache_headers();
	hx_perf_work( 20 );
	$left = get_option( 'hx_perf_todo', [] );
	if ( is_array( $left ) && $left ) {
		delete_transient( 'hx_perf_called' );
		hx_perf_call_worker(); // the next stretch
	}
	echo 'ok ' . ( is_array( $left ) ? count( $left ) : 0 ); // phpcs:ignore WordPress.Security.EscapeOutput
	exit;
}, -2000 );

add_action( 'hx_perf_cron', function () {
	hx_perf_work( 20 );
} );

/** After the page has been sent: remember what is missing and make a start on it. */
add_action( 'shutdown', function () {
	$new = hx_perf_queue();
	if ( ! $new ) {
		return;
	}
	$list  = get_option( 'hx_perf_todo', [] );
	$list  = is_array( $list ) ? $list : [];
	$known = [];
	foreach ( $list as $job ) {
		$known[ $job[2] ] = true;
	}
	foreach ( $new as $job ) {
		if ( ! isset( $known[ $job[2] ] ) && count( $list ) < 400 ) {
			$list[] = array_values( $job );
		}
	}
	update_option( 'hx_perf_todo', $list, false );
	if ( ! get_option( 'hx_perf_since' ) ) {
		update_option( 'hx_perf_since', time(), false );
	}
	if ( ! wp_next_scheduled( 'hx_perf_cron' ) ) {
		wp_schedule_single_event( time(), 'hx_perf_cron' );
	}
	// The scheduled task above does the work away from visitors. Where the server can close the
	// connection first, some of it is done right now as well. And if the list has been waiting for
	// minutes, scheduled tasks are not running on this server: do a little here so it still gets done.
	hx_perf_call_worker();
	if ( function_exists( 'fastcgi_finish_request' ) ) {
		fastcgi_finish_request();
		hx_perf_work( 8 );
	} elseif ( function_exists( 'litespeed_finish_request' ) ) {
		litespeed_finish_request();
		hx_perf_work( 8 );
	} elseif ( time() - (int) get_option( 'hx_perf_since' ) > 180 ) {
		hx_perf_work( 1 );
	}
}, 1000 );
