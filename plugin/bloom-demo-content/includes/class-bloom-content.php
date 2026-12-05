<?php
/**
 * Version 3 page content (design spec, Dec 2026) and the migration that writes it.
 * Pages edited by hand are never overwritten: see Bloom_Content::untouched().
 */

defined( 'ABSPATH' ) || exit;

final class Bloom_Content {
	const VERSION = 4;

	/* ---------- Small markup helpers ---------- */

	public static function img( string $file ): string {
		return get_theme_root_uri() . '/twentytwentyfive/assets/images/' . $file;
	}

	private static function html( string $s ): string {
		return "<!-- wp:html -->\n" . $s . "\n<!-- /wp:html -->\n";
	}

	private static function h2( string $t, string $id = '' ): string {
		$a = $id ? ',"anchor":"' . $id . '"' : '';
		return '<!-- wp:heading {"className":"br-h2"' . $a . '} --><h2 class="wp-block-heading br-h2"' . ( $id ? ' id="' . esc_attr( $id ) . '"' : '' ) . '>' . esc_html( $t ) . '</h2><!-- /wp:heading -->' . "\n";
	}

	private static function p( string $t, string $class = '' ): string {
		$c = $class ? '{"className":"' . $class . '"} ' : '';
		return '<!-- wp:paragraph ' . $c . '--><p' . ( $class ? ' class="' . esc_attr( $class ) . '"' : '' ) . '>' . esc_html( $t ) . '</p><!-- /wp:paragraph -->' . "\n";
	}

	private static function icon( string $name ): string {
		$paths = array(
			'leaf'   => 'M5 19c8 0 14-6 14-14C11 5 5 11 5 19Zm0 0 7-7',
			'bike'   => 'M5 18a3 3 0 1 0 0-6 3 3 0 0 0 0 6Zm14 0a3 3 0 1 0 0-6 3 3 0 0 0 0 6ZM5 15l4-7h6l4 7M9 8l3 7',
			'card'   => 'M4 6h16v12H4zM8 10h8M8 14h5',
			'people' => 'M8 11a3 3 0 1 0 0-6 3 3 0 0 0 0 6Zm8 0a3 3 0 1 0 0-6 3 3 0 0 0 0 6ZM2 19c0-3 3-5 6-5s6 2 6 5m0-5c1-1 2-1 2-1 3 0 6 2 6 5',
			'clock'  => 'M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18Zm0-13v4l3 2',
			'cal'    => 'M4 6h16v14H4zM4 10h16M8 3v4m8-4v4',
			'seat'   => 'M12 11a3 3 0 1 0 0-6 3 3 0 0 0 0 6ZM6 20c0-3 3-5 6-5s6 2 6 5',
			'tag'    => 'M3 12V4h8l10 10-8 8L3 12Zm5-4h.01',
			'sun'    => 'M12 16a4 4 0 1 0 0-8 4 4 0 0 0 0 8ZM12 2v2m0 16v2M4 12H2m20 0h-2M5 5l1.5 1.5m11 11L19 19M5 19l1.5-1.5m11-11L19 5',
			'drop'   => 'M12 3s6 7 6 11a6 6 0 0 1-12 0c0-4 6-11 6-11Z',
		);
		return '<svg class="br-icon" aria-hidden="true" focusable="false" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="' . $paths[ $name ] . '"/></svg>';
	}

	private static function features( array $items, string $title = '' ): string {
		$out = ( $title ? '<h2 class="screen-reader-text">' . esc_html( $title ) . '</h2>' : '' ) . '<ul class="br-features">';
		foreach ( $items as $i ) {
			$out .= '<li>' . self::icon( $i[0] ) . '<h3>' . esc_html( $i[1] ) . '</h3><p>' . esc_html( $i[2] ) . '</p></li>';
		}
		return self::html( '<div class="br-section br-section--tight">' . $out . '</ul></div>' );
	}

	/** Product card C4. $href empty = unlinked h3. */
	private static function plant_card( string $file, string $alt, string $title, string $text, string $price, string $href = '', array $care = array() ): string {
		$h = $href ? '<a href="' . esc_url( $href ) . '">' . esc_html( $title ) . '</a>' : esc_html( $title );
		$c = '';
		if ( $care ) {
			$c = '<ul class="br-meta">' . '<li>' . self::icon( 'sun' ) . esc_html( $care[0] ) . '</li><li>' . self::icon( 'drop' ) . esc_html( $care[1] ) . '</li></ul>';
		}
		return '<article class="br-card"><img src="' . esc_url( self::img( $file ) ) . '" alt="' . esc_attr( $alt ) . '" width="600" height="600" loading="lazy" decoding="async"><div class="br-card__body"><h3>' . $h . '</h3><p>' . esc_html( $text ) . '</p>' . $c . '<p class="br-price">' . esc_html( $price ) . '</p></div></article>';
	}

	private static function grid( array $cards ): string {
		return '<div class="br-grid">' . implode( '', $cards ) . '</div>';
	}

	private static function workshop_card( array $w ): string {
		$meta = array(
			array( 'cal', Bloom_Workshops::weekday_name( $w['weekday'] ) . ' ' . $w['time'] ),
			array( 'clock', Bloom_Workshops::duration( $w['duration_min'] ) ),
			array( 'seat', 'Max ' . $w['seats_max'] . ' people' ),
			array( 'tag', Bloom_Workshops::price( $w['price_eur'] ) . ( $w['price_eur'] ? ' per seat' : '' ) ),
		);
		$m = '';
		foreach ( $meta as $x ) {
			$m .= '<li>' . self::icon( $x[0] ) . esc_html( $x[1] ) . '</li>';
		}
		return '<article class="br-card br-card--event" id="' . esc_attr( $w['slug'] ) . '"><img src="' . esc_url( self::img( $w['image'] ) ) . '" alt="' . esc_attr( $w['alt'] ) . '" width="600" height="600" loading="lazy" decoding="async"><div class="br-card__body"><h3>' . esc_html( $w['title'] ) . '</h3><ul class="br-meta">' . $m . '</ul><p>' . esc_html( $w['summary'] ) . '</p><p><a class="br-btn" href="' . esc_url( Bloom_Workshops::booking_url( $w['slug'] ) ) . '">' . esc_html__( 'Book this workshop', 'bloom-demo' ) . '<span class="screen-reader-text">: ' . esc_html( $w['title'] ) . '</span></a></p></div></article>';
	}

	private static function cta( string $h, string $p, string $label, string $href ): string {
		return self::html( '<div class="br-cta"><h2>' . esc_html( $h ) . '</h2><p>' . esc_html( $p ) . '</p><p><a class="br-btn" href="' . esc_url( $href ) . '">' . esc_html( $label ) . '</a></p></div>' );
	}

	private static function lead( string $t ): string {
		return self::p( $t, 'br-lead' );
	}

	/* ---------- Pages ---------- */

	private static function indoor( bool $linked ): array {
		$href = $linked ? home_url( '/plants/#indoor' ) : '';
		return array(
			self::plant_card( 'category-anthuriums.webp', 'Red anthurium flowers with glossy green leaves', 'Anthuriums', 'Glossy leaves and long-lasting blooms.', 'From €18', $href, $linked ? array() : array( 'Bright, indirect light', 'Water weekly' ) ),
			self::plant_card( 'category-cactus.webp', 'Small cacti and succulents in terracotta pots', 'Cacti & succulents', 'Low water, high style. Ideal for sunny desks.', 'From €9', $href, $linked ? array() : array( 'Full sun', 'Water every 2-3 weeks' ) ),
			self::plant_card( 'category-sunflowers.webp', 'Close-up of a soft yellow flower', 'Seasonal stems', 'Fresh-cut bunches every Friday, wrapped in paper.', 'From €14', $href, $linked ? array() : array( 'Cool spot, out of sun', 'Fresh water daily' ) ),
		);
	}

	public static function pages(): array {
		$ws    = Bloom_Workshops::all();
		$cards = array();
		foreach ( $ws as $w ) {
			$cards[] = self::workshop_card( $w );
		}
		$next = '';
		foreach ( array_slice( $ws, 0, 2 ) as $w ) {
			$next .= '<li><a href="' . esc_url( home_url( '/workshops/#' . $w['slug'] ) ) . '">' . esc_html( $w['title'] ) . '</a>, ' . esc_html( Bloom_Workshops::weekday_name( $w['weekday'] ) . ' ' . $w['time'] ) . '</li>';
		}

		$home = '<!-- wp:cover {"url":"' . esc_url( self::img( 'botany-flowers.webp' ) ) . '","dimRatio":50,"minHeight":520,"align":"full","className":"br-hero"} -->
<div class="wp-block-cover alignfull br-hero" style="min-height:520px"><span aria-hidden="true" class="wp-block-cover__background has-background-dim-50 has-background-dim"></span><img class="wp-block-cover__image-background" alt="" src="' . esc_url( self::img( 'botany-flowers.webp' ) ) . '" data-object-fit="cover" width="1200" height="800"/><div class="wp-block-cover__inner-container">
<!-- wp:heading {"level":1} --><h1 class="wp-block-heading">Plants that make a room breathe</h1><!-- /wp:heading -->
<!-- wp:paragraph {"className":"br-lead"} --><p class="br-lead">Small plant studio. We pot, deliver and teach you how to keep them alive.</p><!-- /wp:paragraph -->
<!-- wp:buttons --><div class="wp-block-buttons"><!-- wp:button --><div class="wp-block-button"><a class="wp-block-button__link wp-element-button" href="' . esc_url( home_url( '/plants/' ) ) . '">See the plants</a></div><!-- /wp:button --><!-- wp:button {"className":"is-style-outline br-ghost"} --><div class="wp-block-button is-style-outline br-ghost"><a class="wp-block-button__link wp-element-button" href="' . esc_url( home_url( '/workshops/' ) ) . '">Book a workshop</a></div><!-- /wp:button --></div><!-- /wp:buttons -->
</div></div>
<!-- /wp:cover -->
'
			. self::features(
				array(
					array( 'leaf', 'Local nurseries', 'Grown nearby, checked in the studio.' ),
					array( 'bike', '24h city delivery', 'By bike, inside the city.' ),
					array( 'card', 'Care card with every plant', 'Light, water and soil, written for your room.' ),
					array( 'people', 'Small-group workshops', 'Real soil, no experience needed.' ),
				),
				'Why Bloom & Root'
			)
			. self::html( '<div class="br-section"><div class="br-section__head"><h2>Shop by plant type</h2><a href="' . esc_url( home_url( '/plants/' ) ) . '">See all plants <span aria-hidden="true">&rarr;</span></a></div>' . self::grid( self::indoor( true ) ) . '</div>' )
			. self::html( '<div class="br-band"><div class="br-split"><img src="' . esc_url( self::img( 'grid-flower-1.webp' ) ) . '" alt="Red hibiscus flower against a dark background" width="800" height="600" loading="lazy" decoding="async"><div><h2>Workshops at the potting bench</h2><p>Small groups, real soil and plenty of time for questions. You take your plant home.</p><ul class="br-list">' . $next . '</ul><p class="br-actions"><a class="br-btn" href="' . esc_url( Bloom_Workshops::booking_url( 'repotting-basics' ) ) . '">Book a workshop</a> <a class="br-btn br-btn--outline" href="' . esc_url( home_url( '/workshops/' ) ) . '">All workshops</a></p></div></div></div>' )
			. self::html( '<div class="br-section"><h2>From the journal</h2></div>' )
			. "<!-- wp:shortcode -->\n[bloom_posts count=\"3\"]\n<!-- /wp:shortcode -->\n"
			. self::cta( 'Not sure what fits your room?', 'Tell us about your light and space and we will suggest a plant.', 'Send a message', home_url( '/contact/?type=message#enquiry' ) );

		$plants = self::lead( 'Grown by local nurseries, checked in the studio, delivered in the city within 24 hours.' )
			. self::h2( 'Indoor favourites', 'indoor' )
			. self::html( self::grid( self::indoor( false ) ) )
			. self::h2( 'Garden & balcony', 'garden' )
			. self::html(
				self::grid(
					array(
						self::plant_card( 'red-hibiscus-closeup.webp', 'Close-up of a large red hibiscus flower', 'Hibiscus', 'Big red flowers through summer.', '€22', '', array( 'Warm, sunny window', 'Keep soil moist' ) ),
						self::plant_card( 'delphinium-flowers.webp', 'Tall spikes of blue delphinium flowers', 'Delphinium', 'Tall blue spikes for gardens and balconies.', '€16', '', array( 'Full sun', 'Water twice a week' ) ),
						self::plant_card( 'campanula-alliariifolia-flower.webp', 'White bell-shaped bellflowers on a stem', 'Bellflower', 'Easy, hardy and kind to bees.', '€11', '', array( 'Sun or part shade', 'Water weekly' ) ),
					)
				)
			)
			. self::cta( 'Learn to keep them thriving', 'Our small-group workshops cover repotting, light and watering.', 'See workshops', home_url( '/workshops/' ) );

		$faq = array(
			array( 'Can I cancel?', 'Yes. Send us a message up to 24 hours before and we free your seat. Nothing is paid online.' ),
			array( 'Can children join?', 'Children from 10 are welcome with an adult who also books a seat.' ),
			array( 'Is the studio accessible?', 'The studio is on the ground floor with step-free access. Tell us about any access needs in the booking notes.' ),
			array( 'Can I book a seat as a gift?', 'Yes. Book in your name, add the guest\'s name in the notes, and we will expect them.' ),
		);
		$f = '';
		foreach ( $faq as $q ) {
			$f .= '<details><summary>' . esc_html( $q[0] ) . '</summary><p>' . esc_html( $q[1] ) . '</p></details>';
		}
		$workshops = self::lead( 'Small groups, real soil, no experience needed. Tools and soil included.' )
			. self::h2( 'This season\'s workshops' )
			. self::html( self::grid( $cards ) )
			. self::h2( 'What to expect' )
			. self::html( '<ul class="br-list"><li>Arrive 10 minutes early for a coffee.</li><li>Bring nothing: tools, pots and soil are ready.</li><li>Take your plant home with a care card.</li></ul>' )
			. self::h2( 'Questions' )
			. self::html( '<div class="br-faq">' . $f . '</div>' )
			. self::cta( 'Private group?', 'Team days and birthdays for up to 10 people. Tell us what you have in mind.', 'Send a message', home_url( '/contact/?type=message#enquiry' ) );

		$about = self::html( '<div class="br-split"><div><p>Bloom &amp; Root started as a market stall and is now a small studio with a workshop table and a delivery bike.</p><p>We sell fewer plants and spend more time on each one: the right pot, the right soil and a care card written for your room.</p></div><img src="' . esc_url( self::img( 'malibu-plantlife.webp' ) ) . '" alt="Shelves of potted plants in the studio" width="800" height="600" loading="lazy" decoding="async"></div>' )
			. self::h2( 'How we work' )
			. self::features(
				array(
					array( 'leaf', 'Fewer plants, more care', 'A short list we know well, from local nurseries.' ),
					array( 'card', 'A care card for every room', 'Light, water and soil notes for where the plant will live.' ),
					array( 'bike', 'Delivered by bike', 'Across the city within 24 hours.' ),
				)
			)
			. self::cta( 'Come and get your hands dirty', 'Join a small-group workshop at the potting bench.', 'Book a workshop', Bloom_Workshops::booking_url( 'repotting-basics' ) );

		$contact = self::lead( 'Book a workshop seat or send us a message. This is a demo studio: requests are saved and shown in wp-admin, but nobody replies.' )
			. '<!-- wp:columns {"align":"wide","className":"br-contact"} --><div class="wp-block-columns alignwide br-contact"><!-- wp:column {"width":"58.33%"} --><div class="wp-block-column" style="flex-basis:58.33%">
<!-- wp:shortcode -->
[bloom_contact]
<!-- /wp:shortcode -->
</div><!-- /wp:column --><!-- wp:column {"width":"41.67%"} --><div class="wp-block-column" style="flex-basis:41.67%">
' . self::html( '<aside class="br-aside" aria-labelledby="visit-title"><h2 id="visit-title">Visit the studio</h2><dl class="br-dl"><dt>Hours</dt><dd>Tuesday to Saturday, 10:00 to 18:00</dd><dt>Email</dt><dd>hello@bloomandroot.example</dd><dt>Area</dt><dd>City centre (demo)</dd></dl><img src="' . esc_url( self::img( 'northern-buttercups-flowers.webp' ) ) . '" alt="Yellow buttercup flowers in green grass" width="1200" height="600" loading="lazy" decoding="async" style="aspect-ratio:2/1;object-fit:cover"><p class="br-note">This is a demo site. Messages are stored for the demo and never answered as a real business.</p></aside>' ) . '</div><!-- /wp:column --></div><!-- /wp:columns -->';

		$privacy = self::p( 'Bloom & Root is a fictional business. This site is a demo for the Speed & Security Toolkit WordPress plugin.' )
			. self::h2( 'What the contact form stores' )
			. self::p( 'Your name, email, the optional phone number, your message or booking details and a one-way hash of your IP address (used only to stop spam). We do not store your IP address, browser details or where you came from.' )
			. self::h2( 'How long we keep it' )
			. self::p( 'Every enquiry is deleted automatically after 90 days. Nobody replies to messages as a real business, and no emails are sent to you.' )
			. self::h2( 'Cookies' )
			. self::p( 'The site sets no tracking or advertising cookies.' );

		return array(
			'home'      => array( 'Home', $home ),
			'plants'    => array( 'Plants', $plants ),
			'workshops' => array( 'Workshops', $workshops ),
			'about'     => array( 'About Bloom & Root', $about ),
			'contact'   => array( 'Contact & bookings', $contact ),
			'privacy'   => array( 'Privacy', $privacy ),
		);
	}

	/** Post copy: slug => [image, alt, paragraphs before h2, h2, paragraphs after]. */
	public static function posts(): array {
		return array(
			'five-plants-that-forgive-a-missed-watering' => array(
				'category-cactus.webp',
				'Small cacti and succulents in terracotta pots',
				array(
					'If you travel a lot or simply forget, start with plants that store water in their leaves, stems or roots. They would rather be dry for a week than wet for a day.',
					'Our short list: cacti, snake plants, ZZ plants, ponytail palms and jade. All five cope with a missed watering, and most cope with three.',
				),
				'When to water them',
				array(
					'Push a finger into the soil. Water only when it is dry two fingers deep, then water until it runs out of the bottom of the pot.',
					'Empty the saucer after ten minutes. Standing water is what kills these plants, not thirst.',
					'In winter, when growth slows, water about half as often.',
				),
			),
			'why-your-anthurium-stopped-flowering' => array(
				'category-anthuriums.webp',
				'Red anthurium flowers with glossy green leaves',
				array(
					'An anthurium that grows leaves but no flowers is usually telling you one thing: it needs more light.',
					'Move it closer to a bright window, out of direct midday sun. An east-facing sill is ideal.',
				),
				'Feeding and watering',
				array(
					'Feed lightly every two weeks in spring and summer with a flowering-plant fertiliser at half strength.',
					'Let the top few centimetres of soil dry between waterings. Soggy roots stop flowering just as fast as darkness does.',
					'Give it a few weeks. New flowers take time, and each one lasts for months.',
				),
			),
			'planting-a-balcony-for-bees' => array(
				'flower-meadow-square.webp',
				'Meadow of red and yellow wildflowers with a tree',
				array(
					'A balcony can feed bees from spring to autumn if you pick flowers that open at different times.',
					'Think in three waves: bellflower in spring, lavender in summer and asters in autumn.',
				),
				'What to skip',
				array(
					'Skip double-petal varieties. They look full, but bees cannot reach the pollen.',
					'Group plants of the same kind together so bees find them easily, and add a shallow dish of water with a few stones.',
					'No pesticides: even the gentle ones harm the visitors you are planting for.',
				),
			),
		);
	}

	private static function post_content( array $p ): string {
		$c = '<!-- wp:image {"sizeSlug":"large","className":"br-feature"} --><figure class="wp-block-image size-large br-feature"><img src="' . esc_url( self::img( $p[0] ) ) . '" alt="' . esc_attr( $p[1] ) . '" width="1200" height="675" style="aspect-ratio:16/9;object-fit:cover"/></figure><!-- /wp:image -->' . "\n";
		foreach ( $p[2] as $t ) {
			$c .= self::p( $t );
		}
		$c .= '<!-- wp:heading --><h2 class="wp-block-heading">' . esc_html( $p[3] ) . '</h2><!-- /wp:heading -->' . "\n";
		foreach ( $p[4] as $t ) {
			$c .= self::p( $t );
		}
		return $c;
	}

	/** SEO meta per slug: title, description, OG image name (assets/og/{name}.jpg; '' = default), OG alt. */
	public static function seo(): array {
		return array(
			'plants'    => array( 'Indoor & balcony plants | Bloom & Root (demo)', 'Anthuriums, cacti, seasonal stems and garden plants, checked in the studio and delivered across the city in 24 hours. Demo shop.', 'category-anthuriums', 'Red anthurium flowers with glossy green leaves' ),
			'workshops' => array( 'Plant workshops for beginners | Bloom & Root (demo)', 'Small-group repotting, balcony meadow and plant doctor workshops. No experience needed, tools and soil included. Book a seat online.', 'grid-flower-2', 'Black and white botanical photo of a thistle-like flower' ),
			'about'     => array( 'About our small plant studio | Bloom & Root (demo)', 'From market stall to plant studio: fewer plants, more care, a care card for every room and a delivery bike.', 'malibu-plantlife', 'Shelves of potted plants in the studio' ),
			'contact'   => array( 'Contact & workshop booking | Bloom & Root (demo)', 'Book a workshop seat or send us a question. Open Tuesday to Saturday, 10:00 to 18:00. Demo site: messages are stored, not answered.', '', '' ),
			'journal'   => array( 'Plant care journal | Bloom & Root (demo)', 'Short, practical plant care notes: watering, light, flowering and planting for bees.', 'botany-flowers-closeup', 'White peace lily flowers among green leaves' ),
			'privacy'   => array( 'Privacy | Bloom & Root (demo)', 'What the demo contact form stores and when it is deleted.', '', '' ),
			'five-plants-that-forgive-a-missed-watering' => array( 'Five plants that forgive a missed watering | Bloom & Root', 'Travel a lot or forget to water? Start with cacti, snake plants, ZZ plants, ponytail palms and jade. Here is when to water them.', 'category-cactus', 'Small cacti and succulents in terracotta pots' ),
			'why-your-anthurium-stopped-flowering' => array( 'Why your anthurium stopped flowering | Bloom & Root', 'It is usually light. Where to move your anthurium, how to feed it and how dry the soil should get between waterings.', 'category-anthuriums', 'Red anthurium flowers with glossy green leaves' ),
			'planting-a-balcony-for-bees' => array( 'Planting a balcony for bees | Bloom & Root', 'Pick flowers that open spring to autumn, skip double petals and give bees pollen they can reach. A simple balcony plan.', 'flower-meadow-square', 'Meadow of red and yellow wildflowers with a tree' ),
		);
	}

	/* ---------- Migration ---------- */

	/** True when nobody edited the post since the plugin wrote it. */
	public static function untouched( WP_Post $post ): bool {
		$hash = get_post_meta( $post->ID, '_br_seed_hash', true );
		if ( $hash ) {
			return hash_equals( $hash, md5( $post->post_content ) );
		}
		// Written by v1/v2 (no hash yet): unedited if never modified after insert.
		return $post->post_modified_gmt === $post->post_date_gmt;
	}

	private static function write( int $id, string $content, array $extra = array() ): void {
		wp_update_post( array_merge( array( 'ID' => $id, 'post_content' => wp_slash( $content ) ), $extra ) );
		clean_post_cache( $id );
		update_post_meta( $id, '_br_seed_hash', md5( (string) get_post_field( 'post_content', $id, 'raw' ) ) );
	}

	private static function seo_meta( int $id, string $slug ): void {
		$s = self::seo()[ $slug ] ?? null;
		if ( ! $s ) {
			return;
		}
		foreach ( array( '_br_seo_title' => $s[0], '_br_seo_desc' => $s[1], '_br_og' => $s[2], '_br_og_alt' => $s[3] ) as $k => $v ) {
			if ( '' === (string) get_post_meta( $id, $k, true ) ) {
				update_post_meta( $id, $k, $v );
			}
		}
	}

	public static function upgrade(): void {
		if ( (int) get_option( 'bloom_demo_version' ) >= self::VERSION || ! get_option( Bloom_Demo::FLAG ) ) {
			return;
		}
		update_option( 'bloom_demo_version', self::VERSION ); // Set first so a fatal mid-way never loops on every request.
		$kses = has_filter( 'content_save_pre', 'wp_filter_post_kses' );
		kses_remove_filters(); // Seeded markup contains inline SVG; written by the plugin, not a visitor.
		try {
			self::run_upgrade();
		} catch ( \Throwable $t ) {
			// Never white-screen the site over demo content: log and carry on with the old pages.
			error_log( 'Bloom demo upgrade failed: ' . $t->getMessage() ); // phpcs:ignore
		} finally {
			if ( $kses ) {
				kses_init_filters();
			}
		}
	}

	private static function run_upgrade(): void {

		foreach ( self::pages() as $slug => $page ) {
			$post = get_page_by_path( $slug );
			if ( ! $post ) {
				$id = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_name' => $slug, 'post_title' => $page[0], 'post_content' => wp_slash( $page[1] ) ) );
				if ( $id && ! is_wp_error( $id ) ) {
					clean_post_cache( $id );
					update_post_meta( $id, '_br_seed_hash', md5( (string) get_post_field( 'post_content', $id, 'raw' ) ) );
					self::seo_meta( $id, $slug );
				}
				continue;
			}
			if ( self::untouched( $post ) ) {
				self::write( $post->ID, $page[1], array( 'post_title' => $page[0] ) );
			}
			self::seo_meta( $post->ID, $slug );
		}
		$journal = get_page_by_path( 'journal' );
		if ( $journal ) {
			self::seo_meta( $journal->ID, 'journal' );
		}
		foreach ( self::posts() as $slug => $p ) {
			$post = get_page_by_path( $slug, OBJECT, 'post' );
			if ( ! $post ) {
				continue;
			}
			if ( self::untouched( $post ) ) {
				self::write( $post->ID, self::post_content( $p ), array( 'post_date' => $post->post_date, 'post_date_gmt' => $post->post_date_gmt ) );
			}
			self::seo_meta( $post->ID, $slug );
		}
		self::navigation();
		self::footer();
	}

	/** Main menu: same links plus the "Book a workshop" button. */
	private static function navigation(): void {
		$nav = get_posts( array( 'post_type' => 'wp_navigation', 'numberposts' => 1, 'post_status' => 'publish' ) );
		if ( ! $nav || ! self::untouched( $nav[0] ) ) {
			return;
		}
		$links = '';
		foreach ( array( 'plants' => 'Plants', 'workshops' => 'Workshops', 'journal' => 'Journal', 'about' => 'About', 'contact' => 'Contact' ) as $slug => $label ) {
			$p = get_page_by_path( $slug );
			if ( $p ) {
				$links .= '<!-- wp:navigation-link {"label":"' . esc_attr( $label ) . '","type":"page","id":' . (int) $p->ID . ',"url":"' . esc_url( get_permalink( $p ) ) . '","kind":"post-type"} /-->';
			}
		}
		$links .= '<!-- wp:navigation-link {"label":"Book a workshop","url":"' . esc_url( home_url( '/contact/?type=booking#enquiry' ) ) . '","kind":"custom","className":"br-nav-cta"} /-->';
		self::write( $nav[0]->ID, $links );
	}

	/** Footer v3: v2 footer plus Privacy and Sitemap links. */
	private static function footer(): void {
		if ( 'twentytwentyfive' !== get_stylesheet() ) {
			return;
		}
		$existing = get_posts( array( 'post_type' => 'wp_template_part', 'name' => 'footer', 'numberposts' => 1, 'post_status' => 'any', 'tax_query' => array( array( 'taxonomy' => 'wp_theme', 'field' => 'name', 'terms' => 'twentytwentyfive' ) ) ) ); // phpcs:ignore
		if ( ! $existing || ! self::untouched( $existing[0] ) ) {
			return;
		}
		$link    = static function ( string $slug, string $label ): string {
			$page = get_page_by_path( $slug );
			$url  = $page ? get_permalink( $page ) : home_url( '/' . $slug . '/' );
			return '<!-- wp:paragraph --><p><a href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a></p><!-- /wp:paragraph -->';
		};
		$col     = static fn( string $inner ) => '<!-- wp:column --><div class="wp-block-column">' . $inner . '</div><!-- /wp:column -->';
		$h3      = static fn( string $t ) => '<!-- wp:heading {"level":3,"fontSize":"medium"} --><h3 class="wp-block-heading has-medium-font-size">' . $t . '</h3><!-- /wp:heading -->';
		$content = '<!-- wp:group {"className":"br-footer","style":{"spacing":{"padding":{"top":"var:preset|spacing|60","bottom":"var:preset|spacing|50"}}},"layout":{"type":"constrained"}} -->
<div class="wp-block-group br-footer" style="padding-top:var(--wp--preset--spacing--60);padding-bottom:var(--wp--preset--spacing--50)">
<!-- wp:columns {"align":"wide"} --><div class="wp-block-columns alignwide">'
			. $col( '<!-- wp:site-title {"level":0} /--><!-- wp:site-tagline /-->' )
			. $col( $h3( 'Shop' ) . $link( 'plants', 'Plants' ) . $link( 'workshops', 'Workshops' ) )
			. $col( $h3( 'Studio' ) . $link( 'about', 'About' ) . $link( 'journal', 'Journal' ) . $link( 'contact', 'Contact' ) )
			. $col( $h3( 'Visit' ) . '<!-- wp:paragraph --><p>Tuesday to Saturday<br>10:00 to 18:00</p><!-- /wp:paragraph -->' . $link( 'privacy', 'Privacy' ) . '<!-- wp:paragraph --><p><a href="' . esc_url( home_url( '/wp-sitemap.xml' ) ) . '">Sitemap</a></p><!-- /wp:paragraph -->' )
			. '</div><!-- /wp:columns -->
<!-- wp:separator {"align":"wide","className":"is-style-wide"} --><hr class="wp-block-separator alignwide has-alpha-channel-opacity is-style-wide"/><!-- /wp:separator -->
<!-- wp:paragraph {"align":"left","fontSize":"small"} --><p class="has-text-align-left has-small-font-size">Bloom &amp; Root is a fictional business. Demo site for the <a href="https://github.com/Ahmed-Aladdin-Khidr/wp-speed-security">Speed &amp; Security Toolkit</a> WordPress plugin.</p><!-- /wp:paragraph -->
</div><!-- /wp:group -->';
		self::write( $existing[0]->ID, $content );
	}
}
