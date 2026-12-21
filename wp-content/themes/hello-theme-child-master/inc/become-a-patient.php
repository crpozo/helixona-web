<?php
/**
 * BECOME A PATIENT (replaces the Typeform intake link)
 *
 * Page    : /become-a-patient/ (created automatically, template page-templates/become-a-patient.php)
 * Assets  : assets/css/become-a-patient.css · assets/js/become-a-patient.js
 * Flow    : step-by-step form. The visitor picks Chronic or Complex Care or Health Optimization,
 *   then gives contact details.
 *   - Chronic/Complex: support needed + how/when to reach them → a Patient Coordinator calls for a
 *     screening (then onboarding link, interview, EOC/SPD, Admissions Committee — outside the site).
 *   - Health Optimization: either explore therapies (therapy, time, simulated checkout; sample data
 *     until the catalog/scheduling/payment systems are connected) or meet a provider (Mira →
 *     New Patient Coordinator; anyone else → scheduling preferences). The "Health Optimization
 *     Path" link is e-mailed automatically when configured.
 * WordPress only receives contact details and preferences. Support needed and free-text notes
 * go to AWS only (when HX_PHI_ENDPOINT is set); card details never leave the browser.
 * Dormant until the Website 2026 switch is on (Settings → Reading), like the rest of stage 1.
 *
 * @package HelloElementorChild
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'HX_PATIENT_TEMPLATE', 'page-templates/become-a-patient.php' );
define( 'HX_PATIENT_SLUG', 'become-a-patient' );
define( 'HX_PATIENT_TYPEFORM', 'https://form.typeform.com/to/xNOaiQME' );

// Where inquiries go (comma-separated). Empty = the site inbox (HX_SITE_INBOX).
if ( ! defined( 'HX_PATIENT_INQUIRY_EMAIL' ) ) {
	define( 'HX_PATIENT_INQUIRY_EMAIL', '' );
}
// "Health Optimization Path" link e-mailed to B1/B2 requests. Empty = not sent yet (pending confirmation).
// The front end keeps its own copy (HO_PATH_URL in assets/js/become-a-patient-api.js).
if ( ! defined( 'HX_HO_PATH_URL' ) ) {
	define( 'HX_HO_PATH_URL', '' );
}

// Display-only mockup (default ON): forms show the final message and the B1 redirect but
// send nothing (no e-mails, no AWS). Turn real sending on with define( 'HX_PATIENT_MOCKUP', false ); in wp-config.php.
if ( ! defined( 'HX_PATIENT_MOCKUP' ) ) {
	define( 'HX_PATIENT_MOCKUP', true );
}

/** Final message per path (also used by the display-only mode). */
function hx_patient_messages() {
	return [
		'chronic'      => 'Thank you. Our Patient Coordinator will contact you soon for a brief screening call.',
		'ho-therapies' => 'Thank you. We will email you your Health Optimization Path. Taking you to online booking...',
		'ho-provider'  => 'Thank you. Please complete the new-patient survey; our New Patient Coordinator will then book your provider visit.',
	];
}

/**
 * PHI feature flag: the AWS API Gateway URL that receives health information
 * (wp-config.php: define( 'HX_PHI_ENDPOINT', 'https://...' ); or the HX_PHI_ENDPOINT
 * environment variable). Empty or non-HTTPS = the "Describe your condition" field
 * stays hidden and disabled. PHI never goes through WordPress either way.
 */
function hx_patient_phi_endpoint() {
	$url = defined( 'HX_PHI_ENDPOINT' ) ? (string) HX_PHI_ENDPOINT : (string) getenv( 'HX_PHI_ENDPOINT' );
	return ( $url && 0 === strpos( $url, 'https://' ) ) ? esc_url_raw( $url ) : '';
}

function hx_patient_is_page() {
	return is_page() && is_page_template( HX_PATIENT_TEMPLATE );
}

/* --------------------------------------------------------------------------
   Switch: the new intake / booking form (this page) is live on this site.
   Separate from "Website 2026" so production can show the new pages, menu and
   calendar while Become a Patient keeps going to the previous Typeform and the
   header's "Book Now" keeps going to /booking/.
   On : Settings → Reading → "New Become a Patient form", or
        define( 'HX_PATIENT_FORM_2026', true ); in wp-config.php.
   Off: /become-a-patient/ redirects to the Typeform; "Book Now" is left alone.
   -------------------------------------------------------------------------- */

function hx_patient_form_on() {
	if ( defined( 'HX_PATIENT_FORM_2026' ) ) {
		return (bool) HX_PATIENT_FORM_2026;
	}
	return '1' === (string) get_option( 'hx_patient_form_2026', '0' );
}

/**
 * First run with this switch: a site that was already using the new form (its header "Book Now"
 * was pointed at it — staging) keeps it on; every other site starts with it off.
 */
add_action( 'init', function () {
	if ( false !== get_option( 'hx_patient_form_2026', false ) ) {
		return;
	}
	$done = (array) get_option( 'hx_content_updates_done', [] );
	update_option( 'hx_patient_form_2026', in_array( 'nav:book-a-treatment', $done, true ) ? '1' : '0' );
}, 4 );

add_action( 'admin_init', function () {
	register_setting( 'reading', 'hx_patient_form_2026', [
		'type'              => 'string',
		'default'           => '0',
		'sanitize_callback' => function ( $v ) {
			return $v ? '1' : '0';
		},
	] );
	add_settings_field( 'hx_patient_form_2026', 'New Become a Patient form', function () {
		$forced = defined( 'HX_PATIENT_FORM_2026' );
		?>
		<label>
			<input type="checkbox" name="hx_patient_form_2026" value="1" <?php checked( hx_patient_form_on() ); ?> <?php disabled( $forced ); ?>>
			Use the new intake and booking form on /become-a-patient/ and point the header's "Book Now" at it
		</label>
		<p class="description">
			<?php if ( $forced ) : ?>
				Set by HX_PATIENT_FORM_2026 in wp-config.php.
			<?php else : ?>
				Off: "Become a Patient" opens the previous Typeform and "Book Now" stays on the booking page. Leave it off until the new form sends real inquiries.
			<?php endif; ?>
		</p>
		<?php
	}, 'reading' );
} );

/* --------------------------------------------------------------------------
   Preview: /new-intake/ always shows the new form, on every site, whatever the
   switch above says. It is for showing the flow only: nothing links to it, search
   engines are told to stay out, it is left out of sitemaps and of the site search,
   and it is always display-only (nothing is sent, uploaded or charged), even if
   HX_PATIENT_MOCKUP is turned off later.
   -------------------------------------------------------------------------- */

define( 'HX_PATIENT_PREVIEW_SLUG', 'new-intake' );

function hx_patient_preview_id() {
	$page = get_page_by_path( HX_PATIENT_PREVIEW_SLUG, OBJECT, 'page' );
	return $page ? (int) $page->ID : 0;
}

function hx_patient_is_preview() {
	return is_page( HX_PATIENT_PREVIEW_SLUG ) && hx_patient_is_page();
}

/** True when a submission comes from the preview page (checked on the server, by the referring page). */
function hx_patient_from_preview() {
	$ref  = wp_get_referer();
	$path = $ref ? trim( (string) wp_parse_url( $ref, PHP_URL_PATH ), '/' ) : '';
	$home = trim( (string) wp_parse_url( home_url(), PHP_URL_PATH ), '/' );
	if ( '' !== $home && 0 === strpos( $path, $home . '/' ) ) {
		$path = substr( $path, strlen( $home ) + 1 );
	}
	return HX_PATIENT_PREVIEW_SLUG === $path;
}

/** Created once, published. Deleting the page later is respected (it is not created again). */
add_action( 'init', function () {
	if ( get_option( 'hx_patient_preview_page' ) ) {
		return;
	}
	$id = hx_ensure_page( HX_PATIENT_PREVIEW_SLUG, 'New Intake (preview)', HX_PATIENT_TEMPLATE, 'publish' );
	if ( $id ) {
		update_post_meta( $id, '_hx_landing_auto', 1 );
		update_option( 'hx_patient_preview_page', $id );
	}
}, 22 );

add_filter( 'wp_robots', function ( $robots ) {
	if ( hx_patient_is_preview() ) {
		$robots['noindex']  = true;
		$robots['nofollow'] = true;
		unset( $robots['max-image-preview'] );
	}
	return $robots;
}, 99 );
add_filter( 'wpseo_robots', function ( $robots ) {
	return hx_patient_is_preview() ? 'noindex, nofollow' : $robots;
}, 99 );
add_filter( 'wpseo_exclude_from_sitemap_by_post_ids', function ( $ids ) {
	$id = hx_patient_preview_id();
	return $id ? array_merge( (array) $ids, [ $id ] ) : $ids;
} );
add_filter( 'wp_sitemaps_posts_query_args', function ( $args, $post_type ) {
	$id = hx_patient_preview_id();
	if ( $id && 'page' === $post_type ) {
		$args['post__not_in'] = array_merge( (array) ( $args['post__not_in'] ?? [] ), [ $id ] );
	}
	return $args;
}, 10, 2 );
add_action( 'pre_get_posts', function ( $q ) {
	if ( is_admin() || ! $q->is_main_query() || ! $q->is_search() ) {
		return;
	}
	$id = hx_patient_preview_id();
	if ( $id ) {
		$q->set( 'post__not_in', array_merge( (array) $q->get( 'post__not_in' ), [ $id ] ) );
	}
} );

/* --------------------------------------------------------------------------
   Demo mode: every "Become a Patient" style link opens the new form.
   - With "New Become a Patient form" on (development): links to the previous Typeform intake go straight
     to /become-a-patient/, which shows the new form; /new-intake/ (old links) redirects there.
   - With it off: /become-a-patient/ redirects to /new-intake/ (the #book-a-treatment part of a link is
     kept by the browser) and the Typeform links are pointed at /new-intake/.
   Links are changed while the page is sent out, anywhere in it (header, Elementor content, landings).
   Nothing is changed in the database.
   On by default on a site whose address contains /staging; off everywhere else (production).
   Settings → Reading → "Become a Patient links", or define( 'HX_PATIENT_LINKS_TO_PREVIEW', true|false ).
   -------------------------------------------------------------------------- */

/** The previous intake forms on Typeform (the second one is used by Services & Tech). */
function hx_patient_typeform_ids() {
	return [ 'xNOaiQME', 'xxexy4mS' ];
}

function hx_patient_links_to_preview() {
	if ( defined( 'HX_PATIENT_LINKS_TO_PREVIEW' ) ) {
		return (bool) HX_PATIENT_LINKS_TO_PREVIEW;
	}
	$opt = get_option( 'hx_patient_links_to_preview', '' );
	if ( '' === $opt || false === $opt ) {
		return false !== strpos( (string) wp_parse_url( home_url(), PHP_URL_PATH ), '/staging' );
	}
	return '1' === (string) $opt;
}

add_action( 'admin_init', function () {
	register_setting( 'reading', 'hx_patient_links_to_preview', [
		'type'              => 'string',
		'sanitize_callback' => function ( $v ) {
			return $v ? '1' : '0';
		},
	] );
	add_settings_field( 'hx_patient_links_to_preview', 'Become a Patient links', function () {
		$forced = defined( 'HX_PATIENT_LINKS_TO_PREVIEW' );
		?>
		<input type="hidden" name="hx_patient_links_to_preview" value="0">
		<label>
			<input type="checkbox" name="hx_patient_links_to_preview" value="1" <?php checked( hx_patient_links_to_preview() ); ?> <?php disabled( $forced ); ?>>
			Demo: send every "Become a Patient" link (and "Book Now" in the header, if it points there) to the new form
		</label>
		<p class="description">With "New Become a Patient form" on, the links open /become-a-patient/ directly; with it off, they open the /new-intake/ preview. Leave this off on the live site and on staging: there, "Become a Patient" must reach the Typeform intake.</p>
		<?php
	}, 'reading' );
} );

/** Rewrites the intake links of a finished page. */
function hx_patient_links_filter( $html ) {
	if ( ! is_string( $html ) || '' === $html || false === stripos( $html, '<a' ) ) {
		return $html;
	}
	$direct  = hx_patient_form_on(); // the new form is on /become-a-patient/ itself
	$preview = home_url( '/' . ( $direct ? HX_PATIENT_SLUG : HX_PATIENT_PREVIEW_SLUG ) . '/' );
	$ids     = implode( '|', array_map( 'preg_quote', hx_patient_typeform_ids() ) );
	// Typeform intake → preview (any query string or trailing part of the old address is dropped).
	$out = preg_replace( '~(<a\b[^>]*?\bhref=)(["\'])https?://(?:[a-z0-9-]+\.)?typeform\.com/to/(?:' . $ids . ')[^"\']*\2~i', '$1$2' . $preview . '$2', $html );
	if ( null === $out ) {
		return $html;
	}
	// Links to /become-a-patient/ (or, with the new form on, to /new-intake/) on this site, absolute or
	// relative → the target, keeping "#book-a-treatment" and the like. Links to /become-a-patient/
	// already open the new form when it is on, so then only the old /new-intake/ ones change.
	$home = preg_quote( untrailingslashit( home_url() ), '~' );
	$path = preg_quote( untrailingslashit( (string) wp_parse_url( home_url(), PHP_URL_PATH ) ), '~' );
	$slug = preg_quote( $direct ? HX_PATIENT_PREVIEW_SLUG : HX_PATIENT_SLUG, '~' );
	$out2 = preg_replace( '~(<a\b[^>]*?\bhref=)(["\'])(?:' . $home . '|' . $path . ')?/' . $slug . '/?(#[^"\']*)?\2~i', '$1$2' . $preview . '$3$2', $out );
	return null === $out2 ? $out : $out2;
}

add_action( 'template_redirect', function () {
	if ( ! hx_patient_links_to_preview() || is_admin() || is_feed() || is_embed() || wp_doing_ajax() || isset( $_GET['elementor-preview'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
		return;
	}
	// /become-a-patient/ itself → the preview.
	$path = trim( (string) wp_parse_url( isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '', PHP_URL_PATH ), '/' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
	$home = trim( (string) wp_parse_url( home_url(), PHP_URL_PATH ), '/' );
	if ( '' !== $home && 0 === strpos( $path, $home . '/' ) ) {
		$path = substr( $path, strlen( $home ) + 1 );
	}
	if ( hx_patient_form_on() ) {
		// The new form lives on /become-a-patient/: old /new-intake/ links go there, nothing else redirects.
		if ( HX_PATIENT_PREVIEW_SLUG === $path ) {
			nocache_headers();
			wp_safe_redirect( home_url( '/' . HX_PATIENT_SLUG . '/' ), 302 );
			exit;
		}
		ob_start( 'hx_patient_links_filter' );
		return;
	}
	if ( HX_PATIENT_SLUG === $path && ! ( isset( $_GET['hx_form'] ) && current_user_can( 'edit_pages' ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification
		nocache_headers();
		wp_safe_redirect( home_url( '/' . HX_PATIENT_PREVIEW_SLUG . '/' ), 302 );
		exit;
	}
	if ( hx_patient_is_preview() ) {
		return; // the preview keeps its "current intake form" link
	}
	ob_start( 'hx_patient_links_filter' );
}, 0 );

/** Switch off: /become-a-patient/ (published or not) goes to the previous Typeform. */
add_action( 'template_redirect', function () {
	if ( hx_patient_form_on() ) {
		return;
	}
	$hit = hx_patient_is_page() && ! hx_patient_is_preview();
	if ( ! $hit && is_404() ) {
		$path = trim( (string) wp_parse_url( isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '', PHP_URL_PATH ), '/' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$home = trim( (string) wp_parse_url( home_url(), PHP_URL_PATH ), '/' );
		if ( '' !== $home && 0 === strpos( $path, $home . '/' ) ) {
			$path = substr( $path, strlen( $home ) + 1 );
		}
		$hit = HX_PATIENT_SLUG === $path;
	}
	if ( ! $hit ) {
		return;
	}
	if ( isset( $_GET['hx_form'] ) && current_user_can( 'edit_pages' ) ) { // phpcs:ignore WordPress.Security.NonceVerification
		return; // staff can still look at the new form: /become-a-patient/?hx_form=1
	}
	nocache_headers();
	wp_redirect( HX_PATIENT_TYPEFORM, 302 ); // phpcs:ignore WordPress.Security.SafeRedirect
	exit;
}, 1 );

function hx_patient_page_url() {
	$page = get_page_by_path( HX_PATIENT_SLUG, OBJECT, 'page' );
	return ( $page && 'publish' === $page->post_status ) ? get_permalink( $page ) : '';
}

/** Create the page once (draft while the switch is off, published when it's on). */
function hx_patient_ensure_page() {
	$page = get_page_by_path( HX_PATIENT_SLUG, OBJECT, 'page' );
	if ( ! $page ) {
		$id = hx_ensure_page( HX_PATIENT_SLUG, 'Become a Patient', HX_PATIENT_TEMPLATE, hx_nav_2026_on() ? 'publish' : 'draft' );
		if ( $id ) {
			update_post_meta( $id, '_hx_landing_auto', 1 );
		}
	} elseif ( hx_nav_2026_on() && 'draft' === $page->post_status && get_post_meta( $page->ID, '_hx_landing_auto', true ) ) {
		wp_update_post( [ 'ID' => $page->ID, 'post_status' => 'publish' ] );
	}
}
add_action( 'init', 'hx_patient_ensure_page', 21 );

add_action( 'wp_enqueue_scripts', function () {
	if ( ! hx_patient_is_page() ) {
		return;
	}
	wp_enqueue_style( 'hx-become-patient-font', 'https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@500;600&display=swap', [], null ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion
	wp_enqueue_style( 'hx-become-patient', get_stylesheet_directory_uri() . '/assets/css/become-a-patient.css', [ 'hello-elementor-child-style', 'hx-become-patient-font' ], hx_asset_ver( 'assets/css/become-a-patient.css' ) );
	wp_enqueue_script( 'hx-become-patient-api', get_stylesheet_directory_uri() . '/assets/js/become-a-patient-api.js', [], hx_asset_ver( 'assets/js/become-a-patient-api.js' ), true );
	wp_enqueue_script( 'hx-become-patient-catalog', get_stylesheet_directory_uri() . '/assets/js/become-a-patient-catalog.js', [], hx_asset_ver( 'assets/js/become-a-patient-catalog.js' ), true );
	wp_enqueue_script( 'hx-become-patient', get_stylesheet_directory_uri() . '/assets/js/become-a-patient.js', [ 'hx-become-patient-api', 'hx-become-patient-catalog' ], hx_asset_ver( 'assets/js/become-a-patient.js' ), true );
}, 30 );

add_filter( 'body_class', function ( $classes ) {
	if ( hx_patient_is_page() ) {
		$classes[] = 'hx-become-patient';
	}
	return $classes;
} );

add_action( 'wp_head', function () {
	if ( ! hx_patient_is_page() || defined( 'WPSEO_VERSION' ) || defined( 'RANK_MATH_VERSION' ) ) {
		return;
	}
	echo '<meta name="description" content="' . esc_attr( 'Become a patient at Helixona: choose Chronic/Complex Recovery or Health Optimization and tell us how to reach you. A treatment-focused medical facility in Irvine, California.' ) . '">' . "\n";
}, 6 );

/* --------------------------------------------------------------------------
   Submission (AJAX, or a plain POST without JavaScript)
   -------------------------------------------------------------------------- */

function hx_patient_paths() {
	return [
		'chronic'      => 'Chronic/Complex Recovery',
		'ho-therapies' => 'Health Optimization — therapies (online booking)',
		'ho-provider'  => 'Health Optimization — provider appointment',
	];
}

function hx_patient_handle() {
	// PHI must never reach WordPress (AWS only). Drop it if a client ever sends it; it is not read, stored, logged or e-mailed.
	unset( $_POST['hx_condition'], $_REQUEST['hx_condition'] ); // phpcs:ignore WordPress.Security.NonceVerification

	$is_ajax = wp_doing_ajax();
	$back    = wp_get_referer() ? remove_query_arg( 'hx_sent', wp_get_referer() ) : home_url( '/' . HX_PATIENT_SLUG . '/' );

	$respond = function ( $ok, $message, $code = 200, $redirect = '' ) use ( $is_ajax, $back ) {
		if ( $is_ajax ) {
			$ok ? wp_send_json_success( [ 'message' => $message ], $code ) : wp_send_json_error( [ 'message' => $message ], $code );
		}
		wp_safe_redirect( $redirect ? $redirect : add_query_arg( 'hx_sent', $ok ? '1' : rawurlencode( $message ), $back ) . '#hx-patient-form' );
		exit;
	};

	// Honeypot: bots fill it, people never see it.
	if ( ! empty( $_POST['hx_website'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
		$respond( true, 'Thank you.' );
	}
	$token = isset( $_POST['hx_token'] ) ? sanitize_text_field( wp_unslash( $_POST['hx_token'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
	if ( ! hx_job_verify_token( HX_PATIENT_SLUG, $token ) ) {
		$respond( false, 'Your session expired. Please reload the page and try again.', 403 );
	}

	// Rate limit: 5 per connection per 10 minutes.
	$ip   = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
	$key  = 'hx_patient_rl_' . md5( $ip );
	$hits = (int) get_transient( $key );
	if ( $hits >= 5 ) {
		$respond( false, 'Too many requests from this connection. Please call us at (949) 257-2644.', 429 );
	}
	set_transient( $key, $hits + 1, 10 * MINUTE_IN_SECONDS );

	$paths = hx_patient_paths();
	$f     = function ( $name ) {
		return isset( $_POST[ $name ] ) ? sanitize_text_field( wp_unslash( $_POST[ $name ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
	};
	$path      = $f( 'hx_path' );
	$first     = $f( 'hx_first' );
	$last      = $f( 'hx_last' );
	$email     = sanitize_email( $f( 'hx_email' ) );
	$phone     = $f( 'hx_phone' );
	// Preferences from the step form (whitelisted; unknown values are dropped).
	$pick = function ( $name, $allowed ) use ( $f ) {
		return array_values( array_intersect( array_keys( $allowed ), explode( ',', $f( $name ) ) ) );
	};
	$names = function ( $ids, $allowed ) {
		return implode( ', ', array_map( function ( $id ) use ( $allowed ) { return $allowed[ $id ]; }, $ids ) );
	};
	$channel_opts  = [ 'phone' => 'Phone call', 'email' => 'Email', 'text' => 'Text message' ];
	$time_opts     = [ 'morning' => 'Mornings', 'afternoon' => 'Afternoons', 'evening' => 'Early evenings' ];
	$provider_opts = [ 'mira' => 'Mira', 'other' => 'Another provider / No preference' ];
	$format_opts   = [ 'in_person' => 'In person', 'virtual' => 'Virtual visit', 'either' => 'Either' ];
	$channels      = $names( $pick( 'hx_channels', $channel_opts ), $channel_opts );
	$times         = $names( $pick( 'hx_times', $time_opts ), $time_opts );
	$provider      = $names( array_slice( $pick( 'hx_provider', $provider_opts ), 0, 1 ), $provider_opts );
	$format        = $names( array_slice( $pick( 'hx_format', $format_opts ), 0, 1 ), $format_opts );
	$therapy       = mb_substr( $f( 'hx_therapy' ), 0, 80 );
	$slot          = mb_substr( $f( 'hx_slot' ), 0, 80 );
	// Reference shared with the PHI record in AWS (generated in the browser; server fallback without JS).
	$reference = strtoupper( $f( 'hx_reference' ) );
	if ( ! preg_match( '/^HX-[A-Z0-9]{6,32}$/', $reference ) ) {
		$reference = 'HX-' . strtoupper( wp_generate_password( 12, false ) );
	}

	if ( ! isset( $paths[ $path ] ) ) {
		$respond( false, 'Please choose the option that best describes you.', 400 );
	}
	if ( mb_strlen( $first ) < 1 || mb_strlen( $last ) < 1 || mb_strlen( $first . $last ) > 120 ) {
		$respond( false, 'Please enter your first and last name.', 400 );
	}
	if ( ! $email || ! is_email( $email ) ) {
		$respond( false, 'Please enter a valid e-mail address.', 400 );
	}
	// US numbers only: 10 digits (a leading country code 1 is accepted), stored as (XXX) XXX-XXXX.
	$digits = preg_replace( '/\D+/', '', $phone );
	if ( 11 === strlen( $digits ) && '1' === $digits[0] ) {
		$digits = substr( $digits, 1 );
	}
	if ( ! preg_match( '/^[2-9]\d{2}[2-9]\d{6}$/', $digits ) ) {
		$respond( false, 'Please enter a 10-digit US phone number, for example (949) 257-2644.', 400 );
	}
	$phone = sprintf( '(%s) %s-%s', substr( $digits, 0, 3 ), substr( $digits, 3, 3 ), substr( $digits, 6 ) );
	// Dev Spec v1: no patient-facing provider selection (T-01) and no contact-channel step; staff route requests.

	// Display-only mockup: nothing is sent or stored. The /new-intake/ preview is always display-only.
	if ( HX_PATIENT_MOCKUP || hx_patient_from_preview() ) {
		$m = hx_patient_messages();
		$respond( true, $m[ $path ], 200, 'ho-therapies' === $path ? home_url( '/booking/' ) : '' );
	}

	$to = function_exists( 'hx_job_split_emails' ) ? hx_job_split_emails( HX_PATIENT_INQUIRY_EMAIL ? HX_PATIENT_INQUIRY_EMAIL : HX_SITE_INBOX ) : [ HX_SITE_INBOX ];
	if ( ! $to ) {
		$to = [ get_option( 'admin_email' ) ];
	}
	$domain    = preg_replace( '/^www\./', '', (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
	$from      = 'From: Helixona <email@' . $domain . '>';
	$name      = trim( $first . ' ' . $last );
	$next_steps = [
		'chronic'      => 'Screening call, then send the "Chronic/Complex Onboarding" link -> patient interview -> EOC/SPD -> Admissions Committee review.',
		'ho-therapies' => 'Send the "Health Optimization Path" link. Patient continues to online booking (cash modalities, card); no provider review.',
		'ho-provider'  => 'New Patient Coordinator: send the new-patient survey link; book the provider visit in ECW once the survey is complete.',
	];
	$next_step = $next_steps[ $path ];

	$rows = [
		'Reference'  => $reference,
		'Path'       => $paths[ $path ],
		'Name'       => $name,
		'Email'      => $email,
		'Phone'      => $phone,
	];
	if ( 'chronic' === $path ) {
		$rows['Preferred contact'] = $channels;
		$rows['Best times']        = $times ? $times : 'No preference';
	} elseif ( 'ho-provider' === $path ) {
		$rows['Survey'] = 'Send the new-patient survey link; book the provider visit in ECW once it is complete.';
	} else {
		$rows['Therapy (sample)']     = $therapy ? $therapy : '—';
		$rows['Appointment (sample)'] = $slot ? $slot : '—';
	}
	$rows['Next step'] = $next_step;
	$rows['Submitted'] = wp_date( 'F j, Y g:i a' ) . ' · ' . $back;
	$body = '<div style="font-family:Arial,Helvetica,sans-serif;font-size:15px;line-height:1.5;color:#1a1a1a;"><h2 style="font-weight:normal;margin:0 0 16px;">New patient inquiry: ' . esc_html( $paths[ $path ] ) . '</h2><table cellpadding="8" cellspacing="0" style="border-collapse:collapse;max-width:640px;width:100%;">';
	foreach ( $rows as $label => $value ) {
		$body .= '<tr><th align="left" valign="top" style="border-bottom:1px solid #e9e1d1;color:#8a6d1c;font-weight:normal;width:170px;">' . esc_html( $label ) . '</th><td valign="top" style="border-bottom:1px solid #e9e1d1;">' . esc_html( $value ) . '</td></tr>';
	}
	$body .= '</table></div>';

	$sent = wp_mail( $to, sprintf( 'New patient inquiry (%s): %s', $paths[ $path ], $name ), $body, [ 'Content-Type: text/html; charset=UTF-8', $from, 'Reply-To: ' . $name . ' <' . $email . '>' ] );
	if ( ! $sent ) {
		$respond( false, 'We could not send your request right now. Please call us at (949) 257-2644.', 500 );
	}

	// Confirmation to the patient.
	$intro = [
		'chronic'      => 'Our Patient Coordinator will contact you for a brief screening call. After the call, we will send you the next steps to begin onboarding.',
		'ho-therapies' => 'You can book your therapies online at any time: <a href="' . esc_url( home_url( '/booking/' ) ) . '">' . esc_html( home_url( '/booking/' ) ) . '</a>',
		'ho-provider'  => 'Before we can schedule your provider visit, please complete the new-patient survey. Our New Patient Coordinator will then contact you to book your visit.',
	];
	$lines = [ 'Thank you for reaching out to Helixona.', $intro[ $path ] ];
	if ( 'chronic' !== $path && HX_HO_PATH_URL ) {
		$lines[] = 'To get started, please complete your Health Optimization Path: <a href="' . esc_url( HX_HO_PATH_URL ) . '">' . esc_html( HX_HO_PATH_URL ) . '</a>';
	}
	$lines[] = 'If you have any questions, call us at (949) 257-2644.';
	$confirm = '<div style="font-family:Arial,Helvetica,sans-serif;font-size:15px;line-height:1.6;color:#1a1a1a;"><p>Hi ' . esc_html( $first ) . ',</p><p>' . implode( '</p><p>', $lines ) . '</p><p>Warm regards,<br>The Helixona Team</p></div>';
	wp_mail( $email, 'We received your request – Helixona', $confirm, [ 'Content-Type: text/html; charset=UTF-8', $from ] );

	do_action( 'hx_patient_inquiry_sent', $path, compact( 'reference', 'first', 'last', 'email', 'phone', 'channels', 'times', 'provider', 'format', 'therapy', 'slot' ) ); // PII only

	$messages = hx_patient_messages();
	// Without JavaScript, B1 goes straight on to booking.
	$respond( true, $messages[ $path ], 200, 'ho-therapies' === $path ? home_url( '/booking/' ) : '' );
}
add_action( 'wp_ajax_hx_patient_inquiry', 'hx_patient_handle' );
add_action( 'wp_ajax_nopriv_hx_patient_inquiry', 'hx_patient_handle' );
add_action( 'admin_post_hx_patient_inquiry', 'hx_patient_handle' );
add_action( 'admin_post_nopriv_hx_patient_inquiry', 'hx_patient_handle' );

/* --------------------------------------------------------------------------
   Point every "Become a Patient" Typeform link (Elementor header + front page)
   at the new page. Runs once when the switch is on and the page is published.
   -------------------------------------------------------------------------- */

function hx_cu_become_patient_links() {
	$url = hx_patient_page_url();
	if ( ! $url ) {
		return false; // page not published yet; retry later
	}
	$ids   = wp_list_pluck( get_posts( [
		'post_type'   => 'elementor_library',
		'post_status' => 'any',
		'numberposts' => -1,
		'meta_query'  => [ [ 'key' => '_elementor_template_type', 'value' => [ 'header', 'footer' ], 'compare' => 'IN' ] ], // phpcs:ignore WordPress.DB.SlowDBQuery
	] ), 'ID' );
	$ids[] = (int) get_option( 'page_on_front' );
	foreach ( array_filter( array_unique( $ids ) ) as $id ) {
		$raw = get_post_meta( $id, '_elementor_data', true );
		if ( ! is_string( $raw ) || false === strpos( $raw, 'xNOaiQME' ) ) {
			continue;
		}
		$data = json_decode( $raw, true );
		if ( ! is_array( $data ) ) {
			continue;
		}
		$walk = function ( &$nodes ) use ( &$walk, $url ) {
			foreach ( $nodes as &$node ) {
				if ( isset( $node['settings']['link']['url'] ) && false !== strpos( (string) $node['settings']['link']['url'], 'xNOaiQME' ) ) {
					$node['settings']['link']['url']         = $url;
					$node['settings']['link']['is_external'] = '';
				}
				if ( ! empty( $node['elements'] ) && is_array( $node['elements'] ) ) {
					$walk( $node['elements'] );
				}
			}
		};
		$walk( $data );
		update_post_meta( $id, '_elementor_data', wp_slash( wp_json_encode( $data ) ) );
		delete_post_meta( $id, '_elementor_css' );
		delete_post_meta( $id, '_elementor_element_cache' );
	}
	hx_cu_flush_elementor();
	return true;
}
add_filter( 'hx_content_updates', function ( $updates ) {
	if ( hx_nav_2026_on() && hx_patient_form_on() ) { // form off: the Typeform links stay as they are
		$updates['patient:become-a-patient-links'] = 'hx_cu_become_patient_links';
	}
	return $updates;
} );
