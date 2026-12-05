<?php
/**
 * Front end: en-GB, stylesheet, breadcrumbs, journal heading and cards, post meta and related posts, 404 links.
 */

defined( 'ABSPATH' ) || exit;

final class Bloom_Front {
	public static function init(): void {
		add_filter( 'locale', array( __CLASS__, 'locale' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_filter( 'render_block', array( __CLASS__, 'render_block' ), 10, 2 );
		add_shortcode( 'bloom_posts', array( __CLASS__, 'posts_shortcode' ) );
		add_filter( 'the_content', array( __CLASS__, 'post_extras' ), 20 );
	}

	/** en-GB on the front end only (no language pack needed for English). */
	public static function locale( $locale ) {
		if ( is_admin() || wp_doing_ajax() || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
			return $locale;
		}
		return 'en_GB';
	}

	public static function assets(): void {
		$ver = BLOOM_DEMO_VERSION;
		wp_enqueue_style( 'bloom', plugins_url( 'assets/bloom.css', BLOOM_DEMO_FILE ), array(), $ver );
		$font = get_theme_root_uri() . '/twentytwentyfive/assets/fonts/literata/Literata72pt-SemiBold.woff2';
		if ( file_exists( get_theme_root() . '/twentytwentyfive/assets/fonts/literata/Literata72pt-SemiBold.woff2' ) ) {
			wp_add_inline_style( 'bloom', '@font-face{font-family:"Literata";font-style:normal;font-weight:600;font-display:swap;src:url("' . esc_url( $font ) . '") format("woff2")}:root{--br-font-display:"Literata",Georgia,serif}' );
		}
	}

	/** Breadcrumb trail: [[label, url], ...]; last item is the current page (url ''). Empty on home. */
	public static function crumbs(): array {
		if ( is_front_page() || is_404() || is_search() ) {
			return array();
		}
		$home  = array( __( 'Home', 'bloom-demo' ), home_url( '/' ) );
		$posts = (int) get_option( 'page_for_posts' );
		if ( is_home() ) {
			return array( $home, array( $posts ? get_the_title( $posts ) : __( 'Journal', 'bloom-demo' ), '' ) );
		}
		if ( is_singular( 'post' ) ) {
			return array( $home, array( get_the_title( $posts ), get_permalink( $posts ) ), array( single_post_title( '', false ), '' ) );
		}
		if ( is_page() ) {
			$out = array( $home );
			foreach ( array_reverse( get_post_ancestors( get_queried_object_id() ) ) as $a ) {
				$out[] = array( get_the_title( $a ), get_permalink( $a ) );
			}
			$out[] = array( single_post_title( '', false ), '' );
			return $out;
		}
		if ( is_archive() ) {
			return array( $home, array( wp_strip_all_tags( get_the_archive_title() ), '' ) );
		}
		return array();
	}

	public static function breadcrumbs(): string {
		$c = self::crumbs();
		if ( ! $c ) {
			return '';
		}
		$li = '';
		foreach ( $c as $item ) {
			$li .= $item[1] ? '<li><a href="' . esc_url( $item[1] ) . '">' . esc_html( $item[0] ) . '</a></li>' : '<li><span aria-current="page">' . esc_html( $item[0] ) . '</span></li>';
		}
		return '<nav class="br-crumbs" aria-label="' . esc_attr__( 'Breadcrumb', 'bloom-demo' ) . '"><ol>' . $li . '</ol></nav>';
	}

	public static function reading_time( WP_Post $p ): int {
		return max( 1, (int) ceil( str_word_count( wp_strip_all_tags( $p->post_content ) ) / 200 ) );
	}

	private static function post_meta_line( WP_Post $p ): string {
		$cat = get_the_category( $p->ID );
		$tag = $cat ? '<a class="br-tag" href="' . esc_url( get_category_link( $cat[0] ) ) . '">' . esc_html( $cat[0]->name ) . '</a> ' : '';
		/* translators: %d: minutes */
		return '<p class="br-postmeta">' . $tag . '<time datetime="' . esc_attr( get_the_date( 'c', $p ) ) . '">' . esc_html( get_the_date( 'j M Y', $p ) ) . '</time> · ' . esc_html( sprintf( __( '%d min read', 'bloom-demo' ), self::reading_time( $p ) ) ) . '</p>';
	}

	public static function render_block( string $html, array $block ): string {
		if ( is_admin() ) {
			return $html;
		}
		$name = $block['blockName'] ?? '';
		$slug = $block['attrs']['slug'] ?? '';

		// Breadcrumbs above the single h1 on pages and posts; post meta after it.
		if ( 'core/post-title' === $name && 1 === (int) ( $block['attrs']['level'] ?? 2 ) && is_singular() && ! is_front_page() ) {
			$after = is_singular( 'post' ) ? self::post_meta_line( get_queried_object() ) : '';
			return self::breadcrumbs() . $html . $after;
		}
		if ( 'core/pattern' !== $name ) {
			return $html;
		}
		if ( is_home() && 'twentytwentyfive/hidden-blog-heading' === $slug ) {
			$posts = (int) get_option( 'page_for_posts' );
			return '<div class="br-pagehead">' . self::breadcrumbs() . '<h1 class="wp-block-heading">' . esc_html( $posts ? get_the_title( $posts ) : 'Journal' ) . '</h1><p class="br-lead">' . esc_html__( 'Short, practical plant care notes from the studio.', 'bloom-demo' ) . '</p></div>';
		}
		if ( is_home() && 'twentytwentyfive/template-query-loop' === $slug ) {
			global $wp_query;
			return '<div class="br-section">' . self::cards( $wp_query->posts, 'h2' ) . self::pagination() . '</div>';
		}
		if ( is_singular( 'post' ) && in_array( $slug, array( 'twentytwentyfive/more-posts', 'twentytwentyfive/hidden-written-by', 'twentytwentyfive/post-navigation' ), true ) ) {
			return '';
		}
		if ( is_404() && 'twentytwentyfive/hidden-404' === $slug ) {
			$links = '';
			foreach ( array( 'plants' => 'Plants', 'workshops' => 'Workshops', 'contact' => 'Contact' ) as $s => $l ) {
				$links .= '<li><a href="' . esc_url( home_url( '/' . $s . '/' ) ) . '">' . esc_html( $l ) . '</a></li>';
			}
			return $html . '<div class="br-section br-section--tight"><p>' . esc_html__( 'Try one of these instead:', 'bloom-demo' ) . '</p><ul class="br-list">' . $links . '</ul></div>';
		}
		return $html;
	}

	private static function pagination(): string {
		$links = paginate_links( array( 'type' => 'list', 'prev_text' => __( 'Newer', 'bloom-demo' ), 'next_text' => __( 'Older', 'bloom-demo' ) ) );
		return $links ? '<nav class="br-pages" aria-label="' . esc_attr__( 'Journal pages', 'bloom-demo' ) . '">' . $links . '</nav>' : '';
	}

	/** First image in the post content: [src, alt]. */
	public static function first_image( WP_Post $p ): array {
		if ( preg_match( '/<img[^>]+src="([^"]+)"[^>]*>/i', $p->post_content, $m ) ) {
			$alt = preg_match( '/alt="([^"]*)"/i', $m[0], $a ) ? html_entity_decode( $a[1], ENT_QUOTES ) : '';
			return array( $m[1], $alt );
		}
		return array( '', '' );
	}

	/** Post cards C15. */
	public static function cards( array $posts, string $h = 'h3' ): string {
		if ( ! $posts ) {
			return '<p>' . esc_html__( 'No posts yet.', 'bloom-demo' ) . '</p>';
		}
		$out = '<div class="br-grid">';
		foreach ( $posts as $p ) {
			$img   = self::first_image( $p );
			$cat   = get_the_category( $p->ID );
			$title = get_the_title( $p );
			$text  = has_excerpt( $p ) ? get_the_excerpt( $p ) : wp_trim_words( wp_strip_all_tags( strip_shortcodes( $p->post_content ) ), 25, '...' );
			$out  .= '<article class="br-card br-card--post">'
				. ( $img[0] ? '<img src="' . esc_url( $img[0] ) . '" alt="' . esc_attr( $img[1] ) . '" width="600" height="400" loading="lazy" decoding="async">' : '' )
				. '<div class="br-card__body">' . ( $cat ? '<span class="br-tag">' . esc_html( $cat[0]->name ) . '</span>' : '' )
				. '<' . $h . '><a href="' . esc_url( get_permalink( $p ) ) . '">' . esc_html( $title ) . '</a></' . $h . '>'
				. '<p class="br-small"><time datetime="' . esc_attr( get_the_date( 'c', $p ) ) . '">' . esc_html( get_the_date( 'j M Y', $p ) ) . '</time></p>'
				. '<p>' . esc_html( $text ) . '</p>'
				. '<p><a href="' . esc_url( get_permalink( $p ) ) . '">' . esc_html__( 'Read more', 'bloom-demo' ) . '<span class="screen-reader-text">: ' . esc_html( $title ) . '</span></a></p>'
				. '</div></article>';
		}
		return $out . '</div>';
	}

	public static function posts_shortcode( $atts ): string {
		$a = shortcode_atts( array( 'count' => 3 ), $atts );
		return self::cards( get_posts( array( 'numberposts' => max( 1, min( 9, (int) $a['count'] ) ), 'post_status' => 'publish' ) ) );
	}

	/** Single post: help box + 2 related posts after the body. */
	public static function post_extras( string $content ): string {
		if ( ! is_singular( 'post' ) || ! in_the_loop() || ! is_main_query() ) {
			return $content;
		}
		$id      = get_the_ID();
		$cats    = wp_get_post_categories( $id );
		$related = get_posts( array( 'numberposts' => 2, 'post__not_in' => array( $id ), 'category__in' => $cats, 'post_status' => 'publish' ) );
		if ( count( $related ) < 2 ) {
			$more    = get_posts( array( 'numberposts' => 2 - count( $related ), 'post__not_in' => array_merge( array( $id ), wp_list_pluck( $related, 'ID' ) ), 'post_status' => 'publish' ) );
			$related = array_merge( $related, $more );
		}
		$box = '<aside class="br-cta br-cta--box"><h2>' . esc_html__( 'Want hands-on help?', 'bloom-demo' ) . '</h2><p>' . esc_html__( 'Bring your plant to a plant doctor hour and we will find the cause together.', 'bloom-demo' ) . '</p><p><a class="br-btn" href="' . esc_url( home_url( '/workshops/#plant-doctor-hour' ) ) . '">' . esc_html__( 'See plant doctor hour', 'bloom-demo' ) . '</a></p></aside>';
		return $content . $box . '<section class="br-related" aria-labelledby="br-related-title"><h2 id="br-related-title">' . esc_html__( 'More from the journal', 'bloom-demo' ) . '</h2>' . self::cards( $related ) . '</section>';
	}
}
