<?php
/**
 * Template Name: Holiday Specials
 * Template Post Type: page
 *
 * "The 12 Days of Christmas" (December 2026): the specials unlocked so far, newest first.
 * Day N (California time) shows specials 1 to N; from Dec 13 through Christmas all twelve.
 * The header's Christmas tree links here (inc/holiday-popup.php, assets/js/holiday-tree.js).
 * Locked specials are never printed in the page.
 *
 * @package HelloElementorChild
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

get_header();

$hx_n     = hx_xmas_unlocked();   // 0 = not started · 1–12 · -1 = ended
$hx_items = hx_xmas_items();
$hx_book  = home_url( '/booking/' );
?>
<main id="content" class="hx-job hx-lp hx-xs">

	<section class="hx-job__hero hx-lp__hero--plain hx-xs__hero" id="hx-hero">
		<div class="hx-job__hero-inner">
			<p class="hx-job__eyebrow">The 12 Days of Christmas</p>
			<h1 class="hx-job__title">Holiday Specials</h1>
			<p class="hx-job__lead">A new holiday special begins each day and remains available through Christmas.</p>
		</div>
	</section>

	<section class="hx-job__section hx-xs__section">
		<div class="hx-job__container hx-xs__container">

			<?php if ( $hx_n > 0 ) : ?>

				<p class="hx-xs__count">
					<?php
					if ( $hx_n >= 12 ) {
						echo 'All 12 specials are available through Christmas.';
					} else {
						echo esc_html( sprintf( '%d of 12 specials unlocked. A new one opens every day through December 12.', $hx_n ) );
					}
					?>
				</p>

				<ul class="hx-xs__grid">
					<?php
					for ( $hx_i = $hx_n; $hx_i >= 1; $hx_i-- ) :
						$hx_it = $hx_items[ $hx_i - 1 ];
						?>
						<li class="hx-xs__card">
							<a class="hx-xs__link" href="<?php echo esc_url( $hx_it['src'] ); ?>" data-hx-xs-zoom>
								<img class="hx-xs__img" src="<?php echo esc_url( $hx_it['src'] ); ?>" width="<?php echo (int) $hx_it['w']; ?>" height="<?php echo (int) $hx_it['h']; ?>" alt="<?php echo esc_attr( $hx_it['alt'] ); ?>" <?php echo $hx_i === $hx_n ? 'fetchpriority="high"' : 'loading="lazy"'; ?> decoding="async">
							</a>
							<div class="hx-xs__meta">
								<span class="hx-xs__day">Day <?php echo (int) $hx_i; ?><?php echo ( $hx_i === $hx_n && $hx_n < 12 ) ? ' <em>New today</em>' : ''; ?></span>
								<a class="hx-xs__book" href="<?php echo esc_url( $hx_book ); ?>">Book Now</a>
							</div>
						</li>
					<?php endfor; ?>
				</ul>

				<p class="hx-xs__foot">Offers begin on their listed day and remain available through Christmas. Questions? Call us at <a href="tel:9492572644">(949) 257-2644</a>.</p>

			<?php elseif ( 0 === $hx_n ) : ?>

				<p class="hx-xs__empty">Our holiday specials begin December 1. A new one opens every day through December 12.</p>

			<?php else : ?>

				<p class="hx-xs__empty">Our holiday specials have ended. Thank you for celebrating with us.</p>
				<p class="hx-center"><a class="hx-btn hx-btn--gold" href="<?php echo esc_url( $hx_book ); ?>">Book Now</a></p>

			<?php endif; ?>

		</div>
	</section>

</main>
<?php
get_footer();
