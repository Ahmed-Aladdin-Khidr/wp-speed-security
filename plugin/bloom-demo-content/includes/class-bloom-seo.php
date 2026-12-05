<?php
defined( 'ABSPATH' ) || exit;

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
		add_filter( 'pre_get_document_title', static fn( $t ) => is_admin() ? $t : ( self::full_title( "" ) ?: $t ), 20 );
		add_filter( 'robots_txt', array( __CLASS__, 'robots_txt' ), 10, 2 );
		add_filter( 'wp_robots', array( __CLASS__, 'robots' ), 20 );
		add_filter( 'wp_sitemaps_add_provider', static fn( $p, $name ) => 'users' === $name ? false : $p, 10, 2 );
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

	/** Page whose SEO meta applies: the queried page/post, or the posts page on the journal. */
	private static function current_id(): int {
		if ( is_home() && ! is_front_page() ) {
			return (int) get_option( 'page_for_posts' );
		}
		return is_singular() ? (int) get_queried_object_id() : 0;
	}

	private static function seo( string $key ): string {
		$id = self::current_id();
		return $id ? (string) get_post_meta( $id, $key, true ) : '';
	}

	public static function full_title( string $title ): string {
		if ( is_front_page() ) {
			return self::TITLE;
		}
		if ( is_404() || is_search() || is_paged() ) {
			return $title;
		}
		$t = self::seo( '_br_seo_title' );
		return '' !== $t ? $t : $title;
	}

	public static function title( array $parts ): array {
		if ( is_front_page() ) {
			$parts['title'] = self::TITLE;
			unset( $parts['tagline'] );
		}
		return $parts;
	}

	private static function description(): string {
		if ( is_front_page() ) {
			return self::DESC;
		}
		$d = self::seo( '_br_seo_desc' );
		if ( '' !== $d ) {
			return $d;
		}
		if ( is_singular() ) {
			$post = get_queried_object();
			$text = has_excerpt( $post ) ? get_the_excerpt( $post ) : wp_strip_all_tags( str_replace( '<', ' <', strip_shortcodes( (string) $post->post_content ) ) );
			$text = trim( preg_replace( '/\s+/', ' ', $text ) );
			if ( $text ) {
				return wp_html_excerpt( $text, 155, '...' );
			}
		}
		return self::DESC;
	}

	private static function url(): string {
		if ( is_front_page() ) {
			return home_url( '/' );
		}
		if ( is_singular() ) {
			return (string) get_permalink();
		}
		if ( is_home() || is_archive() ) {
			return get_pagenum_link( max( 1, (int) get_query_var( 'paged' ) ) );
		}
		$path = (string) strtok( (string) ( $_SERVER['REQUEST_URI'] ?? '/' ), '?' ); // Strip tracking params.
		return home_url( $path );
	}

	/** [url, alt] of the OG image: per page from assets/og/, default otherwise. */
	private static function image(): array {
		$name = is_front_page() ? '' : preg_replace( '/[^a-z0-9-]/', '', self::seo( '_br_og' ) );
		if ( $name && file_exists( dirname( BLOOM_DEMO_FILE ) . '/assets/og/' . $name . '.jpg' ) ) {
			return array( plugins_url( 'assets/og/' . $name . '.jpg', BLOOM_DEMO_FILE ), self::seo( '_br_og_alt' ) );
		}
		return array( plugins_url( 'assets/og-image.jpg', BLOOM_DEMO_FILE ), 'Speed & Security Toolkit: Lighthouse 98, 5 of 5 security headers' );
	}

	public static function meta(): void {
		$title = self::full_title( wp_get_document_title() );
		$url   = self::url();
		$img   = self::image();
		$desc  = self::description();
		$tags  = array(
			array( 'name', 'description', $desc ),
			array( 'property', 'og:locale', 'en_GB' ),
			array( 'property', 'og:type', is_single() ? 'article' : 'website' ),
			array( 'property', 'og:site_name', 'Bloom & Root (demo)' ),
			array( 'property', 'og:title', $title ),
			array( 'property', 'og:description', $desc ),
			array( 'property', 'og:url', $url ),
			array( 'property', 'og:image', $img[0] ),
			array( 'property', 'og:image:type', 'image/jpeg' ),
			array( 'property', 'og:image:width', '1200' ),
			array( 'property', 'og:image:height', '627' ),
			array( 'property', 'og:image:alt', $img[1] ),
		);
		if ( is_single() ) {
			$tags[] = array( 'property', 'article:published_time', get_the_date( 'c' ) );
			$tags[] = array( 'property', 'article:modified_time', get_the_modified_date( 'c' ) );
		}
		$tags = array_merge(
			$tags,
			array(
				array( 'name', 'twitter:card', 'summary_large_image' ),
				array( 'name', 'twitter:title', $title ),
				array( 'name', 'twitter:description', $desc ),
				array( 'name', 'twitter:image', $img[0] ),
			)
		);
		foreach ( $tags as $t ) {
			printf( "<meta %s=\"%s\" content=\"%s\" />\n", $t[0], esc_attr( $t[1] ), esc_attr( $t[2] ) );
		}
		if ( ! is_singular() && ! is_404() ) {
			printf( "<link rel=\"canonical\" href=\"%s\" />\n", esc_url( $url ) );
		}
		self::json_ld( $title, $desc, $url, $img[0] );
	}

	/** One JSON-LD @graph per page. */
	private static function json_ld( string $title, string $desc, string $url, string $img ): void {
		if ( is_404() || is_search() ) {
			return;
		}
		$home   = home_url( '/' );
		$studio = array(
			'@type'                     => array( 'Store', 'LocalBusiness' ),
			'@id'                       => $home . '#studio',
			'name'                      => 'Bloom & Root (fictional demo)',
			'description'               => 'Fictional plant studio used as a demo site for the Speed & Security Toolkit WordPress plugin. Not a real business.',
			'url'                       => $home,
			'image'                     => plugins_url( 'assets/og-image.jpg', BLOOM_DEMO_FILE ),
			'logo'                      => plugins_url( 'assets/og-image.jpg', BLOOM_DEMO_FILE ),
			'email'                     => 'hello@bloomandroot.example',
			'openingHoursSpecification' => array(
				'@type'     => 'OpeningHoursSpecification',
				'dayOfWeek' => array( 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday' ),
				'opens'     => '10:00',
				'closes'    => '18:00',
			),
		);
		$graph = array(
			$studio,
			array(
				'@type'      => 'WebSite',
				'@id'        => $home . '#website',
				'name'       => 'Bloom & Root (demo)',
				'url'        => $home,
				'publisher'  => array( '@id' => $home . '#studio' ),
				'inLanguage' => 'en-GB',
			),
		);
		$crumbs = class_exists( 'Bloom_Front' ) ? Bloom_Front::crumbs() : array();
		$page   = array(
			'@type'      => is_page( 'contact' ) ? 'ContactPage' : ( is_home() ? array( 'CollectionPage', 'Blog' ) : 'WebPage' ),
			'@id'        => $url . '#webpage',
			'url'        => $url,
			'name'       => $title,
			'description'=> $desc,
			'isPartOf'   => array( '@id' => $home . '#website' ),
			'inLanguage' => 'en-GB',
		);
		if ( $crumbs ) {
			$items = array();
			foreach ( $crumbs as $i => $c ) {
				$items[] = array( '@type' => 'ListItem', 'position' => $i + 1, 'name' => $c[0], 'item' => $c[1] ? $c[1] : $url );
			}
			$graph[]          = array( '@type' => 'BreadcrumbList', '@id' => $url . '#breadcrumb', 'itemListElement' => $items );
			$page['breadcrumb'] = array( '@id' => $url . '#breadcrumb' );
		}
		$graph[] = $page;
		if ( is_page( 'workshops' ) && class_exists( 'Bloom_Workshops' ) ) {
			foreach ( Bloom_Workshops::all() as $slug => $w ) {
				$date  = Bloom_Workshops::dates( $slug, 1 )[0];
				$start = Bloom_Workshops::start( $slug, $date );
				$graph[] = array(
					'@type'                   => 'Event',
					'name'                    => $w['title'] . ' (fictional demo workshop)',
					'description'             => $w['summary'],
					'startDate'               => $start->format( 'c' ),
					'endDate'                 => $start->modify( '+' . $w['duration_min'] . ' minutes' )->format( 'c' ),
					'eventStatus'             => 'https://schema.org/EventScheduled',
					'eventAttendanceMode'     => 'https://schema.org/OfflineEventAttendanceMode',
					'location'                => array( '@type' => 'Place', 'name' => 'Bloom & Root studio (fictional)' ),
					'organizer'               => array( '@id' => $home . '#studio' ),
					'image'                   => Bloom_Content::img( $w['image'] ),
					'maximumAttendeeCapacity' => $w['seats_max'],
					'offers'                  => array(
						'@type'         => 'Offer',
						'price'         => (string) $w['price_eur'],
						'priceCurrency' => 'EUR',
						'availability'  => 'https://schema.org/InStock',
						'url'           => Bloom_Workshops::booking_url( $slug ),
						'validFrom'     => wp_date( 'c' ),
					),
				);
			}
		}
		if ( is_singular( 'post' ) ) {
			$p       = get_queried_object();
			$graph[] = array(
				'@type'            => 'BlogPosting',
				'headline'         => get_the_title( $p ),
				'description'      => $desc,
				'image'            => $img,
				'datePublished'    => get_the_date( 'c', $p ),
				'dateModified'     => get_the_modified_date( 'c', $p ),
				'author'           => array( '@id' => $home . '#studio' ),
				'publisher'        => array( '@id' => $home . '#studio' ),
				'mainEntityOfPage' => array( '@id' => $url . '#webpage' ),
				'wordCount'        => str_word_count( wp_strip_all_tags( $p->post_content ) ),
				'inLanguage'       => 'en-GB',
			);
		}
		echo '<script type="application/ld+json">' . wp_json_encode( array( '@context' => 'https://schema.org', '@graph' => $graph ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG ) . "</script>\n";
	}

	public static function robots_txt( string $out, $public ): string {
		$out  = "User-agent: *\nDisallow: /wp-admin/\nAllow: /wp-admin/admin-ajax.php\n";
		$out .= "\nSitemap: " . home_url( '/wp-sitemap.xml' ) . "\n";
		return $out;
	}

	/** Never index the local copy or contact result URLs. */
	public static function robots( array $r ): array {
		if ( ! self::live() || isset( $_GET['enquiry'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			$r['noindex'] = true;
			$r['follow']  = true;
			unset( $r['max-image-preview'] );
		}
		return $r;
	}
}

Bloom_Seo::init();
