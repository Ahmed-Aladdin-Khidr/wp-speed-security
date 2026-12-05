<?php
/**
 * Plugin Name: Speed & Security Toolkit
 * Description: Small, safe speed and hardening switches for WordPress, with a one-screen audit. Each feature is a toggle.
 * Version: 0.1.0
 * Requires at least: 6.4
 * Requires PHP: 8.1
 * Author: Ahmed Aladdin
 * License: GPL-2.0-or-later
 * Text Domain: speed-security-toolkit
 */

defined( 'ABSPATH' ) || exit;

final class SST_Plugin {
	const OPT = 'sst_options';

	/** Feature key => [label, group, default]. */
	public static function features(): array {
		return array(
			'disable_emojis'     => array( 'Remove emoji scripts and styles', 'speed', 1 ),
			'disable_embeds'     => array( 'Remove oEmbed discovery script', 'speed', 1 ),
			'lcp_image_priority' => array( 'First content image: no lazy-load, fetchpriority="high"', 'speed', 1 ),
			'defer_scripts'      => array( 'Defer front-end scripts (not jQuery)', 'speed', 0 ),
			'heartbeat_slow'     => array( 'Slow the Heartbeat API to 60s', 'speed', 1 ),
			'disable_xmlrpc'     => array( 'Disable XML-RPC', 'security', 1 ),
			'hide_version'       => array( 'Hide WordPress version', 'security', 1 ),
			'security_headers'   => array( 'Send security headers', 'security', 1 ),
			'block_user_enum'    => array( 'Block ?author= and REST user listing for guests', 'security', 1 ),
			'limit_logins'       => array( 'Limit failed logins (5 per 15 min per IP)', 'security', 1 ),
		);
	}

	public static function on( string $key ): bool {
		$opts = get_option( self::OPT, array() );
		if ( ! array_key_exists( $key, $opts ) ) {
			return (bool) ( self::features()[ $key ][2] ?? 0 );
		}
		return (bool) $opts[ $key ];
	}

	public static function boot(): void {
		require_once __DIR__ . '/includes/class-sst-speed.php';
		require_once __DIR__ . '/includes/class-sst-security.php';
		SST_Speed::init();
		SST_Security::init();
		if ( is_admin() ) {
			require_once __DIR__ . '/includes/class-sst-admin.php';
			SST_Admin::init();
		}
	}
}

add_action( 'plugins_loaded', array( 'SST_Plugin', 'boot' ) );
