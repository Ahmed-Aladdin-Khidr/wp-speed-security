<?php
defined( 'ABSPATH' ) || exit;

final class SST_Admin {
	public static function init(): void {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register' ) );
	}

	public static function menu(): void {
		add_options_page( 'Speed & Security', 'Speed & Security', 'manage_options', 'sst', array( __CLASS__, 'page' ) );
	}

	public static function register(): void {
		register_setting(
			'sst',
			SST_Plugin::OPT,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize' ),
			)
		);
	}

	public static function sanitize( $in ): array {
		$out = array();
		foreach ( array_keys( SST_Plugin::features() ) as $k ) {
			$out[ $k ] = empty( $in[ $k ] ) ? 0 : 1;
		}
		return $out;
	}

	/** Quick audit: things the plugin cannot switch on its own. */
	private static function audit(): array {
		return array(
			array( 'HTTPS site URL', str_starts_with( home_url(), 'https://' ) ),
			array( 'File editor disabled (DISALLOW_FILE_EDIT)', defined( 'DISALLOW_FILE_EDIT' ) && DISALLOW_FILE_EDIT ),
			array( 'Debug display off', ! ( defined( 'WP_DEBUG_DISPLAY' ) && WP_DEBUG_DISPLAY && WP_DEBUG ) ),
			array( 'No user named "admin"', ! username_exists( 'admin' ) ),
			array( 'PHP 8.1 or newer', version_compare( PHP_VERSION, '8.1', '>=' ) ),
			array( 'Persistent object cache', wp_using_ext_object_cache() ),
		);
	}

	public static function page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		echo '<div class="wrap"><h1>Speed &amp; Security</h1><form method="post" action="options.php">';
		settings_fields( 'sst' );
		foreach ( array( 'speed' => 'Speed', 'security' => 'Security' ) as $group => $title ) {
			echo '<h2>' . esc_html( $title ) . '</h2><table class="form-table" role="presentation">';
			foreach ( SST_Plugin::features() as $k => $f ) {
				if ( $f[1] !== $group ) {
					continue;
				}
				printf(
					'<tr><th scope="row">%1$s</th><td><label><input type="checkbox" name="%2$s[%3$s]" value="1" %4$s> On</label></td></tr>',
					esc_html( $f[0] ),
					esc_attr( SST_Plugin::OPT ),
					esc_attr( $k ),
					checked( SST_Plugin::on( $k ), true, false )
				);
			}
			echo '</table>';
		}
		submit_button();
		echo '</form><h2>Audit</h2><table class="widefat striped" style="max-width:640px"><tbody>';
		foreach ( self::audit() as $row ) {
			printf( '<tr><td>%s</td><td>%s</td></tr>', esc_html( $row[0] ), $row[1] ? '✅ OK' : '⚠️ Check' );
		}
		echo '</tbody></table></div>';
	}
}
