<?php
defined( 'ABSPATH' ) || exit;

/** Small activity log in its own table. IPs are stored masked (last block removed). */
final class SST_Log {
	const DB_VERSION = '1';
	const KEEP_DAYS  = 30;

	public static function table(): string {
		global $wpdb;
		return $wpdb->prefix . 'sst_log';
	}

	public static function install(): void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$charset = $wpdb->get_charset_collate();
		dbDelta(
			'CREATE TABLE ' . self::table() . " (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				created datetime NOT NULL,
				type varchar(32) NOT NULL,
				ip varchar(64) NOT NULL DEFAULT '',
				detail varchar(255) NOT NULL DEFAULT '',
				PRIMARY KEY  (id),
				KEY type_created (type, created)
			) $charset;"
		);
		update_option( 'sst_db_version', self::DB_VERSION, false );
	}

	public static function maybe_upgrade(): void {
		if ( get_option( 'sst_db_version' ) !== self::DB_VERSION ) {
			self::install();
		}
	}

	public static function labels(): array {
		return array(
			'login_failed' => 'Failed login',
			'lockout'      => 'IP locked out',
			'author_scan'  => 'Username scan blocked',
			'xmlrpc'       => 'XML-RPC request refused',
			'settings'     => 'Settings changed',
		);
	}

	public static function masked_ip(): string {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		if ( str_contains( $ip, ':' ) ) {
			return implode( ':', array_slice( explode( ':', $ip ), 0, 3 ) ) . ':…';
		}
		$p = explode( '.', $ip );
		return count( $p ) === 4 ? "{$p[0]}.{$p[1]}.{$p[2]}.x" : '';
	}

	public static function add( string $type, string $detail = '' ): void {
		global $wpdb;
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			self::table(),
			array(
				'created' => current_time( 'mysql', true ),
				'type'    => $type,
				'ip'      => self::masked_ip(),
				'detail'  => mb_substr( $detail, 0, 255 ),
			)
		);
		if ( 1 === wp_rand( 1, 50 ) ) {
			self::prune();
		}
	}

	public static function prune(): void {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . self::table() . ' WHERE created < %s', gmdate( 'Y-m-d H:i:s', time() - self::KEEP_DAYS * DAY_IN_SECONDS ) ) ); // phpcs:ignore
	}

	public static function recent( int $limit = 20 ): array {
		global $wpdb;
		return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . self::table() . ' ORDER BY id DESC LIMIT %d', $limit ) ); // phpcs:ignore
	}

	/** Counts per type for the last 7 days. */
	public static function week_counts(): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT type, COUNT(*) n FROM ' . self::table() . ' WHERE created >= %s GROUP BY type', gmdate( 'Y-m-d H:i:s', time() - 7 * DAY_IN_SECONDS ) ) ); // phpcs:ignore
		$out  = array();
		foreach ( (array) $rows as $r ) {
			$out[ $r->type ] = (int) $r->n;
		}
		return $out;
	}
}
