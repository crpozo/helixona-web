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
$hx_img  = get_stylesheet_directory_uri() . '/assets/img/';
$hx_map  = 'https://www.google.com/maps/dir/?api=1&destination=' . rawurlencode( '114 Pacifica Suite 150, Irvine, CA 92618' );
$hx_rsvp = '<a class="hx-btn hx-btn--gold" href="' . esc_url( HX_OH_TICKETS ) . '" target="_blank" rel="noopener">Reserve Your Free Spot <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 19 19 5M6 5h13v13"/></svg></a>';

$hx_expect = [
	'Educational presentations' => 'Our founders on chronic illness, longevity and the foundations of healing, with time for your questions.',
	'Technology demonstrations' => 'Oxygen and hydrogen nano baths, halotherapy, light and laser therapies, BioCharger and advanced diagnostics.',
	'Facility tours'            => 'Walk through our 7,000-square-foot facility, including the IV lounge, salt room and treatment rooms.',
	'Time with our care team'   => 'Meet our physicians and staff, and learn how personalized, team-based care works.',
	'Refreshments'              => 'Health-conscious bites and handcrafted, alcohol-free wellness beverages.',
];

$hx_agenda = [
	[ '1:00 – 2:00 PM', 'VIP Reception & Ribbon Cutting', '', '', '' ],
	[ '2:00 – 6:00 PM', 'Community Open House', '', 'Tours, demonstrations, introductory BioCharger and salt room experiences, and refreshments, at your own pace all afternoon.', '' ],
	[ '2:45 – 3:15 PM', 'When Your Health Story Doesn’t Fit in a Box', 'Dr. Eduard Drannikov, Medical Director and Co-Founder', 'Why people with similar symptoms may need very different approaches, and what progress actually looks like.', 'eduard-drannikov.jpg' ],
	[ '3:45 – 4:15 PM', 'The Bigger Picture: Understanding the Chronic Illness Epidemic', 'Dr. Thomas Bakman, Co-Founder', 'Which chronic conditions are becoming more common, how they overlap, and why they call for coordinated care.', 'thomas-bakman.jpg' ],
	[ '4:45 – 5:15 PM', 'When Someone’s World Gets Smaller: Why We Built Helixona', 'Cassandra Gray, MBA, Co-Founder', 'Noticing when someone is giving up the things they love, and how to start the conversation.', 'cassandra-gray.jpg' ],
	[ '5:25 – 5:55 PM', 'Founders’ Roundtable', 'Dr. Drannikov, Dr. Bakman and Cassandra Gray', 'A moderated conversation on health and healing, with audience Q&A.', '' ],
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
<main id="content" class="hx-job hx-oh">
	<section class="hx-oh__hero" id="hx-hero" aria-labelledby="hx-oh-title">
		<img class="hx-oh__art" src="<?php echo esc_url( $hx_img . 'open-house/celebration.webp' ); ?>" width="1942" height="809" alt="" fetchpriority="high">
		<div class="hx-job__container">
			<p class="hx-oh__kicker">Grand Opening &amp; Open House</p>
			<h1 id="hx-oh-title">A Celebration of <em>Health &amp; Healing</em></h1>
			<?php if ( $hx_over ) : ?>
				<p class="hx-oh__lead">Our open house has ended. Thank you to everyone who came to celebrate with us.</p>
				<div class="hx-job__actions"><a class="hx-btn hx-btn--gold" href="<?php echo esc_url( home_url( '/community-calendar/' ) ); ?>">See Upcoming Events</a></div>
			<?php else : ?>
				<p class="hx-oh__lead">Join us in Irvine on Friday, January&nbsp;22, from 2&nbsp;to&nbsp;6&nbsp;PM for talks, live demonstrations and tours of our Advanced Medical Treatment Facility.</p>
				<div class="hx-job__actions">
					<?php echo $hx_rsvp; // phpcs:ignore WordPress.Security.EscapeOutput ?>
					<a class="hx-btn hx-btn--ghost" href="#agenda">See the Agenda <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3v18m-7-7 7 7 7-7"/></svg></a>
				</div>
			<?php endif; ?>
		</div>
	</section>

	<?php if ( ! $hx_over ) : ?>

	<div class="hx-oh__details">
		<ul class="hx-job__container" aria-label="Event details">
			<li>
				<svg viewBox="0 0 32 32" aria-hidden="true">
					<rect x="3.5" y="6" width="25" height="23" rx="2"/><path d="M10 3v6m12-6v6M4 13h24M10 18h1m4.5 0h1m4.5 0h1M10 23h1m4.5 0h1"/>
				</svg>
				<div><span>Date</span><time datetime="2027-01-22">Friday<br>January&nbsp;22, 2027</time></div>
			</li>
			<li>
				<svg viewBox="0 0 32 32" aria-hidden="true">
					<circle cx="16" cy="16" r="13"/><path d="M16 8v8l5 3"/>
				</svg>
				<div><span>Open House</span>2:00 – 6:00 PM<br>Pacific time</div>
			</li>
			<li>
				<svg viewBox="0 0 32 32" aria-hidden="true">
					<path d="M26.5 13.2c0 7-10.5 16.3-10.5 16.3S5.5 20.2 5.5 13.2a10.5 10.5 0 1 1 21 0Z"/><circle cx="16" cy="13" r="4"/>
				</svg>
				<div><span>Location</span><a href="<?php echo esc_url( $hx_map ); ?>" target="_blank" rel="noopener">114 Pacifica, Suite&nbsp;150<br>Irvine, CA</a></div>
			</li>
			<li>
				<svg viewBox="0 0 32 32" aria-hidden="true">
					<path d="M2 7h28v6a3 3 0 1 0 0 6v6H2v-6a3 3 0 1 0 0-6ZM21 7v3m0 4v4m0 4v3"/><path d="m8 16 2.5 2.5 5-5"/>
				</svg>
				<div><span>Admission</span>Free with RSVP<br>Free parking</div>
			</li>
		</ul>
	</div>

	<section class="hx-job__section">
		<div class="hx-job__container hx-oh__visit">
			<div>
				<p class="hx-oh__kicker">Inside Helixona</p>
				<h2>What to Expect</h2>
				<dl class="hx-oh__expect">
					<?php foreach ( $hx_expect as $hx_t => $hx_d ) : ?>
						<div><dt><?php echo esc_html( $hx_t ); ?></dt><dd><?php echo esc_html( $hx_d ); ?></dd></div>
					<?php endforeach; ?>
				</dl>
			</div>
			<div class="hx-oh__photos">
				<img src="<?php echo esc_url( $hx_img . 'booking/hydrogen-nano-bath.webp' ); ?>" width="900" height="1200" alt="Nano bath room at Helixona, with a freestanding tub against a dark green tiled wall" loading="lazy">
				<img src="https://helixona.com/wp-content/uploads/2025/11/bio-charger.png" width="1200" height="1600" alt="The BioCharger glowing during a session at Helixona" loading="lazy">
			</div>
		</div>
	</section>

	<section class="hx-job__section hx-oh__schedule" id="agenda" aria-labelledby="hx-oh-agenda">
		<div class="hx-job__container hx-oh__columns">
			<div class="hx-oh__intro">
				<p class="hx-oh__kicker">Friday, January 22</p>
				<h2 id="hx-oh-agenda">Event Agenda</h2>
				<p>Visit anytime from 2 to 6&nbsp;PM.<br>All times are Pacific.</p>
				<?php echo $hx_rsvp; // phpcs:ignore WordPress.Security.EscapeOutput ?>
			</div>
			<ol class="hx-oh__agenda">
				<?php foreach ( $hx_agenda as list( $hx_time, $hx_t, $hx_who, $hx_d, $hx_portrait ) ) : ?>
					<li>
						<p class="hx-oh__time"><?php echo esc_html( $hx_time ); ?></p>
						<h3><?php echo esc_html( $hx_t ); ?></h3>
						<?php if ( $hx_who ) : ?>
							<p class="hx-oh__who">
								<?php if ( $hx_portrait ) : ?>
									<img src="<?php echo esc_url( $hx_img . 'open-house/' . $hx_portrait ); ?>" width="48" height="48" loading="lazy" alt="">
								<?php endif; ?>
								<?php echo esc_html( $hx_who ); ?>
							</p>
						<?php endif; ?>
						<?php if ( $hx_d ) : ?><p><?php echo esc_html( $hx_d ); ?></p><?php endif; ?>
					</li>
				<?php endforeach; ?>
			</ol>
		</div>
	</section>

	<section class="hx-job__section">
		<div class="hx-job__container hx-oh__columns">
			<div>
				<p class="hx-oh__kicker">Plan Your Visit</p>
				<h2>Good to Know</h2>
				<p class="hx-oh__contact">More questions? Call <a href="tel:9492572644">(949) 257-2644</a><br> or email <a href="mailto:rsvp@helixona.com">rsvp@helixona.com</a>.</p>
			</div>
			<div class="hx-oh__faq">
				<?php foreach ( $hx_faq as $hx_q => $hx_a ) : ?>
					<details><summary><?php echo esc_html( $hx_q ); ?></summary><p><?php echo esc_html( $hx_a ); ?></p></details>
				<?php endforeach; ?>
			</div>
		</div>
	</section>

	<section class="hx-oh__closing">
		<div class="hx-job__container">
			<p class="hx-oh__kicker">Join Us in Irvine</p>
			<h2>We’d Love to See You</h2>
			<p>Helixona, 114 Pacifica, Suite 150<br>Irvine, CA 92618, near the Irvine Spectrum</p>
			<div class="hx-job__actions">
				<?php echo $hx_rsvp; // phpcs:ignore WordPress.Security.EscapeOutput ?>
				<a class="hx-oh__map" href="<?php echo esc_url( $hx_map ); ?>" target="_blank" rel="noopener">Get directions <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 19 19 5M6 5h13v13"/></svg></a>
			</div>
		</div>
		<img src="<?php echo esc_url( HX_OH_PHOTO ); ?>" width="1600" height="1200" loading="lazy" alt="The entrance to 114 Pacifica in Irvine">
	</section>

	<?php endif; ?>

</main>
<?php
get_footer();
