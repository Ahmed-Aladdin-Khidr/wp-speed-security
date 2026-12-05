<?php
defined( 'ABSPATH' ) || exit;

final class SST_Speed {
	private static bool $lcp_done = false;

	public static function init(): void {
		if ( SST_Plugin::on( 'disable_emojis' ) ) {
			remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
			remove_action( 'admin_print_scripts', 'print_emoji_detection_script' );
			remove_action( 'wp_print_styles', 'print_emoji_styles' );
			remove_action( 'admin_print_styles', 'print_emoji_styles' );
			remove_filter( 'the_content_feed', 'wp_staticize_emoji' );
			remove_filter( 'comment_text_rss', 'wp_staticize_emoji' );
			remove_filter( 'wp_mail', 'wp_staticize_emoji_for_email' );
			add_filter( 'emoji_svg_url', '__return_false' );
		}
		if ( SST_Plugin::on( 'disable_embeds' ) ) {
			remove_action( 'wp_head', 'wp_oembed_add_discovery_links' );
			remove_action( 'wp_head', 'wp_oembed_add_host_js' );
			add_action( 'wp_footer', static fn() => wp_dequeue_script( 'wp-embed' ), 1 );
		}
		if ( SST_Plugin::on( 'lcp_image_priority' ) ) {
			add_filter( 'wp_content_img_tag', array( __CLASS__, 'lcp_image' ), 20 );
		}
		if ( SST_Plugin::on( 'defer_scripts' ) && ! is_admin() ) {
			add_filter( 'script_loader_tag', array( __CLASS__, 'defer' ), 10, 2 );
		}
		if ( SST_Plugin::on( 'heartbeat_slow' ) ) {
			add_filter(
				'heartbeat_settings',
				static function ( $s ) {
					$s['interval'] = 60;
					return $s;
				}
			);
		}
	}

	/** First content image is usually the LCP element: load it eagerly with high priority. */
	public static function lcp_image( string $img ): string {
		if ( self::$lcp_done || is_admin() || is_feed() ) {
			return $img;
		}
		self::$lcp_done = true;
		$img = preg_replace( '/\sloading=("|\')lazy\1/i', '', $img );
		if ( ! str_contains( $img, 'fetchpriority=' ) ) {
			$img = preg_replace( '/^<img\b/i', '<img fetchpriority="high"', $img, 1 );
		}
		return $img;
	}

	public static function defer( string $tag, string $handle ): string {
		$skip = array( 'jquery', 'jquery-core', 'jquery-migrate' );
		if ( in_array( $handle, $skip, true ) || str_contains( $tag, ' defer' ) || str_contains( $tag, ' async' ) || str_contains( $tag, 'type="module"' ) ) {
			return $tag;
		}
		if ( ! str_contains( $tag, ' src=' ) ) {
			return $tag; // inline scripts cannot be deferred.
		}
		return str_replace( '<script ', '<script defer ', $tag );
	}
}
