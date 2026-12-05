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
		$img   = plugins_url( 'assets/og-image.jpg', BLOOM_DEMO_FILE );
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
