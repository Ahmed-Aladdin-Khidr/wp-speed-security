<?php
defined( 'ABSPATH' ) || exit;

/** Fetches the home page from the server and reports what a visitor's browser has to download. */
final class SST_Scan {
	const OPT = 'sst_last_scan';

	public static function run(): array {
		$url   = add_query_arg( 'sst_check', time(), home_url( '/' ) );
		$start = microtime( true );
		$res   = wp_remote_get(
			$url,
			array(
				'timeout'     => 20,
				'redirection' => 3,
				'sslverify'   => false,
				'headers'     => array( 'Cache-Control' => 'no-cache' ),
			)
		);
		$ms = (int) round( 1000 * ( microtime( true ) - $start ) );

		if ( is_wp_error( $res ) ) {
			$out = array(
				'ok'    => false,
				'error' => $res->get_error_message(),
				'time'  => time(),
			);
			update_option( self::OPT, $out, false );
			return $out;
		}

		$html    = (string) wp_remote_retrieve_body( $res );
		$headers = wp_remote_retrieve_headers( $res );
		$code    = (int) wp_remote_retrieve_response_code( $res );

		preg_match_all( '/<script\b[^>]*\bsrc=/i', $html, $js );
		preg_match_all( '/<link\b[^>]*rel=["\']stylesheet["\']/i', $html, $css );
		preg_match_all( '/<img\b[^>]*>/i', $html, $imgs );
		$no_dims = 0;
		foreach ( $imgs[0] as $img ) {
			if ( ! preg_match( '/\bwidth=/i', $img ) || ! preg_match( '/\bheight=/i', $img ) ) {
				++$no_dims;
			}
		}
		$first_lazy = isset( $imgs[0][0] ) && preg_match( '/loading=["\']lazy/i', $imgs[0][0] );

		$need = array( 'x-content-type-options', 'x-frame-options', 'referrer-policy' );
		$miss = array();
		foreach ( $need as $h ) {
			if ( empty( $headers[ $h ] ) ) {
				$miss[] = $h;
			}
		}

		// A JS challenge page (some free hosts) is tiny and has no WordPress markup.
		$challenge = $code < 400 && strlen( $html ) < 4000 && ! str_contains( $html, 'wp-' );

		$out = array(
			'ok'          => $code > 0 && $code < 400 && ! $challenge,
			'challenge'   => $challenge,
			'code'        => $code,
			'ms'          => $ms,
			'kb'          => round( strlen( $html ) / 1024, 1 ),
			'scripts'     => count( $js[0] ),
			'styles'      => count( $css[0] ),
			'images'      => count( $imgs[0] ),
			'no_dims'     => $no_dims,
			'first_lazy'  => (bool) $first_lazy,
			'emoji'       => str_contains( $html, 'wp-emoji' ),
			'version'     => (bool) preg_match( '/<meta[^>]+name=["\']generator["\'][^>]+WordPress/i', $html ),
			'miss_hdrs'   => $miss,
			'time'        => time(),
		);
		update_option( self::OPT, $out, false );
		return $out;
	}

	public static function last(): array {
		$v = get_option( self::OPT );
		return is_array( $v ) ? $v : array();
	}
}
