<?php
/**
 * Plugin Name: Speed & Security Toolkit
 * Description: Safe speed and hardening switches for WordPress, with live scores, a page check, an activity log and a one-click recommended setup.
 * Version: 0.3.2
 * Requires at least: 6.4
 * Requires PHP: 8.1
 * Author: Ahmed Aladdin
 * License: GPL-2.0-or-later
 * Text Domain: speed-security-toolkit
 */

defined( 'ABSPATH' ) || exit;

define( 'SST_VERSION', '0.3.2' );
define( 'SST_FILE', __FILE__ );
define( 'SST_URL', plugin_dir_url( __FILE__ ) );

final class SST_Plugin {
	const OPT = 'sst_options';

	/**
	 * Feature key => [label, group, recommended default, description, weight].
	 */
	public static function features(): array {
		return array(
			'lcp_image_priority' => array( 'Prioritise the hero image', 'speed', 1, 'The first content image loads eagerly with fetchpriority="high", so the largest element paints sooner (LCP).', 3 ),
			'disable_emojis'     => array( 'Remove emoji scripts', 'speed', 1, 'Drops the emoji detection script and styles that every page loads. Browsers show emoji natively.', 2 ),
			'disable_embeds'     => array( 'Remove oEmbed script', 'speed', 1, 'Removes the wp-embed script and discovery links when you do not embed other WordPress posts.', 1 ),
			'defer_scripts'      => array( 'Defer front-end scripts', 'speed', 0, 'Adds defer to theme and plugin scripts (jQuery is skipped). Test your pages after turning this on.', 2 ),
			'heartbeat_slow'     => array( 'Slow down Heartbeat', 'speed', 1, 'Admin background requests every 60 s instead of 15 s. Less load on shared hosting.', 1 ),
			'security_headers'   => array( 'Security headers', 'security', 1, 'nosniff, frame protection, referrer and permissions policy, plus HSTS on HTTPS.', 3 ),
			'limit_logins'       => array( 'Limit failed logins', 'security', 1, 'Locks an IP out for 15 minutes after 5 failed logins. Every lockout is logged.', 3 ),
			'disable_xmlrpc'     => array( 'Disable XML-RPC', 'security', 1, 'Closes an old API that bots use for password guessing. Keep it on unless an app needs XML-RPC.', 2 ),
			'block_user_enum'    => array( 'Hide usernames', 'security', 1, 'Blocks ?author= scans and the public REST user list for visitors who are not logged in.', 2 ),
			'hide_version'       => array( 'Hide WordPress version', 'security', 1, 'Removes the version number from the page source and feeds.', 1 ),
		);
	}

	public static function on( string $key ): bool {
		$opts = get_option( self::OPT, array() );
		if ( ! is_array( $opts ) || ! array_key_exists( $key, $opts ) ) {
			return (bool) ( self::features()[ $key ][2] ?? 0 );
		}
		return (bool) $opts[ $key ];
	}

	/** Score 0-100 for a group: weighted share of switched-on features (plus audit checks for security). */
	public static function score( string $group ): int {
		$got = 0;
		$max = 0;
		foreach ( self::features() as $k => $f ) {
			if ( $f[1] !== $group ) {
				continue;
			}
			$max += $f[4];
			$got += self::on( $k ) ? $f[4] : 0;
		}
		if ( 'security' === $group && class_exists( 'SST_Admin' ) ) {
			foreach ( SST_Admin::audit() as $row ) {
				++$max;
				$got += $row['ok'] ? 1 : 0;
			}
		}
		return $max ? (int) round( 100 * $got / $max ) : 0;
	}

	public static function activate(): void {
		require_once __DIR__ . '/includes/class-sst-log.php';
		SST_Log::install();
		if ( false === get_option( self::OPT ) ) {
			add_option( self::OPT, array() );
		}
		set_transient( 'sst_welcome', 1, HOUR_IN_SECONDS );
	}

	public static function boot(): void {
		require_once __DIR__ . '/includes/class-sst-log.php';
		require_once __DIR__ . '/includes/class-sst-speed.php';
		require_once __DIR__ . '/includes/class-sst-security.php';
		SST_Log::maybe_upgrade();
		SST_Speed::init();
		SST_Security::init();
		if ( is_admin() ) {
			require_once __DIR__ . '/includes/class-sst-scan.php';
			require_once __DIR__ . '/includes/class-sst-admin.php';
			SST_Admin::init();
		}
	}
}

register_activation_hook( __FILE__, array( 'SST_Plugin', 'activate' ) );
add_action( 'plugins_loaded', array( 'SST_Plugin', 'boot' ) );

// Personal demo analytics only; the include rejects every other hostname.
require_once __DIR__ . '/includes/personal-analytics.php';
