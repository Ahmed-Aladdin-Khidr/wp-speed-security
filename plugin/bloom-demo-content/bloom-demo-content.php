<?php
/**
 * Plugin Name: Bloom & Root Demo Content
 * Description: Creates the pages, posts and menu of a fictional plant studio, so the demo site looks like a real small-business site. Uses the images bundled with Twenty Twenty-Five.
 * Version: 0.3.0
 * Requires at least: 6.4
 * Requires PHP: 8.1
 * Author: Ahmed Aladdin
 * License: GPL-2.0-or-later
 */

defined( 'ABSPATH' ) || exit;

final class Bloom_Demo {
	const FLAG = 'bloom_demo_seeded';

	private static function img( string $file ): string {
		return esc_url( get_theme_root_uri() . '/twentytwentyfive/assets/images/' . $file );
	}

	private static function cover( string $file, string $title, string $text, string $cta, string $href ): string {
		$src = self::img( $file );
		return '<!-- wp:cover {"url":"' . $src . '","dimRatio":40,"minHeight":560,"align":"full"} -->
<div class="wp-block-cover alignfull" style="min-height:560px"><span aria-hidden="true" class="wp-block-cover__background has-background-dim-40 has-background-dim"></span><img class="wp-block-cover__image-background" alt="" src="' . $src . '" data-object-fit="cover" width="1200" height="800"/><div class="wp-block-cover__inner-container">
<!-- wp:heading {"level":1,"fontSize":"xx-large"} --><h1 class="wp-block-heading has-xx-large-font-size">' . esc_html( $title ) . '</h1><!-- /wp:heading -->
<!-- wp:paragraph {"fontSize":"large"} --><p class="has-large-font-size">' . esc_html( $text ) . '</p><!-- /wp:paragraph -->
<!-- wp:buttons --><div class="wp-block-buttons"><!-- wp:button --><div class="wp-block-button"><a class="wp-block-button__link wp-element-button" href="' . esc_url( $href ) . '">' . esc_html( $cta ) . '</a></div><!-- /wp:button --></div><!-- /wp:buttons -->
</div></div>
<!-- /wp:cover -->';
	}

	private static function card( string $file, string $title, string $text, string $price = '' ): string {
		$p = $price ? '<!-- wp:paragraph {"fontSize":"medium"} --><p class="has-medium-font-size"><strong>' . esc_html( $price ) . '</strong></p><!-- /wp:paragraph -->' : '';
		return '<!-- wp:column --><div class="wp-block-column">
<!-- wp:image {"sizeSlug":"large","aspectRatio":"1","scale":"cover"} --><figure class="wp-block-image size-large"><img src="' . self::img( $file ) . '" alt="' . esc_attr( $title ) . '" width="600" height="600" style="aspect-ratio:1;object-fit:cover"/></figure><!-- /wp:image -->
<!-- wp:heading {"level":3} --><h3 class="wp-block-heading">' . esc_html( $title ) . '</h3><!-- /wp:heading -->
<!-- wp:paragraph --><p>' . esc_html( $text ) . '</p><!-- /wp:paragraph -->' . $p . '
</div><!-- /wp:column -->';
	}

	private static function columns( array $cards ): string {
		return '<!-- wp:columns {"align":"wide"} --><div class="wp-block-columns alignwide">' . implode( "\n", $cards ) . '</div><!-- /wp:columns -->';
	}

	private static function h2( string $t ): string {
		return '<!-- wp:heading {"align":"wide"} --><h2 class="wp-block-heading alignwide">' . esc_html( $t ) . '</h2><!-- /wp:heading -->';
	}

	private static function p( string $t ): string {
		return '<!-- wp:paragraph --><p>' . esc_html( $t ) . '</p><!-- /wp:paragraph -->';
	}

	private static function spacer(): string {
		return '<!-- wp:spacer {"height":"48px"} --><div style="height:48px" aria-hidden="true" class="wp-block-spacer"></div><!-- /wp:spacer -->';
	}

	public static function pages(): array {
		$plants = array(
			self::card( 'category-anthuriums.webp', 'Anthuriums', 'Glossy leaves, long-lasting blooms. Bright, indirect light.', 'From 18 EUR' ),
			self::card( 'category-cactus.webp', 'Cacti & succulents', 'Low water, high style. Ideal for sunny desks.', 'From 9 EUR' ),
			self::card( 'category-sunflowers.webp', 'Seasonal stems', 'Fresh-cut bunches every Friday, wrapped in paper.', 'From 14 EUR' ),
		);
		return array(
			'home'      => array(
				'Home',
				self::cover( 'botany-flowers.webp', 'Plants that make a room breathe', 'Bloom & Root is a small plant studio. We pot, deliver and teach you how to keep them alive.', 'See the plants', '/plants/' )
				. self::spacer() . self::h2( 'This week in the studio' ) . self::columns( $plants )
				. self::spacer() . self::columns(
					array(
						'<!-- wp:column --><div class="wp-block-column">' . self::h2( 'Repotting workshops' ) . self::p( 'Bring a tired plant, leave with a happy one. Saturday mornings, 6 people, soil and coffee included.' ) . '<!-- wp:buttons --><div class="wp-block-buttons"><!-- wp:button {"className":"is-style-outline"} --><div class="wp-block-button is-style-outline"><a class="wp-block-button__link wp-element-button" href="/workshops/">Book a seat</a></div><!-- /wp:button --></div><!-- /wp:buttons --></div><!-- /wp:column -->',
						'<!-- wp:column --><div class="wp-block-column"><!-- wp:image {"sizeSlug":"large"} --><figure class="wp-block-image size-large"><img src="' . self::img( 'grid-flower-1.webp' ) . '" alt="Potting bench with fresh plants" width="800" height="600" loading="lazy"/></figure><!-- /wp:image --></div><!-- /wp:column -->',
					)
				),
			),
			'plants'    => array( 'Plants', self::p( 'Every plant is grown by local nurseries and checked in the studio before it goes out. Delivery inside the city in 24 hours.' ) . self::columns( $plants ) . self::columns( array( self::card( 'red-hibiscus-closeup.webp', 'Hibiscus', 'Big red flowers through summer. Loves a warm window.', '22 EUR' ), self::card( 'delphinium-flowers.webp', 'Delphinium', 'Tall blue spikes for gardens and balconies.', '16 EUR' ), self::card( 'campanula-alliariifolia-flower.webp', 'Bellflower', 'Easy, hardy and kind to bees.', '11 EUR' ) ) ) ),
			'workshops' => array( 'Workshops', self::p( 'Small groups, real soil, no experience needed.' ) . self::columns( array( self::card( 'grid-flower-2.webp', 'Repotting basics', 'Saturdays 10:00. Pick a pot, learn roots, drainage and soil mixes.', '35 EUR' ), self::card( 'flower-meadow-square.webp', 'Balcony meadow', 'Plan a pollinator-friendly balcony for your light and space.', '40 EUR' ), self::card( 'botany-flowers-closeup.webp', 'Plant doctor hour', 'Bring a sick plant. We find the cause together.', 'Free' ) ) ) ),
			'about'     => array( 'About', self::columns( array( '<!-- wp:column --><div class="wp-block-column">' . self::p( 'Bloom & Root started as a market stall and is now a small studio with a workshop table and a delivery bike.' ) . self::p( 'We sell fewer plants and spend more time on each one: the right pot, the right soil and a care card written for your room.' ) . '</div><!-- /wp:column -->', '<!-- wp:column --><div class="wp-block-column"><!-- wp:image --><figure class="wp-block-image"><img src="' . self::img( 'malibu-plantlife.webp' ) . '" alt="Plants on the studio shelves" width="800" height="600" loading="lazy"/></figure><!-- /wp:image --></div><!-- /wp:column -->' ) ) ),
			'contact'   => array( 'Contact', self::p( 'Studio open Tuesday to Saturday, 10:00 to 18:00.' ) . self::p( 'hello@bloomandroot.example · +00 000 000 000' ) . '<!-- wp:image --><figure class="wp-block-image"><img src="' . self::img( 'location.webp' ) . '" alt="Studio location" width="1200" height="600" loading="lazy"/></figure><!-- /wp:image -->' ),
		);
	}

	public static function posts(): array {
		return array(
			array( 'Five plants that forgive a missed watering', 'cactus', 'category-cactus.webp', 'If you travel or forget, start with plants that store water: cacti, snake plants, ZZ plants, ponytail palms and jade. Water when the soil is dry two fingers deep.' ),
			array( 'Why your anthurium stopped flowering', 'care', 'category-anthuriums.webp', 'Usually light. Move it closer to a bright window without direct midday sun, feed lightly in spring and summer, and let the top soil dry between waterings.' ),
			array( 'Planting a balcony for bees', 'garden', 'flower-meadow-square.webp', 'Mix flowers that open at different times: bellflower in spring, lavender in summer, asters in autumn. Skip double-petal varieties; bees cannot reach the pollen.' ),
		);
	}

	public static function seed(): void {
		if ( get_option( self::FLAG ) ) {
			return;
		}
		$ids = array();
		foreach ( self::pages() as $slug => $page ) {
			$existing = get_page_by_path( $slug );
			$ids[ $slug ] = $existing ? $existing->ID : wp_insert_post(
				array(
					'post_type'    => 'page',
					'post_status'  => 'publish',
					'post_name'    => $slug,
					'post_title'   => $page[0],
					'post_content' => $page[1],
				)
			);
		}
		foreach ( self::posts() as $i => $post ) {
			$cat = wp_create_category( ucfirst( $post[1] ) );
			wp_insert_post(
				array(
					'post_status'   => 'publish',
					'post_title'    => $post[0],
					'post_date'     => gmdate( 'Y-m-d H:i:s', time() - ( $i + 1 ) * 3 * DAY_IN_SECONDS ),
					'post_category' => array( $cat ),
					'post_content'  => '<!-- wp:image --><figure class="wp-block-image"><img src="' . self::img( $post[2] ) . '" alt="" width="1200" height="800"/></figure><!-- /wp:image -->' . self::p( $post[3] ),
				)
			);
		}
		$journal = get_page_by_path( 'journal' );
		$ids['journal'] = $journal ? $journal->ID : wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_name' => 'journal', 'post_title' => 'Journal' ) );

		update_post_meta( $ids['home'], '_wp_page_template', 'page-no-title' );
		update_option( 'show_on_front', 'page' );
		update_option( 'page_on_front', $ids['home'] );
		update_option( 'page_for_posts', $ids['journal'] );
		update_option( 'blogname', 'Bloom & Root' );
		update_option( 'blogdescription', 'Plant studio, delivery and workshops' );

		// Block-theme navigation in a fixed order.
		$links = '';
		foreach ( array( 'plants', 'workshops', 'journal', 'about', 'contact' ) as $slug ) {
			$links .= '<!-- wp:navigation-link {"label":"' . esc_attr( get_the_title( $ids[ $slug ] ) ) . '","type":"page","id":' . (int) $ids[ $slug ] . ',"url":"' . esc_url( get_permalink( $ids[ $slug ] ) ) . '","kind":"post-type"} /-->';
		}
		$nav = get_posts( array( 'post_type' => 'wp_navigation', 'numberposts' => 1, 'post_status' => 'publish' ) );
		$data = array( 'post_type' => 'wp_navigation', 'post_status' => 'publish', 'post_title' => 'Main', 'post_content' => $links );
		if ( $nav ) {
			$data['ID'] = $nav[0]->ID;
			wp_update_post( $data );
		} else {
			wp_insert_post( $data );
		}

		$hello = get_page_by_path( 'hello-world', OBJECT, 'post' );
		if ( $hello ) {
			wp_trash_post( $hello->ID );
		}
		$sample = get_page_by_path( 'sample-page' );
		if ( $sample ) {
			wp_trash_post( $sample->ID );
		}
		update_option( self::FLAG, 1 );
	}

	/** Version 2: replace the theme's sample footer links with the studio's own footer. */
	public static function footer(): void {
		if ( (int) get_option( 'bloom_demo_version' ) >= 2 || 'twentytwentyfive' !== get_stylesheet() ) {
			return;
		}
		$link = static function ( string $slug, string $label ): string {
			$page = get_page_by_path( $slug );
			$url  = $page ? get_permalink( $page ) : home_url( '/' . $slug . '/' );
			return '<!-- wp:paragraph --><p><a href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a></p><!-- /wp:paragraph -->';
		};
		$col = static fn( string $inner ) => '<!-- wp:column --><div class="wp-block-column">' . $inner . '</div><!-- /wp:column -->';
		$content = '<!-- wp:group {"style":{"spacing":{"padding":{"top":"var:preset|spacing|60","bottom":"var:preset|spacing|50"}}},"layout":{"type":"constrained"}} -->
<div class="wp-block-group" style="padding-top:var(--wp--preset--spacing--60);padding-bottom:var(--wp--preset--spacing--50)">
<!-- wp:columns {"align":"wide"} --><div class="wp-block-columns alignwide">'
			. $col( '<!-- wp:site-title {"level":2} /--><!-- wp:site-tagline /-->' )
			. $col( '<!-- wp:heading {"level":3,"fontSize":"medium"} --><h3 class="wp-block-heading has-medium-font-size">Shop</h3><!-- /wp:heading -->' . $link( 'plants', 'Plants' ) . $link( 'workshops', 'Workshops' ) )
			. $col( '<!-- wp:heading {"level":3,"fontSize":"medium"} --><h3 class="wp-block-heading has-medium-font-size">Studio</h3><!-- /wp:heading -->' . $link( 'about', 'About' ) . $link( 'journal', 'Journal' ) . $link( 'contact', 'Contact' ) )
			. $col( '<!-- wp:heading {"level":3,"fontSize":"medium"} --><h3 class="wp-block-heading has-medium-font-size">Visit</h3><!-- /wp:heading --><!-- wp:paragraph --><p>Tuesday to Saturday<br>10:00 to 18:00</p><!-- /wp:paragraph -->' )
			. '</div><!-- /wp:columns -->
<!-- wp:separator {"align":"wide","className":"is-style-wide"} --><hr class="wp-block-separator alignwide has-alpha-channel-opacity is-style-wide"/><!-- /wp:separator -->
<!-- wp:paragraph {"align":"left","fontSize":"small"} --><p class="has-text-align-left has-small-font-size">Bloom &amp; Root is a fictional business. Demo site for the <a href="https://github.com/Ahmed-Aladdin-Khidr/wp-speed-security">Speed &amp; Security Toolkit</a> WordPress plugin.</p><!-- /wp:paragraph -->
</div><!-- /wp:group -->';

		$existing = get_posts( array( 'post_type' => 'wp_template_part', 'name' => 'footer', 'numberposts' => 1, 'post_status' => 'any', 'tax_query' => array( array( 'taxonomy' => 'wp_theme', 'field' => 'name', 'terms' => 'twentytwentyfive' ) ) ) ); // phpcs:ignore
		$data = array( 'post_type' => 'wp_template_part', 'post_status' => 'publish', 'post_name' => 'footer', 'post_title' => 'Footer', 'post_content' => $content );
		if ( $existing ) {
			$data['ID'] = $existing[0]->ID;
			$id         = wp_update_post( $data );
		} else {
			$id = wp_insert_post( $data );
		}
		if ( $id && ! is_wp_error( $id ) ) {
			wp_set_object_terms( $id, 'twentytwentyfive', 'wp_theme' );
			wp_set_object_terms( $id, 'footer', 'wp_template_part_area' );
		}
		update_option( 'bloom_demo_version', 2 );
	}
}

add_action( 'init', array( 'Bloom_Demo', 'footer' ), 20 );

/** Search and link-preview metadata (Open Graph, Twitter card, canonical). */
final class Bloom_Seo {
	const HOST  = 'bloom.aladdinpop.com';
	const TITLE = 'Speed & Security Toolkit for WordPress: live demo';
	const DESC  = 'An open-source WordPress plugin with safe speed switches, security headers, login limits and an activity log. See it running on Bloom & Root, a demo plant studio site.';

	public static function init(): void {
		add_action( 'template_redirect', array( __CLASS__, 'force_https' ), 1 );
		add_filter( 'option_home', array( __CLASS__, 'https_url' ) );
		add_filter( 'option_siteurl', array( __CLASS__, 'https_url' ) );
		add_filter( 'document_title_parts', array( __CLASS__, 'title' ) );
		add_action( 'wp_head', array( __CLASS__, 'meta' ), 1 );
	}

	private static function live(): bool {
		return self::HOST === strtolower( (string) ( $_SERVER['HTTP_HOST'] ?? '' ) );
	}

	/** On the live host every URL WordPress prints is https. */
	public static function https_url( $url ) {
		return self::live() ? preg_replace( '#^http://#i', 'https://', (string) $url ) : $url;
	}

	/** Plain-HTTP visitors on the live host get a permanent redirect to https. */
	public static function force_https(): void {
		if ( self::live() && ! is_ssl() ) {
			wp_safe_redirect( 'https://' . self::HOST . ( $_SERVER['REQUEST_URI'] ?? '/' ), 301 );
			exit;
		}
	}

	public static function title( array $parts ): array {
		if ( is_front_page() ) {
			$parts['title'] = self::TITLE;
			unset( $parts['tagline'] );
		}
		return $parts;
	}

	private static function description(): string {
		if ( is_singular() && ! is_front_page() ) {
			$post = get_queried_object();
			$text = has_excerpt( $post ) ? get_the_excerpt( $post ) : wp_strip_all_tags( str_replace( "<", " <", strip_shortcodes( (string) $post->post_content ) ) );
			$text = trim( preg_replace( '/\s+/', ' ', $text ) );
			if ( $text ) {
				return wp_html_excerpt( $text, 155, '...' );
			}
		}
		return self::DESC;
	}

	public static function meta(): void {
		$front = is_front_page();
		$title = $front ? self::TITLE : wp_get_document_title();
		$url   = $front ? home_url( '/' ) : ( is_singular() ? (string) get_permalink() : home_url( add_query_arg( array() ) ) );
		$img   = plugins_url( 'assets/og-image.jpg', __FILE__ );
		$tags  = array(
			array( 'name', 'description', self::description() ),
			array( 'property', 'og:type', is_single() ? 'article' : 'website' ),
			array( 'property', 'og:site_name', 'Bloom & Root (demo)' ),
			array( 'property', 'og:title', $title ),
			array( 'property', 'og:description', self::description() ),
			array( 'property', 'og:url', $url ),
			array( 'property', 'og:image', $img ),
			array( 'property', 'og:image:width', '1200' ),
			array( 'property', 'og:image:height', '627' ),
			array( 'property', 'og:image:alt', 'Speed & Security Toolkit: Lighthouse 98, 5 of 5 security headers' ),
			array( 'name', 'twitter:card', 'summary_large_image' ),
			array( 'name', 'twitter:title', $title ),
			array( 'name', 'twitter:description', self::description() ),
			array( 'name', 'twitter:image', $img ),
		);
		foreach ( $tags as $t ) {
			printf( "<meta %s=\"%s\" content=\"%s\" />\n", $t[0], esc_attr( $t[1] ), esc_attr( $t[2] ) );
		}
		if ( ! is_singular() ) {
			printf( "<link rel=\"canonical\" href=\"%s\" />\n", esc_url( $url ) );
		}
	}
}

Bloom_Seo::init();


register_activation_hook( __FILE__, static function () {
	global $wp_rewrite;
	$wp_rewrite->set_permalink_structure( '/%postname%/' );
	Bloom_Demo::seed();
	flush_rewrite_rules();
} );
