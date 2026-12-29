<?php
/**
 * Template Name: Open House
 * Template Post Type: page
 *
 * Grand Opening & Open House, January 22, 2027 (settings and sign-up link: inc/open-house.php).
 * Copy and agenda come from the Eventbrite listing: if the agenda changes there, change it here too.
 *
 * @package HelloElementorChild
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$hx_over = hx_oh_is_over();
$hx_img  = get_stylesheet_directory_uri() . '/assets/img/booking/';
$hx_map  = 'https://www.google.com/maps/dir/?api=1&destination=' . rawurlencode( '114 Pacifica Suite 150, Irvine, CA 92618' );
$hx_rsvp = '<a class="hx-btn hx-btn--gold" href="' . esc_url( HX_OH_TICKETS ) . '" target="_blank" rel="noopener">Reserve Your Free Spot</a>';

$hx_expect = [
	'Educational presentations' => 'Our founders on chronic illness, longevity and the foundations of healing, with time for your questions.',
	'Technology demonstrations' => 'Oxygen and hydrogen nano baths, halotherapy, light and laser therapies, BioCharger and advanced diagnostics.',
	'Facility tours'            => 'Walk through our 7,000-square-foot facility, including the IV lounge, salt room and treatment rooms.',
	'Time with our care team'   => 'Meet our physicians and staff, and learn how personalized, team-based care works.',
	'Refreshments'              => 'Health-conscious bites and handcrafted, alcohol-free wellness beverages.',
];

$hx_agenda = [
	[ '1:00 – 2:00 PM', 'VIP Reception & Ribbon Cutting', '', '' ],
	[ '2:00 – 6:00 PM', 'Community Open House', '', 'Tours, demonstrations, introductory BioCharger and salt room experiences, and refreshments, at your own pace all afternoon.' ],
	[ '2:45 – 3:15 PM', 'When Your Health Story Doesn’t Fit in a Box', 'Dr. Eduard Drannikov, Medical Director and Co-Founder', 'Why people with similar symptoms may need very different approaches, and what progress actually looks like.' ],
	[ '3:45 – 4:15 PM', 'The Bigger Picture: Understanding the Chronic Illness Epidemic', 'Dr. Thomas Bakman, Co-Founder', 'Which chronic conditions are becoming more common, how they overlap, and why they call for coordinated care.' ],
	[ '4:45 – 5:15 PM', 'When Someone’s World Gets Smaller: Why We Built Helixona', 'Cassandra Gray, MBA, Co-Founder', 'Noticing when someone is giving up the things they love, and how to start the conversation.' ],
	[ '5:25 – 5:55 PM', 'Founders’ Roundtable', 'Dr. Drannikov, Dr. Bakman and Cassandra Gray', 'A moderated conversation on health and healing, with audience Q&A.' ],
];

$hx_faq = [
	'Is this event open to the public?'                           => 'Yes. We welcome our community from 2 to 6 PM to discover Helixona’s approach to healing and explore our therapies.',
	'Do I need to stay for the entire event?'                     => 'No. We recommend allowing about 90 minutes to explore the facility, enjoy demonstrations and attend a presentation. Check the agenda for the topics that interest you.',
	'Do I need to have a chronic illness to attend?'              => 'Not at all. Whether you are navigating chronic illness, supporting someone you love or simply looking to improve your health, you are welcome.',
	'Can I bring a friend or loved one?'                          => 'Of course. Please register each guest. Guests under 18 should come with a parent or legal guardian.',
	'Will I receive medical advice or treatment during the event?' => 'The open house is an educational experience. Personalized medical advice and treatment plans require a separate clinical assessment.',
	'Is there parking?'                                           => 'Yes, parking is free.',
];

get_header();
?>
<main id="content" class="hx-job hx-lp hx-oh">

	<section class="hx-job__hero" id="hx-hero" style="background-image:url('<?php echo esc_url( HX_OH_PHOTO ); ?>');">
		<div class="hx-job__hero-inner">
			<p class="hx-job__eyebrow">Grand Opening &amp; Open House</p>
			<h1 class="hx-job__title">A Celebration of Health &amp; Healing</h1>
			<?php if ( $hx_over ) : ?>
				<p class="hx-job__lead">Our open house has ended. Thank you to everyone who came to celebrate with us.</p>
				<div class="hx-job__actions"><a class="hx-btn hx-btn--gold" href="<?php echo esc_url( home_url( '/community-calendar/' ) ); ?>">See Upcoming Events</a></div>
			<?php else : ?>
				<p class="hx-job__lead">Join us in Irvine on Friday, January 22 as we open the doors of our Advanced Medical Treatment Facility for an afternoon of talks, demonstrations and tours.</p>
				<div class="hx-job__actions">
					<?php echo $hx_rsvp; // phpcs:ignore WordPress.Security.EscapeOutput ?>
					<a class="hx-btn hx-btn--ghost" href="#agenda">See the Agenda</a>
				</div>
			<?php endif; ?>
		</div>
	</section>

	<?php if ( ! $hx_over ) : ?>

	<div class="hx-job__facts-wrap">
		<div class="hx-job__container">
			<ul class="hx-job__facts">
				<li><span class="hx-job__fact-label">Date</span><span class="hx-job__fact-value">Friday, January&nbsp;22, 2027</span></li>
				<li><span class="hx-job__fact-label">Open house</span><span class="hx-job__fact-value">2:00 – 6:00 PM</span></li>
				<li><span class="hx-job__fact-label">Where</span><span class="hx-job__fact-value">114 Pacifica, Suite&nbsp;150, Irvine</span></li>
				<li><span class="hx-job__fact-label">Admission</span><span class="hx-job__fact-value">Free with RSVP, free&nbsp;parking</span></li>
			</ul>
		</div>
	</div>

	<section class="hx-job__section">
		<div class="hx-job__container hx-oh__split">
			<div>
				<span class="hx-divider hx-divider--left" aria-hidden="true"></span>
				<h2 class="hx-job__h2">What You Can Look Forward To</h2>
				<dl class="hx-oh__expect">
					<?php foreach ( $hx_expect as $hx_t => $hx_d ) : ?>
						<div><dt><?php echo esc_html( $hx_t ); ?></dt><dd><?php echo esc_html( $hx_d ); ?></dd></div>
					<?php endforeach; ?>
				</dl>
			</div>
			<div class="hx-oh__photos">
				<img src="<?php echo esc_url( $hx_img . 'hydrogen-nano-bath.webp' ); ?>" width="900" height="1200" alt="Nano bath room at Helixona, with a freestanding tub against a dark green tiled wall" loading="lazy">
				<img src="https://helixona.com/wp-content/uploads/2025/11/bio-charger.png" width="1200" height="1600" alt="The BioCharger glowing during a session at Helixona" loading="lazy">
			</div>
		</div>
	</section>

	<section class="hx-job__section hx-job__section--dark" id="agenda">
		<div class="hx-job__container hx-oh__agenda-wrap">
			<h2 class="hx-job__h2">Agenda</h2>
			<ol class="hx-oh__agenda">
				<?php foreach ( $hx_agenda as list( $hx_time, $hx_t, $hx_who, $hx_d ) ) : ?>
					<li>
						<p class="hx-oh__time"><?php echo esc_html( $hx_time ); ?></p>
						<div>
							<h3 class="hx-job__h3"><?php echo esc_html( $hx_t ); ?></h3>
							<?php if ( $hx_who ) : ?><p class="hx-oh__who"><?php echo esc_html( $hx_who ); ?></p><?php endif; ?>
							<?php if ( $hx_d ) : ?><p><?php echo esc_html( $hx_d ); ?></p><?php endif; ?>
						</div>
					</li>
				<?php endforeach; ?>
			</ol>
		</div>
	</section>

	<section class="hx-job__section">
		<div class="hx-job__container hx-job__container--narrow">
			<h2 class="hx-job__h2 hx-center">Good to Know</h2>
			<div class="hx-oh__faq">
				<?php foreach ( $hx_faq as $hx_q => $hx_a ) : ?>
					<details><summary><?php echo esc_html( $hx_q ); ?></summary><p><?php echo esc_html( $hx_a ); ?></p></details>
				<?php endforeach; ?>
			</div>
		</div>
	</section>

	<section class="hx-job__section hx-job__section--cream hx-center">
		<div class="hx-job__container hx-job__container--narrow">
			<h2 class="hx-job__h2">We Would Love to See You There</h2>
			<p class="hx-job__p">Helixona, 114 Pacifica, Suite 150, Irvine, CA 92618, near the Irvine Spectrum. <a href="<?php echo esc_url( $hx_map ); ?>" target="_blank" rel="noopener">Get directions</a></p>
			<div class="hx-job__actions hx-job__actions--center"><?php echo $hx_rsvp; // phpcs:ignore WordPress.Security.EscapeOutput ?></div>
			<p class="hx-oh__contact">Questions? Call <a href="tel:9492572644">(949) 257-2644</a> or email <a href="mailto:rsvp@helixona.com">rsvp@helixona.com</a>.</p>
		</div>
	</section>

	<?php endif; ?>

</main>
<?php
get_footer();
