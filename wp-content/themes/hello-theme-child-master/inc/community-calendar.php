<?php
/**
 * COMMUNITY CALENDAR (Nov 2026 request)
 *
 * Page     : /community-calendar/ (created automatically, template page-templates/community-calendar.php)
 *            Published when the Website 2026 switch is on (staging), a draft otherwise.
 * Events   : WP Admin → Community Calendar (post type hx_event). Each event is one date,
 *            or repeats weekly on chosen days (with an optional end date and skipped dates).
 * Types    : Educational Events · Book Club (book + chapter for the week) · Open House ·
 *            Physician Lectures · BioCharger Community Sessions.
 * Front end: assets/js/community-calendar.js expands the repeats in the browser: day, week, month, year
 *            and schedule views, small calendar + "go to date", search, filter by type and by BioCharger
 *            treatment, details dialog, "Add to Google Calendar" / .ics.
 * Colours  : each event type has one; each BioCharger treatment (Lyme Stack, MCAS Stack…) has its own
 *            (hx_cc_treatment_colors()); any event can override it with the "Colour" field.
 * Seed     : the weekly BioCharger schedule and the Monday Book Club from the
 *            "Community Calendar" sheet of the project plan (Nov 2026), added once.
 *
 * @package HelloElementorChild
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'HX_CC_TEMPLATE', 'page-templates/community-calendar.php' );
define( 'HX_CC_SLUG', 'community-calendar' );
define( 'HX_CC_POST_TYPE', 'hx_event' );

/** Event types: label, plural (filters), colour. Order = filter order. */
function hx_cc_types() {
	return [
		'education'  => [ 'label' => 'Educational Event', 'plural' => 'Educational Events', 'color' => '#8a6d1f' ],
		'book-club'  => [ 'label' => 'Book Club', 'plural' => 'Book Club', 'color' => '#6b4f8a' ],
		'open-house' => [ 'label' => 'Open House', 'plural' => 'Open House', 'color' => '#2f6f5e' ],
		'lecture'    => [ 'label' => 'Physician Lecture', 'plural' => 'Physician Lectures', 'color' => '#1f4e79' ],
		'biocharger' => [ 'label' => 'BioCharger Community Session', 'plural' => 'BioCharger Sessions', 'color' => '#a85a1b' ],
	];
}

/** BioCharger treatments: first word of the name (as a slug) => colour. */
function hx_cc_treatment_colors() {
	return [
		'lyme'     => '#4d8b2f',
		'mcas'     => '#c2417a',
		'mold'     => '#1297a6',
		'parasite' => '#c8452f',
		'detox'    => '#2f73c9',
		'energy'   => '#d08a00',
	];
}

/** Colours for treatments added later (picked by name, so a treatment keeps its colour). */
function hx_cc_spare_colors() {
	return [ '#7a5cc4', '#008f6b', '#b0528f', '#5c7c1f', '#b5651d', '#3d6fa8', '#9c4a4a', '#5b6770' ];
}

function hx_cc_clean_color( $v ) {
	$v = strtolower( trim( (string) $v ) );
	return preg_match( '/^#[0-9a-f]{6}$/', $v ) ? $v : '';
}

/**
 * How one event looks: its colour, and for BioCharger sessions the treatment it belongs to
 * ("BioCharger Community Session: Lyme Stack" => group "lyme-stack", short title "Lyme Stack").
 *
 * @return array{color:string,group:string,short:string}
 */
function hx_cc_look( $title, $m ) {
	$types = hx_cc_types();
	$type  = $m['type'];
	$color = $types[ $type ]['color'] ?? '#8a6d1f';
	$group = '';
	$short = '';
	$title = trim( (string) $title );
	$label = $types[ $type ]['label'] ?? '';
	$pos   = strpos( $title, ':' );
	if ( 'biocharger' === $type ) {
		$short = trim( false !== $pos ? substr( $title, $pos + 1 ) : $title );
		$group = sanitize_title( $short );
		if ( $group ) {
			$spare = hx_cc_spare_colors();
			$color = $spare[ abs( crc32( $group ) ) % count( $spare ) ];
			foreach ( hx_cc_treatment_colors() as $word => $c ) {
				if ( 0 === strpos( $group, $word ) ) {
					$color = $c;
					break;
				}
			}
		} else {
			$short = '';
		}
	} elseif ( $label && false !== $pos && 0 === strcasecmp( trim( substr( $title, 0, $pos ) ), $label ) ) {
		$short = trim( substr( $title, $pos + 1 ) ); // "Physician Lecture: Mold illness" => "Mold illness"
	}
	if ( ! empty( $m['color'] ) ) {
		$color = $m['color'];
	}
	return [ 'color' => $color, 'group' => $group, 'short' => $short ];
}

/**
 * The facility's time zone. helixona.com runs on UTC (Settings → General), which would flip
 * "today" to tomorrow every evening in California; fall back to Irvine unless a named zone is set.
 */
function hx_cc_tz() {
	$name = wp_timezone_string();
	return new DateTimeZone( false !== strpos( $name, '/' ) ? $name : 'America/Los_Angeles' );
}

function hx_cc_today() {
	return ( new DateTime( 'now', hx_cc_tz() ) )->format( 'Y-m-d' );
}

function hx_cc_days() {
	return [ 1 => 'Mon', 2 => 'Tue', 3 => 'Wed', 4 => 'Thu', 5 => 'Fri', 6 => 'Sat', 0 => 'Sun' ];
}

/* --------------------------------------------------------------------------
   Post type + admin form
   -------------------------------------------------------------------------- */

add_action( 'init', function () {
	register_post_type( HX_CC_POST_TYPE, [
		'labels'              => [
			'name'               => 'Community Events',
			'singular_name'      => 'Community Event',
			'menu_name'          => 'Community Calendar',
			'add_new'            => 'Add Event',
			'add_new_item'       => 'Add Community Event',
			'edit_item'          => 'Edit Community Event',
			'new_item'           => 'New Community Event',
			'all_items'          => 'All Events',
			'search_items'       => 'Search Events',
			'not_found'          => 'No events found.',
			'not_found_in_trash' => 'No events in the Trash.',
		],
		'public'              => false,
		'show_ui'             => true,
		'show_in_menu'        => true,
		'show_in_rest'        => false, // classic editor: the details box sits right under the description
		'exclude_from_search' => true,
		'menu_icon'           => 'dashicons-calendar-alt',
		'menu_position'       => 21,
		'supports'            => [ 'title', 'editor', 'revisions' ],
	] );
}, 5 );

function hx_cc_meta( $post_id ) {
	$get = function ( $k ) use ( $post_id ) {
		return (string) get_post_meta( $post_id, '_hx_ev_' . $k, true );
	};
	$days = get_post_meta( $post_id, '_hx_ev_days', true );
	return [
		'type'       => $get( 'type' ) ?: 'education',
		'color'      => hx_cc_clean_color( $get( 'color' ) ),
		'date'       => $get( 'date' ),
		'start'      => $get( 'start' ),
		'end'        => $get( 'end' ),
		'repeat'     => $get( 'repeat' ) ?: 'none',
		'interval'   => max( 1, (int) $get( 'interval' ) ),
		'days'       => is_array( $days ) ? array_map( 'intval', $days ) : [],
		'until'      => $get( 'until' ),
		'skip'       => $get( 'skip' ),
		'location'   => $get( 'location' ),
		'presenter'  => $get( 'presenter' ),
		'book'       => $get( 'book' ),
		'author'     => $get( 'author' ),
		'readings'   => $get( 'readings' ),
		'link_url'   => $get( 'link_url' ),
		'link_label' => $get( 'link_label' ),
	];
}

add_action( 'add_meta_boxes', function () {
	add_meta_box( 'hx_ev_details', 'Event details', 'hx_cc_meta_box', HX_CC_POST_TYPE, 'normal', 'high' );
} );

function hx_cc_meta_box( $post ) {
	$m = hx_cc_meta( $post->ID );
	if ( ! $m['date'] ) {
		$m['date'] = hx_cc_today();
	}
	wp_nonce_field( 'hx_ev_save', 'hx_ev_nonce' );
	$field = function ( $name ) {
		return 'hx_ev[' . $name . ']';
	};
	?>
	<style>
		.hx-ev-grid { display: grid; grid-template-columns: 170px 1fr; gap: 12px 16px; align-items: start; }
		.hx-ev-grid label.hx-ev-l { font-weight: 600; padding-top: 6px; }
		.hx-ev-grid .description { margin: 4px 0 0; }
		.hx-ev-sep { grid-column: 1 / -1; border-top: 1px solid #dcdcde; margin: 4px 0; }
		.hx-ev-days label { margin-right: 12px; white-space: nowrap; }
		.hx-ev-grid textarea { width: 100%; max-width: 520px; }
		.hx-ev-grid input[type=text], .hx-ev-grid input[type=url] { width: 100%; max-width: 520px; }
		.hx-ev-book, .hx-ev-repeat, .hx-ev-lecture { display: contents; }
	</style>
	<div class="hx-ev-grid">
		<label class="hx-ev-l" for="hx-ev-type">Type</label>
		<div>
			<select id="hx-ev-type" name="<?php echo esc_attr( $field( 'type' ) ); ?>">
				<?php foreach ( hx_cc_types() as $key => $t ) : ?>
					<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $m['type'], $key ); ?>><?php echo esc_html( $t['label'] ); ?></option>
				<?php endforeach; ?>
			</select>
		</div>

		<label class="hx-ev-l" for="hx-ev-color">Colour</label>
		<div>
			<input type="color" id="hx-ev-color-pick" value="<?php echo esc_attr( hx_cc_look( $post->post_title, $m )['color'] ); ?>" aria-label="Pick a colour" style="vertical-align:middle;width:44px;height:32px;padding:2px;">
			<input type="text" id="hx-ev-color" name="<?php echo esc_attr( $field( 'color' ) ); ?>" value="<?php echo esc_attr( $m['color'] ); ?>" placeholder="Automatic" pattern="#[0-9a-fA-F]{6}" maxlength="7" style="width:110px;max-width:110px;vertical-align:middle;">
			<button type="button" class="button-link" id="hx-ev-color-auto" style="margin-left:8px;vertical-align:middle;">Use automatic</button>
			<p class="description">Empty = automatic: each BioCharger treatment (Lyme Stack, MCAS Stack…) gets its own colour from its name; other events use the colour of their type.</p>
		</div>

		<label class="hx-ev-l" for="hx-ev-date">Date</label>
		<div>
			<input type="date" id="hx-ev-date" name="<?php echo esc_attr( $field( 'date' ) ); ?>" value="<?php echo esc_attr( $m['date'] ); ?>" required>
			<p class="description">For a repeating event: the first day it happens.</p>
		</div>

		<label class="hx-ev-l" for="hx-ev-start">Time</label>
		<div>
			<input type="time" id="hx-ev-start" name="<?php echo esc_attr( $field( 'start' ) ); ?>" value="<?php echo esc_attr( $m['start'] ); ?>" step="300">
			to
			<input type="time" id="hx-ev-end" name="<?php echo esc_attr( $field( 'end' ) ); ?>" value="<?php echo esc_attr( $m['end'] ); ?>" step="300" aria-label="End time">
			<p class="description">Leave both empty for an all-day event. The end time is optional; a BioCharger session without one lasts 30 minutes.</p>
		</div>

		<div class="hx-ev-sep"></div>

		<label class="hx-ev-l" for="hx-ev-repeat">Repeats</label>
		<div>
			<select id="hx-ev-repeat" name="<?php echo esc_attr( $field( 'repeat' ) ); ?>">
				<option value="none" <?php selected( $m['repeat'], 'none' ); ?>>Does not repeat</option>
				<option value="weekly" <?php selected( $m['repeat'], 'weekly' ); ?>>Weekly</option>
			</select>
		</div>

		<div class="hx-ev-repeat" data-show-if="weekly">
			<label class="hx-ev-l">On</label>
			<div class="hx-ev-days">
				<?php foreach ( hx_cc_days() as $n => $d ) : ?>
					<label><input type="checkbox" name="<?php echo esc_attr( $field( 'days' ) ); ?>[]" value="<?php echo esc_attr( $n ); ?>" <?php checked( in_array( $n, $m['days'], true ) ); ?>> <?php echo esc_html( $d ); ?></label>
				<?php endforeach; ?>
				<p class="description">None ticked = the weekday of the start date.</p>
			</div>

			<label class="hx-ev-l" for="hx-ev-interval">Every</label>
			<div>
				<select id="hx-ev-interval" name="<?php echo esc_attr( $field( 'interval' ) ); ?>">
					<?php for ( $i = 1; $i <= 4; $i++ ) : ?>
						<option value="<?php echo esc_attr( $i ); ?>" <?php selected( $m['interval'], $i ); ?>><?php echo esc_html( 1 === $i ? 'week' : $i . ' weeks' ); ?></option>
					<?php endfor; ?>
				</select>
			</div>

			<label class="hx-ev-l" for="hx-ev-until">Until</label>
			<div>
				<input type="date" id="hx-ev-until" name="<?php echo esc_attr( $field( 'until' ) ); ?>" value="<?php echo esc_attr( $m['until'] ); ?>">
				<p class="description">Optional. Empty = keeps repeating.</p>
			</div>

			<label class="hx-ev-l" for="hx-ev-skip">Skip these dates</label>
			<div>
				<textarea id="hx-ev-skip" name="<?php echo esc_attr( $field( 'skip' ) ); ?>" rows="2" placeholder="2026-12-25, 2027-01-01"><?php echo esc_textarea( $m['skip'] ); ?></textarea>
				<p class="description">Holidays or cancelled days (YYYY-MM-DD, separated by commas or new lines).</p>
			</div>
		</div>

		<div class="hx-ev-sep"></div>

		<label class="hx-ev-l" for="hx-ev-location">Location</label>
		<div>
			<input type="text" id="hx-ev-location" name="<?php echo esc_attr( $field( 'location' ) ); ?>" value="<?php echo esc_attr( $m['location'] ); ?>" placeholder="Helixona, Irvine · or Zoom">
		</div>

		<div class="hx-ev-lecture" data-show-type="lecture education open-house">
			<label class="hx-ev-l" for="hx-ev-presenter">Presenter</label>
			<div>
				<input type="text" id="hx-ev-presenter" name="<?php echo esc_attr( $field( 'presenter' ) ); ?>" value="<?php echo esc_attr( $m['presenter'] ); ?>" placeholder="Dr. …">
			</div>
		</div>

		<div class="hx-ev-book" data-show-type="book-club">
			<label class="hx-ev-l" for="hx-ev-book">Book</label>
			<div>
				<input type="text" id="hx-ev-book" name="<?php echo esc_attr( $field( 'book' ) ); ?>" value="<?php echo esc_attr( $m['book'] ); ?>" placeholder="Book title">
				<input type="text" name="<?php echo esc_attr( $field( 'author' ) ); ?>" value="<?php echo esc_attr( $m['author'] ); ?>" placeholder="Author" aria-label="Author" style="margin-top:6px;">
			</div>

			<label class="hx-ev-l" for="hx-ev-readings">Chapter for the week</label>
			<div>
				<textarea id="hx-ev-readings" name="<?php echo esc_attr( $field( 'readings' ) ); ?>" rows="5" placeholder="2026-11-30 | Chapters 1–2&#10;2026-12-07 | Chapter 3"><?php echo esc_textarea( $m['readings'] ); ?></textarea>
				<p class="description">One line per meeting: <code>date | chapter</code>. Each line shows on that meeting (or the next one within the same week).</p>
			</div>
		</div>

		<div class="hx-ev-sep"></div>

		<label class="hx-ev-l" for="hx-ev-link">Button link</label>
		<div>
			<input type="url" id="hx-ev-link" name="<?php echo esc_attr( $field( 'link_url' ) ); ?>" value="<?php echo esc_attr( $m['link_url'] ); ?>" placeholder="https://… (RSVP, registration, Zoom)">
			<input type="text" name="<?php echo esc_attr( $field( 'link_label' ) ); ?>" value="<?php echo esc_attr( $m['link_label'] ); ?>" placeholder="Button text (default: RSVP)" aria-label="Button text" style="margin-top:6px;">
		</div>
	</div>
	<p class="description" style="margin-top:14px;">The description above is shown when someone opens the event on the <a href="<?php echo esc_url( home_url( '/' . HX_CC_SLUG . '/' ) ); ?>" target="_blank" rel="noopener">Community Calendar</a>.</p>
	<script>
	(function () {
		var type = document.getElementById('hx-ev-type'), rep = document.getElementById('hx-ev-repeat');
		function sync() {
			document.querySelectorAll('[data-show-if]').forEach(function (el) {
				el.style.display = rep.value === el.getAttribute('data-show-if') ? '' : 'none';
			});
			document.querySelectorAll('[data-show-type]').forEach(function (el) {
				el.style.display = el.getAttribute('data-show-type').split(' ').indexOf(type.value) > -1 ? '' : 'none';
			});
		}
		type.addEventListener('change', sync); rep.addEventListener('change', sync); sync();
		var pick = document.getElementById('hx-ev-color-pick'), color = document.getElementById('hx-ev-color');
		pick.addEventListener('input', function () { color.value = pick.value; });
		color.addEventListener('input', function () { if (/^#[0-9a-fA-F]{6}$/.test(color.value)) pick.value = color.value; });
		document.getElementById('hx-ev-color-auto').addEventListener('click', function () { color.value = ''; });
	})();
	</script>
	<?php
}

/** BioCharger community sessions last 30 minutes unless the event has its own end time. */
function hx_cc_default_end( $type, $start ) {
	if ( 'biocharger' !== $type || ! $start ) {
		return '';
	}
	$d = DateTime::createFromFormat( 'H:i', $start );
	return $d ? $d->modify( '+30 minutes' )->format( 'H:i' ) : '';
}

function hx_cc_clean_date( $v ) {
	$v = trim( (string) $v );
	return preg_match( '/^\d{4}-\d{2}-\d{2}$/', $v ) ? $v : '';
}

function hx_cc_clean_time( $v ) {
	$v = trim( (string) $v );
	return preg_match( '/^([01]\d|2[0-3]):[0-5]\d$/', $v ) ? $v : '';
}

/** Keeps only valid YYYY-MM-DD dates, one per line. */
function hx_cc_clean_dates( $v ) {
	preg_match_all( '/\d{4}-\d{2}-\d{2}/', (string) $v, $m );
	return implode( "\n", array_unique( $m[0] ) );
}

/** "date | chapter" lines; keeps the valid ones, sorted by date. */
function hx_cc_parse_readings( $v ) {
	$out = [];
	foreach ( preg_split( '/\r\n|\r|\n/', (string) $v ) as $line ) {
		if ( preg_match( '/^\s*(\d{4}-\d{2}-\d{2})\s*[|:\-–]\s*(.+?)\s*$/u', $line, $m ) ) {
			$out[ $m[1] ] = $m[2];
		}
	}
	ksort( $out );
	return $out;
}

add_action( 'save_post_' . HX_CC_POST_TYPE, function ( $post_id ) {
	if ( ! isset( $_POST['hx_ev_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['hx_ev_nonce'] ) ), 'hx_ev_save' ) ) {
		return;
	}
	if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || ! current_user_can( 'edit_post', $post_id ) ) {
		return;
	}
	$in    = isset( $_POST['hx_ev'] ) && is_array( $_POST['hx_ev'] ) ? wp_unslash( $_POST['hx_ev'] ) : []; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
	$types = hx_cc_types();
	$readings = '';
	foreach ( hx_cc_parse_readings( $in['readings'] ?? '' ) as $d => $c ) {
		$readings .= $d . ' | ' . sanitize_text_field( $c ) . "\n";
	}
	$days = array_values( array_intersect( array_map( 'intval', (array) ( $in['days'] ?? [] ) ), array_keys( hx_cc_days() ) ) );
	$vals = [
		'type'       => isset( $types[ $in['type'] ?? '' ] ) ? $in['type'] : 'education',
		'color'      => hx_cc_clean_color( $in['color'] ?? '' ),
		'date'       => hx_cc_clean_date( $in['date'] ?? '' ),
		'start'      => hx_cc_clean_time( $in['start'] ?? '' ),
		'end'        => hx_cc_clean_time( $in['end'] ?? '' ),
		'repeat'     => 'weekly' === ( $in['repeat'] ?? '' ) ? 'weekly' : 'none',
		'interval'   => min( 4, max( 1, (int) ( $in['interval'] ?? 1 ) ) ),
		'days'       => $days,
		'until'      => hx_cc_clean_date( $in['until'] ?? '' ),
		'skip'       => hx_cc_clean_dates( $in['skip'] ?? '' ),
		'location'   => sanitize_text_field( $in['location'] ?? '' ),
		'presenter'  => sanitize_text_field( $in['presenter'] ?? '' ),
		'book'       => sanitize_text_field( $in['book'] ?? '' ),
		'author'     => sanitize_text_field( $in['author'] ?? '' ),
		'readings'   => trim( $readings ),
		'link_url'   => esc_url_raw( $in['link_url'] ?? '' ),
		'link_label' => sanitize_text_field( $in['link_label'] ?? '' ),
	];
	foreach ( $vals as $k => $v ) {
		update_post_meta( $post_id, '_hx_ev_' . $k, $v );
	}
} );

/* Admin list: type + when. */
add_filter( 'manage_' . HX_CC_POST_TYPE . '_posts_columns', function ( $cols ) {
	$date = $cols['date'] ?? null;
	unset( $cols['date'] );
	$cols['hx_type'] = 'Type';
	$cols['hx_when'] = 'When';
	if ( $date ) {
		$cols['date'] = $date;
	}
	return $cols;
} );
add_action( 'manage_' . HX_CC_POST_TYPE . '_posts_custom_column', function ( $col, $post_id ) {
	$m = hx_cc_meta( $post_id );
	if ( 'hx_type' === $col ) {
		$t = hx_cc_types()[ $m['type'] ] ?? null;
		if ( $t ) {
			$look = hx_cc_look( get_the_title( $post_id ), $m );
			echo '<span style="display:inline-block;width:9px;height:9px;border-radius:50%;margin-right:6px;background:' . esc_attr( $look['color'] ) . '"></span>' . esc_html( $t['label'] );
		}
	}
	if ( 'hx_when' === $col ) {
		echo esc_html( hx_cc_describe( $m ) );
	}
}, 10, 2 );

function hx_cc_time_label( $t ) {
	if ( ! $t ) {
		return '';
	}
	$d = DateTime::createFromFormat( 'H:i', $t );
	return $d ? $d->format( 'g:i A' ) : $t;
}

/** "Mon, Wed, Fri · 9:00 AM · from Nov 23, 2026" — admin list + JSON-LD. */
function hx_cc_describe( $m ) {
	$end  = $m['end'] ?: hx_cc_default_end( $m['type'], $m['start'] );
	$time = $m['start'] ? hx_cc_time_label( $m['start'] ) . ( $end ? '–' . hx_cc_time_label( $end ) : '' ) : 'All day';
	$date = $m['date'] ? wp_date( 'M j, Y', strtotime( $m['date'] . ' 12:00' ) ) : '—';
	if ( 'weekly' !== $m['repeat'] ) {
		return $date . ' · ' . $time;
	}
	$names = [];
	foreach ( hx_cc_days() as $n => $d ) {
		if ( in_array( $n, $m['days'], true ) ) {
			$names[] = $d;
		}
	}
	$every = $m['interval'] > 1 ? 'Every ' . $m['interval'] . ' weeks' : 'Weekly';
	return $every . ( $names ? ' on ' . implode( ', ', $names ) : '' ) . ' · ' . $time . ' · from ' . $date . ( $m['until'] ? ' to ' . wp_date( 'M j, Y', strtotime( $m['until'] . ' 12:00' ) ) : '' );
}

/* --------------------------------------------------------------------------
   Page + front end
   -------------------------------------------------------------------------- */

function hx_cc_is_page() {
	return is_page() && is_page_template( HX_CC_TEMPLATE );
}

/**
 * Creates the page once (published on staging / with the 2026 switch on, a draft otherwise)
 * and publishes our own draft later when the switch is turned on. Never touches it after that.
 */
add_action( 'init', function () {
	$want = function_exists( 'hx_nav_2026_on' ) && hx_nav_2026_on() ? 'publish' : 'draft';
	$done = (string) get_option( 'hx_cc_page_status', '' );
	if ( 'publish' === $done || ( $done && 'draft' === $want ) ) {
		return;
	}
	$page = get_page_by_path( HX_CC_SLUG, OBJECT, 'page' );
	if ( ! $page ) {
		$page_id = hx_ensure_page( HX_CC_SLUG, 'Community Calendar', HX_CC_TEMPLATE, $want );
		if ( ! $page_id ) {
			return;
		}
		update_post_meta( $page_id, '_hx_cc_auto', 1 );
	} else {
		$page_id = (int) $page->ID;
		hx_ensure_page( HX_CC_SLUG, 'Community Calendar', HX_CC_TEMPLATE ); // sets the template if it has none
		if ( 'publish' === $want && 'draft' === $page->post_status && get_post_meta( $page_id, '_hx_cc_auto', true ) ) {
			wp_update_post( [ 'ID' => $page_id, 'post_status' => 'publish' ] );
		}
	}
	update_option( 'hx_cc_page_status', $want );
}, 20 );

add_action( 'wp_enqueue_scripts', function () {
	if ( ! hx_cc_is_page() ) {
		return;
	}
	$dir = get_stylesheet_directory_uri();
	wp_enqueue_style( 'hx-job-landing', $dir . '/assets/css/job-landing.css', [ 'hello-elementor-child-style' ], hx_asset_ver( 'assets/css/job-landing.css' ) );
	wp_enqueue_style( 'hx-landing-page', $dir . '/assets/css/landing-page.css', [ 'hx-job-landing' ], hx_asset_ver( 'assets/css/landing-page.css' ) );
	wp_enqueue_style( 'hx-community-calendar', $dir . '/assets/css/community-calendar.css', [ 'hx-landing-page' ], hx_asset_ver( 'assets/css/community-calendar.css' ) );
	wp_enqueue_script( 'hx-community-calendar', $dir . '/assets/js/community-calendar.js', [], hx_asset_ver( 'assets/js/community-calendar.js' ), true );
	wp_add_inline_script( 'hx-community-calendar', 'window.HX_CC = ' . wp_json_encode( hx_cc_payload() ) . ';', 'before' );
}, 30 );

add_filter( 'body_class', function ( $classes ) {
	if ( hx_cc_is_page() ) {
		$classes[] = 'hx-landing-page';
		$classes[] = 'hx-community-calendar-page';
	}
	return $classes;
} );

/** Published events as rules; the browser expands them into dates. */
function hx_cc_events() {
	static $events = null;
	if ( null !== $events ) {
		return $events;
	}
	$events = [];
	$posts  = get_posts( [
		'post_type'      => HX_CC_POST_TYPE,
		'post_status'    => 'publish',
		'posts_per_page' => 500,
		'orderby'        => 'title',
		'order'          => 'ASC',
		'no_found_rows'  => true,
	] );
	foreach ( $posts as $p ) {
		$m = hx_cc_meta( $p->ID );
		if ( ! $m['date'] ) {
			continue;
		}
		$readings = [];
		foreach ( hx_cc_parse_readings( $m['readings'] ) as $d => $c ) {
			$readings[] = [ $d, $c ];
		}
		$title = html_entity_decode( get_the_title( $p ), ENT_QUOTES, 'UTF-8' ); // the JS sets it as text
		$look  = hx_cc_look( $title, $m );
		$events[] = [
			'id'        => $p->ID,
			'title'     => $title,
			'type'      => $m['type'],
			'color'     => $look['color'],
			'group'     => $look['group'],
			'short'     => $look['short'],
			'date'      => $m['date'],
			'start'     => $m['start'],
			'end'       => $m['end'] ?: hx_cc_default_end( $m['type'], $m['start'] ),
			'repeat'    => $m['repeat'],
			'interval'  => $m['interval'],
			'days'      => $m['days'],
			'until'     => $m['until'],
			'skip'      => array_values( array_filter( explode( "\n", $m['skip'] ) ) ),
			'location'  => $m['location'],
			'presenter' => $m['presenter'],
			'book'      => $m['book'],
			'author'    => $m['author'],
			'readings'  => $readings,
			'link'      => $m['link_url'],
			'linkLabel' => $m['link_label'],
			'html'      => wp_kses_post( wpautop( $p->post_content ) ),
		];
	}
	return $events;
}

/** BioCharger treatments that have published sessions: the "treatments" filter + legend. */
function hx_cc_groups() {
	$groups = [];
	foreach ( hx_cc_events() as $e ) {
		if ( $e['group'] && ! isset( $groups[ $e['group'] ] ) ) {
			$groups[ $e['group'] ] = [ 'key' => $e['group'], 'label' => $e['short'], 'color' => $e['color'], 'type' => $e['type'] ];
		}
	}
	uasort( $groups, function ( $a, $b ) {
		return strcasecmp( $a['label'], $b['label'] );
	} );
	return array_values( $groups );
}

function hx_cc_payload() {
	return [
		'today'  => hx_cc_today(),
		'types'  => hx_cc_types(),
		'groups' => hx_cc_groups(),
		'events' => hx_cc_events(),
		'site'   => wp_parse_url( home_url(), PHP_URL_HOST ),
		'tz'     => hx_cc_tz()->getName(),
		'editUrl' => current_user_can( 'edit_posts' ) ? admin_url( 'edit.php?post_type=' . HX_CC_POST_TYPE ) : '',
	];
}

/** Meta description + schema.org Event for one-off events in the next 120 days (lectures, open house…). */
add_action( 'wp_head', function () {
	if ( ! hx_cc_is_page() ) {
		return;
	}
	if ( ! ( defined( 'WPSEO_VERSION' ) || defined( 'RANK_MATH_VERSION' ) || defined( 'AIOSEO_VERSION' ) || defined( 'SEOPRESS_VERSION' ) ) ) {
		echo '<meta name="description" content="' . esc_attr( 'Helixona Community Calendar: educational events, book club, open house, physician lectures and BioCharger community sessions in Irvine, California.' ) . '">' . "\n";
	}
	$tz     = hx_cc_tz();
	$today  = hx_cc_today();
	$limit  = ( new DateTime( '+120 days', hx_cc_tz() ) )->format( 'Y-m-d' );
	$graph  = [];
	foreach ( hx_cc_events() as $e ) {
		if ( 'weekly' === $e['repeat'] || $e['date'] < $today || $e['date'] > $limit ) {
			continue;
		}
		try {
			$start = new DateTime( $e['date'] . ' ' . ( $e['start'] ?: '00:00' ), $tz );
		} catch ( \Exception $ex ) {
			continue;
		}
		$item = [
			'@type'               => 'Event',
			'name'                => $e['title'],
			'startDate'           => $e['start'] ? $start->format( 'c' ) : $e['date'],
			'eventStatus'         => 'https://schema.org/EventScheduled',
			'eventAttendanceMode' => 'https://schema.org/OfflineEventAttendanceMode',
			'location'            => [ '@type' => 'Place', 'name' => $e['location'] ?: 'Helixona', 'address' => 'Irvine, CA' ],
			'organizer'           => [ '@type' => 'Organization', 'name' => 'Helixona', 'url' => home_url( '/' ) ],
			'url'                 => get_permalink(),
		];
		if ( $e['end'] && $e['start'] ) {
			$item['endDate'] = ( new DateTime( $e['date'] . ' ' . $e['end'], $tz ) )->format( 'c' );
		}
		$desc = trim( wp_strip_all_tags( $e['html'] ) );
		if ( $desc ) {
			$item['description'] = wp_trim_words( $desc, 40 );
		}
		if ( $e['presenter'] ) {
			$item['performer'] = [ '@type' => 'Person', 'name' => $e['presenter'] ];
		}
		$graph[] = $item;
	}
	if ( $graph ) {
		echo '<script type="application/ld+json">' . wp_json_encode( [ '@context' => 'https://schema.org', '@graph' => $graph ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . '</script>' . "\n";
	}
}, 6 );

/* --------------------------------------------------------------------------
   Seed (once): weekly BioCharger schedule + Monday Book Club, from the
   "Community Calendar" sheet. Staff Meeting (Wed 12:30) is internal: left out.
   -------------------------------------------------------------------------- */

function hx_cc_seed_events() {
	if ( get_option( 'hx_cc_seeded' ) ) {
		return;
	}
	update_option( 'hx_cc_seeded', 1 ); // before inserting: never seeds twice, even if a request overlaps
	$monday = ( new DateTime( 'monday this week', hx_cc_tz() ) )->format( 'Y-m-d' );
	$mwf    = [ 1, 3, 5 ];
	$tt     = [ 2, 4 ];
	// stack => [ [ days, time ], … ]  (Mon/Wed/Fri and Tue/Thu run the stacks in a different order)
	$stacks = [
		'Lyme Stack'  => [ [ $mwf, '09:00' ], [ $tt, '14:30' ] ],
		'MCAS Stack'  => [ [ $tt, '09:00' ], [ $mwf, '16:00' ] ],
		'Mold Stack'  => [ [ $mwf, '11:00' ], [ $tt, '16:00' ] ],
		'Parasite'    => [ [ $tt, '11:00' ], [ $mwf, '13:30' ] ],
		'Detox Prep'  => [ [ $mwf, '12:00' ], [ $tt, '13:30' ] ],
		'Energy Stack' => [ [ $tt, '12:00' ], [ $mwf, '14:30' ] ],
	];
	$rows = [];
	foreach ( $stacks as $stack => $slots ) {
		foreach ( $slots as $slot ) {
			$rows[] = [
				'title' => 'BioCharger Community Session: ' . $stack,
				'meta'  => [ 'type' => 'biocharger', 'start' => $slot[1], 'days' => $slot[0] ],
			];
		}
	}
	$rows[] = [
		'title' => 'Book Club',
		'meta'  => [ 'type' => 'book-club', 'start' => '12:30', 'end' => '13:30', 'days' => [ 1 ] ],
	];
	foreach ( $rows as $row ) {
		$id = wp_insert_post( [
			'post_type'   => HX_CC_POST_TYPE,
			'post_status' => 'publish',
			'post_title'  => $row['title'],
		], true );
		if ( is_wp_error( $id ) || ! $id ) {
			continue;
		}
		$meta = array_merge( [ 'date' => $monday, 'repeat' => 'weekly', 'interval' => 1, 'location' => 'Helixona, Irvine' ], $row['meta'] );
		foreach ( $meta as $k => $v ) {
			update_post_meta( $id, '_hx_ev_' . $k, $v );
		}
		update_post_meta( $id, '_hx_ev_seed', 1 );
	}
}
add_action( 'init', 'hx_cc_seed_events', 25 );

/* --------------------------------------------------------------------------
   Header menu: "Community Calendar" under About Helixona, right after
   "Education & Resources" (added to the existing Main Menu 2026, nothing rebuilt).
   -------------------------------------------------------------------------- */

function hx_cu_nav_community_calendar() {
	$page = get_page_by_path( HX_CC_SLUG, OBJECT, 'page' );
	$menu = wp_get_nav_menu_object( HX_NAV_2026_MENU );
	if ( ! $page || 'publish' !== $page->post_status || ! $menu ) {
		return false;
	}
	$items = (array) wp_get_nav_menu_items( $menu->term_id, [ 'post_status' => 'any' ] );
	$about = null;
	$after = null;
	foreach ( $items as $it ) {
		if ( 'page' === $it->object && (int) $it->object_id === (int) $page->ID ) {
			return true; // already there
		}
		if ( ! $about && ! (int) $it->menu_item_parent && 0 === strcasecmp( trim( $it->title ), 'About Helixona' ) ) {
			$about = $it;
		}
	}
	if ( ! $about ) {
		return true; // menu was reorganised by hand: leave it alone
	}
	foreach ( $items as $it ) {
		if ( (int) $it->menu_item_parent === (int) $about->ID && false !== stripos( $it->title, 'Education' ) ) {
			$after = $it;
		}
	}
	$pos = $after ? (int) $after->menu_order + 1 : (int) $about->menu_order + 1;
	foreach ( $items as $it ) { // make room
		if ( (int) $it->menu_order >= $pos ) {
			wp_update_post( [ 'ID' => $it->ID, 'menu_order' => (int) $it->menu_order + 1 ] );
		}
	}
	$id = wp_update_nav_menu_item( $menu->term_id, 0, [
		'menu-item-title'     => 'Community Calendar',
		'menu-item-status'    => 'publish',
		'menu-item-parent-id' => $about->ID,
		'menu-item-position'  => $pos,
		'menu-item-type'      => 'post_type',
		'menu-item-object'    => 'page',
		'menu-item-object-id' => $page->ID,
	] );
	if ( is_wp_error( $id ) ) {
		return false;
	}
	hx_cu_flush_elementor();
	return true;
}
add_filter( 'hx_content_updates', function ( $updates ) {
	if ( function_exists( 'hx_nav_2026_on' ) && hx_nav_2026_on() ) {
		$updates['nav:community-calendar'] = 'hx_cu_nav_community_calendar';
	}
	return $updates;
} );
