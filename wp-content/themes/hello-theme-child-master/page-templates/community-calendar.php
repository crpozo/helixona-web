<?php
/**
 * Template Name: Community Calendar
 * Template Post Type: page
 *
 * Helixona Community Calendar. Events come from WP Admin → Community Calendar
 * (inc/community-calendar.php); assets/js/community-calendar.js draws the day, week, month, year and schedule views.
 * Anything typed in the page editor shows as an intro under the title.
 *
 * @package HelloElementorChild
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

get_header();

$hx_intro = trim( (string) get_post_field( 'post_content', get_queried_object_id() ) );
?>
<main id="content" class="hx-job hx-lp hx-cc">

	<?php echo hx_design_banner( get_the_title() ?: 'Community Calendar', 'View Calendar', '#hx-cc' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
	<div class="hx-page-intro">
		<?php if ( $hx_intro ) : ?>
			<?php echo wp_kses_post( wpautop( $hx_intro ) ); ?>
		<?php else : ?>
			<p>Educational events, book club, open house, physician lectures and BioCharger community sessions at Helixona.</p>
		<?php endif; ?>
	</div>

	<section class="hx-job__section hx-cc__section">
		<div class="hx-job__container hx-cc__container">
			<div class="hx-cc__app" id="hx-cc">
				<noscript><p class="hx-job__p hx-center">Please turn on JavaScript to see the calendar, or call us for this week's schedule.</p></noscript>
			</div>
		</div>
	</section>

	<dialog class="hx-cc__dialog" id="hx-cc-dialog" aria-labelledby="hx-cc-dialog-title">
		<div class="hx-cc__dialog-inner"></div>
	</dialog>

</main>
<?php
get_footer();
