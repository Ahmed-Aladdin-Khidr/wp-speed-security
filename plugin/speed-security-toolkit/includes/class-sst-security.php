<?php
defined( 'ABSPATH' ) || exit;

final class SST_Security {
	const MAX_FAILS = 5;
	const WINDOW    = 15 * MINUTE_IN_SECONDS;

	public static function init(): void {
		if ( SST_Plugin::on( 'disable_xmlrpc' ) ) {
			add_filter( 'xmlrpc_enabled', array( __CLASS__, 'refuse_xmlrpc' ) );
			add_filter(
				'wp_headers',
				static function ( $h ) {
					unset( $h['X-Pingback'] );
					return $h;
				}
			);
			remove_action( 'wp_head', 'rsd_link' );
		}
		if ( SST_Plugin::on( 'hide_version' ) ) {
			remove_action( 'wp_head', 'wp_generator' );
			add_filter( 'the_generator', '__return_empty_string' );
		}
		if ( SST_Plugin::on( 'security_headers' ) ) {
			add_action( 'send_headers', array( __CLASS__, 'headers' ) );
		}
		if ( SST_Plugin::on( 'block_user_enum' ) ) {
			add_action( 'template_redirect', array( __CLASS__, 'block_author_scan' ), 1 );
			add_filter( 'rest_endpoints', array( __CLASS__, 'hide_user_endpoints' ) );
		}
		if ( SST_Plugin::on( 'limit_logins' ) ) {
			add_filter( 'authenticate', array( __CLASS__, 'check_lock' ), 30, 1 );
			add_action( 'wp_login_failed', array( __CLASS__, 'record_fail' ) );
			add_action( 'wp_login', array( __CLASS__, 'clear_fails' ) );
		}
	}

	public static function refuse_xmlrpc(): bool {
		if ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST ) {
			SST_Log::add( 'xmlrpc' );
		}
		return false;
	}

	public static function headers(): void {
		if ( headers_sent() ) {
			return;
		}
		header( 'X-Content-Type-Options: nosniff' );
		header( 'X-Frame-Options: SAMEORIGIN' );
		header( 'Referrer-Policy: strict-origin-when-cross-origin' );
		header( 'Permissions-Policy: camera=(), microphone=(), geolocation=()' );
		if ( is_ssl() ) {
			header( 'Strict-Transport-Security: max-age=31536000' );
		}
	}

	public static function block_author_scan(): void {
		if ( ! is_user_logged_in() && isset( $_GET['author'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			SST_Log::add( 'author_scan', 'author=' . sanitize_text_field( wp_unslash( $_GET['author'] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification
			wp_safe_redirect( home_url( '/' ), 301 );
			exit;
		}
	}

	public static function hide_user_endpoints( array $endpoints ): array {
		if ( is_user_logged_in() ) {
			return $endpoints;
		}
		foreach ( array_keys( $endpoints ) as $route ) {
			if ( str_starts_with( $route, '/wp/v2/users' ) ) {
				unset( $endpoints[ $route ] );
			}
		}
		return $endpoints;
	}

	private static function key(): string {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '0';
		return 'sst_fail_' . md5( $ip );
	}

	public static function check_lock( $user ) {
		if ( (int) get_transient( self::key() ) >= self::MAX_FAILS ) {
			return new WP_Error( 'sst_locked', __( 'Too many failed logins. Try again in 15 minutes.', 'speed-security-toolkit' ) );
		}
		return $user;
	}

	public static function record_fail( $username = '' ): void {
		$k = self::key();
		$n = (int) get_transient( $k );
		if ( $n >= self::MAX_FAILS ) {
			return; // already locked; do not extend or re-log.
		}
		++$n;
		set_transient( $k, $n, self::WINDOW );
		SST_Log::add( 'login_failed', 'user: ' . sanitize_user( (string) $username ) );
		if ( self::MAX_FAILS === $n ) {
			SST_Log::add( 'lockout', '15 minutes' );
		}
	}

	public static function clear_fails(): void {
		delete_transient( self::key() );
	}
}
